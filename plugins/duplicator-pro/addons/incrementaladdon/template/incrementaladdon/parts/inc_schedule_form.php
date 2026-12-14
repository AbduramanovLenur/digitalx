<?php

/**
 * Schedule row: activate/deactivate button, the hourly interval select and the
 * number of backups to keep, all saved via AJAX
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$isActive        = $tplMng->getDataValueBoolRequired('isActive');
$isBlocked       = $tplMng->getDataValueBoolRequired('incrementalBlocked');
$blockedTooltip  = $tplMng->getDataValueStringRequired('incrementalBlockedMessage');
$canCreate       = $tplMng->getDataValueBoolRequired('canCreate');
$runEveryHours   = $tplMng->getDataValueIntRequired('runEveryHours');
$hourOptions     = $tplMng->getDataValueArrayRequired('hourOptions');
$hoursInputName  = $tplMng->getDataValueStringRequired('runEveryHoursKey');
$maxBackups      = $tplMng->getDataValueIntRequired('maxBackups');
$maxBackupsMin   = $tplMng->getDataValueIntRequired('maxBackupsMin');
$maxBackupsName  = $tplMng->getDataValueStringRequired('maxBackupsKey');
$nextRunLabel    = $tplMng->getDataValueStringRequired('nextRunLabel');
$nextRunDateTime = $tplMng->getDataValueStringRequired('nextRunDateTime');
$coverageLabel   = $tplMng->getDataValueStringRequired('coverageLabel');

$pausedTooltip = __('Activate incremental backups to schedule the next run.', 'duplicator-pro');
?>
<div class="dupli-inc-schedule-form">
    <div class="dupli-inc-schedule-row">
        <div class="dupli-inc-schedule-text">
            <strong id="dupli-inc-schedule-status-text">
                <?php
                if ($isActive) {
                    esc_html_e('Incremental backups enabled', 'duplicator-pro');
                } else {
                    esc_html_e('Incremental backups deactivated', 'duplicator-pro');
                }
                ?>
            </strong>
            <label for="dupli-inc-run-every-hours">
                <?php esc_html_e('— back up changes every', 'duplicator-pro'); ?>
            </label>
            <select
                id="dupli-inc-run-every-hours"
                name="<?php echo esc_attr($hoursInputName); ?>"
                class="dupli-inc-hours-select margin-bottom-0"
                <?php disabled(!$canCreate || $isBlocked); ?>>
                <?php foreach ($hourOptions as $hours) : ?>
                    <option value="<?php echo (int) $hours; ?>" <?php selected($runEveryHours, (int) $hours); ?>>
                        <?php echo (int) $hours; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="dupli-inc-hours-word">
                <?php
                echo esc_html(
                    _n('hour', 'hours', $runEveryHours, 'duplicator-pro')
                );
                ?>
            </span>
            <label for="dupli-inc-max-backups">
                <?php esc_html_e('— keep the last', 'duplicator-pro'); ?>
            </label>
            <input
                type="number"
                id="dupli-inc-max-backups"
                name="<?php echo esc_attr($maxBackupsName); ?>"
                class="dupli-inc-max-backups-input margin-bottom-0"
                value="<?php echo (int) $maxBackups; ?>"
                min="<?php echo (int) $maxBackupsMin; ?>"
                step="1"
                <?php disabled(!$canCreate || $isBlocked); ?> />
            <span class="dupli-inc-max-backups-word">
                <?php
                echo esc_html(
                    _n('backup', 'backups', $maxBackups, 'duplicator-pro')
                );
                ?>
            </span>
        </div>

        <span
            class="dupli-inc-tooltip-wrap dupli-inc-schedule-activate"
            <?php echo ($isBlocked ? 'data-tooltip="' . esc_attr($blockedTooltip) . '"' : ''); ?>>
            <button
                type="button"
                id="dupli-inc-schedule-activate"
                class="button primary margin-bottom-0"
                data-active="<?php echo esc_attr($isActive ? '1' : '0'); ?>"
                <?php disabled(!$canCreate || $isBlocked); ?>>
                <?php
                if ($isActive) {
                    esc_html_e('Deactivate', 'duplicator-pro');
                } else {
                    esc_html_e('Activate', 'duplicator-pro');
                }
                ?>
            </button>
        </span>
    </div>

    <div class="dupli-inc-schedule-meta">
        <span>
            <?php esc_html_e('Next run', 'duplicator-pro'); ?>
            <strong
                id="dupli-inc-next-run"
                data-tooltip="<?php echo esc_attr($isActive ? $nextRunDateTime : $pausedTooltip); ?>">
                <?php
                if ($isActive) {
                    echo esc_html($nextRunLabel);
                } else {
                    esc_html_e('paused', 'duplicator-pro');
                }
                ?>
            </strong>
        </span>
        <span>
            <?php esc_html_e('Coverage', 'duplicator-pro'); ?>
            <strong
                id="dupli-inc-coverage"
                data-tooltip="<?php esc_attr_e('How far back the kept backups reach', 'duplicator-pro'); ?>">
                <?php echo esc_html($coverageLabel); ?>
            </strong>
        </span>
        <span>
            <?php esc_html_e('Shorter intervals keep each snapshot small', 'duplicator-pro'); ?>
        </span>
    </div>
</div>
