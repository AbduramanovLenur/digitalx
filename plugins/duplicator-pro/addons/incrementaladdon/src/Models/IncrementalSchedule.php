<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Utils\Logging\DupLog;
use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\IncrementalBackupService;
use Duplicator\Addons\IncrementalAddon\Models\ActivityLog\LogEventIncrementalBackup;
use Duplicator\Addons\ScheduleAddon\Models\ScheduleEntity;
use Duplicator\Core\CapMng;
use Duplicator\Core\Models\Api\ApiAction;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Models\Api\EntityApi;
use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\ClientSideKick;
use Duplicator\Package\PackageExecutionInfo;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Exception;

/**
 * Incremental Schedule for incremental backups
 * This class extends the ScheduleEntity class and is used to schedule incremental backups
 */
class IncrementalSchedule extends ScheduleEntity
{
    /**
     * Run status for a build intentionally skipped by the incremental state manager.
     * Only incremental schedules can record this status; the core entity knows success/failure only.
     */
    const RUN_STATUS_SKIPPED = 2;

    /**
     * Request field carrying the hourly cadence, shared with the core hourly repeat form
     */
    const INPUT_RUN_EVERY_HOURS = '_run_every_hours';

    /**
     * Lowest selectable interval, in hours
     */
    const MIN_RUN_EVERY_HOURS = 1;

    /**
     * Highest selectable interval, in hours
     */
    const MAX_RUN_EVERY_HOURS = 24;

    /**
     * Epoch seconds when the schedule was last activated; 0 = never activated.
     * Anchors the hourly/daily next-run math so each site spreads across the clock.
     *
     * @var int
     */
    public $activated_at = 0;

    /**
     * Entity type
     *
     * @return string
     */
    public static function getType(): string
    {
        return 'IncrementalSchedule';
    }

    /**
     * @return string
     */
    public static function apiSlug(): string
    {
        return 'incremental';
    }

    /**
     * @return array{singular:string,plural:string}
     */
    public static function apiLabels(): array
    {
        return [
            'singular' => __('Incremental Backup Schedule', 'duplicator-pro'),
            'plural'   => __('Incremental Backups', 'duplicator-pro'),
        ];
    }

    /**
     * @return string
     */
    public static function apiCapability(): string
    {
        return CapMng::CAP_CREATE;
    }

    /**
     * Changing the settings needs a license that includes incremental backups, as on the incremental page.
     * Enabling and running check it themselves.
     *
     * @param string $operation An EntityApi::OP_* value or an action name
     *
     * @return ?string
     */
    public static function apiUnavailableReason(string $operation): ?string
    {
        $licenseMessage = null;
        if ($operation === EntityApi::OP_UPDATE && IncBackupMng::isLicenseBlocked($licenseMessage)) {
            return $licenseMessage;
        }
        return null;
    }

    /**
     * @return ApiField[]
     */
    public static function apiFields(): array
    {
        return [
            (new ApiField('interval_hours', ApiField::TYPE_INTEGER, 'Hours between two incremental backups.'))
                ->range(self::MIN_RUN_EVERY_HOURS, self::MAX_RUN_EVERY_HOURS),
            (new ApiField(
                'max_backups',
                ApiField::TYPE_INTEGER,
                'Number of snapshots Duplicator Cloud keeps. Lowering it removes the oldest ones the next time retention runs.'
            ))
                ->range(IncrementalStorage::MIN_MAX_BACKUPS)
                ->destructive(),
            (new ApiField('active', ApiField::TYPE_BOOLEAN, 'Whether incremental backups run on their schedule; change it with enable and disable.'))
                ->readOnly(),
            (new ApiField('next_run_time', ApiField::TYPE_STRING, 'Next run as an ISO 8601 UTC date; empty while incremental backups are off.'))
                ->readOnly(),
            (new ApiField('last_run_time', ApiField::TYPE_STRING, 'Last run as an ISO 8601 UTC date; empty when incremental backups never ran.'))
                ->readOnly(),
            (new ApiField(
                'last_run_status',
                ApiField::TYPE_STRING,
                'Result of the last run; a skipped run backed up nothing, for example because nothing changed.'
            ))
                ->readOnly()
                ->enum([
                    'success',
                    'failure',
                    'skipped',
                    'never',
                ]),
        ];
    }

    /**
     * Duplicator creates the single incremental schedule
     *
     * @return bool
     */
    public static function apiCanCreate(): bool
    {
        return false;
    }

    /**
     * The incremental page and the runner need the schedule
     *
     * @return bool
     */
    public static function apiCanDelete(): bool
    {
        return false;
    }

    /**
     * Duplicator keeps a single incremental schedule
     *
     * @return bool
     */
    public static function apiCanCopy(): bool
    {
        return false;
    }

    /**
     * @return string
     */
    public static function apiActionsSummary(): string
    {
        return __('<b>Run</b> an incremental backup now, <b>activate</b> or <b>deactivate</b> incremental backups.', 'duplicator-pro');
    }

    /**
     * @return string
     */
    public static function apiWriteNotice(): string
    {
        return __(
            'Duplicator creates the one incremental backup schedule, which can\'t be deleted. Turn it on and off with enable and disable.',
            'duplicator-pro'
        );
    }

    /**
     * @return ApiAction[]
     */
    public static function apiActions(): array
    {
        return [
            new ApiAction(
                'enable',
                __('Enable Incremental Backups', 'duplicator-pro'),
                __('Activate incremental backups: Duplicator then backs up the site changes to Duplicator Cloud on the schedule.', 'duplicator-pro'),
                static function (): array {
                    $service = new IncrementalBackupService(IncBackupMng::getInstance());
                    return ['message' => $service->enable()];
                }
            ),
            new ApiAction(
                'disable',
                __('Disable Incremental Backups', 'duplicator-pro'),
                SnapString::oneLine(__(
                    'Deactivate incremental backups: they stop running until they are activated again.
                    The backups already on Duplicator Cloud are kept.',
                    'duplicator-pro'
                )),
                static function (): array {
                    $service = new IncrementalBackupService(IncBackupMng::getInstance());
                    return ['message' => $service->disable()];
                }
            ),
            new ApiAction(
                'run',
                __('Run Incremental Backup', 'duplicator-pro'),
                __('Start a backup of the site changes now. Retention may then remove the oldest snapshots.', 'duplicator-pro'),
                static fn(): array => self::apiRunNow(),
                [
                    'backup_id' => [
                        'type'        => 'integer',
                        'description' => 'Id of the new snapshot. Pass it as id to backup-get to track progress.',
                    ],
                ]
            ),
        ];
    }

    /**
     * The interval and the number of backups to keep, then the schedule state
     *
     * @return array<string,mixed>
     */
    protected function toArray(): array
    {
        return [
            'interval_hours' => $this->getRunEveryHours(),
            'max_backups'    => StoragesUtil::getUniqueStorage(IncrementalStorage::class)->getMaxPackages(),
        ] + parent::toArray();
    }

    /**
     * Why the API can't start an incremental backup on this server: it starts backups only from an admin page load
     *
     * @return ?EntityApiException The refusal, null when the server runs backups in the background
     */
    public static function apiKickoffRefusal(): ?EntityApiException
    {
        if (!ClientSideKick::isClientSideKickoffMode()) {
            return null;
        }
        return new EntityApiException(
            EntityApiException::CODE_UNAVAILABLE,
            __(
                'This server cannot run backups in the background. Start the incremental backup from the Duplicator admin pages instead.',
                'duplicator-pro'
            )
        );
    }

    /**
     * Start an incremental backup now, refused on servers that start backups only from an admin page load
     *
     * @return array{backup_id:int,message:string}
     */
    private static function apiRunNow(): array
    {
        $refusal = self::apiKickoffRefusal();
        if ($refusal !== null) {
            throw $refusal;
        }
        $backupId = IncBackupMng::getInstance()->runNow();

        return [
            'backup_id' => $backupId,
            /* translators: %d: backup id */
            'message'   => sprintf(__('Incremental backup %d started.', 'duplicator-pro'), $backupId),
        ];
    }

    /**
     * Return the label for the last run status, adding the skipped state.
     *
     * @return string
     */
    protected function getLastRunStatusLabel(): string
    {
        if ($this->last_run_status == self::RUN_STATUS_SKIPPED) {
            return __('Skipped', 'duplicator-pro');
        }

        return parent::getLastRunStatusLabel();
    }

    /**
     * Return the name of the last run status, adding the skipped state.
     *
     * @return string success, failure, skipped or never
     */
    protected function getLastRunStatusName(): string
    {
        if ($this->last_run_time > 0 && $this->last_run_status == self::RUN_STATUS_SKIPPED) {
            return 'skipped';
        }

        return parent::getLastRunStatusName();
    }

    /**
     * Constructor for IncrementalSchedule
     */
    public function __construct()
    {
        parent::__construct();
        $this->active      = false;
        $this->name        = __('Incremental Backup Schedule', 'duplicator-pro');
        $this->repeat_type = ScheduleEntity::REPEAT_HOURLY;
        $this->run_every   = self::MIN_RUN_EVERY_HOURS;
    }

    /**
     * Interval in hours to preselect in the UI.
     *
     * Schedules stored with a non-hourly cadence (weekly was the core default before the
     * incremental UI became hours-only) fall back to the shortest interval.
     *
     * @return int
     */
    public function getRunEveryHours(): int
    {
        if ($this->repeat_type !== ScheduleEntity::REPEAT_HOURLY) {
            return self::MIN_RUN_EVERY_HOURS;
        }

        return self::clampRunEveryHours($this->run_every);
    }

    /**
     * Clamp an interval to the selectable hour range
     *
     * @param int $hours Requested interval in hours
     *
     * @return int
     */
    public static function clampRunEveryHours(int $hours): int
    {
        return max(self::MIN_RUN_EVERY_HOURS, min(self::MAX_RUN_EVERY_HOURS, $hours));
    }

    /**
     * Skip the tick while incremental work is blocked (AutoTune session, running
     * build, pending cancellation or the cloud still processing the last
     * incremental backup) or the storage cannot be used (e.g. an inactive
     * license). Core schedules queue their Backup in that situation;
     * queuing an hourly incremental would pile Backups up, so the run is deferred
     * instead — nothing is inserted and the next-run time is left untouched, so
     * the first unblocked tick runs it.
     *
     * @return void
     */
    public function process(): void
    {
        $blockMessage = null;
        if (
            $this->isDueToRun() &&
            (IncBackupMng::isIncrementalBackupBlocked($blockMessage) || !IncBackupMng::getInstance()->testStorage($blockMessage))
        ) {
            DupLog::trace('Incremental schedule run deferred: ' . $blockMessage);
            return;
        }

        parent::process();
    }

    /**
     * Whether the schedule would fire on this tick
     *
     * @return bool
     */
    private function isDueToRun(): bool
    {
        return $this->active && $this->next_run_time != -1 && $this->next_run_time <= time();
    }

    /**
     * Set active state, capturing the activation moment so anchored cadences fire relative to it.
     *
     * @param bool $active Active state
     *
     * @return void
     */
    public function setActive(bool $active): void
    {
        $wasActive = $this->active;

        // Anchor before parent::setActive(), which computes next_run_time from it.
        if ($active === true && $wasActive === false) {
            $this->activated_at = time();
        }

        parent::setActive($active);

        // Parent refuses activation when the storage is invalid; don't leave a stale anchor behind.
        if ($active === true && $wasActive === false && $this->active === false) {
            $this->activated_at = 0;
        }
    }

    /**
     * Set template and storage
     *
     * @param int $templateId Template ID
     * @param int $storageId  Storage ID
     *
     * @return void
     */
    public function setTemplateAndStorage(int $templateId, int $storageId): void
    {
        $this->template_id = $templateId;
        $this->storage_ids = [$storageId];
    }

    /**
     * Set data from query input
     *
     * The incremental page posts the hourly interval and, when it changed, the number of backups to keep.
     * Without an interval the stored one is kept, so saving always normalizes the schedule to hourly.
     *
     * @param int $type One of INPUT_GET, INPUT_POST, INPUT_COOKIE, INPUT_SERVER, or INPUT_ENV, SnapUtil::INPUT_REQUEST
     *
     * @return bool true on success or false on failure
     */
    public function setFromInput($type): bool
    {
        $input  = SnapUtil::getInputFromType($type);
        $values = ['interval_hours' => SnapUtil::sanitizeIntInput($type, self::INPUT_RUN_EVERY_HOURS, $this->getRunEveryHours())];
        if (isset($input[IncrementalStorage::INPUT_MAX_BACKUPS])) {
            $values['max_backups'] = SnapUtil::sanitizeInt($input[IncrementalStorage::INPUT_MAX_BACKUPS]);
        }

        $this->setFromArray($values);

        return true;
    }

    /**
     * Set the interval and the number of backups to keep with the rules shared by the incremental page and the
     * entity API, and record the change in the activity log. Refused while incremental work is blocked;
     * an interval makes the schedule hourly.
     *
     * @param array<string,mixed> $values Values by field name
     *
     * @return void
     */
    protected function setFromArray(array $values): void
    {
        $blockMessage = null;
        if (IncBackupMng::isIncrementalBackupBlocked($blockMessage)) {
            throw new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
        }

        $storage = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
        if (array_key_exists('max_backups', $values)) {
            // Retention lives on the hidden storage, which the callers don't save
            $storage->setMaxBackups((int) $values['max_backups']);
            if (!$storage->save()) {
                throw new Exception(__('Is not possible to update the storage settings', 'duplicator-pro'));
            }
        }
        if (array_key_exists('interval_hours', $values)) {
            $this->repeat_type = ScheduleEntity::REPEAT_HOURLY;
            $this->run_every   = self::clampRunEveryHours((int) $values['interval_hours']);
            DupLog::trace("Incremental schedule: run every {$this->run_every} hours");
        }

        $this->updateCronSchedule();
        LogEventIncrementalBackup::createSettingsUpdate($this, $storage->getMaxPackages());
    }

    /**
     * Return the next run time in UTC, anchored to the activation moment for hourly/daily cadences.
     *
     * Anchoring "every X hours/days since activation" spreads load because each site activates at a
     * different wall-clock moment. Weekly/monthly keep the parent's calendar-anchored (cron) behavior.
     *
     * @return int<-1, max> Next run time in UTC or -1 if inactive
     */
    protected function generateNextRunTime(): int
    {
        if (!$this->active) {
            return -1;
        }

        $runEvery = max(1, $this->run_every);
        switch ($this->repeat_type) {
            case ScheduleEntity::REPEAT_HOURLY:
                $interval = $runEvery * HOUR_IN_SECONDS;
                break;
            case ScheduleEntity::REPEAT_DAILY:
                $interval = $runEvery * DAY_IN_SECONDS;
                break;
            default:
                return parent::generateNextRunTime();
        }

        // Lazy anchor: rows active before this feature, or any path that bypassed setActive().
        if ($this->activated_at <= 0) {
            $this->activated_at = time();
        }

        // Next grid point strictly after now: on-grid now advances one interval (no immediate re-fire),
        // a dormant site runs once then re-aligns (no burst, no drift). Pure UTC epoch math.
        $elapsed = max(0, time() - $this->activated_at);

        return $this->activated_at + (intdiv($elapsed, $interval) + 1) * $interval;
    }

    /**
     * Get schedule template object or false if don't exists
     *
     * @return false|IncrementalTemplate
     */
    public function getTemplate()
    {
        if ($this->template_id > 0) {
            $template = IncrementalTemplate::getById($this->template_id);
        } else {
            $template = null;
        }

        if (!$template instanceof IncrementalTemplate) {
            return false;
        }

        return $template;
    }

    /**
     * Get new package
     *
     * @param bool $_runNow Whether the schedule was triggered via Run Now
     *
     * @return IncrementalBackup
     */
    protected function getNewPackage(bool $_runNow = false): IncrementalBackup
    {
        return new IncrementalBackup(
            $this->storage_ids,
            $this->getTemplate(),
            new PackageExecutionInfo(IncrementalBackup::EXECUTION_TYPE_INCREMENTAL, $this->name)
        );
    }
}
