<?php

/**
 * INCREMENTAL BACKUP ADDON
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\Controllers\IncrementalBackupsPageController;
use Duplicator\Addons\IncrementalAddon\Models\ActivityLog\LogEventIncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalSchedule;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;
use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;
use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\Views\IncrementalNotices;
use Duplicator\Core\Addons\AbstractAddonCore;
use Duplicator\Core\Controllers\ControllersManager;
use Duplicator\Core\Models\Api\EntityApi;
use Duplicator\Core\Models\Api\SiteInfo;
use Duplicator\Core\Options\OptionsManager;
use Duplicator\Core\Views\TplMng;
use Duplicator\Core\Options\Requirements\Availability;
use Duplicator\Core\Options\Rules\ArchiveEngineRule;
use Duplicator\Core\Options\Rules\DbDumpEngineRule;
use Duplicator\Libs\Index\FileIndexManager;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Core\Bootstrap;
use Duplicator\Models\ActivityLog\LogUtils;
use Duplicator\Models\DynamicGlobalEntity;
use Duplicator\Models\Storages\AbstractStorageEntity;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\Archive\PackageArchive;
use Duplicator\Package\BackupRequestService;
use Duplicator\Package\Create\BuildStepIterator;
use Duplicator\Package\Storage\UploadInfo;
use Duplicator\Utils\ExpireOptions;
use Duplicator\Utils\Logging\DupLog;
use WP_Error;

/**
 * Incremental Backup addon class
 */
class IncrementalAddon extends AbstractAddonCore
{
    const ADDON_PATH         = __DIR__;
    const STEP_STATE_MANAGER = 'state_manager';

    /**
     * @return void
     */
    public function init(): void
    {
        // An empty unwatched-tables list means "never configured", which is what makes
        // the Settings tab seed its defaults instead of showing nothing unwatched.
        DynamicGlobalEntity::registerDefaults([
            'incr_unwatched_tables' => '',
            'incr_unwatched_paths'  => '',
        ]);

        add_action('duplicator_register_types', [self::class, 'registerEntityTypes']);
        add_action('duplicator_register_storage_types', [$this, 'registerStorages']);
        add_filter('duplicator_validate_upload_info_data', [self::class, 'validateUploadInfoData'], 10, 4);
        // Snapshots only exist in the cloud chain: the shared Backup screens can't transfer, delete or download them
        add_filter(BackupRequestService::DELETE_REFUSAL_FILTER, [self::class, 'refuseSnapshotDelete'], 10, 2);
        add_filter('duplicator_details_section_show_transfer', [self::class, 'denyForSnapshots'], 10, 2);
        add_filter('duplicator_details_page_show_transfer', [self::class, 'denyForSnapshots'], 10, 2);
        add_filter('duplicator_details_page_show_download', [self::class, 'denyForSnapshots'], 10, 2);
        add_filter('duplicator_template_file', [self::class, 'getTemplateFile'], 10, 2);
        add_filter('duplicator_package_setup_filter_sections', [self::class, 'swapTemplateFilterSection']);
        add_filter('duplicator_index_protected_paths', function (array $paths): array {
            $paths[] = IncrementalChangeManifest::getDir();
            return $paths;
        });
        // The chain card reads quota figures from the storage entity's saved config;
        // refresh them when an upload lands so the page shows current usage.
        add_action('duplicator_package_transfer_completed', function ($package): void {
            if ($package instanceof IncrementalBackup) {
                IncBackupMng::refreshStorageQuota();
            }
        });
        add_filter('duplicator_menu_pages', function (array $pages): array {
            // Don't show the incremental menu on staging sites
            if (IncBackupMng::isDuplicatorStagingSite()) {
                return $pages;
            }

            $pages[]  = IncrementalBackupsPageController::getInstance();
            $pageSlug = IncrementalBackupsPageController::getInstance()->getMenuHookSuffix();
            add_action('admin_print_scripts-' . $pageSlug, [Bootstrap::class, 'enqueueScripts']);
            add_action('admin_print_styles-' . $pageSlug, [Bootstrap::class, 'enqueueStyles']);
            return $pages;
        });

        add_filter('duplicator_get_active_schedules', fn(array $schedule): array =>
            // Can't init IncBackupMng at add_action init time because the storage isn't registered yet, so use a closure
            IncBackupMng::getInstance()->getProcessActiveSchedules($schedule));
        add_filter('duplicator_has_active_automated_tasks', fn(bool $hasActive): bool =>
            IncBackupMng::getInstance()->hasActiveAutomatedTask($hasActive));

        // Package type string
        add_filter('duplicator_package_type_string', [self::class, 'resolvePackageTypeString'], 10, 2);

        // Reclassify the incremental "no changes" skip: report it as SKIPPED and suppress the failure email.
        add_filter('duplicator_schedule_run_status', [self::class, 'filterScheduleRunStatus'], 10, 2);
        add_filter('duplicator_schedule_send_build_email', [self::class, 'filterScheduleSendBuildEmail'], 10, 2);

        add_action('admin_init', [self::class, 'registerJsCss']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueStyles']);

        // Build step hooks for incremental state manager
        add_filter('duplicator_build_next_step', [self::class, 'filterBuildNextStep'], 10, 2);
        add_action('duplicator_backup_build_step', [self::class, 'handleStateManagerStep'], 10, 3);
        add_action('duplicator_build_before_start', [self::class, 'resetIncrementalCaches']);

        // Selective database export: which tables the dump writes, which data files
        // it drops again, and how the reused ones reach the index and the snapshot.
        SelectiveDumpExport::register();

        // Exclude Shell Zip and mysqldump when the gate resolves the build options
        // of an incremental package: each engine falls back to the next available
        // one while the global settings stay untouched.
        add_filter(OptionsManager::FILTER_OPTION_AVAILABILITY, [self::class, 'filterOptionAvailability'], 10, 3);

        // Version-gated installer files for incremental backups
        add_filter('duplicator_installer_extra_files', [self::class, 'filterExtraFiles'], 10, 2);
        add_filter('duplicator_installer_include_static_paths', [self::class, 'filterIncludeStaticPaths'], 10, 2);
        add_filter('duplicator_build_expected_filecount', [self::class, 'filterExpectedFilecount'], 10, 2);

        // Activity log registration and enrichment
        add_action('duplicator_register_activity_log_types', [self::class, 'registerActivityLogTypes']);
        add_filter('duplicator_backup_create_log_data', [self::class, 'addIncrementalContextToLogData'], 10, 2);
        add_action('duplicator_backup_create_log_extra_fields', [self::class, 'renderIncrementalLogField']);

        // Register incremental backup ajax service
        (new ServicesIncrementalBackup())->init();
        // The AI abilities and the WP-CLI commands of the incremental schedule, and the snapshots in the Backup list
        add_filter(EntityApi::ENTITIES_FILTER, function (array $classes): array {
            $classes[] = IncrementalSchedule::class;
            return $classes;
        });
        add_filter(BackupRequestService::LIST_TYPES_FILTER, function (array $types): array {
            $types['incremental'] = IncrementalBackup::getType();
            return $types;
        });
        add_filter(SiteInfo::INFO_FILTER, [self::class, 'addSiteInfo']);
        add_filter('duplicator_tools_ai_ability_groups', [self::class, 'filterToolsAbilityGroups']);

        // Cloud-side processing sync: track the remote state of transferred Backups.
        // The presentation hooks live in IncrementalBackupsPageController.
        IncrementalRemoteSync::register();

        // Incremental admin notices, such as the size-limit notice
        IncrementalNotices::register();

        // Usage statistics and telemetry
        IncrementalUsageStats::register();
        add_filter('duplicator_telemetry_storage_metrics', [self::class, 'getStorageUsageStats'], 10, 2);
        add_filter('duplicator_telemetry_event_fields', [self::class, 'addTelemetryEventFields'], 10, 4);
    }

    /**
     * Register the addon's entity and package types in the shared type registry.
     *
     * @return void
     */
    public static function registerEntityTypes(): void
    {
        IncrementalSchedule::registerType();
        IncrementalTemplate::registerType();
        IncrementalBackup::registerType();
    }

    /**
     * Register storages
     *
     * @return void
     */
    public function registerStorages(): void
    {
        IncrementalStorage::registerStorageSubtype();
    }

    /**
     * Before add upload info hook
     *
     * @param WP_Error        $errors     errors
     * @param AbstractPackage $package    package
     * @param int             $storageId  storage id
     * @param bool            $isDownload is download
     *
     * @return WP_Error
     */
    public static function validateUploadInfoData(WP_Error $errors, AbstractPackage $package, int $storageId, bool $isDownload): WP_Error
    {
        if (!$package instanceof IncrementalBackup) {
            return $errors;
        }

        if (!AbstractStorageEntity::getById($storageId) instanceof IncrementalStorage) {
            $errors->add('storage_id', sprintf(__('Could not find incremental storage ID %d!', 'duplicator-pro'), $storageId));
            DupLog::traceBacktrace('IncrementalStorage not found: id ' . $storageId);
        } elseif (!$isDownload && $package->getStatus() >= AbstractPackage::STATUS_COMPLETE) {
            // Only the snapshot's own build uploads it
            $errors->add('storage_id', __('Incremental backups cannot be transferred to other storages.', 'duplicator-pro'));
        }

        return $errors;
    }

    /**
     * Refuse an action of the shared Backup screens for incremental snapshots
     *
     * @param bool            $allowed Whether the action is allowed
     * @param AbstractPackage $package The Backup
     *
     * @return bool
     */
    public static function denyForSnapshots(bool $allowed, AbstractPackage $package): bool
    {
        return $package instanceof IncrementalBackup ? false : $allowed;
    }

    /**
     * Refuse deleting an incremental snapshot from every delete path
     *
     * @param ?string         $reason  Refusal reason of another addon, null when none refuses
     * @param AbstractPackage $package The Backup
     *
     * @return ?string
     */
    public static function refuseSnapshotDelete(?string $reason, AbstractPackage $package): ?string
    {
        if ($reason !== null || !$package instanceof IncrementalBackup) {
            return $reason;
        }
        return sprintf(
            /* translators: %s: Backup name */
            __('Backup %s is an incremental snapshot: the incremental backup retention removes it, it cannot be deleted on its own.', 'duplicator-pro'),
            $package->getName()
        );
    }

    /**
     * Return template file path
     *
     * @param string $path    path to the template file
     * @param string $slugTpl slug of the template
     *
     * @return string
     */
    public static function getTemplateFile(string $path, string $slugTpl): string
    {
        if (strpos($slugTpl, 'incrementaladdon/') === 0) {
            return self::getAddonPath() . '/template/' . $slugTpl . '.php';
        }
        return $path;
    }

    /**
     * Swap the shared Filters section content on the incremental Settings tab.
     *
     * The incremental editor keeps the shared Backup Filters box (so other
     * addons' sections survive) but replaces the filters content with its own:
     * the three-state table list and the path filter list replace the plain exclude
     * controls.
     *
     * @param array<string, array{label: string, class: string, callback: callable}> $sections Filter sections
     *
     * @return array<string, array{label: string, class: string, callback: callable}>
     */
    public static function swapTemplateFilterSection(array $sections): array
    {
        $isSettingsTab = ControllersManager::isCurrentPage(
            IncrementalBackupsPageController::INCREMENTAL_BACKUPS_SLUG,
            IncrementalBackupsPageController::L2_SLUG_SETTINGS
        );

        if (!$isSettingsTab || !isset($sections['filters'])) {
            return $sections;
        }

        $sections['filters']['callback'] = function (): void {
            TplMng::getInstance()->render('incrementaladdon/parts/inc_template_filters');
        };

        return $sections;
    }

    /**
     * Add to the Incremental Backups group of Tools > AI what an assistant reads through the Backup list and the overview
     *
     * @param array<string,array{title:string,items:string[]}> $groups Groups by key
     *
     * @return array<string,array{title:string,items:string[]}>
     */
    public static function filterToolsAbilityGroups(array $groups): array
    {
        $slug = IncrementalSchedule::apiSlug();
        if (!isset($groups[$slug])) {
            return $groups;
        }
        $groups[$slug]['items'][] = __('<b>List</b> the incremental backups with their status, date and size.', 'duplicator-pro');
        $groups[$slug]['items'][] = __(
            '<b>Check</b> whether one can run now, the last one and the Duplicator Cloud space they use.',
            'duplicator-pro'
        );
        return $groups;
    }

    /**
     * Add the incremental backups to the site overview: the schedule, whether a backup can start now and why not,
     * the snapshot chain and the Duplicator Cloud space
     *
     * @param array<string,mixed> $info Sections
     *
     * @return array<string,mixed>
     */
    public static function addSiteInfo(array $info): array
    {
        $manager = IncBackupMng::getInstance();
        $newest  = IncBackupMng::getChainEdgeRow('`id` DESC');
        $skipped = IncBackupMng::getCurrentSkippedRun($newest);
        $refusal = IncrementalSchedule::apiKickoffRefusal() ?? $manager->getRunRefusal();
        $nextRun = $manager->getNextRunTimestamp();
        $created = ($newest === null ? false : strtotime((string) $newest->created . ' UTC'));

        $info['incremental'] = [
            'active'          => $manager->isActive(),
            'interval_hours'  => $manager->getScheduleRunEveryHours(),
            'next_run'        => ($manager->isActive() && $nextRun > 0 ? gmdate(DATE_ATOM, $nextRun) : ''),
            'can_run'         => $refusal === null,
            'blocked_reason'  => ($refusal === null ? '' : wp_strip_all_tags($refusal->getMessage())),
            'snapshots'       => IncBackupMng::countChainSnapshots(),
            'last_snapshot'   => ($created === false ? '' : gmdate(DATE_ATOM, $created)),
            'last_skip'       => ($skipped === null ? '' : $skipped['reason']),
            'cloud_connected' => $manager->isStorageConnected(),
            'cloud_used'      => SnapString::byteSize($manager->getStorageUsedSpace()),
            'cloud_total'     => SnapString::byteSize($manager->getStorageTotalSpace()),
            'cloud_state'     => $manager->getStorageUsageState(),
        ];
        return $info;
    }

    /**
     * Get storage usage stats
     *
     * @param array<string,int>        $storageNums Storages num
     * @param ?AbstractStorageEntity[] $storages    Preloaded storages
     *
     * @return array<string,int>
     */
    public static function getStorageUsageStats($storageNums, $storages = null)
    {
        if (!is_array($storages)) {
            $storages = AbstractStorageEntity::getAll();
            $storages = is_array($storages) ? $storages : [];
        }

        $storageNums['storages_incremental_count'] = 0;

        foreach ($storages as $storage) {
            if ($storage->getStype() === IncrementalStorage::getSType()) {
                $storageNums['storages_incremental_count']++;
            }
        }

        return $storageNums;
    }

    /**
     * Add the incremental-storage wire name to storage-transfer telemetry.
     *
     * @param array<string,mixed> $fields    Event fields
     * @param string              $eventType Event family
     * @param string              $_subType  Event subtype
     * @param mixed               $context   Event source object
     *
     * @return array<string,mixed>
     */
    public static function addTelemetryEventFields(array $fields, string $eventType, string $_subType, $context): array
    {
        if (
            $eventType === 'storage_transfer' &&
            $context instanceof UploadInfo &&
            $context->getStorage()::getSType() === IncrementalStorage::getSType()
        ) {
            $fields['storage_type'] = 'incremental';
        }

        return $fields;
    }

    /**
     * Register styles and scripts
     *
     * @return void
     */
    public static function registerJsCss(): void
    {
        if (wp_doing_ajax()) {
            return;
        }

        $min = Bootstrap::getMinPrefix();

        wp_register_style(
            'dupli-addon-incremental',
            self::getAddonUrl() . "/assets/css/incrementaladdon{$min}.css",
            [
                'dupli-plugin-global-style',
                'dupli-main',
            ],
            DUPLICATOR_VERSION
        );
    }

    /**
     * Enqueue CSS Styles:
     * Loads all CSS style libs/source
     *
     * @return void
     */
    public static function enqueueStyles(): void
    {
        if (!ControllersManager::getInstance()->isDuplicatorPage()) {
            return;
        }

        wp_enqueue_style('dupli-addon-incremental');
    }

    /**
     * Inject the state_manager step before the database export of an incremental backup
     *
     * @param ?string         $step    Current step name
     * @param AbstractPackage $package The package being built
     *
     * @return ?string Filtered step name
     */
    public static function filterBuildNextStep(?string $step, AbstractPackage $package): ?string
    {
        if (
            $step === BuildStepIterator::STEP_DATABASE &&
            $package instanceof IncrementalBackup &&
            !$package->isStateManagerCompleted()
        ) {
            return self::STEP_STATE_MANAGER;
        }

        return $step;
    }

    /**
     * Handle state_manager build step execution
     *
     * The step ends by deciding which tables the export can leave out, so the
     * verdicts are on the Backup before the database step starts.
     *
     * @param string          $step         Current step name
     * @param AbstractPackage $package      The package being built
     * @param callable        $stopCallback Callback to stop the build loop
     *
     * @return void
     */
    public static function handleStateManagerStep(string $step, AbstractPackage $package, callable $stopCallback): void
    {
        if ($step !== self::STEP_STATE_MANAGER || !($package instanceof IncrementalBackup)) {
            return;
        }

        if (IncBackupMng::getInstance()->isDuplicatorStagingSite()) {
            DupLog::infoTrace('Incremental backup cancelled — running on a Duplicator staging site');
            $package->setStatus(AbstractPackage::STATUS_BUILD_CANCELLED);
            $stopCallback();
            return;
        }

        $manager = static::createStateManager($package);
        $result  = $manager->execute();

        $package->completeStateManager();

        // The fullness check ran fresh in execute(): drop a stale notice as soon as space is back.
        if (!$manager->isStorageOutOfSpace()) {
            IncrementalNotices::clearStorageFull();
        }

        if ($result === IncrementalStateManager::EXECUTE_SKIP) {
            $skipData = [];
            if ($manager->isSiteTooLarge()) {
                DupLog::infoTrace('Incremental backup skipped — the site is over the incremental size limit');
                $skipReason = LogEventIncrementalBackup::SKIP_REASON_SIZE_LIMIT;
                $skipData   = IncrementalSizeLimit::getExceededSizes($package);
            } elseif ($manager->isStorageOutOfSpace()) {
                DupLog::infoTrace('Incremental backup skipped — Duplicator Cloud storage has no free space left');
                $skipReason = LogEventIncrementalBackup::SKIP_REASON_STORAGE_FULL;
            } elseif ($manager->isCloudBlockingNewBackup()) {
                DupLog::infoTrace('Incremental backup skipped — Duplicator Cloud reports a new backup cannot start yet');
                $skipReason = LogEventIncrementalBackup::SKIP_REASON_CLOUD_BACKUP_PROCESSING;
            } else {
                DupLog::infoTrace('Incremental backup skipped — no changes detected since previous backup');
                $skipReason = LogEventIncrementalBackup::SKIP_REASON_NO_CHANGES;
            }
            $logEvent = LogEventIncrementalBackup::createSkip($package, $skipReason, $skipData);
            IncrementalStateManager::setLastSkippedRun($skipReason);
            if ($skipReason === LogEventIncrementalBackup::SKIP_REASON_STORAGE_FULL) {
                IncrementalNotices::showStorageFull($logEvent->getId());
            } elseif ($skipReason === LogEventIncrementalBackup::SKIP_REASON_SIZE_LIMIT) {
                IncrementalNotices::showSizeLimit($skipData['siteSize'], $skipData['maxSiteSize'], $logEvent->getId());
                IncrementalUsageStats::recordSizeLimitHit($skipData['siteSize']);
            }
            $package->addFlag(IncrementalBackup::FLAG_SKIPPED);
            $package->setStatus(AbstractPackage::STATUS_BUILD_CANCELLED);
            $stopCallback();
            return;
        }

        $deltaIndexPath = $package->getDeltaIndexPath();
        if (file_exists($deltaIndexPath)) {
            $package->Archive->setIndexPath($deltaIndexPath);
            DupLog::trace("Incremental: delta index activated at " . $deltaIndexPath);
        }

        // execute() has cached both snapshots, so the export can be narrowed down right
        // here. A Backup built without its database component exports no table and
        // reuses none: the cloud treats the previous dump files as deleted.
        if (!$package->isDBExcluded()) {
            SelectiveDumpExport::selectBeforeExport($package);
        }

        $package->update();
    }

    /**
     * Resolve the package type string for incremental packages
     *
     * @param string          $typeString Current type string
     * @param AbstractPackage $package    The package
     *
     * @return string
     */
    public static function resolvePackageTypeString(string $typeString, AbstractPackage $package): string
    {
        if ($package instanceof IncrementalBackup) {
            return __('Incremental', 'duplicator-pro');
        }

        return $typeString;
    }

    /**
     * Report an intentionally skipped incremental build as SKIPPED instead of a schedule failure.
     *
     * Only acts on an IncrementalBackup carrying FLAG_SKIPPED; every other package
     * (including a genuine incremental failure and any non-incremental cancel) is
     * returned unchanged so the default success/failure mapping is preserved.
     *
     * @param int             $runStatus Default run status from SchedulePackageHandler
     * @param AbstractPackage $package   Package that changed status
     *
     * @return int
     */
    public static function filterScheduleRunStatus(int $runStatus, AbstractPackage $package): int
    {
        if ($package instanceof IncrementalBackup && $package->hasFlag(IncrementalBackup::FLAG_SKIPPED)) {
            return IncrementalSchedule::RUN_STATUS_SKIPPED;
        }

        return $runStatus;
    }

    /**
     * Suppress the "BACKUP FAILED" email for an intentionally skipped incremental build.
     *
     * @param bool            $sendEmail Default send decision
     * @param AbstractPackage $package   Package that changed status
     *
     * @return bool
     */
    public static function filterScheduleSendBuildEmail(bool $sendEmail, AbstractPackage $package): bool
    {
        if ($package instanceof IncrementalBackup && $package->hasFlag(IncrementalBackup::FLAG_SKIPPED)) {
            return false;
        }

        return $sendEmail;
    }

    /**
     * Create a state manager instance for the given package
     *
     * @param IncrementalBackup $package The incremental package
     *
     * @return IncrementalStateManager
     */
    protected static function createStateManager(IncrementalBackup $package): IncrementalStateManager
    {
        return new IncrementalStateManager($package);
    }

    /**
     * Reset incremental caches at build start
     *
     * Clears stale data from abandoned builds so the next build starts fresh.
     *
     * @param AbstractPackage $package The package being built
     *
     * @return void
     */
    public static function resetIncrementalCaches(AbstractPackage $package): void
    {
        if (!($package instanceof IncrementalBackup)) {
            return;
        }

        IncrementalStateManager::resetCache();
    }

    /**
     * Exclude the engines that cannot build an incremental package: Shell Zip
     * archives the filesystem directly and ignores the delta index, and
     * mysqldump writes a single dump file while Duplicator Cloud only handles
     * one dump file per table. The gate resolution then falls back to the next
     * engine in preference order (see OptionsManager::validatePackageConfig());
     * every other evaluation passes through unchanged.
     *
     * @param Availability          $availability The option availability being evaluated
     * @param array<string, scalar> $config       The effective configuration
     * @param ?AbstractPackage      $package      The package being evaluated, null on global evaluations
     *
     * @return Availability
     */
    public static function filterOptionAvailability(Availability $availability, array $config, ?AbstractPackage $package = null): Availability
    {
        if (!($package instanceof IncrementalBackup)) {
            return $availability;
        }

        switch ($availability->getOptionKey()) {
            case ArchiveEngineRule::OPTION_KEY:
                $availability->addMessage(
                    PackageArchive::BUILD_MODE_SHELL_EXEC,
                    static fn(): string => __(
                        'The Shell Zip archive engine is not compatible with incremental backups.',
                        'duplicator-pro'
                    )
                );
                break;
            case DbDumpEngineRule::OPTION_KEY:
                $availability->addMessage(
                    DbDumpEngineRule::VALUE_MYSQLDUMP,
                    static fn(): string => __(
                        'The Mysqldump database engine is not compatible with incremental backups.',
                        'duplicator-pro'
                    )
                );
                break;
        }

        return $availability;
    }


    /**
     * Filter extra files list for incremental backups
     *
     * When the package is incremental and the plugin version hasn't changed,
     * remove static installer files (libs, vendor, dup-installer, assets, addon files)
     * and keep only build artifacts.
     *
     * @param array<int, array{sourcePath: string, archivePath: string, id: string, isArtifact: bool}> $files   Extra files list
     * @param AbstractPackage                                                                          $package The package
     *
     * @return array<int, array{sourcePath: string, archivePath: string, id: string, isArtifact: bool}>
     */
    public static function filterExtraFiles(array $files, AbstractPackage $package): array
    {
        if (!($package instanceof IncrementalBackup)) {
            return $files;
        }

        if (ExpireOptions::get(IncrementalStateManager::KEY_VERSION_CHANGED, true)) {
            return $files;
        }

        return array_values(array_filter($files, fn(array $item): bool => !empty($item['isArtifact'])));
    }

    /**
     * Exclude static installer paths from integrity check for incremental backups
     *
     * When the package is incremental and the plugin version hasn't changed,
     * static installer files are not in the archive, so their paths should
     * not be checked.
     *
     * @param bool            $include Whether to include static paths
     * @param AbstractPackage $package The package
     *
     * @return bool
     */
    public static function filterIncludeStaticPaths(bool $include, AbstractPackage $package): bool
    {
        if (!($package instanceof IncrementalBackup)) {
            return $include;
        }

        if (ExpireOptions::get(IncrementalStateManager::KEY_VERSION_CHANGED, true)) {
            return $include;
        }

        return false;
    }

    /**
     * Adjust expected file count for incremental backups
     *
     * The archive is built from the delta index, so the expected count
     * should come from the delta index rather than the full scan.
     *
     * @param int             $expectedCount Expected file count from scan
     * @param AbstractPackage $package       The package being built
     *
     * @return int
     */
    public static function filterExpectedFilecount(int $expectedCount, AbstractPackage $package): int
    {
        if (!($package instanceof IncrementalBackup)) {
            return $expectedCount;
        }

        $indexManager = $package->Archive->getIndexManager();
        return $indexManager->getCount(FileIndexManager::LIST_TYPE_FILES)
             + $indexManager->getCount(FileIndexManager::LIST_TYPE_DIRS);
    }

    /**
     * Register activity log types for incremental backup
     *
     * @return void
     */
    public static function registerActivityLogTypes(): void
    {
        LogUtils::registerLogType(
            LogEventIncrementalBackup::getType(),
            LogEventIncrementalBackup::class
        );
    }

    /**
     * Add incremental context to backup create log data
     *
     * @param array<string, mixed> $data    Log data
     * @param AbstractPackage      $package The package
     *
     * @return array<string, mixed>
     */
    public static function addIncrementalContextToLogData(array $data, AbstractPackage $package): array
    {
        if ($package instanceof IncrementalBackup) {
            $data['isIncremental'] = true;
        }

        return $data;
    }

    /**
     * Render incremental backup field in backup create activity log detail
     *
     * @param array<string, mixed> $data Log data
     *
     * @return void
     */
    public static function renderIncrementalLogField(array $data): void
    {
        if (empty($data['isIncremental'])) {
            return;
        }
        ?>
        <div class="dup-log-type-wrapper">
            <strong><?php esc_html_e('Backup Type:', 'duplicator-pro'); ?></strong>
            <span class="dup-log-type">
                <?php esc_html_e('Incremental', 'duplicator-pro'); ?>
            </span>
        </div>
        <?php
    }

    /**
     *
     * @return string
     */
    public static function getAddonPath(): string
    {
        return __DIR__;
    }

    /**
     *
     * @return string
     */
    public static function getAddonFile(): string
    {
        return __FILE__;
    }
}
