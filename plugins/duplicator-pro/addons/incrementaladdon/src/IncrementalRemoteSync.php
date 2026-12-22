<?php

/**
 * Tracks the cloud-side processing that runs on an incremental Backup after its
 * transfer completed
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\DupCloudAddon\Utils\DupCloudClient;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\RemoteSyncStatus;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\DupPackage;
use Duplicator\Package\Storage\UploadInfo;
use Duplicator\Utils\ExpireOptions;
use Duplicator\Utils\Logging\DupLog;
use Exception;

/**
 * Transferring an incremental Backup only queues it for processing on Duplicator
 * Cloud. The Backup completes normally on the plugin side; this service keeps its
 * remote processing state aligned with the cloud until a terminal state is
 * reached, and then settles the stored size the cloud reports for it, polled by
 * three drivers: a self-chaining cron event, a throttled sweep on normal
 * requests, and the Backups page ajax poll.
 */
class IncrementalRemoteSync
{
    /** @var string Cron hook of the self-chaining background poll */
    const CRON_HOOK = 'duplicator_incremental_remote_sync';

    /** @var string WP option holding the package IDs still waiting on the cloud (dupli_opt_ prefix: removed on uninstall) */
    const PENDING_OPTION = 'dupli_opt_incremental_remote_sync_pending';

    /** @var string WP option prefix of the per-package poll claims (dupli_opt_ prefix: removed on uninstall) */
    const CLAIM_OPTION_PREFIX = 'dupli_opt_incremental_remote_sync_claim_';

    /** @var string ExpireOptions key throttling the request-driven sweep */
    const SWEEP_THROTTLE_KEY = 'incremental_remote_sync_sweep';

    /** @var int Seconds between polls of the same Backup */
    const POLL_INTERVAL = 15;

    /** @var int Seconds after which the claim of a crashed driver is taken over */
    const CLAIM_TIMEOUT = 120;

    /** @var int Seconds a promotion waits for a driver to release the baseline's claim */
    const CLAIM_WAIT = 10;

    /** @var int Seconds until the next cron poll while Backups are pending */
    const CRON_DELAY = 60;

    /** @var int Seconds the request-driven sweep waits between runs */
    const SWEEP_THROTTLE = 60;

    /** @var int Seconds of pending remote work after which the Backup stops waiting on the cloud */
    const GIVE_UP_AFTER = 24 * HOUR_IN_SECONDS;

    /** @var int Consecutive not-found polls tolerated before the Backup is failed */
    const MAX_NOT_FOUND = 3;

    /**
     * Register the sync drivers.
     *
     * @return void
     */
    public static function register(): void
    {
        add_action(self::CRON_HOOK, [static::class, 'runCronSync']);
        add_action('duplicator_runner_pre_process', [static::class, 'runRequestSweep']);
    }

    /**
     * Start tracking a Backup whose cloud transfer fully succeeded.
     *
     * @param IncrementalBackup $package    The transferred Backup
     * @param UploadInfo        $uploadInfo The cloud upload info
     *
     * @return void
     */
    public static function markQueued(IncrementalBackup $package, UploadInfo $uploadInfo): void
    {
        if ($package->getRemoteSync()->isTracked()) {
            return;
        }

        // The completing request of a multi-request transfer no longer exposes the
        // uuid, so this falls back to whatever an earlier request recorded.
        $package->getRemoteSync()->rememberUploadUuid($uploadInfo);

        $uploadUuid = $package->getRemoteSync()->getUploadUuid();
        if ($uploadUuid === '') {
            // Never strand a Backup that cannot be polled: it stays a plain completed one.
            DupLog::infoTrace('Incremental remote sync skipped: no cloud upload UUID was recorded');
            return;
        }

        $package->getRemoteSync()->start($uploadUuid);
        $package->update();
        self::addPending($package->getId());
        self::scheduleCron();
    }

    /**
     * Cron driver: poll all pending Backups and chain the next event while any
     * are left.
     *
     * @return void
     */
    public static function runCronSync(): void
    {
        static::syncAll();

        if (self::hasPending()) {
            self::scheduleCron();
        }
    }

    /**
     * Request driver: catch up all pending Backups on a normal admin/frontend
     * request, throttled so page loads stay cheap. Also re-arms the cron chain
     * in case it was lost.
     *
     * @return void
     */
    public static function runRequestSweep(): void
    {
        if (!self::hasPending()) {
            return;
        }

        if (ExpireOptions::get(self::SWEEP_THROTTLE_KEY)) {
            return;
        }
        ExpireOptions::set(self::SWEEP_THROTTLE_KEY, true, self::SWEEP_THROTTLE);

        static::syncAll();

        if (self::hasPending()) {
            self::scheduleCron();
        }
    }

    /**
     * Poll every pending Backup once.
     *
     * Self-heals the pending registry: deleted packages and states settled
     * outside a poll are collected and dropped in a single registry write.
     *
     * @return void
     */
    public static function syncAll(): void
    {
        $removeIds = [];

        foreach (self::getPendingIds() as $packageId) {
            $package = DupPackage::getById($packageId);
            if (!$package instanceof IncrementalBackup || !self::isSyncable($package)) {
                $removeIds[] = $packageId;
                continue;
            }

            static::syncPackage($package);
        }

        self::removePendingIds($removeIds);
    }

    /**
     * Poll the cloud once and align the Backup's remote state with the answer.
     *
     * Monotonic: a late queued answer never moves a processing Backup back, and
     * terminal states are only ever set here or by markQueued(). The drivers run
     * in concurrent requests, so the poll is serialized by a per-package claim
     * and the stored state is re-checked under it — otherwise a driver holding a
     * copy loaded before another one persisted a terminal state would resurrect
     * it (update() rewrites the whole package row).
     *
     * @param IncrementalBackup $package Backup the cloud still owes an answer for
     *
     * @return void
     */
    public static function syncPackage(IncrementalBackup $package): void
    {
        if (time() - $package->getRemoteSync()->getLastPollAt() < self::POLL_INTERVAL) {
            return;
        }

        if (!self::claimPoll($package->getId())) {
            return;
        }

        try {
            static::syncClaimedPackage($package);
        } finally {
            self::releasePoll($package->getId());
        }
    }

    /**
     * The poll body, run while holding the package's claim. Advances whichever
     * work the cloud still owes: the processing outcome first, then the stored
     * size a chain trim can still grow.
     *
     * @param IncrementalBackup $package Backup the cloud still owes an answer for
     *
     * @return void
     */
    protected static function syncClaimedPackage(IncrementalBackup $package): void
    {
        $stored = DupPackage::getById($package->getId());
        if (!$stored instanceof IncrementalBackup || !self::isSyncable($stored)) {
            self::removePending($package->getId());
            return;
        }
        if (time() - $stored->getRemoteSync()->getLastPollAt() < self::POLL_INTERVAL) {
            return;
        }

        // Which work is left is read off the stored copy: another driver may have
        // settled the processing state while this one held a pending copy.
        if (!$stored->getRemoteSync()->isPending()) {
            $stored->getRemoteSync()->touchPoll();
            static::syncClaimedStoredSize($stored);
            return;
        }

        $package->getRemoteSync()->touchPoll();

        try {
            $remote = static::getStatusFromCloud($package);
        } catch (Exception $e) {
            // Network, rate limit, auth and server errors are all transient here: the
            // Backup is already transferred, so keep the state and retry on the next tick.
            DupLog::traceException($e, 'Incremental remote sync: poll failed, keeping the current state');
            $package->update();
            return;
        }

        if ($remote['state'] === DupCloudClient::UPLOAD_STATE_NOT_FOUND) {
            if ($package->getRemoteSync()->incrementNotFound() >= self::MAX_NOT_FOUND) {
                static::failRemote($package, __('Duplicator Cloud could not process the backup', 'duplicator-pro'));
                return;
            }
            $package->update();
            return;
        }

        $package->getRemoteSync()->resetNotFound();

        if ($remote['state'] === DupCloudClient::UPLOAD_STATE_COMPLETED) {
            DupLog::infoTrace('Incremental remote sync: cloud finished processing backup ' . $package->getId());
            $package->getRemoteSync()->complete();
            if (static::recordStoredSize($package)) {
                self::removePending($package->getId());
            } else {
                // A trim in flight keeps moving the figure, so the Backup stays in
                // the registry and a later tick asks again.
                $package->getRemoteSync()->markStoredSizeStale();
            }
            $package->update();
            // Extraction is what the cloud counts against the quota, so the figures
            // change again when processing finishes.
            IncBackupMng::refreshStorageQuota();
            return;
        }

        if ($remote['state'] === DupCloudClient::UPLOAD_STATE_FAILED) {
            static::failRemote($package, __('Duplicator Cloud could not process the backup', 'duplicator-pro'));
            return;
        }

        if ($remote['state'] === DupCloudClient::UPLOAD_STATE_PROCESSING) {
            $package->getRemoteSync()->setProgress($remote['percent'], self::getProcessingMessage($remote));
        }

        if (time() - $package->getRemoteSync()->getQueuedAt() > self::GIVE_UP_AFTER) {
            static::failRemote($package, __('Duplicator Cloud did not finish processing the backup in time', 'duplicator-pro'));
            return;
        }

        $package->update();
    }

    /**
     * The state a Backup's row should display.
     *
     * @param IncrementalBackup $package The Backup
     *
     * @return array{id:int,state:string,percent:?int,message:string,size:string,sizeStale:bool}
     */
    public static function getDisplayStatus(IncrementalBackup $package): array
    {
        return [
            'id'        => $package->getId(),
            'state'     => $package->getRemoteSync()->getState(),
            'percent'   => $package->getRemoteSync()->getPercent(),
            'message'   => self::getDisplayMessage($package),
            'size'      => self::getStoredSizeLabel($package),
            'sizeStale' => $package->getRemoteSync()->isStoredSizeStale(),
        ];
    }

    /**
     * The display state of the rows a page tracks, each read fresh: a Backup a
     * driver settled since the page was drawn has left the registry, but its
     * row still needs the outcome. A Backup deleted since then is left out.
     *
     * @param int[] $packageIds IDs of the rows the page tracks
     *
     * @return array<int,array{id:int,state:string,percent:?int,message:string,size:string,sizeStale:bool}>
     */
    public static function getDisplayStatuses(array $packageIds): array
    {
        $results = [];
        foreach ($packageIds as $packageId) {
            $package = DupPackage::getById($packageId);
            if ($package instanceof IncrementalBackup) {
                $results[] = self::getDisplayStatus($package);
            }
        }

        return $results;
    }

    /**
     * Record a Backup's promotion to baseline: it drops the changes it captured and,
     * when the cloud moves the deleted backups' bytes onto it, its stored size is
     * flagged as one the cloud can still grow and entered in the sync, so the
     * drivers converge it in the background.
     *
     * Claimed like every other write to a Backup a driver may be polling, and applied
     * to the row read under the claim: update() rewrites the whole row, so writing an
     * older copy would undo what a driver saved in between.
     *
     * @param int  $packageId ID of the promoted baseline
     * @param bool $sizeStale Whether the cloud still has bytes to move onto it
     *
     * @return void
     */
    public static function settlePromotedBaseline(int $packageId, bool $sizeStale): void
    {
        if (!self::waitForClaim($packageId)) {
            DupLog::trace('Could not claim backup ' . $packageId . ' to settle it as the baseline, keeping the recorded values');
            return;
        }

        try {
            $stored = DupPackage::getById($packageId);
            if (!$stored instanceof IncrementalBackup) {
                return;
            }

            $stored->clearChangeSummary();
            if ($sizeStale) {
                $stored->getRemoteSync()->markStoredSizeStale();
            }
            $stored->update();
        } finally {
            self::releasePoll($packageId);
        }

        if ($sizeStale) {
            self::addPending($packageId);
            self::scheduleCron();
        }
    }

    /**
     * Ask the cloud again for a stored size a chain trim can still grow.
     *
     * The figure is cosmetic, so a trim that never settles clears the flag on the
     * deadline rather than failing the Backup: the last known size stays.
     *
     * @param IncrementalBackup $package The Backup, re-read under the claim
     *
     * @return void
     */
    protected static function syncClaimedStoredSize(IncrementalBackup $package): void
    {
        $sync = $package->getRemoteSync();

        if (static::recordStoredSize($package) || time() - $sync->getStoredSizeStaleAt() > self::GIVE_UP_AFTER) {
            $sync->clearStoredSizeStale();
            self::removePending($package->getId());
        }

        $package->update();
    }

    /**
     * Ask Duplicator Cloud what it stores for a finished Backup and record it.
     *
     * Keyed on the archive name, not on the upload uuid: the upload is over, and
     * the uuid addresses the upload rather than the Backup it produced. A chain
     * trim still able to grow the figure leaves the recorded value alone, so the
     * caller can tell the answer was not final.
     *
     * @param IncrementalBackup $package The Backup, not persisted here
     *
     * @return bool True when the cloud gave a final answer, with or without a size
     */
    protected static function recordStoredSize(IncrementalBackup $package): bool
    {
        try {
            /** @var IncrementalStorage $storage */
            $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
            $remote  = $storage->getBackupStoredSize($package->Archive->getFileName());
        } catch (Exception $e) {
            // Transient like every other cloud read: the next attempt asks again.
            DupLog::traceException($e, 'Incremental stored size lookup failed, keeping the recorded value');
            return false;
        }

        if (!$remote['sizeFinal']) {
            return false;
        }

        if ($remote['storedSize'] !== null) {
            $package->getRemoteSync()->setStoredSize($remote['storedSize']);
        }

        return true;
    }

    /**
     * The size cell of a completed snapshot: the bytes Duplicator Cloud stores
     * for it, or the local archive size while the cloud reported none. A figure
     * a chain trim can still grow is shown with a note saying so, rather than
     * withheld — it is the right order of magnitude for the whole trim.
     *
     * @param IncrementalBackup $package The Backup
     *
     * @return string
     */
    public static function getStoredSizeLabel(IncrementalBackup $package): string
    {
        $storedSize = $package->getRemoteSync()->getStoredSize();
        $label      = SnapString::byteSize($storedSize ?? (int) $package->Archive->Size);

        if (!$package->getRemoteSync()->isStoredSizeStale()) {
            return $label;
        }

        return sprintf(
            /* translators: %s: formatted size, e.g. 1.2 GB */
            __('%s (recalculating…)', 'duplicator-pro'),
            $label
        );
    }

    /**
     * True while any Backup is in the sync: the cloud owes it a processing
     * outcome or a settled stored size
     *
     * @phpstan-impure
     *
     * @return bool
     */
    public static function hasPending(): bool
    {
        return self::getPendingIds() !== [];
    }

    /**
     * True while the cloud is still processing a transferred Backup. A Backup
     * that waits only for its stored size does not count: the cloud accepts a
     * new backup while a chain trim runs.
     *
     * @phpstan-impure
     *
     * @return bool
     */
    public static function hasProcessing(): bool
    {
        foreach (self::getPendingIds() as $packageId) {
            // The registry can still hold a deleted or stopped Backup until the next sweep drops it.
            $package = DupPackage::getById($packageId);
            if ($package instanceof IncrementalBackup && self::isSyncable($package) && $package->getRemoteSync()->isPending()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ask the cloud for the processing status of the Backup's upload.
     *
     * @param IncrementalBackup $package The Backup
     *
     * @return array{state:string,percent:?int,stage:?string,filesProcessed:?int,totalFiles:?int}
     *
     * @throws Exception When the request fails with a non-404 error.
     */
    protected static function getStatusFromCloud(IncrementalBackup $package): array
    {
        /** @var IncrementalStorage $storage */
        $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);

        return $storage->getUploadStatus($package->getRemoteSync()->getUploadUuid());
    }

    /**
     * Fail the Backup: the cloud lost or could not process it, so plugin and
     * cloud must agree it failed. The reason lands on the upload info, which is
     * how every storage failure is surfaced.
     *
     * @param IncrementalBackup $package The Backup
     * @param string            $message Reason shown to the user
     *
     * @return void
     */
    protected static function failRemote(IncrementalBackup $package, string $message): void
    {
        DupLog::infoTrace('Incremental remote sync failed backup ' . $package->getId() . ': ' . $message);
        $package->getRemoteSync()->fail($message);
        self::removePending($package->getId());

        $uploadInfos = $package->getLatestUploadInfos();
        $uploadInfo  = reset($uploadInfos);
        if ($uploadInfo instanceof UploadInfo) {
            $uploadInfo->setStatusMessageDetails($message);
            $uploadInfo->uploadFailed();
        }

        // Persists the whole package, including the remote state set above.
        $package->setStatus(AbstractPackage::STATUS_STORAGE_FAILED);
    }

    /**
     * True while the Backup still belongs in the sync: the cloud owes it either a
     * processing outcome or a settled stored size, and its plugin lifecycle was
     * not cancelled or failed outside this class (e.g. by the max-build-time
     * watchdog).
     *
     * @param IncrementalBackup $package The Backup
     *
     * @return bool
     */
    private static function isSyncable(IncrementalBackup $package): bool
    {
        if ($package->getStatus() < AbstractPackage::STATUS_STORAGE_PROCESSING) {
            return false;
        }

        return $package->getRemoteSync()->isPending() || $package->getRemoteSync()->isStoredSizeStale();
    }

    /**
     * Claim the exclusive right to poll a package. add_option() is an INSERT,
     * so it doubles as a cheap mutex across concurrent requests.
     *
     * @param int $packageId The package ID
     *
     * @return bool True when the claim was acquired
     */
    private static function claimPoll(int $packageId): bool
    {
        if (add_option(self::CLAIM_OPTION_PREFIX . $packageId, time(), '', false)) {
            return true;
        }

        $claimedAt = (int) get_option(self::CLAIM_OPTION_PREFIX . $packageId, 0);
        if (time() - $claimedAt < self::CLAIM_TIMEOUT) {
            return false;
        }

        // A driver crashed while holding the claim; take it over.
        update_option(self::CLAIM_OPTION_PREFIX . $packageId, time(), false);

        return true;
    }

    /**
     * Claim a package, waiting while a driver holds it for one poll: the stale
     * baseline of an earlier trim is in the sync while the next backup runs.
     *
     * @param int $packageId The package ID
     *
     * @return bool True when the claim was acquired
     */
    private static function waitForClaim(int $packageId): bool
    {
        $deadline = time() + self::CLAIM_WAIT;
        while (!self::claimPoll($packageId)) {
            if (time() >= $deadline) {
                return false;
            }
            usleep(500000);
            // The holder releases the claim in another request; drop this request's cached copy.
            wp_cache_delete(self::CLAIM_OPTION_PREFIX . $packageId, 'options');
        }

        return true;
    }

    /**
     * Release a package's poll claim.
     *
     * @param int $packageId The package ID
     *
     * @return void
     */
    private static function releasePoll(int $packageId): void
    {
        delete_option(self::CLAIM_OPTION_PREFIX . $packageId);
    }

    /**
     * Schedule the next cron poll unless one is already queued.
     *
     * @return void
     */
    private static function scheduleCron(): void
    {
        if (wp_next_scheduled(self::CRON_HOOK) === false) {
            wp_schedule_single_event(time() + self::CRON_DELAY, self::CRON_HOOK);
        }
    }

    /**
     * The package IDs in the pending registry, as this request first read them
     *
     * @return int[]
     */
    private static function getPendingIds(): array
    {
        $ids = get_option(self::PENDING_OPTION, []);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    /**
     * The package IDs in the registry as the database holds them now. The
     * options cache keeps a request's first read, and a driver pass lasts
     * seconds: a write based on that read would drop an ID added meanwhile.
     *
     * @return int[]
     */
    private static function getStoredPendingIds(): array
    {
        wp_cache_delete(self::PENDING_OPTION, 'options');
        wp_cache_delete('notoptions', 'options');

        return self::getPendingIds();
    }

    /**
     * Add a package to the pending registry
     *
     * @param int $packageId The package ID
     *
     * @return void
     */
    private static function addPending(int $packageId): void
    {
        $ids = self::getStoredPendingIds();
        if (in_array($packageId, $ids, true)) {
            return;
        }

        $ids[] = $packageId;
        update_option(self::PENDING_OPTION, $ids, false);
    }

    /**
     * Remove a package from the pending registry
     *
     * @param int $packageId The package ID
     *
     * @return void
     */
    private static function removePending(int $packageId): void
    {
        self::removePendingIds([$packageId]);
    }

    /**
     * Remove packages from the pending registry in a single write.
     *
     * @param int[] $packageIds The package IDs
     *
     * @return void
     */
    private static function removePendingIds(array $packageIds): void
    {
        if ($packageIds === []) {
            return;
        }

        $ids       = self::getStoredPendingIds();
        $remaining = array_values(array_diff($ids, $packageIds));
        if (count($remaining) === count($ids)) {
            return;
        }

        update_option(self::PENDING_OPTION, $remaining, false);
    }

    /**
     * The message a pending Backup's row should display
     *
     * @param IncrementalBackup $package The Backup
     *
     * @return string
     */
    private static function getDisplayMessage(IncrementalBackup $package): string
    {
        if ($package->getRemoteSync()->getState() === RemoteSyncStatus::STATE_QUEUED) {
            return __('Queued on Duplicator Cloud', 'duplicator-pro');
        }

        $message = $package->getRemoteSync()->getMessage();

        return $message === '' ? __('Duplicator Cloud is processing the backup', 'duplicator-pro') : $message;
    }

    /**
     * Localized description of the work the cloud reported. Item counts are
     * shown only for the website-files stage — the other stages iterate
     * different lists, so their counters read wrong against the file total.
     *
     * @param array{state:string,percent:?int,stage:?string,filesProcessed:?int,totalFiles:?int} $remote Polled state
     *
     * @return string
     */
    private static function getProcessingMessage(array $remote): string
    {
        $message = self::getStageMessage($remote['stage']);
        if ($remote['stage'] !== 'files' || $remote['filesProcessed'] === null || $remote['totalFiles'] === null) {
            return $message;
        }

        return sprintf(
            /* translators: 1: description of the current cloud operation, 2: processed items, 3: total items */
            __('%1$s (%2$s / %3$s)', 'duplicator-pro'),
            $message,
            number_format_i18n($remote['filesProcessed']),
            number_format_i18n($remote['totalFiles'])
        );
    }

    /**
     * Localized description of the processing stage the cloud reported
     *
     * @param ?string $stage The reported stage, null when the cloud published none
     *
     * @return string
     */
    private static function getStageMessage(?string $stage): string
    {
        $messages = [
            'init'            => __('Duplicator Cloud is preparing the backup', 'duplicator-pro'),
            'files'           => __('Duplicator Cloud is processing files', 'duplicator-pro'),
            'descriptors'     => __('Duplicator Cloud is processing the backup descriptors', 'duplicator-pro'),
            'installer'       => __('Duplicator Cloud is processing the installer', 'duplicator-pro'),
            'finalize_upload' => __('Duplicator Cloud is finalizing the upload', 'duplicator-pro'),
            'finalize_backup' => __('Duplicator Cloud is finalizing the backup', 'duplicator-pro'),
        ];

        return $messages[$stage] ?? __('Duplicator Cloud is processing the backup', 'duplicator-pro');
    }
}
