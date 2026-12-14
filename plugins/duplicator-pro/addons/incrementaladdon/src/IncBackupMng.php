<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Utils\Logging\DupLog;
use Duplicator\Addons\DupCloudAddon\Models\DupCloudStorage;
use Duplicator\Addons\IncrementalAddon\Core\LicenseIncremental;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalSchedule;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;
use Duplicator\Addons\IncrementalAddon\Models\ActivityLog\LogEventIncrementalBackup;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Addons\ScheduleAddon\Models\ScheduleEntity;
use Duplicator\Addons\StagingAddon\StagingAddon;
use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Package\PackageUtils;
use Duplicator\Package\Runner;
use Duplicator\Utils\Lock\LockUtil;
use Error;
use Exception;
use Throwable;

/**
 * Incremental backup manager
 * This class is responsible for managing the incremental backup process, manage storage schedule and template
 */
final class IncBackupMng
{
    /** @var string Duplicator Cloud usage well below the quota */
    const STORAGE_STATE_OK = 'ok';
    /** @var string Duplicator Cloud almost full */
    const STORAGE_STATE_WARNING = 'warning';
    /** @var string Duplicator Cloud full, no free space left */
    const STORAGE_STATE_FULL = 'full';
    /** @var float Used percent at which Duplicator Cloud counts as almost full */
    const STORAGE_WARNING_PERCENT = 70.0;

    /** @var array<int,array{op:string,status:int}> Snapshots of the chain: everything but failures and cancellations */
    const CHAIN_CONDITIONS = [
        [
            'op'     => '>=',
            'status' => 0,
        ],
    ];

    private static ?self $instance = null;
    private IncrementalStorage $storage;
    private IncrementalSchedule $schedule;
    private IncrementalTemplate $template;

    /**
     * Private constructor to prevent direct instantiation
     */
    private function __construct()
    {
        $this->initStorage();
        $this->initIncrementalTemplate();
        // This must be called after template and storage are initialized
        $this->initIncrementalSchedule();
    }

    /**
     * Get singleton instance
     *
     * @return IncBackupMng
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Check if incremental backup is active
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->schedule->isActive();
    }

    /**
     * Check whether the current install is a site created via Duplicator's own staging feature
     *
     * Incremental backups are disabled on staging clones because they share the
     * production site's cloud incremental identity and would corrupt the shared chain.
     *
     * @return bool True if the install is a Duplicator staging site
     */
    public static function isDuplicatorStagingSite(): bool
    {
        return class_exists(StagingAddon::class) && StagingAddon::isStagingSite();
    }

    /**
     * Check whether incremental backups are supported and permitted in this environment
     *
     * Incremental backups are disabled only on Duplicator staging sites. The
     * archive engine is no longer a gate: the pre-backup gate resolves a
     * compatible engine per package (Shell Zip is excluded by the addon's
     * availability filter) without touching the global setting.
     *
     * @return bool
     */
    public function isIncrementalSupported(): bool
    {
        return !$this->isDuplicatorStagingSite();
    }

    /**
     * Activate Schedule
     *
     * @param ?string $message Reference populated with the reason when activation fails
     *
     * @return bool True if the schedule is now active, false otherwise
     */
    public function activate(?string &$message = ''): bool
    {
        if ($this->isDuplicatorStagingSite()) {
            $message = __(
                'Incremental backups are disabled on staging sites to avoid corrupting the production site\'s cloud backup chain.',
                'duplicator-pro'
            );
            return false;
        }

        if (self::isLicenseBlocked($message)) {
            return false;
        }

        if (!$this->storage->isValid($message)) {
            if ($message === '' || $message === null) {
                $message = __('Duplicator Cloud storage is not available. Please connect Duplicator Cloud and try again.', 'duplicator-pro');
            }
            return false;
        }

        // setActive() silently refuses activation when the schedule's storage is invalid,
        // so confirm the schedule actually went active before reporting success.
        $this->schedule->setActive(true);
        if (!$this->schedule->isActive()) {
            $message = __(
                'Incremental backup could not be activated because its cloud storage is not available. Please reconnect Duplicator Cloud and try again.',
                'duplicator-pro'
            );
            return false;
        }

        if (!$this->schedule->save()) {
            $message = __('Failed to save the incremental schedule.', 'duplicator-pro');
            return false;
        }

        LogEventIncrementalBackup::createActivate();

        return true;
    }

    /**
     * Deactivate Schedule
     *
     * @return bool True if success, false otherwise
     */
    public function deactivate(): bool
    {
        $this->schedule->setActive(false);
        if (!$this->schedule->save()) {
            return false;
        }

        LogEventIncrementalBackup::createDeactivate();

        return true;
    }

    /**
     * Get the hourly cadence to preselect in the UI
     *
     * @return int
     */
    public function getScheduleRunEveryHours(): int
    {
        return $this->schedule->getRunEveryHours();
    }

    /**
     * Get how many incremental backups the chain keeps
     *
     * @return int
     */
    public function getMaxBackups(): int
    {
        return $this->storage->getMaxPackages();
    }

    /**
     * Check if the given day is set in the schedule
     *
     * @param string $day Day to check (mon, tue, wed, thu, fri, sat, sun)
     *
     * @return bool
     */
    public function isScheduleDaySet(string $day): bool
    {
        return $this->schedule->isDaySet($day);
    }

    /**
     * Hook function to add at active schedules at duplicator_get_active_schedules
     *
     * @param ScheduleEntity[] $schedules Active schedules
     *
     * @return ScheduleEntity[]
     */
    public function getProcessActiveSchedules(array $schedules): array
    {
        // Without a license the schedule stays on but is left out, so it resumes on its own after renewal
        if ($this->isScheduleRunnable() && !self::isLicenseBlocked()) {
            $schedules[] = $this->schedule;
        }

        return $schedules;
    }

    /**
     * Hook of duplicator_has_active_automated_tasks: an active incremental schedule
     * gets the license grace period like any other schedule
     *
     * @param bool $hasActive Whether another automated task is active
     *
     * @return bool
     */
    public function hasActiveAutomatedTask(bool $hasActive): bool
    {
        return $hasActive || $this->isScheduleRunnable();
    }

    /**
     * Whether the schedule is on and allowed to run in this environment, license aside
     *
     * @return bool
     */
    private function isScheduleRunnable(): bool
    {
        return $this->schedule->isActive() && $this->isIncrementalSupported();
    }

    /**
     * Check whether the license stops incremental backups
     *
     * @param ?string $message Translated reason when blocked, null otherwise
     *
     * @return bool True when the license blocks incremental backups
     */
    public static function isLicenseBlocked(?string &$message = null): bool
    {
        if (LicenseIncremental::can()) {
            return false;
        }

        $message = __(
            'Incremental backups need an active Duplicator license on a plan that includes them.
            Activate, renew or upgrade the license to resume them.',
            'duplicator-pro'
        );
        return true;
    }

    /**
     * Save the interval and the number of backups to keep posted by the incremental page
     *
     * @param string $message Message
     *
     * @return bool True if success and all data is valid, false otherwise
     */
    public function updateFromHttpRequest(&$message = ''): bool
    {
        try {
            $this->schedule->setFromInput(SnapUtil::INPUT_REQUEST);
            if ($this->schedule->save() == false) {
                throw new Exception(__('It is not possible to update the schedule settings', 'duplicator-pro'));
            }
        } catch (Exception | Error $e) {
            $message = $e->getMessage();
            return false;
        }

        return true;
    }

    /**
     * Get DupCloud storage, if don't exists create it
     *
     * @return void
     */
    private function initStorage(): void
    {
        $this->storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
        if ($this->storage->getId() < 0) {
            if ($this->storage->save() === false) {
                throw new Exception(__('Failed to create incremental storage', 'duplicator-pro'));
            }
        }
    }

    /**
     * Get Incremental schedule, if don't exists create it
     *
     * @return void
     */
    private function initIncrementalSchedule(): void
    {
        if (($schedules = IncrementalSchedule::getAll()) === false) {
            throw new Exception('Error reading incremental schedule');
        }

        switch (count($schedules)) {
            case 0:
                $this->schedule = new IncrementalSchedule();
                $this->schedule->setTemplateAndStorage(
                    $this->template->getId(),
                    $this->storage->getId()
                );
                $this->schedule->save();
                break;
            case 1:
                $this->schedule = $schedules[0];
                $this->reconcileScheduleStorage();
                break;
            default:
                throw new Exception('More than one incremental schedule found');
        }
    }

    /**
     * Heal the schedule's stored template/storage ids against the live unique singletons.
     *
     * The schedule persists a snapshot of the incremental storage id in storage_ids. If the
     * unique IncrementalStorage row is ever deleted and recreated it gets a new id, leaving the
     * schedule pointing at a missing id so activation silently fails. Re-pointing it here keeps
     * the schedule self-correcting.
     *
     * @return void
     */
    private function reconcileScheduleStorage(): void
    {
        $storageId  = $this->storage->getId();
        $templateId = $this->template->getId();

        if ($this->schedule->storage_ids === [$storageId] && $this->schedule->template_id === $templateId) {
            return;
        }

        $this->schedule->setTemplateAndStorage($templateId, $storageId);
        if (!$this->schedule->save()) {
            DupLog::trace('Failed to persist reconciled incremental schedule storage/template ids');
        }
    }

    /**
     * Get Incremental template, if don't exists create it
     *
     * @return void
     */
    private function initIncrementalTemplate(): void
    {
        if (($templates = IncrementalTemplate::getAll()) === false) {
            throw new Exception('Error reading incremental template');
        }

        switch (count($templates)) {
            case 0:
                $this->template = new IncrementalTemplate();
                $this->template->save();
                break;
            case 1:
                $this->template = $templates[0];
                if ($this->template->enforceIncrementalRules()) {
                    $this->template->save();
                }
                break;
            default:
                throw new Exception('More than one incremental template found');
        }
    }

    /**
     * Prevent cloning of the instance
     *
     * @return void
     */
    private function __clone()
    {
    }

    /**
     * Test storage connection and validity
     *
     * @param ?string $message Reference to store test result message
     *
     * @return bool True if storage is valid and test successful, false otherwise
     */
    public function testStorage(?string &$message = ''): bool
    {
        return $this->storage->isValid($message);
    }

    /**
     * Force-refresh the cached Duplicator Cloud quota figures.
     *
     * The quota lives in the shared DupCloud storage's saved config and is only
     * updated by a forced validity check, so pages read stale numbers until one
     * runs. Call this after operations that change the used space.
     *
     * @return void
     */
    public static function refreshStorageQuota(): void
    {
        try {
            $message = '';
            StoragesUtil::getUniqueStorage(DupCloudStorage::class)->isValid($message, true);
        } catch (Exception $e) {
            DupLog::trace('Incremental: cloud quota refresh failed — ' . $e->getMessage());
        }
    }

    /**
     * Get storage validity status
     *
     * @return bool
     */
    public function isStorageValid(): bool
    {
        return $this->storage->isValid();
    }

    /**
     * Whether Duplicator Cloud is connected, regardless of the storage being usable
     *
     * @return bool
     */
    public function isStorageConnected(): bool
    {
        return $this->storage->isAuthorized();
    }

    /**
     * Get next scheduled execution time
     *
     * @return string Return formatted next execution time or false if not scheduled
     */
    public function getNextRunTime(): string
    {
        if ($this->schedule->next_run_time === -1) {
            return __('Not scheduled', 'duplicator-pro');
        } else {
            return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $this->schedule->next_run_time);
        }
    }

    /**
     * @return int Next scheduled run as a Unix time, 0 when none is scheduled
     */
    public function getNextRunTimestamp(): int
    {
        return max(0, (int) $this->schedule->next_run_time);
    }

    /**
     * Get the distance to the next scheduled run as a human-readable label, e.g. "in 1 hr 34 mins".
     *
     * Rounded up to whole minutes; an overdue run (waiting for the next traffic tick) reads as one minute away.
     *
     * @return string
     */
    public function getNextRunRelativeLabel(): string
    {
        if ($this->schedule->next_run_time === -1) {
            return __('Not scheduled', 'duplicator-pro');
        }

        $seconds = max(60, (int) ceil(($this->schedule->next_run_time - time()) / 60) * 60);

        return sprintf(
            /* translators: %s: human readable time span, e.g. "1 hr 34 mins" */
            __('in %s', 'duplicator-pro'),
            SnapString::formatHumanReadableDuration((float) $seconds, 0.0)
        );
    }

    /**
     * Time span the kept backups cover, e.g. "5 days and 4 hours" for 62 backups every 2 hours
     *
     * @return string
     */
    public function getCoverageLabel(): string
    {
        $totalHours = $this->getScheduleRunEveryHours() * $this->getMaxBackups();
        $days       = intdiv($totalHours, 24);
        $hours      = $totalHours % 24;

        $parts = [];
        if ($days > 0) {
            /* translators: %s: number of days */
            $parts[] = sprintf(_n('%s day', '%s days', $days, 'duplicator-pro'), number_format_i18n($days));
        }
        if ($hours > 0 || $parts === []) {
            /* translators: %s: number of hours */
            $parts[] = sprintf(_n('%s hour', '%s hours', $hours, 'duplicator-pro'), number_format_i18n($hours));
        }

        return wp_sprintf('%l', $parts);
    }

    /**
     * Get storage id
     *
     * @return int Return storage id
     */
    public function getStorageId(): int
    {
        return $this->storage->getId();
    }

    /**
     * Get the incremental template, the single row this manager owns
     *
     * @return IncrementalTemplate
     */
    public function getTemplate(): IncrementalTemplate
    {
        return $this->template;
    }

    /**
     * Get storage user name
     *
     * @return string Return storage user name or empty string if not available
     */
    public function getStorageUserName(): string
    {
        return $this->storage->getUserName();
    }

    /**
     * Get storage user email
     *
     * @return string Return storage user email or empty string if not available
     */
    public function getStorageUserEmail(): string
    {
        return $this->storage->getUserEmail();
    }

    /**
     * Get storage total space
     *
     * @return int Return total space in bytes or 0 if not available
     */
    public function getStorageTotalSpace(): int
    {
        return $this->storage->getTotalSpace();
    }

    /**
     * Get storage free space
     *
     * @return int Return free space in bytes or 0 if not available
     */
    public function getStorageFreeSpace(): int
    {
        return $this->storage->getFreeSpace();
    }

    /**
     * Get storage used space
     *
     * @return int Return used space in bytes or 0 if not available
     */
    public function getStorageUsedSpace(): int
    {
        return $this->storage->getUsedSpace();
    }

    /**
     * How close Duplicator Cloud is to its quota
     *
     * @return string One of the STORAGE_STATE_* constants
     */
    public function getStorageUsageState(): string
    {
        return self::classifyStorageUsage($this->getStorageTotalSpace(), $this->getStorageFreeSpace());
    }

    /**
     * Classify how close a quota is to full; an unknown quota is never full
     *
     * @param int $total Total space in bytes, 0 when unknown
     * @param int $free  Free space in bytes
     *
     * @return string One of the STORAGE_STATE_* constants
     */
    public static function classifyStorageUsage(int $total, int $free): string
    {
        if ($total <= 0) {
            return self::STORAGE_STATE_OK;
        }
        if ($free <= 0) {
            return self::STORAGE_STATE_FULL;
        }
        if ((($total - $free) / $total) * 100 >= self::STORAGE_WARNING_PERCENT) {
            return self::STORAGE_STATE_WARNING;
        }
        return self::STORAGE_STATE_OK;
    }

    /**
     * @return int Number of snapshots in the chain
     */
    public static function countChainSnapshots(): int
    {
        return IncrementalBackup::countByStatus(self::CHAIN_CONDITIONS, [IncrementalBackup::getType()]);
    }

    /**
     * First or last snapshot of the chain, as a row without the Backup data
     *
     * @param string $orderBy `id` ASC for the first, `id` DESC for the last
     *
     * @return ?object Null when the chain is empty
     */
    public static function getChainEdgeRow(string $orderBy): ?object
    {
        $rows = IncrementalBackup::getRowByStatus(self::CHAIN_CONDITIONS, 1, 0, $orderBy, [IncrementalBackup::getType()]);

        return (count($rows) > 0 && is_object($rows[0]) ? $rows[0] : null);
    }

    /**
     * The last skipped run while it is still the latest outcome: a newer snapshot makes it obsolete
     *
     * @param ?object $newest Last snapshot of the chain, null when the chain is empty
     *
     * @return ?array{reason:string,time:int} Reason, one of LogEventIncrementalBackup's SKIP_REASON_* values, and time
     */
    public static function getCurrentSkippedRun(?object $newest): ?array
    {
        $record = IncrementalStateManager::getLastSkippedRun();
        if ($newest === null || $record === null) {
            return null;
        }
        $newestTs = strtotime((string) $newest->created);
        if ($newestTs !== false && $record['time'] <= $newestTs) {
            return null;
        }
        return $record;
    }

    /**
     * Why an incremental backup can't start now: a staging site, blocked incremental work, the license or the storage
     *
     * @return ?EntityApiException The refusal, null when a backup can start
     */
    public function getRunRefusal(): ?EntityApiException
    {
        if ($this->isDuplicatorStagingSite()) {
            return new EntityApiException(
                EntityApiException::CODE_UNAVAILABLE,
                __(
                    'Incremental backups are disabled on staging sites to avoid corrupting the production site\'s cloud backup chain.',
                    'duplicator-pro'
                )
            );
        }

        $blockMessage = null;
        if (self::isIncrementalBackupBlocked($blockMessage)) {
            return new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
        }

        $licenseMessage = null;
        if (self::isLicenseBlocked($licenseMessage)) {
            return new EntityApiException(EntityApiException::CODE_UNAVAILABLE, (string) $licenseMessage);
        }

        $storageMsg = '';
        if (!$this->storage->isValid($storageMsg)) {
            return new EntityApiException(
                EntityApiException::CODE_UNAVAILABLE,
                (string) $storageMsg !== ''
                    ? (string) $storageMsg
                    : __('Incremental backup cannot start: Duplicator Cloud storage is not available.', 'duplicator-pro')
            );
        }

        return null;
    }

    /**
     * Check whether starting or mutating incremental backup work is blocked.
     *
     * Covers everything that blocks backup creation plus the incremental-specific
     * phase: Duplicator Cloud still processing a transferred incremental backup.
     *
     * @param ?string $message Translated reason when blocked, null otherwise
     *
     * @return bool True when incremental backup work is blocked
     */
    public static function isIncrementalBackupBlocked(?string &$message = null): bool
    {
        if (PackageUtils::isBackupCreationBlocked($message)) {
            return true;
        }

        if (IncrementalRemoteSync::hasProcessing()) {
            $message = __(
                'Duplicator Cloud is still processing the last incremental backup. Wait for it to finish and try again.',
                'duplicator-pro'
            );
            return true;
        }

        return false;
    }

    /**
     * Delete all local incremental backup records
     *
     * @return int number of backups deleted
     */
    public function deleteAllBackups(): int
    {
        $deleted = 0;
        foreach (IncrementalBackup::getIdsByStatus([], 0, 0, '`id` ASC', [IncrementalBackup::getType()]) as $id) {
            $backup = IncrementalBackup::getById($id);
            if ($backup instanceof IncrementalBackup && $backup->delete()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Queue an incremental backup now and kick off the worker, the Run Now of the page and of the entity API
     *
     * @return int The new Backup id
     *
     * @throws EntityApiException When the backup can't start
     */
    public function runNow(): int
    {
        if (LockUtil::lockProcessOrThrowWaiting() === false) {
            throw new EntityApiException(
                EntityApiException::CODE_CONFLICT,
                __('Another backup is already in progress. Wait for it to finish and try again.', 'duplicator-pro')
            );
        }
        try {
            $refusal = $this->getRunRefusal();
            if ($refusal !== null) {
                throw $refusal;
            }

            DupLog::trace("Running now incremental backup");
            $backupId = $this->schedule->insertNewPackage(true);
        } finally {
            LockUtil::unlockProcess();
        }

        // The Backup is queued; a failed kickoff only delays it until the next Runner tick.
        try {
            Runner::kickOffWorker();
        } catch (Throwable $e) {
            DupLog::infoTraceException($e, 'Incremental run: worker kickoff failed, the Backup stays queued.');
        }

        return $backupId;
    }
}
