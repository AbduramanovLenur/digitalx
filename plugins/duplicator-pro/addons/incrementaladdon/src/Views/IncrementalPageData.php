<?php

/**
 * Pre-computed view data for the Incremental Backups page
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Views;

use Duplicator\Addons\DupCloudAddon\Models\DupCloudStorage;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\IncrementalRemoteSync;
use Duplicator\Addons\IncrementalAddon\IncrementalStateManager;
use Duplicator\Addons\IncrementalAddon\Models\ActivityLog\LogEventIncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\ChangeSummary;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalSchedule;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;
use Duplicator\Addons\ProBase\Core\CapLicense;
use Duplicator\Addons\ScheduleAddon\Models\SchedulePackageRelation;
use Duplicator\Controllers\SettingsPageController;
use Duplicator\Core\CapMng;
use Duplicator\Core\Controllers\ControllersManager;
use Duplicator\Libs\Snap\SnapIO;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Libs\Snap\SnapWP;
use Duplicator\Libs\WpUtils\WpDbUtils;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\Database\DatabasePkg;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\DupPackage;
use Duplicator\Views\PackageListTable;

/**
 * Assembles every value the incremental page templates render.
 *
 * Templates receive plain arrays from here and never call services themselves.
 */
final class IncrementalPageData
{
    /** @var string Snapshot created by the hourly schedule */
    const SNAPSHOT_TYPE_SCHEDULED = 'scheduled';

    /** @var string Snapshot created by "Back Up Changes Now" */
    const SNAPSHOT_TYPE_MANUAL = 'manual';

    /** @var string First snapshot of the chain, the full copy every later snapshot builds on */
    const SNAPSHOT_TYPE_BASELINE = 'baseline';

    /** @var string Storage usage well below the quota */
    const STORAGE_STATE_OK = IncBackupMng::STORAGE_STATE_OK;

    /** @var string Storage almost full */
    const STORAGE_STATE_WARNING = IncBackupMng::STORAGE_STATE_WARNING;

    /** @var string Storage full, no free space left */
    const STORAGE_STATE_FULL = IncBackupMng::STORAGE_STATE_FULL;

    /** @var string Query arg selecting the snapshot list filter */
    const LIST_FILTER_ARG = 'snapshot-filter';

    /** @var string List filter showing only snapshots with an archive on this site */
    const LIST_FILTER_LOCAL = 'local';

    /** @var string YouTube embed URL of the video the sell-up screen opens in a modal */
    const SELL_UP_VIDEO_URL = 'https://www.youtube-nocookie.com/embed/2E02mcnntj8?rel=0&autoplay=1';

    /** @var string Length of the sell-up video, shown on its teaser */
    const SELL_UP_VIDEO_DURATION = '1:07';

    private IncBackupMng $incBackupMng;

    /**
     * Class constructor
     *
     * @param IncBackupMng $incBackupMng Incremental backup manager
     */
    public function __construct(IncBackupMng $incBackupMng)
    {
        $this->incBackupMng = $incBackupMng;
    }

    /**
     * Data for the Backups sub-tab
     *
     * @return array<string,mixed>
     */
    public function getBackupsTabData(): array
    {
        $data = $this->getStatusData();

        if ($data['isStorageValid'] === false && $data['isStorageConnected'] === false) {
            return $data;
        }

        $chain = $this->getChainData();

        return array_merge(
            $data,
            $this->getStorageSpaceData(),
            $chain,
            $this->getScheduleData(),
            $this->getListData($chain),
            ['lastDryRun' => $this->getLastDryRunData()]
        );
    }

    /**
     * Last persisted "Changes since last snapshot" check, shaped for the card
     *
     * @return array<string,mixed> Empty when no check has been recorded
     */
    private function getLastDryRunData(): array
    {
        $summary = IncrementalStateManager::getLastDryRunSummary();
        if ($summary === null) {
            return [];
        }

        $checkedTs = (int) ($summary['checkedAtTs'] ?? 0);
        if ($checkedTs <= 0) {
            return [];
        }

        return [
            'hasPreviousSnapshot' => (bool) ($summary['hasPreviousSnapshot'] ?? false),
            'dbChanged'           => (bool) ($summary['dbChanged'] ?? false),
            'changedTables'       => (int) ($summary['changedTables'] ?? 0),
            'totalRowDelta'       => (int) ($summary['totalRowDelta'] ?? 0),
            'checkedLabel'        => sprintf(
                /* translators: %s: human readable time span, e.g. "4 minutes" */
                __('Checked %s ago', 'duplicator-pro'),
                human_time_diff($checkedTs)
            ),
        ];
    }

    /**
     * Data for the Settings sub-tab
     *
     * @return array<string,mixed>
     */
    public function getTemplateTabData(): array
    {
        global $wpdb;

        $template = $this->incBackupMng->getTemplate();
        $tables   = $this->getTableRows($template);

        return [
            'template'           => $template,
            'tables'             => $tables,
            'tablesCount'        => count($tables),
            'excludedPaths'      => self::getTemplateExcludedPaths($template),
            'unwatchedPaths'     => IncrementalStateManager::getUnwatchedPaths(),
            'dbPrefix'           => (string) $wpdb->prefix,
            'isMultisite'        => is_multisite(),
            'prefixFilterForced' => DatabasePkg::isPrefixFilterForced(),
        ];
    }

    /**
     * Paths the template excludes from the archive, one entry per filter
     *
     * @param IncrementalTemplate $template The incremental template
     *
     * @return string[]
     */
    private static function getTemplateExcludedPaths(IncrementalTemplate $template): array
    {
        $joined = trim($template->archive_filter_dirs . ';' . $template->archive_filter_files, ';');

        if ($joined === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(';', $joined))));
    }

    /**
     * Connection, capability and environment flags for the Backups sub-tab
     *
     * @return array<string,mixed>
     */
    private function getStatusData(): array
    {
        $canManageStorage = CapMng::can(CapMng::CAP_STORAGE, false);
        $storageMessage   = '';
        $isStorageValid   = $this->incBackupMng->testStorage($storageMessage);
        $blockMessage     = null;
        $workBlocked      = IncBackupMng::isIncrementalBackupBlocked($blockMessage);
        if (!$isStorageValid) {
            // An unusable storage disables the page actions, with its reason as their tooltip
            $workBlocked  = true;
            $blockMessage = $storageMessage;
        }
        // Resetting the chain only cleans up Duplicator Cloud, so the license does not block it
        $resetChainBlocked = $workBlocked;
        $resetChainMessage = $blockMessage;
        $licenseMessage    = null;
        $isLicenseBlocked  = IncBackupMng::isLicenseBlocked($licenseMessage);
        if ($isLicenseBlocked) {
            $workBlocked  = true;
            $blockMessage = $licenseMessage;
        }

        return [
            'isStorageValid'            => $isStorageValid,
            'isStorageConnected'        => $this->incBackupMng->isStorageConnected(),
            'storageInvalidMessage'     => (string) $storageMessage,
            'isLicenseBlocked'          => $isLicenseBlocked,
            'licenseBlockedMessage'     => (string) $licenseMessage,
            'canManageLicense'          => CapMng::can(CapLicense::CAP_LICENSE, false),
            'licenseSettingsUrl'        => ControllersManager::getMenuLink(
                ControllersManager::SETTINGS_SUBMENU_SLUG,
                SettingsPageController::L2_SLUG_GENERAL
            ),
            'isActive'                  => $this->incBackupMng->isActive(),
            'canCreate'                 => CapMng::can(CapMng::CAP_CREATE, false),
            'canResetChain'             => $canManageStorage,
            'canManageStorage'          => $canManageStorage,
            'incrementalBlocked'        => $workBlocked,
            'incrementalBlockedMessage' => (string) $blockMessage,
            'resetChainBlocked'         => $resetChainBlocked,
            'resetChainBlockedMessage'  => (string) $resetChainMessage,
            'connectUrl'                => ControllersManager::getMenuLink(ControllersManager::SETTINGS_SUBMENU_SLUG),
            'cloudDashboardUrl'         => StoragesUtil::getUniqueStorage(DupCloudStorage::class)->getBackupsUrl(),
            'docsUrl'                   => DUPLICATOR_DUPLICATOR_DOCS_URL . 'incremental-backups',
            'sellUpVideoUrl'            => self::SELL_UP_VIDEO_URL,
            'sellUpVideoDuration'       => self::SELL_UP_VIDEO_DURATION,
            'storageUser'               => $this->incBackupMng->getStorageUserName(),
            'storageEmail'              => $this->incBackupMng->getStorageUserEmail(),
        ];
    }

    /**
     * Duplicator Cloud quota figures
     *
     * @return array<string,mixed>
     */
    private function getStorageSpaceData(): array
    {
        $total = $this->incBackupMng->getStorageTotalSpace();
        $used  = $this->incBackupMng->getStorageUsedSpace();
        $free  = $this->incBackupMng->getStorageFreeSpace();

        return [
            'storageUsedBytes'   => $used,
            'storageTotalBytes'  => $total,
            'storageUsedLabel'   => SnapString::byteSize($used),
            'storageTotalLabel'  => SnapString::byteSize($total),
            'storageUsedPercent' => ($total > 0 ? round(($used / $total) * 100, 1) : 0.0),
            'storageUsageState'  => IncBackupMng::classifyStorageUsage($total, $free),
        ];
    }

    /**
     * Chain-wide figures: how many snapshots exist and when the chain starts and ends
     *
     * @return array<string,mixed>
     */
    private function getChainData(): array
    {
        $oldest = IncBackupMng::getChainEdgeRow('`id` ASC');
        $newest = IncBackupMng::getChainEdgeRow('`id` DESC');

        return [
            'snapshotCount'        => IncBackupMng::countChainSnapshots(),
            'baselineId'           => ($oldest === null ? -1 : (int) $oldest->id),
            'newestSnapshotId'     => ($newest === null ? -1 : (int) $newest->id),
            'baselineDateLabel'    => $this->formatDate($oldest === null ? '' : (string) $oldest->created, false),
            'baselineDateTime'     => $this->formatDate($oldest === null ? '' : (string) $oldest->created, true),
            'lastSnapshotDateTime' => $this->formatDate($newest === null ? '' : (string) $newest->created, true),
            'lastSnapshotAge'      => $this->formatAge($newest === null ? '' : (string) $newest->created),
            'lastSkippedRun'       => $this->getLastSkippedRunData($newest),
        ];
    }

    /**
     * Last skipped run, shaped for the note under the "Last snapshot" tile.
     *
     * A skip only matters while it is the most recent outcome: once a newer
     * snapshot lands, the record is obsolete and dropped here. The first page
     * load that shows the note also shows the skip as a notice, once.
     *
     * @param ?object $newest Newest chain row, null when the chain is empty
     *
     * @return array<string,mixed> Empty when there is nothing to show
     */
    private function getLastSkippedRunData(?object $newest): array
    {
        $record = IncBackupMng::getCurrentSkippedRun($newest);
        if ($record === null) {
            return [];
        }

        $showNotice = !IncrementalStateManager::isSkipNoticeShown($record['time']);
        if ($showNotice) {
            IncrementalStateManager::setSkipNoticeShown($record['time']);
        }

        return [
            'isWarning'  => in_array(
                $record['reason'],
                [
                    LogEventIncrementalBackup::SKIP_REASON_CLOUD_BACKUP_PROCESSING,
                    LogEventIncrementalBackup::SKIP_REASON_STORAGE_FULL,
                    LogEventIncrementalBackup::SKIP_REASON_SIZE_LIMIT,
                ],
                true
            ),
            'dateLabel'  => $this->formatCreatedTooltip(gmdate('Y-m-d H:i:s', $record['time'])),
            'message'    => $this->getSkipMessage($record['reason']),
            'showNotice' => $showNotice,
        ];
    }

    /**
     * Text of the skipped-run note and notice
     *
     * @param string $reason One of LogEventIncrementalBackup's SKIP_REASON_* values
     *
     * @return string
     */
    private function getSkipMessage(string $reason): string
    {
        switch ($reason) {
            case LogEventIncrementalBackup::SKIP_REASON_STORAGE_FULL:
                return __('Last run skipped — not enough space in cloud storage', 'duplicator-pro');
            case LogEventIncrementalBackup::SKIP_REASON_SIZE_LIMIT:
                return __('Last run skipped — the site is over the size limit for incremental backups', 'duplicator-pro');
            case LogEventIncrementalBackup::SKIP_REASON_CLOUD_BACKUP_PROCESSING:
                return __('Last run skipped — a previous backup was still processing', 'duplicator-pro');
            case LogEventIncrementalBackup::SKIP_REASON_NO_CHANGES:
            default:
                return __('Last run skipped — no changes to back up', 'duplicator-pro');
        }
    }

    /**
     * Schedule cadence, retention and next-run figures
     *
     * @return array<string,mixed>
     */
    private function getScheduleData(): array
    {
        return [
            'runEveryHours'    => $this->incBackupMng->getScheduleRunEveryHours(),
            'hourOptions'      => range(IncrementalSchedule::MIN_RUN_EVERY_HOURS, IncrementalSchedule::MAX_RUN_EVERY_HOURS),
            'runEveryHoursKey' => IncrementalSchedule::INPUT_RUN_EVERY_HOURS,
            'maxBackups'       => $this->incBackupMng->getMaxBackups(),
            'maxBackupsMin'    => IncrementalStorage::MIN_MAX_BACKUPS,
            'maxBackupsKey'    => IncrementalStorage::INPUT_MAX_BACKUPS,
            'nextRunLabel'     => $this->incBackupMng->getNextRunRelativeLabel(),
            'nextRunDateTime'  => $this->incBackupMng->getNextRunTime(),
            'coverageLabel'    => $this->incBackupMng->getCoverageLabel(),
        ];
    }

    /**
     * Paged snapshot list plus the paging state the list template needs
     *
     * @param array<string,mixed> $chain Chain data from getChainData()
     *
     * @return array<string,mixed>
     */
    private function getListData(array $chain): array
    {
        $localOnly  = (SnapUtil::sanitizeStrictInput(INPUT_GET, self::LIST_FILTER_ARG, '') === self::LIST_FILTER_LOCAL);
        $localCount = self::countListRows(self::getListWhere(true));
        $total      = ($localOnly ? $localCount : (int) $chain['snapshotCount']);
        $isRunning  = DupPackage::isPackageRunning();
        $pager      = new PackageListTable();
        $perPage    = max(1, PackageListTable::get_per_page());
        // Paging is frozen on the first page during a build, matching the standard list.
        $currentPage = ($isRunning ? 1 : max(1, $pager->get_pagenum()));
        $offset      = ($currentPage - 1) * $perPage;

        return [
            'pager'              => $pager,
            'perPage'            => $perPage,
            'offset'             => $offset,
            'currentPage'        => $currentPage,
            'totalSnapshots'     => $total,
            'isPackageRunning'   => $isRunning,
            'isLocalFilter'      => $localOnly,
            'localSnapshotCount' => $localCount,
            'snapshots'          => $this->getSnapshotRows($perPage, $offset, $localOnly, (int) $chain['baselineId']),
        ];
    }

    /**
     * SQL condition selecting the chain rows the list shows
     *
     * @param bool $localOnly Whether to keep only snapshots with an archive on this site
     *
     * @return string
     */
    private static function getListWhere(bool $localOnly): string
    {
        $where = '`status` >= 0';
        if ($localOnly) {
            $where .= " AND FIND_IN_SET('" . AbstractPackage::FLAG_HAVE_LOCAL . "', `flags`) > 0";
        }

        return $where;
    }

    /**
     * Size of the snapshot's archive on this site.
     *
     * The flag check just stat-ed the same file, so this reads PHP's stat cache.
     *
     * @param IncrementalBackup $package The snapshot
     *
     * @return string Empty when the archive is not on this site
     */
    private static function getLocalSizeLabel(IncrementalBackup $package): string
    {
        $path = $package->getLocalPackageFilePath(AbstractPackage::FILE_TYPE_ARCHIVE);

        return (is_string($path) ? SnapString::byteSize(SnapIO::filesize($path)) : '');
    }

    /**
     * Count the chain rows matching a list condition
     *
     * @param string $where SQL condition from getListWhere()
     *
     * @return int
     */
    private static function countListRows(string $where): int
    {
        return count(IncrementalBackup::dbSelect($where, 0, 0, '', 'ids', [IncrementalBackup::getType()]));
    }

    /**
     * Build one display row per snapshot on the current page
     *
     * @param int  $perPage    Rows per page
     * @param int  $offset     Row offset
     * @param bool $localOnly  Whether the list is filtered to snapshots on this site
     * @param int  $baselineId Id of the chain baseline, -1 when the chain is empty
     *
     * @return array<int,array<string,mixed>>
     */
    private function getSnapshotRows(int $perPage, int $offset, bool $localOnly, int $baselineId): array
    {
        $rows = [];

        IncrementalBackup::dbSelectCallback(
            function (IncrementalBackup $package) use (&$rows, $baselineId, $localOnly): void {
                if ($localOnly && !$package->hasFlag(AbstractPackage::FLAG_HAVE_LOCAL)) {
                    // The local archive is gone since the flag was stored: persist it so the next load drops the row.
                    $package->save(false);
                    return;
                }

                $id            = $package->getId();
                $status        = $package->getStatus();
                $isBaseline    = ($id === $baselineId);
                $isComplete    = ($status >= AbstractPackage::STATUS_COMPLETE);
                $type          = $this->resolveSnapshotType($id, $isBaseline);
                $isProcessing  = ($status === AbstractPackage::STATUS_COMPLETE && $package->getRemoteSync()->isPending());
                $remoteDisplay = ($isProcessing ? IncrementalRemoteSync::getDisplayStatus($package) : null);
                $isLocal       = $package->hasFlag(AbstractPackage::FLAG_HAVE_LOCAL);

                $rows[] = [
                    'package'            => $package,
                    'id'                 => $id,
                    'status'             => $status,
                    'isComplete'         => $isComplete,
                    'isRemoteProcessing' => $isProcessing,
                    'remotePercent'      => ($remoteDisplay === null ? null : $remoteDisplay['percent']),
                    'remoteMessage'      => ($remoteDisplay === null ? '' : (string) $remoteDisplay['message']),
                    'isBaseline'         => $isBaseline,
                    'isBackupAvailable'  => ($package->haveRemoteStorage() || $package->haveLocalStorage()),
                    'isLocal'            => $isLocal,
                    'localSize'          => ($isLocal ? self::getLocalSizeLabel($package) : ''),
                    'type'               => $type,
                    'typeLabel'          => $this->getSnapshotTypeLabel($type),
                    'changes'            => $this->resolveSnapshotChanges($package, $isBaseline, $isComplete),
                    'hasChangeDetails'   => ($isComplete && (new IncrementalChangeManifest($package))->exists()),
                    'created'            => $this->formatCreatedTooltip($package->getCreated()),
                    'age'                => (string) $package->getPackageLife('human'),
                    'size'               => ($isComplete ? IncrementalRemoteSync::getStoredSizeLabel($package) : $package->getBuildSize()),
                    'isSizeStale'        => ($isComplete && $package->getRemoteSync()->isStoredSizeStale()),
                    'archiveName'        => $package->Archive->getFileName(),
                ];
            },
            self::getListWhere($localOnly),
            $perPage,
            $offset,
            '`id` DESC',
            [IncrementalBackup::getType()]
        );

        return $rows;
    }

    /**
     * Classify a snapshot as baseline, manual or scheduled.
     *
     * Every incremental package is created through the schedule, so the relation row's
     * run_now flag is what separates "Back Up Changes Now" from an automatic run. Rows
     * without a relation (only possible if the relation table lost the row) degrade to
     * scheduled.
     *
     * @param int  $packageId  Package id
     * @param bool $isBaseline Whether the package is the oldest in the chain
     *
     * @return string One of the SNAPSHOT_TYPE_* constants
     */
    private function resolveSnapshotType(int $packageId, bool $isBaseline): string
    {
        if ($isBaseline) {
            return self::SNAPSHOT_TYPE_BASELINE;
        }

        $relation = SchedulePackageRelation::getByPackageId($packageId);
        if ($relation !== null && $relation['run_now'] === true) {
            return self::SNAPSHOT_TYPE_MANUAL;
        }

        return self::SNAPSHOT_TYPE_SCHEDULED;
    }

    /**
     * Human label for a snapshot type
     *
     * @param string $type One of the SNAPSHOT_TYPE_* constants
     *
     * @return string
     */
    private function getSnapshotTypeLabel(string $type): string
    {
        switch ($type) {
            case self::SNAPSHOT_TYPE_BASELINE:
                return __('Baseline', 'duplicator-pro');
            case self::SNAPSHOT_TYPE_MANUAL:
                return __('Manual', 'duplicator-pro');
            case self::SNAPSHOT_TYPE_SCHEDULED:
            default:
                return __('Scheduled', 'duplicator-pro');
        }
    }

    /**
     * Describe what a snapshot captured.
     *
     * Snapshots built with change recording report the measured file count; older rows
     * only carry the database-inclusion decision (the state manager strips the database
     * component when nothing in it changed), so they fall back to derived wording.
     *
     * @param IncrementalBackup $package    The snapshot
     * @param bool              $isBaseline Whether the snapshot is the chain baseline
     * @param bool              $isComplete Whether the build finished
     *
     * @return string
     */
    private function resolveSnapshotChanges(IncrementalBackup $package, bool $isBaseline, bool $isComplete): string
    {
        if (!$isComplete) {
            return '';
        }

        if ($isBaseline) {
            return __('Full files and database', 'duplicator-pro');
        }

        if (($summary = $package->getChangeSummary()) !== null) {
            return self::formatChangeSummary($summary);
        }

        if ($package->isDBExcluded()) {
            return __('Changed files only — database unchanged', 'duplicator-pro');
        }

        return __('Changed files and database', 'duplicator-pro');
    }

    /**
     * Render a recorded summary as the list's "Changes captured" text
     *
     * @param ChangeSummary $summary Recorded counts
     *
     * @return string
     */
    private static function formatChangeSummary(ChangeSummary $summary): string
    {
        $files  = $summary->getFilesTotal();
        $tables = $summary->getChangedTables();

        $filesText = sprintf(
            /* translators: %s: number of changed files */
            _n('%s file', '%s files', $files, 'duplicator-pro'),
            number_format_i18n($files)
        );

        if ($files === 0) {
            $filesText = __('No file changes', 'duplicator-pro');
        }

        $tablesText = sprintf(
            /* translators: %s: number of changed database tables */
            _n('%s table', '%s tables', $tables, 'duplicator-pro'),
            number_format_i18n($tables)
        );

        if ($tables === 0) {
            $tablesText = __('no table changes', 'duplicator-pro');
        }

        return sprintf(
            /* translators: %1$s: changed files summary, %2$s: changed tables summary */
            _x('%1$s · %2$s', 'Example: 128 files · 3 tables', 'duplicator-pro'),
            $filesText,
            $tablesText
        );
    }


    /**
     * Format a stored UTC date for display in the site timezone
     *
     * @param string $utcDate  Stored UTC date, empty when unavailable
     * @param bool   $withTime Whether to append the time
     *
     * @return string Empty string when no date is available
     */
    private function formatDate(string $utcDate, bool $withTime): string
    {
        if ($utcDate === '' || strtotime($utcDate) === false) {
            return '';
        }

        $format = get_option('date_format') . ($withTime ? ' ' . get_option('time_format') : '');

        return (string) date_i18n((string) $format, (int) strtotime(get_date_from_gmt($utcDate)));
    }

    /**
     * Created date shown in the Age tooltip, e.g. "23 Jul 2026 13:26"
     *
     * @param string $utcDate Stored UTC date, empty when unavailable
     *
     * @return string Empty string when no date is available
     */
    private function formatCreatedTooltip(string $utcDate): string
    {
        if ($utcDate === '' || strtotime($utcDate) === false) {
            return '';
        }

        return (string) date_i18n('j M Y H:i', (int) strtotime(get_date_from_gmt($utcDate)));
    }

    /**
     * Human-readable distance between a stored UTC date and now
     *
     * @param string $utcDate Stored UTC date, empty when unavailable
     *
     * @return string Empty string when no date is available
     */
    private function formatAge(string $utcDate): string
    {
        if ($utcDate === '' || ($timestamp = strtotime($utcDate)) === false) {
            return '';
        }

        return (string) human_time_diff($timestamp);
    }

    /**
     * Table rows for the Settings tab's three-state table list.
     *
     * Every table carries one of three states: 'include' (archived, changes
     * trigger a snapshot), 'unwatched' (archived, changes never trigger) or
     * 'exclude' (left out of the archive, never triggers). Required tables are
     * pinned to at least 'unwatched': the backup writes to them during its own
     * startup, so their fingerprints always differ from the previous snapshot.
     *
     * @param IncrementalTemplate $template The incremental template
     *
     * @return array<int,array<string,mixed>>
     */
    private function getTableRows(IncrementalTemplate $template): array
    {
        global $wpdb;

        $excludeMap   = array_flip($template->getDatabaseFilterTablesList());
        $unwatchedMap = array_flip(
            IncrementalStateManager::getUserUnwatchedTables() ?? IncrementalStateManager::getDefaultUnwatchedTables()
        );
        $requiredMap  = array_flip(IncrementalStateManager::getRequiredUnwatchedTables());
        $dbPrefix     = (string) $wpdb->prefix;
        $subsiteIds   = SnapWP::getSitesIds();
        $rows         = [];

        foreach (WpDbUtils::getTableStatusRows(true) as $row) {
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                continue;
            }

            $info       = SnapWP::getTableInfoByName($name, $dbPrefix);
            $isRequired = isset($requiredMap[$name]);
            $sizeBytes  = (int) ($row['Data_length'] ?? 0) + (int) ($row['Index_length'] ?? 0);

            if (isset($excludeMap[$name])) {
                $state = 'exclude';
            } elseif ($isRequired || isset($unwatchedMap[$name])) {
                $state = 'unwatched';
            } else {
                $state = 'include';
            }

            $rows[] = [
                'name'           => $name,
                'isRequired'     => $isRequired,
                'isCore'         => (bool) $info['isCore'],
                'noPrefix'       => ($info['havePrefix'] == false),
                'missingSubsite' => ($info['subsiteId'] > 1 && !in_array($info['subsiteId'], $subsiteIds)),
                'canExclude'     => IncrementalTemplate::isExcludableTable($name, $dbPrefix, $subsiteIds),
                'state'          => $state,
                'rowsLabel'      => number_format_i18n((float) ($row['Rows'] ?? 0)),
                'sizeLabel'      => SnapString::byteSize($sizeBytes),
                'sizeBytes'      => $sizeBytes,
            ];
        }

        return $rows;
    }
}
