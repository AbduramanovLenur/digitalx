<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models\ActivityLog;

use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalSchedule;
use Duplicator\Addons\ScheduleAddon\Models\ScheduleEntity;
use Duplicator\Core\CapMng;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Models\ActivityLog\AbstractLogEvent;

/**
 * Log event for incremental backup operations
 */
class LogEventIncrementalBackup extends AbstractLogEvent
{
    const ACTION_ACTIVATE        = 'activate';
    const ACTION_DEACTIVATE      = 'deactivate';
    const ACTION_SETTINGS_UPDATE = 'settings_update';
    const ACTION_SKIP            = 'skip';

    const SKIP_REASON_NO_CHANGES              = 'no_changes';
    const SKIP_REASON_CLOUD_BACKUP_PROCESSING = 'cloud_backup_processing';
    const SKIP_REASON_STORAGE_FULL            = 'storage_full';
    const SKIP_REASON_SIZE_LIMIT              = 'size_limit';

    /**
     * Class constructor
     *
     * @param string $action Event action
     */
    public function __construct(string $action)
    {
        $this->subType  = $action;
        $this->severity = self::SEVERITY_INFO;
        $this->title    = $this->generateTitle($action);
        $this->data     = ['action' => $action];
    }

    /**
     * Create and save an activation log event
     *
     * @return self
     */
    public static function createActivate(): self
    {
        $logEvent = new self(self::ACTION_ACTIVATE);
        $logEvent->setUserContext();
        $logEvent->save();
        return $logEvent;
    }

    /**
     * Create and save a deactivation log event
     *
     * @return self
     */
    public static function createDeactivate(): self
    {
        $logEvent = new self(self::ACTION_DEACTIVATE);
        $logEvent->setUserContext();
        $logEvent->save();
        return $logEvent;
    }

    /**
     * Create and save a settings update log event
     *
     * @param IncrementalSchedule $schedule   The updated schedule
     * @param int                 $maxBackups Number of backups the chain keeps
     *
     * @return self
     */
    public static function createSettingsUpdate(IncrementalSchedule $schedule, int $maxBackups): self
    {
        $logEvent = new self(self::ACTION_SETTINGS_UPDATE);
        $logEvent->setUserContext();
        $logEvent->data['scheduleRepeatType'] = $schedule->repeat_type;
        $logEvent->data['scheduleRunEvery']   = $schedule->run_every;
        $logEvent->data['scheduleDayOfMonth'] = $schedule->day_of_month;
        $logEvent->data['scheduleStartTime']  = sprintf(
            '%02d:%02d',
            $schedule->getStartTimePiece(0),
            $schedule->getStartTimePiece(1)
        );
        $logEvent->data['maxBackups']         = $maxBackups;
        $logEvent->save();
        return $logEvent;
    }

    /**
     * Create and save a skip log event
     *
     * @param IncrementalBackup  $package    The incremental backup package
     * @param string             $skipReason Why the backup was skipped (SKIP_REASON_* constant)
     * @param array<string, int> $skipData   Values the reason text reads, such as the sizes of a size-limit skip
     *
     * @return self
     */
    public static function createSkip(IncrementalBackup $package, string $skipReason, array $skipData = []): self
    {
        $logEvent                      = new self(self::ACTION_SKIP);
        $logEvent->data                = array_merge($logEvent->data, $skipData);
        $logEvent->data['packageId']   = $package->getId();
        $logEvent->data['packageName'] = $package->getName();
        $logEvent->data['skipReason']  = $skipReason;
        $logEvent->title               = $logEvent->generateTitle(self::ACTION_SKIP);
        $logEvent->save();
        return $logEvent;
    }

    /**
     * Return entity type identifier
     *
     * @return string
     */
    public static function getType(): string
    {
        return 'incremental_backup';
    }

    /**
     * Return entity type label
     *
     * @return string
     */
    public static function getTypeLabel(): string
    {
        return __('Incremental Backup', 'duplicator-pro');
    }

    /**
     * Return required capability for this log event
     *
     * @return string
     */
    public static function getCapability(): string
    {
        return CapMng::CAP_CREATE;
    }

    /**
     * Return short description
     *
     * @return string
     */
    public function getShortDescription(): string
    {
        $userDisplay = $this->data['user_display'] ?? '';

        switch ($this->subType) {
            case self::ACTION_ACTIVATE:
                return sprintf(__('Schedule enabled by %s', 'duplicator-pro'), $userDisplay);
            case self::ACTION_DEACTIVATE:
                return sprintf(__('Schedule disabled by %s', 'duplicator-pro'), $userDisplay);
            case self::ACTION_SETTINGS_UPDATE:
                return sprintf(__('Schedule settings updated by %s', 'duplicator-pro'), $userDisplay);
            case self::ACTION_SKIP:
                return $this->getSkipShortDescription();
            default:
                return __('Incremental backup operation', 'duplicator-pro');
        }
    }

    /**
     * Return object type label
     *
     * @return string
     */
    public function getObjectTypeLabel(): string
    {
        switch ($this->subType) {
            case self::ACTION_ACTIVATE:
                return __('Activation', 'duplicator-pro');
            case self::ACTION_DEACTIVATE:
                return __('Deactivation', 'duplicator-pro');
            case self::ACTION_SETTINGS_UPDATE:
                return __('Settings Update', 'duplicator-pro');
            case self::ACTION_SKIP:
                return __('Backup Skipped', 'duplicator-pro');
            default:
                return static::getTypeLabel();
        }
    }

    /**
     * Display detailed information in html format
     *
     * @return void
     */
    public function detailHtml(): void
    {
        if ($this->subType === self::ACTION_SKIP) {
            $this->detailHtmlSkip();
            return;
        }

        $this->detailHtmlUserAction();
    }

    /**
     * Render detail HTML for skip events
     *
     * @return void
     */
    private function detailHtmlSkip(): void
    {
        $packageName = $this->data['packageName'] ?? '';
        ?>
        <div class="dup-log-detail-meta">
            <div class="dup-log-type-wrapper">
                <strong><?php esc_html_e('Package:', 'duplicator-pro'); ?></strong>
                <span class="dup-log-type"><?php echo esc_html($packageName); ?></span>
            </div>
            <div class="dup-log-type-wrapper">
                <strong><?php esc_html_e('Reason:', 'duplicator-pro'); ?></strong>
                <span class="dup-log-type">
                    <?php echo esc_html($this->getSkipReasonText()); ?>
                </span>
            </div>
        </div>
        <?php
    }

    /**
     * Render detail HTML for user-initiated actions (activate, deactivate, settings_update)
     *
     * @return void
     */
    private function detailHtmlUserAction(): void
    {
        $userDisplay = $this->data['user_display'] ?? __('Unknown', 'duplicator-pro');
        $userRole    = $this->data['role'] ?? __('unknown', 'duplicator-pro');
        $ipAddress   = $this->data['ip_address'] ?? __('Unknown', 'duplicator-pro');
        ?>
        <div class="dup-log-detail-meta">
            <div class="dup-log-type-wrapper">
                <strong><?php esc_html_e('Action:', 'duplicator-pro'); ?></strong>
                <span class="dup-log-type"><?php echo esc_html($this->getObjectTypeLabel()); ?></span>
            </div>

            <div class="dup-log-type-wrapper">
                <strong><?php esc_html_e('Changed By:', 'duplicator-pro'); ?></strong>
                <span class="dup-log-type">
                    <?php echo esc_html($userDisplay); ?> (<?php echo esc_html($userRole); ?>)
                </span>
            </div>

            <div class="dup-log-type-wrapper">
                <strong><?php esc_html_e('IP Address:', 'duplicator-pro'); ?></strong>
                <span class="dup-log-type"><?php echo esc_html($ipAddress); ?></span>
            </div>

            <?php if ($this->subType === self::ACTION_SETTINGS_UPDATE) : ?>
                <div class="dup-log-type-wrapper">
                    <strong><?php esc_html_e('Schedule Frequency:', 'duplicator-pro'); ?></strong>
                    <span class="dup-log-type">
                        <?php echo esc_html($this->formatScheduleFrequency()); ?>
                    </span>
                </div>
                <div class="dup-log-type-wrapper">
                    <strong><?php esc_html_e('Start Time:', 'duplicator-pro'); ?></strong>
                    <span class="dup-log-type">
                        <?php echo esc_html($this->data['scheduleStartTime'] ?? ''); ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Set current user context in data
     *
     * @return void
     */
    private function setUserContext(): void
    {
        $currentUser = wp_get_current_user();

        $this->data['user_id']      = get_current_user_id();
        $this->data['user_display'] = $currentUser->display_name ?: $currentUser->user_login ?: 'system';
        $this->data['role']         = !empty($currentUser->roles) ? $currentUser->roles[0] : 'unknown';
        $this->data['ip_address']   = self::getClientIP();
        $this->data['screen']       = self::getCurrentScreenId();
    }

    /**
     * Format schedule frequency for display
     *
     * @return string
     */
    private function formatScheduleFrequency(): string
    {
        $repeatType = $this->data['scheduleRepeatType'] ?? ScheduleEntity::REPEAT_DAILY;
        $runEvery   = $this->data['scheduleRunEvery'] ?? 1;

        switch ($repeatType) {
            case ScheduleEntity::REPEAT_HOURLY:
                return sprintf(_n('Every %d hour', 'Every %d hours', $runEvery, 'duplicator-pro'), $runEvery);
            case ScheduleEntity::REPEAT_DAILY:
                return sprintf(_n('Every %d day', 'Every %d days', $runEvery, 'duplicator-pro'), $runEvery);
            case ScheduleEntity::REPEAT_WEEKLY:
                return __('Weekly', 'duplicator-pro');
            case ScheduleEntity::REPEAT_MONTHLY:
                $dayOfMonth = $this->data['scheduleDayOfMonth'] ?? 1;
                return sprintf(
                    _n('Every %1$d month (day %2$d)', 'Every %1$d months (day %2$d)', $runEvery, 'duplicator-pro'),
                    $runEvery,
                    $dayOfMonth
                );
            default:
                return __('Unknown', 'duplicator-pro');
        }
    }

    /**
     * Generate user-friendly title
     *
     * @param string $action Event action
     *
     * @return string
     */
    private function generateTitle(string $action): string
    {
        switch ($action) {
            case self::ACTION_ACTIVATE:
                return __('Incremental backup activated', 'duplicator-pro');
            case self::ACTION_DEACTIVATE:
                return __('Incremental backup deactivated', 'duplicator-pro');
            case self::ACTION_SETTINGS_UPDATE:
                return __('Incremental backup settings updated', 'duplicator-pro');
            case self::ACTION_SKIP:
                return $this->getSkipTitle();
            default:
                return __('Incremental backup operation', 'duplicator-pro');
        }
    }

    /**
     * Resolve the skip reason, defaulting to "no changes" for legacy rows
     * saved before the reason was recorded.
     *
     * @return string
     */
    private function getSkipReason(): string
    {
        return $this->data['skipReason'] ?? self::SKIP_REASON_NO_CHANGES;
    }

    /**
     * Map the skip reason to its title string.
     *
     * @return string
     */
    private function getSkipTitle(): string
    {
        switch ($this->getSkipReason()) {
            case self::SKIP_REASON_CLOUD_BACKUP_PROCESSING:
                return __('Incremental backup skipped: previous backup still in progress', 'duplicator-pro');
            case self::SKIP_REASON_STORAGE_FULL:
                return __('Incremental backup skipped: cloud storage is full', 'duplicator-pro');
            case self::SKIP_REASON_SIZE_LIMIT:
                return __('Incremental backup skipped: the site is too large', 'duplicator-pro');
            case self::SKIP_REASON_NO_CHANGES:
            default:
                return __('Incremental backup skipped: no changes detected', 'duplicator-pro');
        }
    }

    /**
     * Map the skip reason to its short-description string.
     *
     * @return string
     */
    private function getSkipShortDescription(): string
    {
        switch ($this->getSkipReason()) {
            case self::SKIP_REASON_CLOUD_BACKUP_PROCESSING:
                return __('A previous backup is still processing on Duplicator Cloud — backup skipped', 'duplicator-pro');
            case self::SKIP_REASON_STORAGE_FULL:
                return __('Not enough free space on Duplicator Cloud — backup skipped', 'duplicator-pro');
            case self::SKIP_REASON_SIZE_LIMIT:
                return __('The site is over the incremental backup size limit — backup skipped', 'duplicator-pro');
            case self::SKIP_REASON_NO_CHANGES:
            default:
                return __('No changes detected since last backup — backup skipped', 'duplicator-pro');
        }
    }

    /**
     * Map the skip reason to its detail-modal reason text.
     *
     * @return string
     */
    private function getSkipReasonText(): string
    {
        switch ($this->getSkipReason()) {
            case self::SKIP_REASON_CLOUD_BACKUP_PROCESSING:
                return __(
                    'A previous backup is still processing or queued on Duplicator Cloud. The new incremental backup was skipped to avoid overlapping backups.',
                    'duplicator-pro'
                );
            case self::SKIP_REASON_STORAGE_FULL:
                return __(
                    'Duplicator Cloud storage has no free space left for a new backup. Free up space or upgrade your storage plan, then run the backup again.',
                    'duplicator-pro'
                );
            case self::SKIP_REASON_SIZE_LIMIT:
                return $this->getSizeLimitReasonText();
            case self::SKIP_REASON_NO_CHANGES:
            default:
                return __('No file or database changes detected since the previous backup.', 'duplicator-pro');
        }
    }

    /**
     * Detail-modal reason text of a size-limit skip, with the sizes the skip recorded
     *
     * @return string
     */
    private function getSizeLimitReasonText(): string
    {
        return sprintf(
            /* translators: 1: site size, e.g. 12.5GB, 2: size limit, e.g. 9GB */
            __(
                'The site measures %1$s (files and database), over the %2$s limit for incremental backups on Duplicator Cloud.
                The backup was skipped, and every scheduled run is skipped until the site is under the limit. Contact support
                to raise the limit, exclude large folders or tables on the incremental Settings tab, or turn off the incremental schedule.',
                'duplicator-pro'
            ),
            SnapString::byteSize((int) $this->data['siteSize']),
            SnapString::byteSize((int) $this->data['maxSiteSize'])
        );
    }
}
