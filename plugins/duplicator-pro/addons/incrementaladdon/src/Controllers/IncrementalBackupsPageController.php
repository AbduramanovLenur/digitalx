<?php

/**
 * Incremental Backups page controller
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Controllers;

use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\IncrementalRemoteSync;
use Duplicator\Addons\IncrementalAddon\IncrementalStateManager;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\RemoteSyncStatus;
use Duplicator\Addons\IncrementalAddon\Views\IncrementalPageData;
use Duplicator\Controllers\PackagesPageActions;
use Duplicator\Controllers\PackagesPageController;
use Duplicator\Core\CapMng;
use Duplicator\Core\Controllers\ControllersManager;
use Duplicator\Core\Controllers\AbstractMenuPageController;
use Duplicator\Core\Controllers\PageAction;
use Duplicator\Core\Controllers\SubMenuItem;
use Duplicator\Core\Views\TplMng;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Package\AbstractPackage;
use Exception;

class IncrementalBackupsPageController extends AbstractMenuPageController
{
    const INCREMENTAL_BACKUPS_SLUG = ControllersManager::MAIN_MENU_SLUG . '-incremental-backups';
    const ACTION_START_DOWNLOAD    = 'start_incremental_download';
    const ACTION_START_RESTORE     = 'start_incremental_restore';
    const ACTION_STOP_BUILD        = 'stop_incremental_build';
    const ACTION_SAVE_TEMPLATE     = 'save_incremental_template';

    const L2_SLUG_BACKUPS  = 'backups';
    const L2_SLUG_SETTINGS = 'settings';

    /**
     * Class constructor
     */
    protected function __construct()
    {
        $this->parentSlug   = ControllersManager::MAIN_MENU_SLUG;
        $this->pageSlug     = self::INCREMENTAL_BACKUPS_SLUG;
        $this->pageTitle    = __('Incremental Backups', 'duplicator-pro');
        $this->menuLabel    = __('Incremental Backups', 'duplicator-pro');
        $this->capatibility = CapMng::CAP_BASIC;
        $this->menuPos      = 25;

        add_filter('duplicator_sub_menu_items_' . $this->pageSlug, [$this, 'getBasicSubMenus']);
        add_filter('duplicator_sub_level_default_tab_' . $this->pageSlug, [$this, 'getSubMenuDefaults'], 10, 2);
        add_action('duplicator_render_page_content_' . $this->pageSlug, [$this, 'renderContent'], 10, 2);
        add_filter('duplicator_page_actions_' . $this->pageSlug, [$this, 'pageActions']);

        add_action('duplicator_package_flags_icons', [self::class, 'renderRemoteFailedIcon']);
        add_action('duplicator_package_detail_actions', [self::class, 'renderDeleteLocalButton']);
        add_filter('duplicator_details_page_backups_tab_url', [$this, 'filterBackupsTabUrl'], 10, 2);
        add_filter('submenu_file', [$this, 'filterSubmenuFile']);
        add_action('duplicator_details_section_count_before', [self::class, 'renderChangeCount'], 10, 2);
        add_action('duplicator_details_page_count_after', [self::class, 'renderChangeCount'], 10, 2);
        add_action('duplicator_packages_page_scripts', [self::class, 'renderRemoteSyncScripts']);
    }

    /**
     * Point the Backups tab of a snapshot's details page back to the snapshots list
     *
     * @param string          $url     Default list url
     * @param AbstractPackage $package The Backup
     *
     * @return string
     */
    public function filterBackupsTabUrl(string $url, AbstractPackage $package): string
    {
        if (!$package instanceof IncrementalBackup) {
            return $url;
        }

        return $this->getMenuLink(self::L2_SLUG_BACKUPS);
    }

    /**
     * Keep the Incremental Backups menu item highlighted on a snapshot's details screens
     *
     * @param ?string $submenuFile Submenu slug WordPress is about to highlight
     *
     * @return ?string
     */
    public function filterSubmenuFile($submenuFile)
    {
        if (!ControllersManager::isCurrentPage(ControllersManager::PACKAGES_SUBMENU_SLUG)) {
            return $submenuFile;
        }

        $innerPage = PackagesPageController::getInstance()->getPackagesInnerPage();
        if (
            $innerPage !== PackagesPageController::LIST_INNER_PAGE_DETAILS &&
            $innerPage !== PackagesPageController::LIST_INNER_PAGE_TRANSFER
        ) {
            return $submenuFile;
        }

        $packageId = SnapUtil::sanitizeIntInput(SnapUtil::INPUT_REQUEST, 'id', 0);
        if ($packageId <= 0 || !IncrementalBackup::getById($packageId) instanceof IncrementalBackup) {
            return $submenuFile;
        }

        return $this->pageSlug;
    }

    /**
     * Render how many of the counted files or tables a snapshot captured
     *
     * @param AbstractPackage $package   The Backup
     * @param string          $countType files or tables
     *
     * @return void
     */
    public static function renderChangeCount(AbstractPackage $package, string $countType): void
    {
        if (!$package instanceof IncrementalBackup || ($summary = $package->getChangeSummary()) === null) {
            return;
        }

        $counts = [
            'files'  => $summary->getFilesTotal(),
            'tables' => $summary->getChangedTables(),
        ];
        if (!isset($counts[$countType])) {
            return;
        }

        TplMng::getInstance()->render('incrementaladdon/parts/inc_change_count', ['count' => $counts[$countType]]);
    }

    /**
     * Render the failure badge in the flags cell once the cloud reported the
     * Backup as failed.
     *
     * Core's progress-error cell has no STATUS_STORAGE_FAILED case, so this
     * badge is what tells the user the cloud could not process the Backup.
     *
     * @param AbstractPackage $package The package of the row
     *
     * @return void
     */
    public static function renderRemoteFailedIcon(AbstractPackage $package): void
    {
        if (!$package instanceof IncrementalBackup) {
            return;
        }

        if ($package->getRemoteSync()->getState() !== RemoteSyncStatus::STATE_FAILED) {
            return;
        }

        $title = __('Duplicator Cloud could not process this backup', 'duplicator-pro');
        if ($package->getRemoteSync()->getMessage() !== '') {
            $title .= ': ' . $package->getRemoteSync()->getMessage();
        }
        ?>
        <span class="icon-wrapper dup-remote-failed-flag" title="<?php echo esc_attr($title); ?>">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </span>
        <?php
    }

    /**
     * Render the "Delete Local Copy" button in the details section of a snapshot
     *
     * @param AbstractPackage $package The package of the row
     *
     * @return void
     */
    public static function renderDeleteLocalButton(AbstractPackage $package): void
    {
        if (!$package instanceof IncrementalBackup || !CapMng::can(CapMng::CAP_CREATE, false)) {
            return;
        }

        TplMng::getInstance()->render(
            'incrementaladdon/parts/inc_delete_local_button',
            [
                'packageId' => $package->getId(),
                'isLocal'   => $package->hasFlag(AbstractPackage::FLAG_HAVE_LOCAL),
            ]
        );
    }

    /**
     * Render the row scripts when any Backup is waiting on the cloud: they drive
     * the progress rows and the size cells still recalculating.
     *
     * @return void
     */
    public static function renderRemoteSyncScripts(): void
    {
        if (!IncrementalRemoteSync::hasPending()) {
            return;
        }

        TplMng::getInstance()->render('incrementaladdon/parts/remote_sync_scripts');
    }

    /**
     * Return sub menus for current page
     *
     * @param SubMenuItem[] $subMenus sub menus list
     *
     * @return SubMenuItem[]
     */
    public function getBasicSubMenus($subMenus)
    {
        $subMenus[] = new SubMenuItem(self::L2_SLUG_BACKUPS, __('Backups', 'duplicator-pro'));
        $subMenus[] = new SubMenuItem(self::L2_SLUG_SETTINGS, __('Settings', 'duplicator-pro'), '', CapMng::CAP_CREATE);

        return $subMenus;
    }

    /**
     * Return slug default for parent menu slug
     *
     * @param string $slug   current default
     * @param string $parent parent for default
     *
     * @return string default slug
     */
    public function getSubMenuDefaults($slug, $parent)
    {
        switch ($parent) {
            case '':
                return self::L2_SLUG_BACKUPS;
            default:
                return $slug;
        }
    }

    /**
     * Return actions for current page
     *
     * @param PageAction[] $actions actions lists
     *
     * @return PageAction[]
     */
    public function pageActions($actions)
    {
        $actions[] = new PageAction(
            self::ACTION_START_DOWNLOAD,
            [
                PackagesPageActions::class,
                'startDownload',
            ],
            [$this->pageSlug]
        );

        $actions[] = new PageAction(
            self::ACTION_START_RESTORE,
            [
                PackagesPageActions::class,
                'startRestore',
            ],
            [$this->pageSlug]
        );

        $actions[] = new PageAction(
            self::ACTION_STOP_BUILD,
            [
                PackagesPageActions::class,
                'stopBuild',
            ],
            [$this->pageSlug]
        );

        $actions[] = new PageAction(
            self::ACTION_SAVE_TEMPLATE,
            [
                $this,
                'actionSaveTemplate',
            ],
            [
                $this->pageSlug,
                self::L2_SLUG_SETTINGS,
            ],
            '',
            CapMng::CAP_CREATE
        );

        return $actions;
    }

    /**
     * Save the incremental backup template from the Settings tab form
     *
     * The template row carries the archive filters through the core data
     * structures; the change-detection-only lists (tables and paths whose
     * changes are archived but never trigger a snapshot) are stored on the
     * incremental side, and only once the template row is safely saved.
     *
     * @return array<string, mixed>
     */
    public function actionSaveTemplate(): array
    {
        $result = [
            'errorMessage'   => '',
            'successMessage' => '',
        ];

        try {
            $template = IncBackupMng::getInstance()->getTemplate();
            if (!$template->setFromInput(SnapUtil::INPUT_REQUEST) || !$template->save()) {
                throw new Exception(__("Couldn't save the incremental backup template.", 'duplicator-pro'));
            }

            $input = SnapUtil::getInputFromType(SnapUtil::INPUT_REQUEST);
            IncrementalStateManager::setUnwatchedTables(
                self::splitListInput($input['_unwatched_tables'] ?? '', ',')
            );
            // A path listed twice with both behaviors ends up excluded
            IncrementalStateManager::setUnwatchedPaths(array_diff(
                self::splitListInput($input['_unwatched_paths'] ?? '', ';'),
                self::splitListInput($input['filter-paths'] ?? '', ';')
            ));

            $result['successMessage'] = __('Incremental backup template saved.', 'duplicator-pro');
        } catch (Exception $e) {
            $result['errorMessage'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Split a delimited form value into trimmed non-empty items
     *
     * @param mixed  $value     Raw input value
     * @param string $delimiter Item delimiter
     *
     * @return string[]
     */
    private static function splitListInput($value, string $delimiter): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode($delimiter, stripslashes($value)))));
    }

    /**
     * Test storage and turn the schedule off when Duplicator Cloud is disconnected
     *
     * A connected storage that is unusable keeps the schedule on, so runs resume
     * once it is usable again; the Backups tab explains the problem instead.
     *
     * @return void
     */
    protected function testStorage(): void
    {
        $incBackupMng = IncBackupMng::getInstance();
        $message      = '';

        if ($incBackupMng->testStorage($message) || $incBackupMng->isStorageConnected()) {
            return;
        }

        $incBackupMng->deactivate();
        TplMng::getInstance()->setGlobalValue('errorMessage', $message);
    }

    /**
     * Render page content
     *
     * @param string[] $currentLevelSlugs Current menu slugs
     * @param string   $innerPage         Current inner page, empty if not set
     *
     * @return void
     */
    public function renderContent($currentLevelSlugs, $innerPage): void
    {
        $this->testStorage();

        $pageData = new IncrementalPageData(IncBackupMng::getInstance());

        switch ($currentLevelSlugs[1]) {
            case self::L2_SLUG_SETTINGS:
                TplMng::getInstance()->render(
                    'incrementaladdon/incremental_template_page',
                    array_merge(
                        $pageData->getTemplateTabData(),
                        [
                            'saveTemplateActionKey' => self::ACTION_SAVE_TEMPLATE,
                            'settingsTabUrl'        => $this->getMenuLink(self::L2_SLUG_SETTINGS),
                        ]
                    )
                );
                break;
            case self::L2_SLUG_BACKUPS:
            default:
                TplMng::getInstance()->render(
                    'incrementaladdon/incremental_backups_page',
                    array_merge(
                        $pageData->getBackupsTabData(),
                        [
                            'stopBuildActionKey'     => self::ACTION_STOP_BUILD,
                            'startDownloadActionKey' => self::ACTION_START_DOWNLOAD,
                            'startRestoreActionKey'  => self::ACTION_START_RESTORE,
                            'settingsTabUrl'         => $this->getMenuLink(self::L2_SLUG_SETTINGS),
                            'listAllUrl'             => $this->getMenuLink(self::L2_SLUG_BACKUPS),
                            'listLocalUrl'           => $this->getMenuLink(
                                self::L2_SLUG_BACKUPS,
                                null,
                                [IncrementalPageData::LIST_FILTER_ARG => IncrementalPageData::LIST_FILTER_LOCAL]
                            ),
                        ]
                    )
                );
                break;
        }
    }
}
