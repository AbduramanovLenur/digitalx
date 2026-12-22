<?php

/**
 * "Changes since last snapshot" card, populated on demand by the dry-run endpoint
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$isBlocked      = $tplMng->getDataValueBoolRequired('incrementalBlocked');
$blockedTooltip = $tplMng->getDataValueStringRequired('incrementalBlockedMessage');
$lastDryRun     = $tplMng->getDataValueArray('lastDryRun');
$hasCheck       = ($lastDryRun !== []);
$hasBaseline    = ($hasCheck && $lastDryRun['hasPreviousSnapshot']);

$unwatchedTooltip = __('Tables you unwatched or excluded in the Settings tab are left out from change detection.', 'duplicator-pro');
?>
<div class="dupli-inc-card dupli-inc-changes" id="dupli-inc-changes-card">
    <div class="dupli-inc-card-head dupli-inc-card-head-stacked">
        <div class="dupli-inc-changes-title">
            <?php esc_html_e('DB Changes since last snapshot', 'duplicator-pro'); ?>
            <i
                class="fa-solid fa-info-circle fa-sm dark-gray-color"
                data-tooltip="<?php echo esc_attr($unwatchedTooltip); ?>"></i>
        </div>
        <div class="dupli-inc-changes-checked" id="dupli-inc-changes-checked">
            <?php
            if ($hasCheck) {
                echo esc_html((string) $lastDryRun['checkedLabel']);
            } else {
                esc_html_e('Not checked yet', 'duplicator-pro');
            }
            ?>
        </div>
    </div>
    <div class="dupli-inc-card-section">
        <div class="dupli-inc-changes-rows" id="dupli-inc-changes-rows">
            <div class="dupli-inc-changes-row">
                <span class="dupli-inc-changes-key"><?php esc_html_e('Database', 'duplicator-pro'); ?></span>
                <span class="dupli-inc-changes-val" id="dupli-inc-changes-db">
                    <?php
                    if (!$hasCheck) {
                        echo '&mdash;';
                    } elseif (!$hasBaseline) {
                        esc_html_e('No previous snapshot to compare', 'duplicator-pro');
                    } elseif ($lastDryRun['dbChanged']) {
                        esc_html_e('Changed — only changed tables included', 'duplicator-pro');
                    } else {
                        esc_html_e('Unchanged — left out', 'duplicator-pro');
                    }
                    ?>
                </span>
            </div>
            <div class="dupli-inc-changes-row">
                <span class="dupli-inc-changes-key"><?php esc_html_e('Tables with changes', 'duplicator-pro'); ?></span>
                <span class="dupli-inc-changes-val" id="dupli-inc-changes-tables">
                    <?php echo ($hasBaseline ? esc_html(number_format_i18n((int) $lastDryRun['changedTables'])) : '&mdash;'); ?>
                </span>
            </div>
            <div class="dupli-inc-changes-row">
                <span class="dupli-inc-changes-key"><?php esc_html_e('Rows added/changed', 'duplicator-pro'); ?></span>
                <span class="dupli-inc-changes-val" id="dupli-inc-changes-rowdelta">
                    <?php echo ($hasBaseline ? esc_html(number_format_i18n((int) $lastDryRun['totalRowDelta'])) : '&mdash;'); ?>
                </span>
            </div>
        </div>

        <hr class="dupli-inc-hr" />

        <div class="dupli-inc-changes-actions">
            <span
                class="dupli-inc-tooltip-wrap"
                <?php echo ($isBlocked ? 'data-tooltip="' . esc_attr($blockedTooltip) . '"' : ''); ?>>
                <button
                    type="button"
                    id="dupli-inc-check-changes"
                    class="button hollow secondary small margin-bottom-0"
                    <?php disabled($isBlocked); ?>>
                    <?php esc_html_e('Check Again', 'duplicator-pro'); ?>
                </button>
            </span>
            <span
                class="dupli-inc-tooltip-wrap"
                <?php echo ($isBlocked ? 'data-tooltip="' . esc_attr($blockedTooltip) . '"' : ''); ?>>
                <button
                    type="button"
                    id="dupli-inc-view-changes"
                    class="button clear secondary small margin-bottom-0"
                    <?php disabled($isBlocked); ?>>
                    <?php esc_html_e('View change list', 'duplicator-pro'); ?>
                </button>
            </span>
        </div>
    </div>
</div>
