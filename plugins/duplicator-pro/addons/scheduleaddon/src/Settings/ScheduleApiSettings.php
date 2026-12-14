<?php

/**
 * Schedule settings exposed through the settings API
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\ScheduleAddon\Settings;

use Duplicator\Core\Models\Api\AbstractApiSettings;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Models\DynamicGlobalEntity;
use Duplicator\Utils\ActivityLog\SettingsChangeTracker;
use Exception;

/**
 * The settings of the Schedules settings page.
 */
final class ScheduleApiSettings extends AbstractApiSettings
{
    const EMAIL_MODES = [
        'never'      => ScheduleSettings::EMAIL_BUILD_MODE_NEVER,
        'on_failure' => ScheduleSettings::EMAIL_BUILD_MODE_FAILURE,
        'always'     => ScheduleSettings::EMAIL_BUILD_MODE_ALL,
    ];

    /**
     * @return ApiField[]
     */
    public static function apiFields(): array
    {
        return [
            (new ApiField('schedule_email_mode', ApiField::TYPE_STRING, 'When an email is sent after a scheduled Backup.'))
                ->enum(array_keys(self::EMAIL_MODES)),
            new ApiField(
                'schedule_notification_email',
                ApiField::TYPE_STRING,
                'Email address of the scheduled Backup notices; empty uses the site admin email.'
            ),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'schedule_email_mode'         => array_search(ScheduleSettings::getEmailBuildMode(), self::EMAIL_MODES, true),
            'schedule_notification_email' => ScheduleSettings::getNotificationEmailAddress(),
        ];
    }

    /**
     * @param array<string,mixed> $values Values by key
     *
     * @return void
     */
    public function validate(array $values): void
    {
        if (array_key_exists('schedule_email_mode', $values)) {
            self::mapValue('schedule_email_mode', $values['schedule_email_mode'], self::EMAIL_MODES);
        }
        self::validateEmail($values, 'schedule_notification_email');
    }

    /**
     * @param array<string,mixed> $values Values by key
     *
     * @return void
     */
    public function setFromArray(array $values): void
    {
        $this->validate($values);
        $tracker = new SettingsChangeTracker();

        if (array_key_exists('schedule_email_mode', $values)) {
            $mode = self::mapValue('schedule_email_mode', $values['schedule_email_mode'], self::EMAIL_MODES);
            $tracker->addChange(
                ScheduleSettings::SEND_EMAIL_ON_BUILD_MODE_KEY,
                ScheduleSettings::getEmailBuildMode(),
                $mode,
                'optionChanged',
                [
                    ScheduleSettings::EMAIL_BUILD_MODE_NEVER   => __('Never', 'duplicator-pro'),
                    ScheduleSettings::EMAIL_BUILD_MODE_FAILURE => __('On Failure', 'duplicator-pro'),
                    ScheduleSettings::EMAIL_BUILD_MODE_ALL     => __('Always', 'duplicator-pro'),
                ]
            );
            ScheduleSettings::setEmailBuildMode($mode, false);
        }
        if (array_key_exists('schedule_notification_email', $values)) {
            $email = sanitize_email(trim((string) $values['schedule_notification_email']));
            $tracker->addChange(ScheduleSettings::NOTIFICATION_EMAIL_ADDRESS_KEY, ScheduleSettings::getNotificationEmailAddress(), $email, 'fieldChanged');
            ScheduleSettings::setNotificationEmailAddress($email, false);
        }

        if (!DynamicGlobalEntity::getInstance()->save()) {
            throw new Exception('Unable to save the schedule settings.');
        }
        $tracker->createLog('schedule');
    }
}
