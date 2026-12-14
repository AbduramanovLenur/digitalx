<?php

/**
 * Schedule entity
 */

declare(strict_types=1);

namespace Duplicator\Addons\ScheduleAddon\Models;

use DateTime;
use Duplicator\Addons\ScheduleAddon\Core\CapSchedule;
use Duplicator\Addons\ScheduleAddon\Core\LicenseSchedule;
use Duplicator\Addons\ScheduleAddon\Models\ActivityLog\LogEventSchedule;
use Duplicator\Addons\ScheduleAddon\Package\SchedulePackageHandler;
use Duplicator\Addons\ScheduleAddon\ScheduleProcessor;
use Duplicator\Core\Models\Api\AbstractApiEntity;
use Duplicator\Core\Models\Api\ApiAction;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Models\Api\EntityApi;
use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Core\Models\TraitGenericModelList;
use Duplicator\Core\Models\UpdateFromInputInterface;
use Duplicator\Core\Views\TplMng;
use Duplicator\Libs\Snap\SnapLog;
use Duplicator\Utils\Lock\LockUtil;
use Duplicator\Utils\Logging\DupLog;
use Duplicator\Libs\Snap\SnapUtil;
use Duplicator\Libs\Snap\SnapWP;
use Duplicator\Models\Fix;
use Duplicator\Models\FixesEntity;
use Duplicator\Models\GlobalEntity;
use Duplicator\Models\Storages\AbstractStorageEntity;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Models\TemplateEntity;
use Duplicator\Package\ClientSideKick;
use Duplicator\Package\DupPackage;
use Duplicator\Package\PackageExecutionInfo;
use Duplicator\Package\PackageUtils;
use Duplicator\Package\Runner;
use Duplicator\Utils\Settings\ModelMigrateSettingsInterface;
use Exception;
use ReflectionClass;
use Throwable;
use VendorDuplicator\Amk\JsonSerialize\JsonSerialize;
use VendorDuplicator\Cron\CronExpression;

/**
 * Schedule entity
 */
class ScheduleEntity extends AbstractApiEntity implements UpdateFromInputInterface, ModelMigrateSettingsInterface
{
    use TraitGenericModelList;

    const RUN_STATUS_SUCCESS = 0;
    const RUN_STATUS_FAILURE = 1;

    /**
     * Execution types assigned to packages created by a schedule. Values
     * match the historical telemetry execution_type strings.
     */
    const EXECUTION_TYPE_SCHEDULED = 'scheduled';
    const EXECUTION_TYPE_RUN_NOW   = 'run_now';

    const API_ACTION_ENABLE  = 'enable';
    const API_ACTION_DISABLE = 'disable';

    const REPEAT_DAILY   = 0;
    const REPEAT_WEEKLY  = 1;
    const REPEAT_MONTHLY = 2;
    const REPEAT_HOURLY  = 3;

    const DAY_MONDAY    = 0b0000001;
    const DAY_TUESDAY   = 0b0000010;
    const DAY_WEDNESDAY = 0b0000100;
    const DAY_THURSDAY  = 0b0001000;
    const DAY_FRIDAY    = 0b0010000;
    const DAY_SATURDAY  = 0b0100000;
    const DAY_SUNDAY    = 0b1000000;

    /** @var int[] Intervals in hours an hourly schedule can run every */
    const HOURLY_INTERVALS = [
        1,
        2,
        4,
        6,
        12,
    ];

    const MAX_RUN_EVERY_DAYS   = 29;
    const MAX_RUN_EVERY_MONTHS = 12;

    /** @var array<int,string> Stable untranslated names of the repeat types, used by the entity API and telemetry */
    const REPEAT_NAMES = [
        self::REPEAT_HOURLY  => 'hourly',
        self::REPEAT_DAILY   => 'daily',
        self::REPEAT_WEEKLY  => 'weekly',
        self::REPEAT_MONTHLY => 'monthly',
    ];

    /** @var array<string,int> Week day bits by their stable name, used by the admin form and the entity API */
    const WEEK_DAYS = [
        'mon' => self::DAY_MONDAY,
        'tue' => self::DAY_TUESDAY,
        'wed' => self::DAY_WEDNESDAY,
        'thu' => self::DAY_THURSDAY,
        'fri' => self::DAY_FRIDAY,
        'sat' => self::DAY_SATURDAY,
        'sun' => self::DAY_SUNDAY,
    ];

    /** @var string */
    public $name = '';
    /** @var int<-1, max> */
    public $template_id = -1;
    /** @var int<-1, max> */
    protected $start_ticks = 0;
    /** @var int<0, 3> */
    public $repeat_type = self::REPEAT_WEEKLY;
    /** @var bool */
    protected $active = false;
    /** @var int<-1, max> */
    public $next_run_time = -1;
    /** @var int<1, max> */
    public $run_every = 1;
    /** @var int<0, max> bitmask 0 */
    public $weekly_days = 0;
    /** @var int<1, max> */
    public $day_of_month = 1;
    /** @var string */
    public $cron_string = '';
    /** @var int<-1, max> */
    public $last_run_time = -1;
    /** @var int */
    public $last_run_status = self::RUN_STATUS_FAILURE;
    /** @var int<0, max> */
    public $times_run = 0;
    /** @var int[] */
    public $storage_ids = [];

    /** @var array<string, array{local: bool, remote: bool}> Storage locality by storage-ids key; static so it is never persisted */
    private static $storageLocalityCache = [];

    /**
     * Class contructor
     */
    public function __construct()
    {
        $this->name        = __('New Schedule', 'duplicator-pro');
        $this->storage_ids = [StoragesUtil::getDefaultStorageId()];
        $this->updateCronSchedule();
    }

    /**
     * Entity type
     *
     * @return string
     */
    public static function getType(): string
    {
        return 'Schedule_Entity';
    }

    /**
     * @return string
     */
    public static function apiSlug(): string
    {
        return 'schedule';
    }

    /**
     * @return array{singular:string,plural:string}
     */
    public static function apiLabels(): array
    {
        return [
            'singular' => __('Schedule', 'duplicator-pro'),
            'plural'   => __('Schedules', 'duplicator-pro'),
        ];
    }

    /**
     * @return string
     */
    public static function apiCapability(): string
    {
        return CapSchedule::CAP_SCHEDULE;
    }

    /**
     * Schedules are created and changed only with a license that includes them
     *
     * @param string $operation An EntityApi::OP_* value or an action name
     *
     * @return ?string
     */
    public static function apiUnavailableReason(string $operation): ?string
    {
        $writes = [
            EntityApi::OP_CREATE,
            EntityApi::OP_UPDATE,
            EntityApi::OP_COPY,
            self::API_ACTION_ENABLE,
            self::API_ACTION_DISABLE,
        ];
        if (in_array($operation, $writes, true) && !LicenseSchedule::can()) {
            return __('Your Duplicator license does not include scheduled backups.', 'duplicator-pro');
        }
        return null;
    }

    /**
     * @return ApiField[]
     */
    public static function apiFields(): array
    {
        $runEvery = sprintf(
            'Run every N hours, days or months, following repeat; ignored by weekly schedules. Hourly accepts %1$s, daily 1 to %2$d, monthly 1 to %3$d.',
            implode(', ', self::HOURLY_INTERVALS),
            self::MAX_RUN_EVERY_DAYS,
            self::MAX_RUN_EVERY_MONTHS
        );

        return [
            (new ApiField('name', ApiField::TYPE_STRING, 'Schedule name.'))
                ->requiredOnCreate(),
            new ApiField(
                'template_id',
                ApiField::TYPE_INTEGER,
                'Id of the Backup template the schedule builds with; the default template when creating.'
            ),
            new ApiField(
                'storage_ids',
                ApiField::TYPE_INTEGER_LIST,
                'Ids of the storages the backups are sent to; the default local storage when creating.'
            ),
            (new ApiField('repeat', ApiField::TYPE_STRING, 'How often the schedule runs; daily when creating.'))
                ->enum(array_values(self::REPEAT_NAMES)),
            (new ApiField('run_every', ApiField::TYPE_INTEGER, $runEvery))
                ->range(1),
            (new ApiField('days', ApiField::TYPE_STRING_LIST, 'Week days a weekly schedule runs on; weekly schedules need at least one.'))
                ->enum(array_keys(self::WEEK_DAYS)),
            (new ApiField('day_of_month', ApiField::TYPE_INTEGER, 'Day of the month a monthly schedule runs on.'))
                ->range(1, 31),
            new ApiField(
                'start_time',
                ApiField::TYPE_STRING,
                'Time the schedule runs at, HH:MM in 24-hour format and in the site timezone; hourly schedules use only the minutes.'
            ),
            new ApiField(
                'active',
                ApiField::TYPE_BOOLEAN,
                'Whether the schedule runs; inactive when creating. A schedule with a storage that is not valid stays inactive.'
            ),
            (new ApiField('next_run_time', ApiField::TYPE_STRING, 'Next run as an ISO 8601 UTC date; empty while the schedule is inactive.'))
                ->readOnly(),
            (new ApiField('last_run_time', ApiField::TYPE_STRING, 'Last run as an ISO 8601 UTC date; empty when the schedule never ran.'))
                ->readOnly(),
            (new ApiField('last_run_status', ApiField::TYPE_STRING, 'Result of the last run.'))
                ->readOnly()
                ->enum([
                    'success',
                    'failure',
                    'never',
                ]),
            (new ApiField('times_run', ApiField::TYPE_INTEGER, 'Number of times the schedule ran.'))
                ->readOnly(),
            (new ApiField(
                'inactive_reason',
                ApiField::TYPE_STRING,
                'Why the schedule can\'t be active, such as a storage that is not connected; empty when nothing prevents it.'
            ))
                ->readOnly(),
        ];
    }

    /**
     * @return string
     */
    public static function apiActionsSummary(): string
    {
        return __('<b>Run</b> a schedule now, <b>activate</b> or <b>deactivate</b> it.', 'duplicator-pro');
    }

    /**
     * @return ApiAction[]
     */
    public static function apiActions(): array
    {
        $activeSchema = [
            'active' => [
                'type'        => 'boolean',
                'description' => 'Whether the schedule is active now.',
            ],
        ];
        return [
            new ApiAction(
                'run',
                __('Run Schedule', 'duplicator-pro'),
                __(
                    'Start a backup from the schedule now. As with any backup, retention on its storages may then replace the oldest backups.',
                    'duplicator-pro'
                ),
                static fn(self $schedule): array => $schedule->apiRun(),
                [
                    'backup_id' => [
                        'type'        => 'integer',
                        'description' => 'Id of the new backup. Pass it as id to backup-get to track progress.',
                    ],
                ],
                false
            ),
            new ApiAction(
                self::API_ACTION_ENABLE,
                __('Enable Schedule', 'duplicator-pro'),
                __(
                    'Activate the schedule so it runs at its times; one with a storage that is not ready stays inactive and says why.',
                    'duplicator-pro'
                ),
                static fn(self $schedule): array => $schedule->apiSetActive(true),
                $activeSchema
            ),
            new ApiAction(
                self::API_ACTION_DISABLE,
                __('Disable Schedule', 'duplicator-pro'),
                __('Deactivate the schedule: it stops running until it is activated again.', 'duplicator-pro'),
                static fn(self $schedule): array => $schedule->apiSetActive(false),
                $activeSchema
            ),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    protected function toArray(): array
    {
        return [
            'name'            => $this->name,
            'template_id'     => $this->template_id,
            'storage_ids'     => $this->storage_ids,
            'repeat'          => self::REPEAT_NAMES[$this->repeat_type],
            'run_every'       => $this->run_every,
            'days'            => array_values(array_filter(array_keys(self::WEEK_DAYS), [$this, 'isDaySet'])),
            'day_of_month'    => $this->day_of_month,
            'start_time'      => sprintf('%02d:%02d', $this->getStartTimePiece(0), $this->getStartTimePiece(1)),
            'active'          => $this->isActive(),
            'next_run_time'   => ($this->next_run_time > 0 ? gmdate(DATE_ATOM, $this->next_run_time) : ''),
            'last_run_time'   => ($this->last_run_time > 0 ? gmdate(DATE_ATOM, $this->last_run_time) : ''),
            'last_run_status' => $this->getLastRunStatusName(),
            'times_run'       => $this->times_run,
            'inactive_reason' => $this->getInactiveReason(),
        ];
    }

    /**
     * Set the passed values with the schedule rules, shared by the schedule form and the entity API, then refresh
     * the cron schedule. A new schedule takes the default template and a daily repeat when they are not passed.
     *
     * @param array<string,mixed> $values Values by field name
     *
     * @return void
     */
    protected function setFromArray(array $values): void
    {
        if ($this->getId() < 0) {
            $values += [
                'template_id' => self::getDefaultTemplateId(),
                'repeat'      => self::REPEAT_NAMES[self::REPEAT_DAILY],
            ];
        }

        if (array_key_exists('name', $values)) {
            $this->name = SnapUtil::sanitizeNSCharsNewlineTrim((string) $values['name']);
        }
        if (array_key_exists('template_id', $values)) {
            $this->template_id = (int) $values['template_id'];
        }
        if (array_key_exists('storage_ids', $values)) {
            $this->setStorageIds(array_map('intval', (array) $values['storage_ids']));
        }
        if (array_key_exists('repeat', $values)) {
            $this->setRepeat((string) $values['repeat']);
        }
        if (array_key_exists('run_every', $values)) {
            $this->run_every = (int) $values['run_every'];
        }
        if (array_key_exists('days', $values)) {
            $this->setWeekdaysFromRequest(['weekday' => array_values((array) $values['days'])]);
        }
        if (array_key_exists('day_of_month', $values)) {
            $this->day_of_month = (int) $values['day_of_month'];
        }
        if (array_key_exists('start_time', $values)) {
            $this->setStartTime((string) $values['start_time']);
        }
        if (array_key_exists('active', $values)) {
            $this->setActiveChecked((bool) $values['active']);
        }

        $this->validate();
        $this->updateCronSchedule();
    }

    /**
     * @return int Id of the default template, -1 when there is none
     */
    private static function getDefaultTemplateId(): int
    {
        $template = TemplateEntity::getDefaultTemplate();
        return ($template === null ? -1 : $template->getId());
    }

    /**
     * Set the storages, refusing an empty list and the storages the entity API hides
     *
     * @param int[] $storageIds Storage ids
     *
     * @return void
     */
    private function setStorageIds(array $storageIds): void
    {
        if (count($storageIds) === 0) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                __('A schedule needs at least one storage.', 'duplicator-pro')
            );
        }
        foreach ($storageIds as $storageId) {
            $storage = AbstractStorageEntity::getById($storageId);
            if ($storage === false || !AbstractStorageEntity::apiExposes($storage)) {
                throw new EntityApiException(
                    EntityApiException::CODE_INVALID_ARGUMENT,
                    sprintf(__('No storage exists with id %d.', 'duplicator-pro'), $storageId)
                );
            }
        }
        $this->storage_ids = $storageIds;
    }

    /**
     * Set the repeat type, refusing hourly schedules the license does not include
     *
     * @param string $repeat One of REPEAT_NAMES
     *
     * @return void
     */
    private function setRepeat(string $repeat): void
    {
        $repeatType = array_search($repeat, self::REPEAT_NAMES, true);
        if ($repeatType === false) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                sprintf(__('repeat must be one of: %s.', 'duplicator-pro'), implode(', ', self::REPEAT_NAMES))
            );
        }
        if ($repeatType === self::REPEAT_HOURLY && !LicenseSchedule::canHourly()) {
            throw new EntityApiException(
                EntityApiException::CODE_UNAVAILABLE,
                __('Your Duplicator license does not include hourly schedules.', 'duplicator-pro')
            );
        }
        $this->repeat_type = $repeatType;
    }

    /**
     * @param string $startTime Time in HH:MM format
     *
     * @return void
     */
    private function setStartTime(string $startTime): void
    {
        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $startTime) !== 1) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                __('start_time must be a time in HH:MM format.', 'duplicator-pro')
            );
        }
        $this->setStartDateTime($startTime);
    }

    /**
     * Activate or deactivate, refusing an activation while Backup creation is blocked.
     * A schedule with a storage that is not valid stays inactive (setActive()).
     *
     * @param bool $active Active state
     *
     * @return void
     */
    private function setActiveChecked(bool $active): void
    {
        if ($active && !$this->isActive() && PackageUtils::isBackupCreationBlocked($blockMessage)) {
            throw new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
        }
        $this->setActive($active);
    }

    /**
     * Why an inactive schedule can't be activated: the first of its storages that is not ready
     *
     * @return string Translated sentence, empty when the schedule is active or nothing prevents it
     */
    private function getInactiveReason(): string
    {
        if ($this->isActive()) {
            return '';
        }
        foreach ($this->storage_ids as $storageId) {
            $storage = AbstractStorageEntity::getById($storageId);
            if ($storage === false) {
                /* translators: %d: storage id */
                return sprintf(__('It can\'t be active: storage %d no longer exists.', 'duplicator-pro'), $storageId);
            }
            $message = '';
            if (!$storage->isSupported() || !$storage->isValid($message)) {
                return sprintf(
                    /* translators: 1: storage name, 2: why the storage is not ready */
                    __('It can\'t be active: the storage "%1$s" is not ready (%2$s). Fix the storage, then enable the schedule.', 'duplicator-pro'),
                    $storage->getName(),
                    rtrim(wp_strip_all_tags($message), '.')
                );
            }
        }
        return '';
    }

    /**
     * @return string success, failure or never
     */
    protected function getLastRunStatusName(): string
    {
        if ($this->last_run_time <= 0) {
            return 'never';
        }
        return ($this->last_run_status == self::RUN_STATUS_SUCCESS ? 'success' : 'failure');
    }

    /**
     * @return bool
     */
    public static function apiCanCopy(): bool
    {
        return true;
    }

    /**
     * A new schedule with the settings of this one, named as its copy; an active copy is refused while Backup creation is blocked
     *
     * @return AbstractApiEntity
     */
    public function apiCopy(): AbstractApiEntity
    {
        $copy = new self();
        $copy->copyFromSourceId($this->getId());
        if ($copy->isActive() && PackageUtils::isBackupCreationBlocked($blockMessage)) {
            throw new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
        }
        $copy->updateCronSchedule();
        return $copy;
    }

    /**
     * Activate or deactivate the schedule and save it, with the rules of an update of active
     *
     * @param bool $active Active state
     *
     * @return array{active:bool,message:string}
     */
    private function apiSetActive(bool $active): array
    {
        $this->setFromApi(['active' => $active], false);
        if (!$this->save()) {
            throw new Exception('Unable to save schedule ' . $this->getId());
        }

        if (!$active) {
            /* translators: %s: schedule name */
            $message = sprintf(__('Schedule "%s" disabled.', 'duplicator-pro'), $this->name);
        } elseif ($this->isActive()) {
            /* translators: %s: schedule name */
            $message = sprintf(__('Schedule "%s" enabled.', 'duplicator-pro'), $this->name);
        } else {
            /* translators: 1: schedule name, 2: why it can't be active */
            $message = sprintf(__('Schedule "%1$s" stays inactive. %2$s', 'duplicator-pro'), $this->name, $this->getInactiveReason());
        }
        return [
            'active'  => $this->isActive(),
            'message' => $message,
        ];
    }

    /**
     * Queue a backup from the schedule and kick off the worker
     *
     * @return array{backup_id:int,message:string}
     */
    private function apiRun(): array
    {
        if (ClientSideKick::isClientSideKickoffMode()) {
            throw new EntityApiException(
                EntityApiException::CODE_UNAVAILABLE,
                __(
                    'This server cannot run backups in the background. Run the schedule from the Duplicator admin pages instead.',
                    'duplicator-pro'
                )
            );
        }
        $backupId = $this->runNow();

        return [
            'backup_id' => $backupId,
            'message'   => sprintf(__('Backup %1$d started from schedule "%2$s".', 'duplicator-pro'), $backupId, $this->name),
        ];
    }

    /**
     * Run Now of the Schedules page and of the entity API: queue a Backup under the process lock and kick off the worker
     *
     * @return int The queued Backup id
     *
     * @throws EntityApiException When another backup is in progress or the creation guard blocks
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
            if (PackageUtils::isBackupCreationBlocked($blockMessage)) {
                throw new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
            }
            $backupId = $this->insertNewPackage(true);
        } finally {
            LockUtil::unlockProcess();
        }

        // The Backup is queued; a failed kickoff only delays it until the next Runner tick.
        try {
            Runner::kickOffWorker();
        } catch (Throwable $e) {
            DupLog::infoTraceException($e, 'Schedule run: worker kickoff failed, the Backup stays queued.');
        }

        return $backupId;
    }

    /**
     * Check the state set by setFromArray()
     *
     * @return void
     */
    private function validate(): void
    {
        if ($this->name === '') {
            throw new EntityApiException(EntityApiException::CODE_INVALID_ARGUMENT, __('Schedule name can\'t be empty', 'duplicator-pro'));
        }

        $template = TemplateEntity::getById($this->template_id);
        if (!$template instanceof TemplateEntity || !TemplateEntity::apiExposes($template)) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                sprintf(__('No Backup template exists with id %d.', 'duplicator-pro'), $this->template_id)
            );
        }

        $runEvery = (int) $this->run_every;
        switch ($this->repeat_type) {
            case self::REPEAT_HOURLY:
                $validRunEvery = in_array($runEvery, self::HOURLY_INTERVALS, true);
                break;
            case self::REPEAT_DAILY:
                $validRunEvery = $runEvery <= self::MAX_RUN_EVERY_DAYS;
                break;
            case self::REPEAT_MONTHLY:
                $validRunEvery = $runEvery <= self::MAX_RUN_EVERY_MONTHS;
                break;
            default:
                $validRunEvery = true;
                break;
        }
        if (!$validRunEvery) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                sprintf(__('run_every %1$d is not valid when repeat is %2$s.', 'duplicator-pro'), $runEvery, self::REPEAT_NAMES[$this->repeat_type])
            );
        }

        if ((int) $this->repeat_type === self::REPEAT_WEEKLY && (int) $this->weekly_days === 0) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                __('A weekly schedule needs at least one day in days.', 'duplicator-pro')
            );
        }
    }

    /**
     * Set active state and refresh the next run time, which an inactive schedule doesn't have
     *
     * @param bool $active Active state
     *
     * @return void
     */
    public function setActive(bool $active): void
    {
        if ($active == true && $this->isValid() == false) {
            DupLog::trace("Schedule {$this->name} is not valid, cannot activate.");
            // If not valid force schedule to inactive
            $active = false;
        }

        if ($this->active === $active) {
            return;
        }

        $this->active = $active;
        $this->updateCronSchedule();
    }

    /**
     * Check if schedule is active
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Delete schedule
     *
     * @return bool true on success or false on failure
     */
    public function delete(): bool
    {
        $id = $this->id;
        do_action('duplicator_before_schedule_delete', $this);
        if (!parent::delete()) {
            return false;
        }
        do_action('duplicator_after_schedule_delete', $id);

        return true;
    }

    /**
     * Insert new schedule
     *
     * @return bool true on success or false on failure
     */
    public function insert(): bool
    {
        do_action('duplicator_before_schedule_create', $this);
        if (!parent::insert()) {
            return false;
        }
        do_action('duplicator_after_schedule_create', $this);

        return true;
    }

    /**
     * Update cron schedule
     *
     * @return void
     */
    protected function updateCronSchedule(): void
    {
        $this->buildCronString();
        $this->next_run_time = $this->generateNextRunTime();
    }

    /**
     * Set data from query input
     *
     * @param int $type One of INPUT_GET, INPUT_POST, INPUT_COOKIE, INPUT_SERVER, or INPUT_ENV, SnapUtil::INPUT_REQUEST
     *
     * @return bool true on success or false on failure
     */
    public function setFromInput(int $type): bool
    {
        $input      = SnapUtil::getInputFromType($type);
        $repeatType = (int) ($input['repeat_type'] ?? $this->repeat_type);
        $values     = [
            'name'        => stripslashes((string) ($input['name'] ?? '')),
            'template_id' => (int) ($input['template_id'] ?? -1),
            'storage_ids' => isset($input['_storage_ids']) ? (array) $input['_storage_ids'] : [StoragesUtil::getDefaultStorageId()],
            'repeat'      => self::REPEAT_NAMES[$repeatType] ?? '',
            // The form posts the hour only
            'start_time'  => sprintf('%02d:00', (int) ($input['_start_time'] ?? 0)),
            // Checkboxes don't post a value when off
            'active'      => isset($input['_active']),
        ];
        if (isset($input['day_of_month'])) {
            $values['day_of_month'] = (int) $input['day_of_month'];
        }
        switch ($repeatType) {
            case self::REPEAT_HOURLY:
                $values['run_every'] = (int) ($input['_run_every_hours'] ?? 0);
                break;
            case self::REPEAT_DAILY:
                $values['run_every'] = (int) ($input['_run_every_days'] ?? 0);
                break;
            case self::REPEAT_MONTHLY:
                $values['run_every'] = (int) ($input['_run_every_months'] ?? 0);
                break;
            case self::REPEAT_WEEKLY:
                $values['days'] = (array) ($input['weekday'] ?? []);
                break;
        }

        $this->setFromArray($values);

        return true;
    }

    /**
     * To export data
     *
     * @return array<string,mixed>
     */
    public function settingsExport(): array
    {
        return JsonSerialize::serializeToData($this, JsonSerialize::JSON_SKIP_MAGIC_METHODS |  JsonSerialize::JSON_SKIP_CLASS_NAME);
    }

    /**
     * Update object properties from import data
     *
     * @param array<string, mixed> $data        data to import
     * @param string               $dataVersion version of data
     * @param array<string, mixed> $extraData   extra data, useful form id mapping etc.
     *
     * @return bool True if success, otherwise false
     */
    public function settingsImport(array $data, string $dataVersion, array $extraData = []): bool
    {
        $storage_map  = ($extraData['storage_map'] ?? []);
        $template_map = ($extraData['template_map'] ?? []);

        $skipProps = [
            'id',
            'last_run_time',
            'next_run_time',
            'times_run',
        ];

        $reflect = new ReflectionClass(self::class);
        $props   = $reflect->getProperties();

        foreach ($props as $prop) {
            if (in_array($prop->getName(), $skipProps)) {
                continue;
            }
            if (!isset($data[$prop->getName()])) {
                continue;
            }
            SnapUtil::setAccessible($prop);
            $prop->setValue($this, $data[$prop->getName()]);
        }

        if (isset($template_map[$this->template_id])) {
            $this->template_id = $template_map[$this->template_id];
        }

        for ($i = 0; $i < count($this->storage_ids); $i++) {
            if (isset($storage_map[$this->storage_ids[$i]])) {
                $this->storage_ids[$i] = $storage_map[$this->storage_ids[$i]];
            }
        }

        $this->updateCronSchedule();
        return true;
    }

    /**
     * If it should run, queue up a Backup then update the run time
     *
     * @return void
     */
    public function process(): void
    {
        DupLog::trace("process");
        $now = time();

        if ($this->next_run_time == -1) {
            return;
        }

        if ($this->active && ($this->next_run_time <= $now)) {
            $exception = null;
            try {
                $next_run_time_string = SnapWP::getLocalTimeFromGMTTicks($this->next_run_time);
                $now_string           = SnapWP::getLocalTimeFromGMTTicks($this->next_run_time);

                DupLog::trace("NEXT RUN IS NOW! $next_run_time_string <= $now_string so trying to queue Backup");

                $this->insertNewPackage();

                $this->next_run_time = $this->generateNextRunTime();
                $this->save();

                $next_run_time_string = SnapWP::getLocalTimeFromGMTTicks($this->next_run_time);
                DupLog::trace("******PACKAGE JUST CREATED. UPDATED NEXT RUN TIME TO $next_run_time_string");
            } catch (Throwable $e) {
                $exception = $e;
            }

            if (!is_null($exception)) {
                $this->handleProcessFailure($exception);
            }
        } else {
            DupLog::trace("active and runtime=$this->next_run_time >= $now");
        }
    }

    /**
     * Handle schedule process failure
     *
     * Logs the error, registers the failure message shown in the admin
     * notices, advances the schedule to the next run time to prevent
     * infinite retries, and sends a failure email.
     *
     * @param Throwable $exception The caught exception
     *
     * @return void
     */
    private function handleProcessFailure(Throwable $exception): void
    {
        $msg  = "Start schedule error " . $exception->getMessage() . "\n";
        $msg .= SnapLog::getTextException($exception);
        DupLog::trace($msg);

        FixesEntity::getInstance()->add(
            Fix::notice(
                'schedule.start_failed',
                sprintf(
                    /* translators: 1: schedule name, 2: error message */
                    __('The scheduled Backup "%1$s" could not be started: %2$s', 'duplicator-pro'),
                    $this->name,
                    $exception->getMessage()
                ),
                [
                    __(
                        'Verify the schedule configuration and the storage it targets. If the
                        problem continues, contact support and include the trace log.',
                        'duplicator-pro'
                    ),
                ]
            )->setTitle(__('Schedule Backup Failed', 'duplicator-pro'))
        );

        try {
            $this->next_run_time   = $this->generateNextRunTime();
            $this->last_run_time   = time();
            $this->last_run_status = self::RUN_STATUS_FAILURE;
            $this->times_run++;
            $this->save();

            SchedulePackageHandler::sendScheduleFailureEmail($this, $exception->getMessage());

            $errorLog = new LogEventSchedule($this);
            $errorLog->setError($exception->getMessage());
            if ($errorLog->save()) {
                FixesEntity::getInstance()->setActivityLogId('schedule.start_failed', $errorLog->getId());
            }
        } catch (Throwable $e) {
            DupLog::traceError("Failed to update schedule after error: " . $e->getMessage());
        }
    }

    /**
     * Copy schedule from id
     *
     * @param int $scheduleId template id
     *
     * @return void
     */
    public function copyFromSourceId(int $scheduleId): void
    {
        if (($source = self::getById($scheduleId)) === false) {
            throw new \Exception('Can\'t get tempalte id' . $scheduleId);
        }

        $skipProps = [
            'id',
            'last_run_time',
            'next_run_time',
            'times_run',
        ];

        $reflect = new \ReflectionClass($this);
        $props   = $reflect->getProperties();

        foreach ($props as $prop) {
            if (in_array($prop->getName(), $skipProps)) {
                continue;
            }
            SnapUtil::setAccessible($prop);
            $prop->setValue($this, $prop->getValue($source));
        }

        $this->name = sprintf(__('%1$s - Copy', 'duplicator-pro'), $source->name);
    }

    /**
     * Get new package
     *
     * @param bool $runNow Whether the schedule was triggered via Run Now
     *
     * @return DupPackage
     */
    protected function getNewPackage(bool $runNow = false): DupPackage
    {
        return new DupPackage(
            $this->storage_ids,
            $this->getTemplate(),
            new PackageExecutionInfo(
                $runNow ? self::EXECUTION_TYPE_RUN_NOW : self::EXECUTION_TYPE_SCHEDULED,
                $this->name
            )
        );
    }

    /**
     * Create new Backup from schedule, to run
     *
     * @param bool $run_now If true the Backup creation is started immediately, otherwise it is scheduled
     *
     * @return int The new Backup id
     */
    public function insertNewPackage(bool $run_now = false): int
    {
        $global = GlobalEntity::getInstance();

        DupLog::trace("NEW PACKAGE FROM SCHEDULE ID: " . $this->getId() . " Name: " . $this->name);
        DupLog::trace("Archive build mode before calling insert new Backup, build mode:" . $global->getBuildMode());

        // Validate schedule is still valid before creating package
        if (!$this->isValid()) {
            DupLog::trace("Schedule {$this->name} is not valid but continuing with package creation");
        }

        $logEvent = new LogEventSchedule($this);
        $logEvent->save();

        if ($this->getTemplate() === false) {
            throw new Exception(
                sprintf("No template (ID: %d) exists for schedule \"%s\" (ID: %d).", $this->template_id, $this->name, $this->getId())
            );
        }

        // NameFormat needs the current schedule while the package constructor
        // resolves the %schedulename% placeholder.
        ScheduleProcessor::setCurrentSchedule($this);
        try {
            $package = $this->getNewPackage($run_now);
        } finally {
            ScheduleProcessor::clearCurrentSchedule();
        }
        DupLog::trace('NEW PACKAGE NAME ' . $package->getName());

        $package->notes = sprintf(esc_html_x('Created by schedule %1$s', '%1$s = name of schedule', 'duplicator-pro'), $this->name);

        PackageUtils::queueBackgroundPackage($package);

        // Store relationship with denormalized schedule name for persistence
        SchedulePackageRelation::insert($package->getId(), $this->getId(), $this->name, $run_now);

        DupLog::trace("archive build mode after calling insert new Backup ID = " . $package->getId() . " build mode = " . $global->getBuildMode());

        return $package->getId();
    }

    /**
     * Get schedule template object or false if don't exists
     *
     * @return false|TemplateEntity
     */
    public function getTemplate()
    {
        $template = $this->template_id > 0 ? TemplateEntity::getById($this->template_id) : null;

        if (!$template instanceof TemplateEntity) {
            return false;
        }

        return $template;
    }

    /**
     * Check if backups created by this schedule would be recovery-eligible.
     *
     * Combines the template's recovery requirements (components) with the
     * schedule's own storage configuration (must include local storage).
     *
     * @return bool
     */
    public function isRecoveryEligible(): bool
    {
        $template = $this->getTemplate();
        if ($template === false) {
            return false;
        }

        if (!apply_filters('duplicator_is_template_recovery_eligible', false, $template)) {
            return false;
        }

        return $this->hasLocalStorage();
    }

    /**
     * Resolve whether the schedule's storages include local and remote types, in a
     * single pass over the storage ids. The result is memoized per storage-ids set,
     * so repeated calls and list rows sharing the same storages load each storage
     * only once. The cache is static because instance properties are persisted by
     * the entity JSON serialization.
     *
     * @return array{local: bool, remote: bool}
     */
    public function getStorageLocality(): array
    {
        $cacheKey = implode(',', $this->storage_ids);
        if (!isset(self::$storageLocalityCache[$cacheKey])) {
            $local  = false;
            $remote = false;
            foreach ($this->storage_ids as $storageId) {
                $storage = AbstractStorageEntity::getById($storageId);
                if ($storage === false) {
                    continue;
                }
                if ($storage::isLocal()) {
                    $local = true;
                } else {
                    $remote = true;
                }
            }
            self::$storageLocalityCache[$cacheKey] = [
                'local'  => $local,
                'remote' => $remote,
            ];
        }

        return self::$storageLocalityCache[$cacheKey];
    }

    /**
     * Check if any of the schedule's storage IDs is a local storage type
     *
     * @return bool
     */
    public function hasLocalStorage(): bool
    {
        return $this->getStorageLocality()['local'];
    }

    /**
     * Check if any of the schedule's storage IDs is a remote storage type
     *
     * @return bool
     */
    public function hasRemoteStorage(): bool
    {
        return $this->getStorageLocality()['remote'];
    }

    /**
     * Update schedule next run time
     *
     * @return bool true on success or false on failure
     */
    public function updateNextRuntime(): bool
    {
        $newTime = $this->generateNextRunTime();
        if ($newTime == $this->next_run_time) {
            return true;
        }
        $this->next_run_time = $newTime;
        return $this->save();
    }

    /**
     * Return the next run time in UTC
     *
     * @return int<-1, max> Next run time in UTC or -1 if inactive
     */
    protected function generateNextRunTime(): int
    {
        if (!$this->active) {
            return -1;
        }

        $nextMinute = time() + 60; // We look ahead starting from next minute
        $date       = new DateTime();
        $date->setTimestamp((int) ($nextMinute + SnapWP::getGMTOffset())); //Add timezone specific offset

        // Get next run time relative to $date
        $nextRunTime = CronExpression::factory($this->cron_string)->getNextRunDate($date)->getTimestamp();

        // Have to negate the offset and add. For instance for az time -7
        // we want the next run time to be 7 ahead in UTC time
        $nextRunTime = (int) ($nextRunTime - SnapWP::getGMTOffset());

        // Handling DST problem that happens when there is a change of DST between $nextMinute and $nextRunTime.
        // The problem does not happen if manual offset is selected, because in that case there is no DST.
        $timezoneString = SnapWP::getTimeZoneString();
        if ($timezoneString) {
            // User selected particular timezone (not manual offset), so the problem needs to be handled.
            $DST_NextMinute           = SnapWP::getDST($nextMinute);
            $DST_NextRunTime          = SnapWP::getDST($nextRunTime);
            $DST_NextRunTime_HourBack = SnapWP::getDST($nextRunTime - 3600);
            if ($DST_NextMinute && !$DST_NextRunTime) {
                $nextRunTime += 3600; // Move one hour ahead because of DST change
            } elseif (!$DST_NextMinute && $DST_NextRunTime && $DST_NextRunTime_HourBack) {
                $nextRunTime -= 3600; // Move one hour back because of DST change
            }
        }
        return $nextRunTime;
    }

    /**
     * Set week days from input data
     *
     * @param array<string, mixed> $request input data
     *
     * @return void
     */
    protected function setWeekdaysFromRequest(array $request): void
    {
        $weekday = $request['weekday'];
        foreach (self::WEEK_DAYS as $day => $bit) {
            if (in_array($day, $weekday, true)) {
                $this->weekly_days |= $bit;
            } else {
                $this->weekly_days &= ~$bit;
            }
        }
    }

    /**
     * Check if day is set
     *
     * @param string $day_string day string
     *
     * @return bool
     */
    public function isDaySet($day_string): bool
    {
        return (((int) $this->weekly_days & (self::WEEK_DAYS[$day_string] ?? 0)) !== 0);
    }

    /**
     * Returns a list of all schedules associated with a storage
     *
     * @param int $storageID The storage id
     *
     * @return self[]
     *
     * @throws Exception If the schedules cannot be loaded
     */
    public static function getSchedulesByStorageId(int $storageID): array
    {
        if (($schedules = self::getAll()) === false) {
            throw new Exception('Unable to load schedules');
        }
        return array_filter($schedules, fn($schedule): bool => in_array($storageID, $schedule->storage_ids));
    }

    /**
     * Runs the callback on all schedules
     *
     * @param callable $callback The callback function
     *
     * @return void
     *
     * @throws Exception If the schedules cannot be loaded
     */
    public static function runOnAll(callable $callback): void
    {
        if (($schedules = self::getAll()) === false) {
            throw new Exception('Unable to load schedules');
        }
        foreach ($schedules as $schedule) {
            call_user_func($callback, $schedule);
        }
    }

    /**
     * Get active schedule
     *
     * @return self[]
     */
    public static function getActive(): array
    {
        $result = self::getAll(
            0,
            0,
            null,
            fn(self $schedule) => $schedule->active
        );

        return ($result ?: []);
    }

    /**
     * Get start time piece
     *
     * @param int $piece 0 = hour; 1 = minute;
     *
     * @return int
     */
    public function getStartTimePiece(int $piece): int
    {
        switch ($piece) {
            case 0:
                return (int) date('G', $this->start_ticks);
            case 1:
                return (int) date('i', $this->start_ticks);
            default:
                return -1;
        }
    }

    /**
     * Return next run date
     *
     * @return string
     */
    public function getNextRunTimeString(): string
    {
        if ($this->next_run_time == -1) {
            return __('Unscheduled', 'duplicator-pro');
        } else {
            $date_portion   = SnapWP::getDateInWPTimezone(
                get_option('date_format', 'n/j/y') . ' G:i',
                $this->next_run_time
            );
            $repeat_portion = $this->getRepeatText();
            return "$date_portion - $repeat_portion";
        }
    }

    /**
     * Return last run date
     *
     * @return string
     */
    public function getLastRanString(): string
    {
        if ($this->last_run_time == -1) {
            return __('Never Ran', 'duplicator-pro');
        } else {
            $date_portion = SnapWP::getDateInWPTimezone(
                get_option('date_format', 'n/j/y') . ' G:i',
                $this->last_run_time
            );
            return "$date_portion - " . $this->getLastRunStatusLabel();
        }
    }

    /**
     * Return the label for the last run status. Subclasses can extend it with additional statuses.
     *
     * @return string
     */
    protected function getLastRunStatusLabel(): string
    {
        return ($this->last_run_status == self::RUN_STATUS_SUCCESS) ? __('Success', 'duplicator-pro') : __('Failed', 'duplicator-pro');
    }

    /**
     * Set start time from string date format
     *
     * @param int|string $startTime start time string HH:MM or int 0-23 for hour
     * @param string     $startDate date format
     *
     * @return int return start time
     */
    public function setStartDateTime($startTime, $startDate = '2015/1/1'): int
    {
        if (is_numeric($startTime)) {
            $startTime = sprintf('%02d:00', $startTime);
        }
        $this->start_ticks = (int) strtotime("$startDate $startTime");
        DupLog::trace("start ticks = $this->start_ticks for $startTime $startDate");
        return $this->start_ticks;
    }

    /**
     * Get schedules entity by template id
     *
     * @param int $template_id template id
     *
     * @return self[]
     *
     * @throws Exception If the schedules cannot be loaded
     */
    public static function getByTemplateId(int $template_id): array
    {
        if (($schedules = self::getAll()) === false) {
            throw new Exception('Unable to load schedules');
        }
        $filtered_schedules = [];

        foreach ($schedules as $schedule) {
            if ($schedule->template_id == $template_id) {
                array_push($filtered_schedules, $schedule);
            }
        }

        DupLog::trace("get by template id $template_id schedules = " . count($filtered_schedules));

        return $filtered_schedules;
    }

    /**
     * Return repeat text
     *
     * @return string
     */
    public function getRepeatText(): string
    {
        switch ($this->repeat_type) {
            case self::REPEAT_DAILY:
                return __('Daily', 'duplicator-pro');
            case self::REPEAT_WEEKLY:
                return __('Weekly', 'duplicator-pro');
            case self::REPEAT_MONTHLY:
                return __('Monthly', 'duplicator-pro');
            case self::REPEAT_HOURLY:
                return __('Hourly', 'duplicator-pro');
            default:
                return __('Unknown', 'duplicator-pro');
        }
    }

    /**
     * Build cron string
     *
     * @return void
     */
    public function buildCronString(): void
    {
        $start_hour = $this->getStartTimePiece(0);
        $start_min  = $this->getStartTimePiece(1);

        $run_every_string = $this->run_every == 1 ? '*' : "*/$this->run_every";

        // Generated cron patterns using http://www.cronmaker.com/
        switch ($this->repeat_type) {
            case self::REPEAT_HOURLY:
                $this->cron_string = "$start_min $run_every_string * * *";
                break;
            case self::REPEAT_DAILY:
                $this->cron_string = "$start_min $start_hour $run_every_string * *";
                break;
            case self::REPEAT_WEEKLY:
                $day_of_week_string = $this->getDayOfWeekString();
                $this->cron_string  = "$start_min $start_hour * * $day_of_week_string";

                DupLog::trace("day of week cron string: $this->cron_string");
                break;
            case self::REPEAT_MONTHLY:
                $this->cron_string = "$start_min $start_hour $this->day_of_month $run_every_string *";
                break;
        }

        DupLog::trace("cron string = $this->cron_string");
    }

    /**
     * Return day of weeks list with commad separated
     *
     * @return string
     */
    private function getDayOfWeekString(): string
    {
        $day_array = [];

        DupLog::trace("weekly days=$this->weekly_days");

        if (($this->weekly_days & self::DAY_MONDAY) != 0) {
            $day_array[] = '1';
        }
        if (($this->weekly_days & self::DAY_TUESDAY) != 0) {
            $day_array[] = '2';
        }
        if (($this->weekly_days & self::DAY_WEDNESDAY) != 0) {
            $day_array[] = '3';
        }
        if (($this->weekly_days & self::DAY_THURSDAY) != 0) {
            $day_array[] = '4';
        }
        if (($this->weekly_days & self::DAY_FRIDAY) != 0) {
            array_push($day_array, '5');
        }
        if (($this->weekly_days & self::DAY_SATURDAY) != 0) {
            $day_array[] = '6';
        }
        if (($this->weekly_days & self::DAY_SUNDAY) != 0) {
            $day_array[] = '0';
        }

        return (count($day_array) > 0) ? implode(',', $day_array) : '*';
    }

    /**
     * Check if schedule is valid for activation
     *
     * This method can be extended in the future to include other validation checks
     * beyond storage validation
     *
     * @return bool True if schedule is valid for activation, false otherwise
     */
    public function isValid(): bool
    {
        try {
            return StoragesUtil::hasValidStorage($this->storage_ids, true);
        } catch (Throwable $e) {
            DupLog::traceError("Error checking storages for schedule {$this->name}: " . $e->getMessage());
            return false;
        }
    }
}
