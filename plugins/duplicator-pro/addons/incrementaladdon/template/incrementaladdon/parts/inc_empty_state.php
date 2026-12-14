<?php

/**
 * Connected-but-empty screen: compact status/schedule card plus the baseline call to action
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$usedLabel      = $tplMng->getDataValueStringRequired('storageUsedLabel');
$totalLabel     = $tplMng->getDataValueStringRequired('storageTotalLabel');
$totalBytes     = $tplMng->getDataValueIntRequired('storageTotalBytes');
$isBlocked      = $tplMng->getDataValueBoolRequired('incrementalBlocked');
$blockedTooltip = $tplMng->getDataValueStringRequired('incrementalBlockedMessage');
$canCreate      = $tplMng->getDataValueBoolRequired('canCreate');
$docsUrl        = $tplMng->getDataValueStringRequired('docsUrl');
$settingsTabUrl = $tplMng->getDataValueStringRequired('settingsTabUrl');

$steps = [
    [
        'title' => __('Create the baseline', 'duplicator-pro'),
        'text'  => __('One full copy, roughly the size of a standard backup. Takes a few minutes.', 'duplicator-pro'),
        'html'  => '',
    ],
    [
        'title' => __('Pick an interval', 'duplicator-pro'),
        'text'  => __('Anywhere from every hour to every 24 hours. You can change it any time.', 'duplicator-pro'),
        'html'  => '',
    ],
    [
        'title' => __('Tune what\'s watched', 'duplicator-pro'),
        'text'  => '',
        'html'  => sprintf(
            /* translators: %1$s and %2$s open and close the link to the Settings sub-tab */
            esc_html__('Exclude noisy tables like logs and sessions in the %1$sSettings%2$s.', 'duplicator-pro'),
            '<a href="' . esc_url($settingsTabUrl) . '">',
            '</a>'
        ),
    ],
];
?>
<div class="dupli-inc-card margin-bottom-1">
    <div class="dupli-inc-card-head dupli-inc-card-head-compact">
        <span class="dupli-inc-connected">
            <span class="dupli-inc-dot"></span>
            <?php esc_html_e('Cloud storage connected', 'duplicator-pro'); ?>
        </span>
        <?php if ($totalBytes > 0) : ?>
            <span class="dupli-inc-divider"></span>
            <span class="dupli-inc-card-head-meta">
                <?php
                printf(
                    /* translators: %1$s: used storage, %2$s: total storage */
                    esc_html__('%1$s used of %2$s', 'duplicator-pro'),
                    esc_html($usedLabel),
                    esc_html($totalLabel)
                );
                ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="dupli-inc-card-section">
        <?php $tplMng->render('incrementaladdon/parts/inc_schedule_form'); ?>
    </div>
</div>

<div class="dupli-inc-card dupli-inc-empty">
    <div class="dupli-inc-empty-icon">
        <i class="fa-solid fa-box-archive"></i>
    </div>
    <h2 class="dupli-inc-empty-title"><?php esc_html_e('No incremental snapshots yet', 'duplicator-pro'); ?></h2>
    <p class="dupli-inc-empty-text">
        <?php esc_html_e(
            'The chain starts with one full baseline snapshot — the next scheduled run creates it,
            or you can create it now.',
            'duplicator-pro'
        ); ?>
    </p>

    <div class="dupli-inc-empty-steps">
        <?php foreach ($steps as $index => $step) : ?>
            <div class="dupli-inc-empty-step">
                <div class="dupli-inc-empty-step-num">
                    <?php
                    printf(
                        /* translators: %d: step number */
                        esc_html__('Step %d', 'duplicator-pro'),
                        (int) ($index + 1)
                    );
                    ?>
                </div>
                <div class="dupli-inc-empty-step-title"><?php echo esc_html($step['title']); ?></div>
                <div class="dupli-inc-empty-step-text">
                    <?php
                    if ($step['html'] !== '') {
                        echo wp_kses_post($step['html']);
                    } else {
                        echo esc_html($step['text']);
                    }
                    ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="dupli-inc-empty-actions">
        <?php if ($canCreate) : ?>
            <span
                class="dupli-inc-tooltip-wrap"
                <?php echo ($isBlocked ? 'data-tooltip="' . esc_attr($blockedTooltip) . '"' : ''); ?>>
                <button
                    type="button"
                    id="dupli-inc-run-now"
                    class="button primary margin-bottom-0"
                    <?php disabled($isBlocked); ?>>
                    <?php esc_html_e('Create Baseline Snapshot', 'duplicator-pro'); ?>
                </button>
            </span>
        <?php endif; ?>
        <a href="<?php echo esc_url($docsUrl); ?>" target="_blank">
            <?php esc_html_e('Read the incremental backups guide', 'duplicator-pro'); ?>
        </a>
    </div>
</div>
