<?php

/**
 * Admin notices of the incremental backups
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Views;

use Duplicator\Addons\IncrementalAddon\Controllers\IncrementalBackupsPageController;
use Duplicator\Controllers\ActivityLogPageController;
use Duplicator\Core\CapMng;
use Duplicator\Core\Controllers\ControllersManager;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Models\Fix;
use Duplicator\Models\FixesEntity;
use Duplicator\Utils\Support\SupportToolkit;
use Duplicator\Views\AdminNotices;

/**
 * Registers and renders the admin notices of the incremental backups.
 *
 * The storage-full notice lives in the core fixes list, which core renders.
 * The size-limit notice stays on every Duplicator page until a user dismisses it.
 * Each new size-limit skip replaces its data and shows it again.
 */
final class IncrementalNotices
{
    /** @var string Fix key of the notice shown while storage-full skips happen */
    const FIX_KEY_STORAGE_FULL = 'incremental.storage_full';

    /** @var string WP option holding the data of the last size-limit skip, also the dismiss key (dupli_opt_ prefix: removed on uninstall) */
    const OPTION_KEY_SIZE_LIMIT = 'dupli_opt_incremental_size_limit_notice';

    /**
     * Register hooks
     *
     * @return void
     */
    public static function register(): void
    {
        add_filter('duplicator_admin_notices', [self::class, 'addNotices']);
        add_filter('duplicator_admin_notice_dismiss', [self::class, 'handleDismiss'], 10, 2);
    }

    /**
     * Register the notice explaining that incremental backups are being
     * skipped because the cloud storage is full, with the ways out.
     *
     * @param int $logId Activity Log id of the skip entry
     *
     * @return void
     */
    public static function showStorageFull(int $logId): void
    {
        $pageUrl = ControllersManager::getMenuLink(IncrementalBackupsPageController::INCREMENTAL_BACKUPS_SLUG);

        FixesEntity::getInstance()->add(
            Fix::notice(
                self::FIX_KEY_STORAGE_FULL,
                __(
                    'The incremental backup was skipped because Duplicator Cloud storage has no free space left.
                    Incremental backups will stay paused until space is available again.',
                    'duplicator-pro'
                ),
                [
                    __('Upgrade your Duplicator Cloud plan to get more storage space.', 'duplicator-pro'),
                    sprintf(
                        _x(
                            'Or free up space by resetting the backup chain on the %1$sIncremental Backups%2$s page:
                            all incremental backups on Duplicator Cloud are deleted and the next run starts a fresh chain.',
                            '1: open link tag, 2: close link tag',
                            'duplicator-pro'
                        ),
                        '<a href="' . esc_url($pageUrl) . '">',
                        '</a>'
                    ),
                ]
            )->setTitle(__('Incremental Backup Skipped', 'duplicator-pro'))
        );
        FixesEntity::getInstance()->setActivityLogId(self::FIX_KEY_STORAGE_FULL, $logId);
    }

    /**
     * Remove the storage-full notice once free space is available again
     *
     * @return void
     */
    public static function clearStorageFull(): void
    {
        FixesEntity::getInstance()->remove([self::FIX_KEY_STORAGE_FULL]);
    }

    /**
     * Show the size-limit notice for a new size-limit skip
     *
     * @param int $siteSize    Size of the site in bytes
     * @param int $maxSiteSize Size limit in bytes
     * @param int $logId       Activity Log id of the skip entry
     *
     * @return void
     */
    public static function showSizeLimit(int $siteSize, int $maxSiteSize, int $logId): void
    {
        update_option(
            self::OPTION_KEY_SIZE_LIMIT,
            [
                'siteSize'    => $siteSize,
                'maxSiteSize' => $maxSiteSize,
                'time'        => time(),
                'logId'       => $logId,
            ],
            false
        );
    }

    /**
     * Data of the skip the size-limit notice shows
     *
     * @return ?array{siteSize:int,maxSiteSize:int,time:int,logId:int} Null when there is no notice to show
     */
    public static function getSizeLimitData(): ?array
    {
        $data = get_option(self::OPTION_KEY_SIZE_LIMIT, null);
        if (!is_array($data)) {
            return null;
        }

        return [
            'siteSize'    => (int) ($data['siteSize'] ?? 0),
            'maxSiteSize' => (int) ($data['maxSiteSize'] ?? 0),
            'time'        => (int) ($data['time'] ?? 0),
            'logId'       => (int) ($data['logId'] ?? 0),
        ];
    }

    /**
     * Add the incremental notices to the admin notices
     *
     * @param callable[] $notices Admin notices
     *
     * @return callable[]
     */
    public static function addNotices(array $notices): array
    {
        $notices[] = [
            self::class,
            'renderSizeLimit',
        ];

        return $notices;
    }

    /**
     * Render the size-limit notice on Duplicator pages for users who can create backups
     *
     * @return void
     */
    public static function renderSizeLimit(): void
    {
        if (
            !ControllersManager::getInstance()->isDuplicatorPage() ||
            !CapMng::can(CapMng::CAP_CREATE, false) ||
            ($data = self::getSizeLimitData()) === null
        ) {
            return;
        }

        AdminNotices::displayGeneralAdminNotice(
            self::getSizeLimitMessage($data),
            AdminNotices::GEN_ERROR_NOTICE,
            true,
            [],
            ['data-to-dismiss' => self::OPTION_KEY_SIZE_LIMIT],
            true
        );
    }

    /**
     * Remove a dismissible incremental notice when a user dismisses it
     *
     * @param bool|null $result          Current result, null if not handled
     * @param string    $noticeToDismiss The notice key to dismiss
     *
     * @return bool|null
     */
    public static function handleDismiss($result, string $noticeToDismiss)
    {
        if ($noticeToDismiss !== self::OPTION_KEY_SIZE_LIMIT) {
            return $result;
        }

        if (!CapMng::can(CapMng::CAP_CREATE, false)) {
            return false;
        }

        delete_option(self::OPTION_KEY_SIZE_LIMIT);

        return true;
    }

    /**
     * HTML of the size-limit notice
     *
     * @param array{siteSize:int,maxSiteSize:int,time:int,logId:int} $data Data of the skip
     *
     * @return string
     */
    private static function getSizeLimitMessage(array $data): string
    {
        $sizeText = sprintf(
            /* translators: 1: date and time, 2: site size, e.g. 12.5GB, 3: size limit, e.g. 9GB */
            __(
                'On %1$s the site measured %2$s (files and database), which is over the %3$s limit for incremental backups
                on Duplicator Cloud, so the incremental backup was stopped.',
                'duplicator-pro'
            ),
            wp_date(get_option('date_format') . ' ' . get_option('time_format'), $data['time']),
            SnapString::byteSize($data['siteSize']),
            SnapString::byteSize($data['maxSiteSize'])
        );

        $scheduleText = sprintf(
            /* translators: 1: open link tag, 2: close link tag */
            __(
                'Turn off the incremental schedule on the %1$sIncremental Backups%2$s page. Otherwise it keeps running
                and stops every backup the same way until the site is under the limit.',
                'duplicator-pro'
            ),
            '<a href="' . esc_url(ControllersManager::getMenuLink(IncrementalBackupsPageController::INCREMENTAL_BACKUPS_SLUG)) . '">',
            '</a>'
        );

        $settingsUrl = ControllersManager::getMenuLink(
            IncrementalBackupsPageController::INCREMENTAL_BACKUPS_SLUG,
            IncrementalBackupsPageController::L2_SLUG_SETTINGS
        );
        $actionsText = sprintf(
            /* translators: 1: open support link tag, 2: close link tag, 3: open settings link tag, 4: close link tag */
            __(
                '%1$sContact support%2$s so we can raise the limit for your site. You can also exclude large folders or
                database tables on the %3$sincremental Settings tab%4$s to bring the site under the limit.',
                'duplicator-pro'
            ),
            '<a href="' . esc_url(SupportToolkit::getSupportUrl()) . '" target="_blank">',
            '</a>',
            '<a href="' . esc_url($settingsUrl) . '">',
            '</a>'
        );

        $linkTags = [
            'a' => [
                'href'   => [],
                'target' => [],
            ],
        ];

        $html = '<p><strong>' . esc_html__('Incremental backup stopped: the site is too large', 'duplicator-pro') . '</strong></p>' .
            '<p>' . esc_html($sizeText) . '</p>' .
            '<p>' . wp_kses($scheduleText, $linkTags) . '</p>' .
            '<p>' . wp_kses($actionsText, $linkTags) . '</p>';

        if ($data['logId'] > 0) {
            $html .= '<p><a href="' . esc_url(ActivityLogPageController::getOpenLogUrl($data['logId'])) . '">' .
                esc_html__('View in Activity Log', 'duplicator-pro') . '</a></p>';
        }

        return $html;
    }
}
