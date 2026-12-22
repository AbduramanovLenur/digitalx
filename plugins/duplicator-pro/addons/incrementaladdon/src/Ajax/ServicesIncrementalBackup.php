<?php

/**
 * Incremental backup ajax services
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Ajax;

use Duplicator\Addons\IncrementalAddon\ChangeDetails\ChangeTreeBuilder;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\TableChangeRows;
use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\IncrementalBackupService;
use Duplicator\Addons\IncrementalAddon\IncrementalRemoteSync;
use Duplicator\Addons\IncrementalAddon\IncrementalStateManager;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Addons\IncrementalAddon\Models\SnapshotMeta;
use Duplicator\Addons\IncrementalAddon\Views\IncrementalNotices;
use Duplicator\Ajax\AbstractAjaxService;
use Duplicator\Ajax\AjaxWrapper;
use Duplicator\Core\CapMng;
use Duplicator\Core\Views\TplMng;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\DupPackage;
use Exception;

/**
 * Handles AJAX requests for Incremental backup functionality
 *
 * This class manages the activation and deactivation of incremental backups
 * through AJAX endpoints. It ensures proper security through nonce verification
 * and capability checks, and provides appropriate feedback for all operations.
 *
 * @phpstan-type ScheduleState array{
 *     success: bool,
 *     message: string,
 *     isActive: bool,
 *     nextRunLabel: string,
 *     nextRunDateTime: string,
 *     hoursWord: string,
 *     maxBackups: int,
 *     maxBackupsWord: string,
 *     coverageLabel: string
 * }
 */
class ServicesIncrementalBackup extends AbstractAjaxService
{
    /** @var int Maximum table rows rendered in the dry-run and change-details modals */
    const MAX_MODAL_TABLE_ROWS = 500;

    const AJAX_ACTION_ACTIVATE           = 'duplicator_incremental_activate';
    const AJAX_ACTION_DEACTIVATE         = 'duplicator_incremental_deactivate';
    const AJAX_ACTION_UPDATE_SCHEDULE    = 'duplicator_incremental_update_schedule';
    const AJAX_ACTION_RUN_NOW            = 'duplicator_incremental_run_now';
    const AJAX_ACTION_DRY_RUN            = 'duplicator_incremental_dry_run';
    const AJAX_ACTION_UNWATCH_TABLES     = 'duplicator_incremental_unwatch_tables';
    const AJAX_ACTION_REQUEST_SNAPSHOT   = 'duplicator_incremental_request_snapshot';
    const AJAX_ACTION_SNAPSHOT_STATUS    = 'duplicator_incremental_snapshot_status';
    const AJAX_ACTION_RESET_CHAIN        = 'duplicator_incremental_reset_chain';
    const AJAX_ACTION_REMOTE_SYNC_STATUS = 'duplicator_incremental_remote_sync_status';
    const AJAX_ACTION_CHANGE_DETAILS     = 'duplicator_incremental_change_details';
    const AJAX_ACTION_DELETE_LOCAL       = 'duplicator_incremental_delete_local';

    /**
     * Init ajax calls
     *
     * @return void
     */
    public function init(): void
    {
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_ACTIVATE, 'activateIncrementalBackup');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_DEACTIVATE, 'deactivateIncrementalBackup');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_UPDATE_SCHEDULE, 'updateSchedule');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_RUN_NOW, 'runNowIncrementalBackup');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_DRY_RUN, 'dryRunIncrementalBackup');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_UNWATCH_TABLES, 'unwatchTables');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_REQUEST_SNAPSHOT, 'requestSnapshot');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_SNAPSHOT_STATUS, 'snapshotStatus');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_RESET_CHAIN, 'resetChain');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_REMOTE_SYNC_STATUS, 'remoteSyncStatus');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_CHANGE_DETAILS, 'changeDetails');
        $this->addAjaxCall('wp_ajax_' . self::AJAX_ACTION_DELETE_LOCAL, 'deleteLocal');
    }

    /**
     * Activate incremental backup
     *
     * @return void
     */
    public function activateIncrementalBackup(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'activateIncrementalBackupCallback',
            ],
            self::AJAX_ACTION_ACTIVATE,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Deactivate incremental backup
     *
     * @return void
     */
    public function deactivateIncrementalBackup(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'deactivateIncrementalBackupCallback',
            ],
            self::AJAX_ACTION_DEACTIVATE,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Update the incremental backup settings rendered in the schedule row
     *
     * @return void
     */
    public function updateSchedule(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'updateScheduleCallback',
            ],
            self::AJAX_ACTION_UPDATE_SCHEDULE,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Activate incremental backup callback
     *
     * @return ScheduleState
     */
    public static function activateIncrementalBackupCallback(): array
    {
        $service = new IncrementalBackupService(IncBackupMng::getInstance());
        $message = $service->enable();

        return self::scheduleStateResponse($message);
    }

    /**
     * Deactivate incremental backup callback
     *
     * @return ScheduleState
     */
    public static function deactivateIncrementalBackupCallback(): array
    {
        $service = new IncrementalBackupService(IncBackupMng::getInstance());
        $message = $service->disable();

        return self::scheduleStateResponse($message);
    }

    /**
     * Update the incremental backup settings rendered in the schedule row
     *
     * @return ScheduleState
     */
    public static function updateScheduleCallback(): array
    {
        $message = '';
        if (!IncBackupMng::getInstance()->updateFromHttpRequest($message)) {
            throw new Exception($message !== '' ? $message : __('Failed to update the incremental backup schedule.', 'duplicator-pro'));
        }

        return self::scheduleStateResponse(__('Incremental backup settings updated.', 'duplicator-pro'));
    }

    /**
     * Shape the schedule state the page needs to refresh itself without a reload
     *
     * @param string $message User-facing result message
     *
     * @return ScheduleState
     */
    private static function scheduleStateResponse(string $message): array
    {
        $incBackupMng = IncBackupMng::getInstance();

        return [
            'success'         => true,
            'message'         => $message,
            'isActive'        => $incBackupMng->isActive(),
            'nextRunLabel'    => $incBackupMng->getNextRunRelativeLabel(),
            'nextRunDateTime' => $incBackupMng->getNextRunTime(),
            'hoursWord'       => _n('hour', 'hours', $incBackupMng->getScheduleRunEveryHours(), 'duplicator-pro'),
            'maxBackups'      => $incBackupMng->getMaxBackups(),
            'maxBackupsWord'  => _n('backup', 'backups', $incBackupMng->getMaxBackups(), 'duplicator-pro'),
            'coverageLabel'   => $incBackupMng->getCoverageLabel(),
        ];
    }

    /**
     * Run now incremental backup
     *
     * @return void
     */
    public function runNowIncrementalBackup(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'runNowIncrementalBackupCallback',
            ],
            self::AJAX_ACTION_RUN_NOW,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Run now incremental backup callback
     *
     * @return array{success:bool,message:string}
     */
    public static function runNowIncrementalBackupCallback(): array
    {
        $incBackupMng = IncBackupMng::getInstance();
        $incBackupMng->runNow();

        return [
            'success' => true,
            'message' => __('Incremental backup started successfully', 'duplicator-pro'),
        ];
    }

    /**
     * Dry run incremental backup
     *
     * @return void
     */
    public function dryRunIncrementalBackup(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'dryRunIncrementalBackupCallback',
            ],
            self::AJAX_ACTION_DRY_RUN,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Dry run incremental backup callback
     *
     * Fetches the previous snapshot from cloud, compares against current DB state,
     * and returns the modal HTML plus a summary the Backups tab renders inline.
     * The summary is persisted so the card survives page loads.
     *
     * While the cloud is busy with a backup it reports no comparable snapshot, so the check
     * returns only a notice and leaves the last summary in place.
     *
     * @return array{
     *     cloudBusy: bool,
     *     message: string,
     *     html: string,
     *     summary: ?array{hasPreviousSnapshot: bool, dbChanged: bool, changedTables: int, totalRowDelta: int, checkedAt: string, checkedAtTs: int}
     * }
     */
    public static function dryRunIncrementalBackupCallback(): array
    {
        $allUnwatched = IncrementalStateManager::getAllUnwatchedTables();

        $storage      = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
        $snapshotData = $storage->getSnapshotMeta();

        if (isset($snapshotData['can_start_new_backup']) && $snapshotData['can_start_new_backup'] === false) {
            return [
                'cloudBusy' => true,
                'message'   => __(
                    'Duplicator Cloud is still processing a backup. Check for changes again once it finishes.',
                    'duplicator-pro'
                ),
                'html'      => '',
                'summary'   => null,
            ];
        }

        // A flag-only (can_start_new_backup) or otherwise shapeless payload
        // is not an error here — there is simply no comparable previous snapshot
        // to preview, so fall back to the "no previous snapshot" modal instead of
        // throwing.
        if (empty($snapshotData) || !isset($snapshotData['snapshot_meta']) || !is_array($snapshotData['snapshot_meta'])) {
            $summary = self::buildDryRunSummary(false, false, [], 0);
            IncrementalStateManager::setLastDryRunSummary($summary);

            return [
                'cloudBusy' => false,
                'message'   => '',
                'html'      => self::renderDryRunModal([
                    'hasPreviousSnapshot' => false,
                    'message'             => __('No previous snapshot available. Run an incremental backup first.', 'duplicator-pro'),
                ]),
                'summary'   => $summary,
            ];
        }

        $previousMeta = SnapshotMeta::fromArray($snapshotData['snapshot_meta']);
        $currentMeta  = SnapshotMeta::record();
        $details      = $currentMeta->getDbChangedDetails($previousMeta, $allUnwatched);

        $summary = self::buildDryRunSummary(
            true,
            (bool) $details['changed'],
            $details['tables'],
            (int) $details['totalRowDelta']
        );
        IncrementalStateManager::setLastDryRunSummary($summary);

        return [
            'cloudBusy' => false,
            'message'   => '',
            'html'      => self::renderDryRunModal([
                'hasPreviousSnapshot' => true,
                'dbChanged'           => $details['changed'],
                'tables'              => $details['tables'],
            ]),
            'summary'   => $summary,
        ];
    }

    /**
     * Summarize a dry-run diff for the "Changes since last snapshot" card.
     *
     * Only database facts are reported: file change detection needs a full rescan plus
     * the previous file index, which the dry run deliberately does not do.
     *
     * @param bool                              $hasPrevious   Whether a comparable previous snapshot exists
     * @param bool                              $dbChanged     Whether any tracked table changed
     * @param array<string,array<string,mixed>> $tables        Per-table diff rows
     * @param int                               $totalRowDelta Sum of absolute row-count deltas
     *
     * @return array{hasPreviousSnapshot: bool, dbChanged: bool, changedTables: int, totalRowDelta: int, checkedAt: string, checkedAtTs: int}
     */
    private static function buildDryRunSummary(bool $hasPrevious, bool $dbChanged, array $tables, int $totalRowDelta): array
    {
        $changedTables = 0;
        foreach ($tables as $info) {
            if (isset($info['status']) && $info['status'] !== 'unchanged') {
                $changedTables++;
            }
        }

        return [
            'hasPreviousSnapshot' => $hasPrevious,
            'dbChanged'           => $dbChanged,
            'changedTables'       => $changedTables,
            'totalRowDelta'       => $totalRowDelta,
            'checkedAt'           => date_i18n((string) get_option('time_format')),
            'checkedAtTs'         => time(),
        ];
    }

    /**
     * Render the dry run modal template to a string
     *
     * @param array<string, mixed> $args template variables
     *
     * @return string
     */
    private static function renderDryRunModal(array $args): string
    {
        return TplMng::getInstance()->render(
            'incrementaladdon/parts/inc_dry_run_modal',
            $args,
            false
        );
    }

    /**
     * Return the recorded change details of one snapshot
     *
     * @return void
     */
    public function changeDetails(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'changeDetailsCallback',
            ],
            self::AJAX_ACTION_CHANGE_DETAILS,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Change details callback
     *
     * Reads the snapshot's change manifest and returns the rendered modal plus the
     * jsTree node list. A snapshot without a readable manifest is not an error — it
     * predates the feature or its sidecar is gone — so it gets the informational modal.
     *
     * @return array{html: string, tree: array<int,array<string,mixed>>}
     */
    public static function changeDetailsCallback(): array
    {
        $packageId = SnapUtil::sanitizeIntInput(INPUT_POST, 'package_id', 0);
        $package   = ($packageId > 0 ? IncrementalBackup::getById($packageId) : false);

        if (!$package instanceof IncrementalBackup) {
            throw new Exception(__('Invalid incremental backup', 'duplicator-pro'));
        }

        $manifest = (new IncrementalChangeManifest($package))->read();
        if ($manifest === null) {
            return [
                'html' => self::renderChangeDetailsModal([
                    'snapshotName' => $package->getName(),
                    'hasManifest'  => false,
                    'message'      => __('No change details were recorded for this snapshot.', 'duplicator-pro'),
                ]),
                'tree' => [],
            ];
        }

        $tree = (new ChangeTreeBuilder())->build(
            $manifest['files'],
            __('This snapshot recorded no file changes.', 'duplicator-pro')
        );

        return [
            'html' => self::renderChangeDetailsModal([
                'snapshotName'   => $package->getName(),
                'hasManifest'    => true,
                'counts'         => $manifest['counts'],
                'totalFiles'     => $manifest['total'],
                'unwatchedFiles' => $manifest['unwatchedTotal'],
                'truncated'      => $manifest['truncated'],
                'dumpRecorded'   => $manifest['dumpRecorded'],
                'tables'         => self::changedTableRows($manifest['tables']),
            ]),
            'tree' => $tree,
        ];
    }

    /**
     * Delete the local copy of one snapshot
     *
     * @return void
     */
    public function deleteLocal(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'deleteLocalCallback',
            ],
            self::AJAX_ACTION_DELETE_LOCAL,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Delete local callback
     *
     * Only the archive downloaded to this site is removed, the snapshot stays in the cloud chain.
     *
     * @return array{message:string}
     */
    public static function deleteLocalCallback(): array
    {
        $packageId = SnapUtil::sanitizeIntInput(INPUT_POST, 'package_id', 0);
        $package   = ($packageId > 0 ? IncrementalBackup::getById($packageId) : false);

        if (!$package instanceof IncrementalBackup) {
            throw new Exception(__('Invalid incremental backup', 'duplicator-pro'));
        }

        if (!$package->haveLocalStorage()) {
            throw new Exception(__('This snapshot has no local copy on this site.', 'duplicator-pro'));
        }

        if (DupPackage::isPackageRunning()) {
            throw new Exception(__('A backup is running. Wait for it to finish before deleting the local copy.', 'duplicator-pro'));
        }

        if (!$package->deleteLocalArchive()) {
            throw new Exception(__('Couldn\'t delete the local copy of this snapshot.', 'duplicator-pro'));
        }

        return ['message' => __('Local copy deleted.', 'duplicator-pro')];
    }

    /**
     * Render the change-details modal template to a string
     *
     * @param array<string, mixed> $args template variables
     *
     * @return string
     */
    private static function renderChangeDetailsModal(array $args): string
    {
        return TplMng::getInstance()->render(
            'incrementaladdon/parts/inc_change_details_modal',
            $args,
            false
        );
    }

    /**
     * The table rows the modal lists: the ones reporting a difference, the tables
     * that woke the backup before the unwatched ones, by name within each group
     *
     * @param array<string,array<string,mixed>> $tables Manifest table rows by table name
     *
     * @return array<string,array<string,mixed>>
     */
    private static function changedTableRows(array $tables): array
    {
        $changed = array_filter(
            $tables,
            static fn($row): bool => ($row['status'] ?? '') !== TableChangeRows::STATUS_UNCHANGED
        );
        $ranks   = array_map(
            static fn($row): int => (isset($row['watched']) && !$row['watched'] ? 1 : 0),
            $changed
        );
        uksort($changed, static function ($a, $b) use ($ranks): int {
            if ($ranks[$a] !== $ranks[$b]) {
                return $ranks[$a] <=> $ranks[$b];
            }

            return strnatcasecmp((string) $a, (string) $b);
        });

        return $changed;
    }

    /**
     * Ask the server to generate a downloadable snapshot for an incremental backup.
     *
     * @return void
     */
    public function requestSnapshot(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'requestSnapshotCallback',
            ],
            self::AJAX_ACTION_REQUEST_SNAPSHOT,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            [
                CapMng::CAP_BACKUP_RESTORE,
                CapMng::CAP_STORAGE,
            ]
        );
    }

    /**
     * Request snapshot callback
     *
     * @return array{status:string}
     */
    public static function requestSnapshotCallback(): array
    {
        $filename = self::sanitizeFilenameInput();

        /** @var IncrementalStorage $storage */
        $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);

        return $storage->requestSnapshot($filename);
    }

    /**
     * Poll whether a downloadable snapshot is ready for the given incremental backup.
     *
     * @return void
     */
    public function snapshotStatus(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'snapshotStatusCallback',
            ],
            self::AJAX_ACTION_SNAPSHOT_STATUS,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            [
                CapMng::CAP_BACKUP_RESTORE,
                CapMng::CAP_STORAGE,
            ]
        );
    }

    /**
     * Snapshot status callback
     *
     * @return array{available:bool}
     */
    public static function snapshotStatusCallback(): array
    {
        $filename = self::sanitizeFilenameInput();

        /** @var IncrementalStorage $storage */
        $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);

        return ['available' => $storage->isSnapshotAvailable($filename)];
    }

    /**
     * Poll the cloud processing state of every pending incremental Backup.
     *
     * @return void
     */
    public function remoteSyncStatus(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'remoteSyncStatusCallback',
            ],
            self::AJAX_ACTION_REMOTE_SYNC_STATUS,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_BASIC
        );
    }

    /**
     * Remote sync status callback: advance the sync, then report the rows the
     * page tracks, read after it.
     *
     * @return array{packages:array<int,array{id:int,state:string,percent:?int,message:string,size:string,sizeStale:bool}>}
     */
    public static function remoteSyncStatusCallback(): array
    {
        $inputData  = SnapUtil::filterInputRequestArray([
            'package_ids' => [
                'filter'  => FILTER_VALIDATE_INT,
                'flags'   => FILTER_REQUIRE_ARRAY,
                'options' => ['default' => false],
            ],
        ]);
        $packageIds = array_filter($inputData['package_ids'] ?: [], fn($v): bool => $v !== false);

        IncrementalRemoteSync::syncAll();

        return ['packages' => IncrementalRemoteSync::getDisplayStatuses($packageIds)];
    }

    /**
     * Reset the incremental backup chain.
     *
     * @return void
     */
    public function resetChain(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'resetChainCallback',
            ],
            self::AJAX_ACTION_RESET_CHAIN,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_STORAGE
        );
    }

    /**
     * Reset chain callback
     *
     * @return array{success:bool,message:string,backups_deleted:int}
     */
    public static function resetChainCallback(): array
    {
        try {
            $blockMessage = null;
            if (IncBackupMng::isIncrementalBackupBlocked($blockMessage)) {
                throw new Exception($blockMessage);
            }

            /** @var IncrementalStorage $storage */
            $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
            $deleted = $storage->resetChain();
            IncBackupMng::getInstance()->deleteAllBackups();
            IncrementalStateManager::resetCache();
            IncBackupMng::refreshStorageQuota();
            IncrementalNotices::clearStorageFull();

            return [
                'success'         => true,
                'backups_deleted' => $deleted,
                'message'         => sprintf(
                    _n(
                        'Incremental chain reset. %d backup deleted.',
                        'Incremental chain reset. %d backups deleted.',
                        $deleted,
                        'duplicator-pro'
                    ),
                    $deleted
                ),
            ];
        } catch (Exception $e) {
            return [
                'success'         => false,
                'backups_deleted' => 0,
                'message'         => sprintf(__('Failed to reset incremental chain: %s', 'duplicator-pro'), $e->getMessage()),
            ];
        }
    }

    /**
     * Read and validate the filename POST input shared by snapshot endpoints.
     *
     * @return string Allow-listed archive filename
     */
    private static function sanitizeFilenameInput(): string
    {
        $filename = basename(SnapUtil::sanitizeTextInput(INPUT_POST, 'filename'));
        if ($filename === '') {
            throw new Exception(__('Missing filename', 'duplicator-pro'));
        }
        return $filename;
    }

    /**
     * Unwatch tables — remove them from change detection while keeping them in the backup
     *
     * @return void
     */
    public function unwatchTables(): void
    {
        AjaxWrapper::json(
            [
                self::class,
                'unwatchTablesCallback',
            ],
            self::AJAX_ACTION_UNWATCH_TABLES,
            SnapUtil::sanitizeStrictInput(INPUT_POST, 'nonce'),
            CapMng::CAP_CREATE
        );
    }

    /**
     * Unwatch tables callback — merges given tables into the unwatched list
     *
     * @return array{success: bool, message: string}
     */
    public static function unwatchTablesCallback(): array
    {
        $tables    = SnapUtil::sanitizeTextInput(INPUT_POST, 'tables');
        $newTables = json_decode($tables, true);
        if (!is_array($newTables)) {
            throw new Exception(__('Invalid tables format', 'duplicator-pro'));
        }

        $currentUnwatched = IncrementalStateManager::getUserUnwatchedTables()
            ?? IncrementalStateManager::getDefaultUnwatchedTables();

        IncrementalStateManager::setUnwatchedTables(array_merge($currentUnwatched, $newTables));

        return [
            'success' => true,
            'message' => sprintf(
                __('%d table(s) unwatched. They stay in the backup but no longer trigger one.', 'duplicator-pro'),
                count($newTables)
            ),
        ];
    }
}
