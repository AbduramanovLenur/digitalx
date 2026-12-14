<?php

/**
 * Incremental state manager — compares current vs previous backup state
 * and decides whether to proceed or skip
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\Models\ChangeSummary;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\FileChangeCollector;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\TableChangeRows;
use Duplicator\Addons\IncrementalAddon\Index\DeltaIndexComparator;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;
use Duplicator\Addons\IncrementalAddon\Models\SnapshotMeta;
use Duplicator\Addons\ScheduleAddon\Models\SchedulePackageRelation;
use Duplicator\Models\DynamicGlobalEntity;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Core\Models\AbstractEntity;
use Duplicator\Models\ActivityLog\AbstractLogEvent;
use Duplicator\Libs\Index\FileIndexManager;
use Duplicator\Libs\Snap\SnapIO;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Libs\WpUtils\WpArchiveUtils;
use Duplicator\Libs\WpUtils\WpDbUtils;
use Duplicator\Utils\ExpireOptions;
use Duplicator\Utils\Logging\DupLog;
use Exception;
use wpdb;

/**
 * Manages incremental backup state: fetches previous snapshot, compares current vs previous,
 * produces delta index, and decides proceed/skip.
 *
 * The build pipeline sees this as a black box — call execute() and get a result constant.
 */
class IncrementalStateManager
{
    /** @var string Execute result: no changes detected, skip backup */
    const EXECUTE_SKIP = 'skip';

    /** @var string Execute result: changes detected, proceed with the backup */
    const EXECUTE_PROCEED = 'proceed';

    /** @var string ExpireOptions key for new snapshot metadata */
    const KEY_NEW_SNAPSHOT_META = "incr_new_snapshot_meta";

    /** @var string ExpireOptions key for previous snapshot metadata */
    const KEY_PREV_SNAPSHOT_META = "incr_prev_snapshot_meta";

    /** @var string ExpireOptions key for version check result */
    const KEY_VERSION_CHANGED = "incr_version_changed";

    /** @var string ExpireOptions key for the last dry-run summary shown on the Backups tab */
    const KEY_LAST_DRY_RUN = "incr_last_dry_run";

    /** @var string ExpireOptions key for the outcome of the last skipped run */
    const KEY_LAST_SKIPPED_RUN = "incr_last_skipped_run";

    /** @var string ExpireOptions key for the time of the last skip whose notice was shown */
    const KEY_SKIP_NOTICE_SHOWN = "incr_skip_notice_shown";

    /** @var int Cache expiration in seconds (7 days safety net) */
    const CACHE_EXPIRATION = 604800;

    /** @var int Tries of each cloud request the step makes, the first one included */
    const CLOUD_REQUEST_TRIES = 3;

    /** @var int Pause before another try of a cloud request, in microseconds */
    const CLOUD_RETRY_PAUSE_US = 1000000;

    /** @var IncrementalBackup */
    protected IncrementalBackup $package;

    /** @var ?bool True when the cloud reported a new backup cannot start yet */
    protected ?bool $cloudBlocksNewBackup = null;

    /** @var ?bool True when the cloud storage has no free space left. Null until first accessed. */
    protected ?bool $storageOutOfSpace = null;

    /** @var ?bool True when the site is over the incremental size limit. Null until first accessed. */
    protected ?bool $siteTooLarge = null;

    /** @var ?array<string,mixed> Raw snapshot payload from the storage. Null until first fetched. */
    private ?array $snapshotData = null;

    /** @var ?string[] The tables the template excludes from the archive, computed once per request. Null until first read. */
    private static ?array $templateExcludedTables = null;

    /**
     * Constructor
     *
     * @param IncrementalBackup $package The incremental backup package
     */
    public function __construct(IncrementalBackup $package)
    {
        $this->package = $package;
    }

    /**
     * Main execution — compare state and decide proceed/skip
     *
     * @return string One of EXECUTE_SKIP or EXECUTE_PROCEED
     */
    public function execute(): string
    {
        $prevIndexPath = $this->package->getPrevIndexPath();
        if ($this->isSiteTooLarge()) {
            DupLog::trace("Incremental: skipping build — the site is over the incremental size limit");
            return self::EXECUTE_SKIP;
        }

        if ($this->isStorageOutOfSpace()) {
            DupLog::trace("Incremental: skipping build — Duplicator Cloud storage has no free space left");
            return self::EXECUTE_SKIP;
        }

        if (
            $this->isCloudBlockingNewBackup() &&
            (new StaleUploadCleanup(StoragesUtil::getUniqueStorage(IncrementalStorage::class)))->run($this->getStorageSnapshotData())
        ) {
            // Ask again: the cloud may allow the start now that the stale uploads are closed
            $this->snapshotData         = null;
            $this->cloudBlocksNewBackup = null;
        }

        if ($this->isCloudBlockingNewBackup()) {
            DupLog::trace("Incremental: skipping build — the cloud reports a new backup cannot start yet");
            return self::EXECUTE_SKIP;
        }

        $unwatchedTables  = self::getAllUnwatchedTables();
        $previousSnapshot = $this->fetchPreviousSnapshot();
        $currentMeta      = SnapshotMeta::record();
        $dbExcluded       = $this->package->isDBExcluded();
        // A Backup built without its database captures no tables, so its snapshot
        // must not advance the DB baseline: it carries the previous one forward.
        $cachedMeta = ($dbExcluded ? $currentMeta->withDbStateOf($previousSnapshot) : $currentMeta);

        $firstBackup = $previousSnapshot === null;

        if ($firstBackup) {
            DupLog::trace("Incremental: first backup, no previous snapshot found");
            self::setCachedSnapshotMeta($cachedMeta->toArray());
            ExpireOptions::set(self::KEY_VERSION_CHANGED, true, self::CACHE_EXPIRATION);
            return self::EXECUTE_PROCEED;
        }

        // The per-status classification only exists during this pass, so collect it
        // here even though the manifest is written after the proceed/skip decision.
        $fileChanges     = new FileChangeCollector();
        $fileChangeCount = static::compareFiles(
            $this->package->Archive->defaultIndexPath(),
            $prevIndexPath,
            $this->package->getDeltaIndexPath(),
            $fileChanges,
            self::getUnwatchedPaths(),
        );
        // A Backup built without its database component captures no database,
        // so a DB-only change must not trigger one.
        $dbChanged    = !$dbExcluded && $currentMeta->hasDbChanged($previousSnapshot, $unwatchedTables);
        $filesChanged = $fileChangeCount > 0;

        DupLog::trace("Incremental: files changed: " . $fileChangeCount .
            ", db changed: " . ($dbChanged ? 'yes' : ($dbExcluded ? 'excluded from build' : 'no')));

        if (!$filesChanged && !$dbChanged) {
            DupLog::trace("Incremental: no changes detected, skipping backup");
            // A skipped Backup never reaches the purge of its local files that removes the index otherwise
            SnapIO::unlink($prevIndexPath);
            return self::EXECUTE_SKIP;
        }

        $versionChanged = $currentMeta->isVersionChanged($previousSnapshot);
        DupLog::trace("Incremental: version changed: " . ($versionChanged ? 'yes' : 'no') .
            " (current: " . $currentMeta->getPluginVersion() .
            ", previous: " . $previousSnapshot->getPluginVersion() . ")");

        self::setCachedSnapshotMeta($cachedMeta->toArray());
        ExpireOptions::set(self::KEY_VERSION_CHANGED, $versionChanged, self::CACHE_EXPIRATION);

        $this->recordChangeDetails($fileChanges, $currentMeta, $previousSnapshot, $unwatchedTables);

        return self::EXECUTE_PROCEED;
    }

    /**
     * Persist what this snapshot captured: the manifest sidecar with the paths and
     * table rows, plus the scalar summary the list renders.
     *
     * Only ever called on a proceed path, so a skipped build leaves no manifest behind.
     * The caller persists the package right after the step, which is what saves the
     * summary written here. A manifest failure is not fatal — the snapshot itself is
     * unaffected, the UI just falls back to derived text. Changes under unwatched paths
     * and in unwatched tables are recorded like the others, flagged: they are in the
     * backup even though they never wake one. A Backup built without its database
     * component records no table row, and SelectiveDumpExport::recordDumpedTables()
     * narrows the rows down to the exported and dropped tables once the export has run.
     *
     * @param FileChangeCollector $fileChanges      Classified file changes from the comparison
     * @param SnapshotMeta        $currentMeta      Snapshot being built
     * @param SnapshotMeta        $previousSnapshot Snapshot compared against
     * @param string[]            $unwatchedTables  Tables whose changes never wake a backup
     *
     * @return void
     */
    protected function recordChangeDetails(
        FileChangeCollector $fileChanges,
        SnapshotMeta $currentMeta,
        SnapshotMeta $previousSnapshot,
        array $unwatchedTables
    ): void {
        $tables = $this->package->isDBExcluded()
            ? []
            : TableChangeRows::fromFingerprints($currentMeta, $previousSnapshot, self::getTemplateExcludedTables(), $unwatchedTables);

        $counts = $fileChanges->getCounts();
        $this->package->setChangeSummary(new ChangeSummary(
            $counts[IncrementalChangeManifest::STATUS_ADDED],
            $counts[IncrementalChangeManifest::STATUS_MODIFIED],
            $counts[IncrementalChangeManifest::STATUS_DELETED],
            TableChangeRows::countChanged($tables),
            TableChangeRows::totalRowDelta($tables),
            $fileChanges->isTruncated()
        ));

        (new IncrementalChangeManifest($this->package))->write($fileChanges, $tables);
    }

    /**
     * Whether the cloud reported a new backup cannot start yet (previous backup
     * still queued or processing, or its snapshot still being generated).
     *
     * Determined from the snapshot payload on first access.
     *
     * @return bool
     */
    public function isCloudBlockingNewBackup(): bool
    {
        if ($this->cloudBlocksNewBackup === null) {
            $data = $this->getStorageSnapshotData();

            $this->cloudBlocksNewBackup = isset($data['can_start_new_backup']) && $data['can_start_new_backup'] === false;
        }

        return $this->cloudBlocksNewBackup;
    }

    /**
     * Whether the cloud storage has no free space left.
     *
     * Determined on first access.
     *
     * @return bool
     */
    public function isStorageOutOfSpace(): bool
    {
        if ($this->storageOutOfSpace === null) {
            $this->storageOutOfSpace = IncrementalStorage::isStorageFull();
        }

        return $this->storageOutOfSpace;
    }

    /**
     * Whether the scanned site is over the size limit Duplicator Cloud gives.
     *
     * Determined on first access. When the cloud gives no limit the check is
     * skipped: the cloud still fails a site too large while processing it.
     *
     * @return bool
     */
    public function isSiteTooLarge(): bool
    {
        if ($this->siteTooLarge === null) {
            $maxSiteSize        = IncrementalSizeLimit::getMaxSiteSize();
            $this->siteTooLarge = $maxSiteSize !== null && IncrementalSizeLimit::getSiteSize($this->package) > $maxSiteSize;
        }

        return $this->siteTooLarge;
    }

    /**
     * Fetch the previous backup's snapshot (file index path + metadata).
     *
     * Tests override this method to inject test data.
     *
     * @return ?SnapshotMeta The previous snapshot metadata, or null for first backup
     */
    protected function fetchPreviousSnapshot(): ?SnapshotMeta
    {
        $data = $this->getStorageSnapshotData();
        if (empty($data)) {
            DupLog::trace("No previous incremental snapshot found (first backup)");
            return null;
        }

        if (
            !isset($data["index_download_url"]) || !is_string($data["index_download_url"]) ||
            !isset($data["snapshot_meta"]) || !is_array($data["snapshot_meta"])
        ) {
            DupLog::trace("Incremental: snapshot payload missing index_download_url/snapshot_meta, treating as first backup");
            return null;
        }

        $indexUrl  = $data["index_download_url"];
        $indexPath = $this->package->getPrevIndexPath();
        // Every try downloads the whole index again: a failed try leaves no file behind
        SnapUtil::withRetries(
            static function () use ($indexUrl, $indexPath): void {
                StoragesUtil::getUniqueStorage(IncrementalStorage::class)->directDownload($indexUrl, $indexPath);
            },
            self::CLOUD_REQUEST_TRIES,
            self::CLOUD_RETRY_PAUSE_US,
            static function (Exception $e, int $try): bool {
                DupLog::infoTrace(
                    'Incremental: the download of the previous index failed, try ' . $try . ' of ' . self::CLOUD_REQUEST_TRIES .
                    ': ' . $e->getMessage()
                );
                return true;
            }
        );

        $meta = SnapshotMeta::fromArray($data["snapshot_meta"]);
        ExpireOptions::set(self::KEY_PREV_SNAPSHOT_META, $meta->toArray(), self::CACHE_EXPIRATION);

        return $meta;
    }

    /**
     * Get snapshot data from storage, fetched once per instance
     *
     * @return array<string, mixed>
     */
    protected function getStorageSnapshotData(): array
    {
        if ($this->snapshotData === null) {
            $this->snapshotData = SnapUtil::withRetries(
                static fn (): array => StoragesUtil::getUniqueStorage(IncrementalStorage::class)->getSnapshotMeta(),
                self::CLOUD_REQUEST_TRIES,
                self::CLOUD_RETRY_PAUSE_US,
                static function (Exception $e, int $try): bool {
                    // A network or server error can clear on the next try, an answer about the request can't
                    if ($e->getCode() >= 0 && $e->getCode() < 500) {
                        return false;
                    }
                    DupLog::infoTrace(
                        'Incremental: the build-start check failed, try ' . $try . ' of ' . self::CLOUD_REQUEST_TRIES .
                        ' [code ' . $e->getCode() . ']: ' . $e->getMessage()
                    );
                    return true;
                }
            );
        }

        return $this->snapshotData;
    }

    /**
     * Compare current file index against previous using DeltaIndexComparator
     *
     * @param string               $currentIndexPath  Path to current backup's file index
     * @param string               $previousIndexPath Path to previous backup's file index
     * @param string               $deltaIndexPath    Path to write the delta index
     * @param ?FileChangeCollector $collector         Optional receiver of the per-status classification
     * @param string[]             $unwatchedPaths    Paths whose changes are archived but never counted, as saved
     *                                                from the Settings tab
     *
     * @return int Number of changed files (0 = no changes)
     */
    public static function compareFiles(
        string $currentIndexPath,
        string $previousIndexPath,
        string $deltaIndexPath,
        ?FileChangeCollector $collector = null,
        array $unwatchedPaths = []
    ): int {
        $currentIndex = new FileIndexManager($currentIndexPath, false);
        $oldIndex     = new FileIndexManager($previousIndexPath, false);
        $deltaIndex   = new FileIndexManager($deltaIndexPath, true);
        $unwatched    = self::toIndexPaths($unwatchedPaths);

        $comparator = new DeltaIndexComparator(
            $oldIndex->iterate(FileIndexManager::LIST_TYPE_FILES),
            $currentIndex->iterate(FileIndexManager::LIST_TYPE_FILES),
            $deltaIndex,
            $collector,
            $unwatched['prefixes'],
            $unwatched['names'],
        );
        $comparator->run();
        $deltaIndex->save();

        return $comparator->getFileChangeCount();
    }

    /**
     * Split the saved entries into the comparator's two matcher lists
     *
     * An entry without a directory separator was typed as a bare filename and
     * matches in every directory. Everything else is a path, mapped to the form
     * the file index stores it in: a path under the archive root becomes
     * relative to it — the root itself the match-all '' prefix — anything else
     * is left as typed.
     *
     * @param string[] $paths Paths as saved from the Settings tab
     *
     * @return array{prefixes: string[], names: string[]}
     */
    private static function toIndexPaths(array $paths): array
    {
        $rootPath = WpArchiveUtils::getTargetRootPath();
        $result   = [
            'prefixes' => [],
            'names'    => [],
        ];
        foreach ($paths as $path) {
            $path = trim(str_replace('\\', '/', $path));
            if ($path === '') {
                continue;
            }

            if (strpos($path, '/') === false) {
                $result['names'][] = $path;
                continue;
            }

            $relative             = SnapIO::getRelativePath($path, $rootPath);
            $result['prefixes'][] = ($relative === false ? $path : $relative);
        }

        return $result;
    }

    /**
     * Get tables that must always be unwatched
     *
     * These are written during the backup's own startup (before the state-manager
     * step runs), so their fingerprints would always differ from the previous
     * snapshot. They are unioned into getAllUnwatchedTables() regardless of the
     * user's saved configuration, so they cannot be removed via the UI.
     *
     * @return string[]
     */
    public static function getRequiredUnwatchedTables(): array
    {
        return [
            AbstractEntity::getTableName(),
            IncrementalBackup::getTableName(),
            AbstractLogEvent::getTableName(),
            SchedulePackageRelation::getTableName(),
        ];
    }

    /**
     * Get the default WordPress tables that are unwatched when the user has
     * not yet saved a configuration
     *
     * These tables change on nearly every request and would cause false-positive
     * "changes detected" results. They seed the initial UI selection, but the
     * user is allowed to uncheck any of them.
     *
     * @return string[]
     */
    public static function getDefaultUnwatchedTables(): array
    {
        /** @var wpdb $wpdb */
        global $wpdb;

        return array_map(fn($table): string => $wpdb->prefix . $table, [
            'options',
            'actionscheduler_claims',
            'actionscheduler_actions',
            'actionscheduler_logs',
            'actionscheduler_groups',
            'usermeta',
        ]);
    }

    /**
     * Get the user-configured unwatched tables
     *
     * Returns null when no user configuration has ever been saved (the caller
     * should fall back to defaults). Returns an array — possibly empty — when
     * the user has explicitly saved a list.
     *
     * @return ?string[]
     */
    public static function getUserUnwatchedTables(): ?array
    {
        $json = DynamicGlobalEntity::getInstance()->getValString('incr_unwatched_tables');

        if ($json === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * Get the effective unwatched-tables list used for change detection
     *
     * Combines the required tables with either the user's saved list, or the
     * defaults when the user has not yet configured anything, plus the tables
     * the template leaves out of the archive: a table that is never backed up
     * must never trigger a snapshot either.
     *
     * @return string[]
     */
    public static function getAllUnwatchedTables(): array
    {
        $base = self::getUserUnwatchedTables() ?? self::getDefaultUnwatchedTables();

        return array_values(array_unique(array_merge(
            $base,
            self::getRequiredUnwatchedTables(),
            self::getTemplateExcludedTables()
        )));
    }

    /**
     * Get the tables the incremental template excludes from the archive
     *
     * Every dimension that keeps a table out of the archive must keep it out of
     * change detection too, or an unarchived table would still trigger a snapshot.
     * The prefix and deleted-subsite filters drop tables whatever database_filter_on
     * is, so this returns the true complement of what the archive keeps, not just the
     * explicit list: every table minus the ones the template's filters leave in.
     *
     * The result is memoized for the request — the table list and template are stable
     * across a build — so the repeated callers pay at most one metadata query pair, and
     * a template with no prefix filter pays none. resetCache() clears it at build start.
     *
     * @return string[]
     */
    public static function getTemplateExcludedTables(): array
    {
        if (self::$templateExcludedTables !== null) {
            return self::$templateExcludedTables;
        }

        $templates = IncrementalTemplate::getAll();
        if (!is_array($templates) || count($templates) === 0) {
            return self::$templateExcludedTables = [];
        }
        $template = $templates[0];

        $excluded = [];
        if ($template->databasePrefixFilter || $template->databasePrefixSubFilter) {
            $excluded = array_diff(
                WpDbUtils::getTablesList(true, false, false),
                WpDbUtils::getTablesList(true, (bool) $template->databasePrefixFilter, (bool) $template->databasePrefixSubFilter)
            );
        }

        if ($template->database_filter_on) {
            $excluded = array_merge($excluded, $template->getDatabaseFilterTablesList());
        }

        return self::$templateExcludedTables = array_values(array_unique($excluded));
    }

    /**
     * Forget the memoized template-excluded tables so the next read recomputes them
     *
     * @return void
     */
    public static function clearTemplateExcludedTablesCache(): void
    {
        self::$templateExcludedTables = null;
    }

    /**
     * Persist the list of unwatched tables
     *
     * Sanitizes, deduplicates, and filters empties before writing.
     *
     * @param string[] $tables Table names to store
     *
     * @return void
     */
    public static function setUnwatchedTables(array $tables): void
    {
        $sanitized = array_values(array_unique(array_filter(
            array_map('sanitize_text_field', $tables)
        )));

        $dyn = DynamicGlobalEntity::getInstance();
        $dyn->setValString('incr_unwatched_tables', json_encode($sanitized));
        $dyn->save();
    }

    /**
     * Get the paths whose changes never count toward change detection
     *
     * These paths are still archived; they just never trigger a snapshot.
     *
     * @return string[]
     */
    public static function getUnwatchedPaths(): array
    {
        $json = DynamicGlobalEntity::getInstance()->getValString('incr_unwatched_paths');

        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * Persist the list of unwatched paths
     *
     * Sanitizes, deduplicates, and filters empties before writing.
     *
     * @param string[] $paths Paths to store
     *
     * @return void
     */
    public static function setUnwatchedPaths(array $paths): void
    {
        $sanitized = array_values(array_unique(array_filter(
            array_map(fn($path): string => SnapUtil::sanitizeNSCharsNewlineTrim((string) $path), $paths)
        )));

        $dyn = DynamicGlobalEntity::getInstance();
        $dyn->setValString('incr_unwatched_paths', json_encode($sanitized));
        $dyn->save();
    }

    /**
     * Replace the cached snapshot of the Backup being built
     *
     * The database export rewrites it in place once the checksums of the dumped
     * tables exist, well after the snapshot was computed.
     *
     * @param array<string, mixed> $data Serialized snapshot
     *
     * @return void
     */
    public static function setCachedSnapshotMeta(array $data): void
    {
        ExpireOptions::set(self::KEY_NEW_SNAPSHOT_META, $data, self::CACHE_EXPIRATION);
    }

    /**
     * Get the cached new snapshot metadata array, or null if not set
     *
     * Used by IncrementalStorage to include snapshot metadata in the upload payload.
     *
     * @return ?array<string, mixed>
     */
    public static function getCachedSnapshotMeta(): ?array
    {
        $data = ExpireOptions::get(self::KEY_NEW_SNAPSHOT_META);

        return is_array($data) ? $data : null;
    }

    /**
     * Get the cached previous snapshot metadata array, or null if not set
     *
     * Used by the dump selection step to compare the current snapshot with the previous Backup.
     *
     * @return ?array<string, mixed>
     */
    public static function getCachedPreviousSnapshotMeta(): ?array
    {
        $data = ExpireOptions::get(self::KEY_PREV_SNAPSHOT_META);

        return is_array($data) ? $data : null;
    }

    /**
     * Persist the latest dry-run summary so the Backups tab card survives page loads
     *
     * @param array<string,mixed> $summary Summary payload of the dry-run endpoint
     *
     * @return void
     */
    public static function setLastDryRunSummary(array $summary): void
    {
        ExpireOptions::set(self::KEY_LAST_DRY_RUN, $summary, self::CACHE_EXPIRATION);
    }

    /**
     * Get the last persisted dry-run summary, or null when no check was recorded
     *
     * @return ?array<string,mixed>
     */
    public static function getLastDryRunSummary(): ?array
    {
        $summary = ExpireOptions::get(self::KEY_LAST_DRY_RUN);

        return is_array($summary) ? $summary : null;
    }

    /**
     * Record that the current run was skipped, so the Backups tab can surface the
     * outcome without querying the activity log
     *
     * @param string $reason One of LogEventIncrementalBackup's SKIP_REASON_* values
     *
     * @return void
     */
    public static function setLastSkippedRun(string $reason): void
    {
        ExpireOptions::set(
            self::KEY_LAST_SKIPPED_RUN,
            [
                'reason' => $reason,
                'time'   => time(),
            ],
            self::CACHE_EXPIRATION
        );
    }

    /**
     * Get the last skipped-run record, or null when none was recorded
     *
     * @return ?array{reason:string,time:int}
     */
    public static function getLastSkippedRun(): ?array
    {
        $record = ExpireOptions::get(self::KEY_LAST_SKIPPED_RUN);

        if (
            !is_array($record) ||
            !isset($record['reason'], $record['time']) ||
            !is_string($record['reason']) ||
            (int) $record['time'] <= 0
        ) {
            return null;
        }

        return [
            'reason' => $record['reason'],
            'time'   => (int) $record['time'],
        ];
    }

    /**
     * Whether the notice for a skip was already shown
     *
     * @param int $skipTime Time of the skip, from its last skipped-run record
     *
     * @return bool
     */
    public static function isSkipNoticeShown(int $skipTime): bool
    {
        return (int) ExpireOptions::get(self::KEY_SKIP_NOTICE_SHOWN, 0) === $skipTime;
    }

    /**
     * Remember that the notice for a skip was shown, so it shows only once
     *
     * @param int $skipTime Time of the skip, from its last skipped-run record
     *
     * @return void
     */
    public static function setSkipNoticeShown(int $skipTime): void
    {
        ExpireOptions::set(self::KEY_SKIP_NOTICE_SHOWN, $skipTime, self::CACHE_EXPIRATION);
    }

    /**
     * Reset the build cache keys and the last dry-run summary
     *
     * Clears stale data from abandoned builds so the next build starts fresh.
     * The last skipped run and its notice mark stay: they describe the last outcome, not the build.
     *
     * @return void
     */
    public static function resetCache(): void
    {
        ExpireOptions::delete(self::KEY_NEW_SNAPSHOT_META);
        ExpireOptions::delete(self::KEY_PREV_SNAPSHOT_META);
        ExpireOptions::delete(self::KEY_VERSION_CHANGED);
        // A new build makes the previewed diff stale: the changes are being captured.
        ExpireOptions::delete(self::KEY_LAST_DRY_RUN);
        self::clearTemplateExcludedTablesCache();
    }
}
