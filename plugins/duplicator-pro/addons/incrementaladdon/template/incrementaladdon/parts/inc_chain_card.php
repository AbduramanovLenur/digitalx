<?php

/**
 * Backup Chain card: status header, stat tiles and schedule row
 */

use Duplicator\Addons\IncrementalAddon\Views\IncrementalPageData;

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshotCount     = $tplMng->getDataValueIntRequired('snapshotCount');
$baselineDate      = $tplMng->getDataValueStringRequired('baselineDateLabel');
$lastSnapshot      = $tplMng->getDataValueStringRequired('lastSnapshotDateTime');
$lastSnapshotAge   = $tplMng->getDataValueStringRequired('lastSnapshotAge');
$usedLabel         = $tplMng->getDataValueStringRequired('storageUsedLabel');
$totalLabel        = $tplMng->getDataValueStringRequired('storageTotalLabel');
$usedPercent       = $tplMng->getDataValueFloat('storageUsedPercent');
$totalBytes        = $tplMng->getDataValueIntRequired('storageTotalBytes');
$isActive          = $tplMng->getDataValueBoolRequired('isActive');
$canManageStorage  = $tplMng->getDataValueBoolRequired('canManageStorage');
$connectUrl        = $tplMng->getDataValueStringRequired('connectUrl');
$cloudDashboardUrl = $tplMng->getDataValueStringRequired('cloudDashboardUrl');
$lastSkippedRun    = $tplMng->getDataValueArray('lastSkippedRun');
$notAvailableLabel = __('Not available yet', 'duplicator-pro');

$skippedNoteClass = 'dupli-inc-stat-note';
if ($lastSkippedRun !== [] && $lastSkippedRun['isWarning']) {
    $skippedNoteClass .= ' dupli-inc-stat-note-warning';
}

$storageState = $tplMng->getDataValueString('storageUsageState', IncrementalPageData::STORAGE_STATE_OK);

switch ($storageState) {
    case IncrementalPageData::STORAGE_STATE_FULL:
        $meterFillClass = 'dupli-inc-meter-fill-danger';
        break;
    case IncrementalPageData::STORAGE_STATE_WARNING:
        $meterFillClass = 'dupli-inc-meter-fill-warning';
        break;
    default:
        $meterFillClass = 'dupli-inc-meter-fill-success';
        break;
}
?>
<div class="dupli-inc-card">
    <div class="dupli-inc-card-head">
        <div class="dupli-inc-card-title-wrap">
            <h2 class="dupli-inc-card-title"><?php esc_html_e('Backup Chain', 'duplicator-pro'); ?></h2>
            <span
                id="dupli-inc-status-pill"
                class="dupli-inc-status-pill <?php echo esc_attr($isActive ? 'dupli-inc-status-pill-active' : 'dupli-inc-status-pill-inactive'); ?>"
                data-tooltip="<?php esc_attr_e('Shows if the schedule is turned on', 'duplicator-pro'); ?>">
                <?php
                if ($isActive) {
                    esc_html_e('Active', 'duplicator-pro');
                } else {
                    esc_html_e('Inactive', 'duplicator-pro');
                }
                ?>
            </span>
        </div>
        <div class="dupli-inc-head-meta">
            <span class="dupli-inc-connected">
                <span class="dupli-inc-dot"></span>
                <?php esc_html_e('Cloud storage connected', 'duplicator-pro'); ?>
                <a href="<?php echo esc_url($connectUrl); ?>"><?php esc_html_e('Manage', 'duplicator-pro'); ?></a>
            </span>
            <?php if ($canManageStorage) : ?>
                <span class="dupli-inc-divider"></span>
                <a
                    href="<?php echo esc_url($cloudDashboardUrl); ?>"
                    target="_blank"
                    class="dupli-inc-dashboard-link">
                    <?php esc_html_e('Cloud Dashboard', 'duplicator-pro'); ?>
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="dupli-inc-stats">
        <div class="dupli-inc-stat">
            <div class="dupli-inc-stat-label"><?php esc_html_e('Snapshots in chain', 'duplicator-pro'); ?></div>
            <div class="dupli-inc-stat-value"><?php echo esc_html(number_format_i18n($snapshotCount)); ?></div>
        </div>
        <div class="dupli-inc-stat">
            <div class="dupli-inc-stat-label"><?php esc_html_e('Baseline created', 'duplicator-pro'); ?></div>
            <div class="dupli-inc-stat-value">
                <?php echo esc_html($baselineDate !== '' ? $baselineDate : $notAvailableLabel); ?>
            </div>
        </div>
        <div class="dupli-inc-stat">
            <div class="dupli-inc-stat-label"><?php esc_html_e('Last snapshot', 'duplicator-pro'); ?></div>
            <div
                class="dupli-inc-stat-value"
                <?php echo ($lastSnapshotAge !== '' ? 'data-tooltip="' . esc_attr($lastSnapshot) . '"' : ''); ?>>
                <?php
                if ($lastSnapshotAge !== '') {
                    printf(
                        /* translators: %s: human readable time span, e.g. "2 hours" */
                        esc_html__('%s ago', 'duplicator-pro'),
                        esc_html($lastSnapshotAge)
                    );
                } else {
                    echo esc_html($notAvailableLabel);
                }
                ?>
            </div>
            <?php if ($lastSkippedRun !== []) : ?>
                <div
                    class="<?php echo esc_attr($skippedNoteClass); ?>"
                    data-tooltip="<?php echo esc_attr((string) $lastSkippedRun['dateLabel']); ?>">
                    <?php echo esc_html((string) $lastSkippedRun['message']); ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="dupli-inc-stat">
            <div class="dupli-inc-stat-label"><?php esc_html_e('Cloud storage used', 'duplicator-pro'); ?></div>
            <div class="dupli-inc-stat-value">
                <?php echo esc_html($usedLabel); ?>
                <?php if ($totalBytes > 0) : ?>
                    <span class="dupli-inc-stat-sub">
                        <?php
                        printf(
                            /* translators: %s: total available storage, e.g. "25 GB" */
                            esc_html__('of %s', 'duplicator-pro'),
                            esc_html($totalLabel)
                        );
                        ?>
                    </span>
                <?php endif; ?>
            </div>
            <?php if ($totalBytes > 0) : ?>
                <div class="dupli-inc-meter dupli-inc-meter-thin">
                    <span
                        class="dupli-inc-meter-fill <?php echo esc_attr($meterFillClass); ?>"
                        data-percent="<?php echo esc_attr((string) min(100, max(0, $usedPercent))); ?>"></span>
                </div>
                <?php if ($storageState === IncrementalPageData::STORAGE_STATE_WARNING) : ?>
                    <div class="dupli-inc-stat-note dupli-inc-stat-note-warning">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php
                        esc_html_e(
                            'Storage almost full! Incremental backups will stop as soon as it
                            fills up — free up space or upgrade your plan.',
                            'duplicator-pro'
                        );
                        ?>
                    </div>
                <?php elseif ($storageState === IncrementalPageData::STORAGE_STATE_FULL) : ?>
                    <div class="dupli-inc-stat-note dupli-inc-stat-note-danger">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php esc_html_e('Storage full! Incremental backups are stopped until you free up space or upgrade your plan.', 'duplicator-pro'); ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="dupli-inc-card-section">
        <?php $tplMng->render('incrementaladdon/parts/inc_schedule_form'); ?>
    </div>
</div>
