<?php

/**
 * Change-details modal: the file tree and table rows recorded for one snapshot
 */

defined('ABSPATH') || exit;

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\ChangeTreeBuilder;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\TableChangeRows;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshotName   = $tplMng->getDataValueString('snapshotName');
$hasManifest    = $tplMng->getDataValueBool('hasManifest');
$message        = $tplMng->getDataValueString('message');
$counts         = $tplMng->getDataValueArray('counts');
$totalFiles     = $tplMng->getDataValueInt('totalFiles');
$unwatchedFiles = $tplMng->getDataValueInt('unwatchedFiles');
$truncated      = $tplMng->getDataValueBool('truncated');
$dumpRecorded   = $tplMng->getDataValueBool('dumpRecorded');
$tables         = $tplMng->getDataValueArray('tables');

$helpTooltip = __(
    'What this snapshot added to the backup compared with the previous one: the files in the archive and the tables whose data was exported.',
    'duplicator-pro'
) . ' ' . __('Items marked unwatched are backed up too, but their changes alone never trigger a backup.', 'duplicator-pro');

$statuses = [
    IncrementalChangeManifest::STATUS_ADDED,
    IncrementalChangeManifest::STATUS_MODIFIED,
    IncrementalChangeManifest::STATUS_DELETED,
];

$statusLabels = [
    TableChangeRows::STATUS_MODIFIED => __('Modified Rows', 'duplicator-pro'),
    TableChangeRows::STATUS_NEW      => __('New Rows', 'duplicator-pro'),
    TableChangeRows::STATUS_DROPPED  => __('Table Removed', 'duplicator-pro'),
];

$statusClasses = [
    TableChangeRows::STATUS_MODIFIED => 'dup-inc-status-modified',
    TableChangeRows::STATUS_NEW      => 'dup-inc-status-new',
    TableChangeRows::STATUS_DROPPED  => 'dup-inc-status-dropped',
];

$maxRenderedTables = ServicesIncrementalBackup::MAX_MODAL_TABLE_ROWS;
$hiddenTables      = max(0, count($tables) - $maxRenderedTables);
$renderTables      = ($hiddenTables > 0 ? array_slice($tables, 0, $maxRenderedTables, true) : $tables);
?>
<div class="dupli-inc-change-modal padding-1">
    <h3 class="margin-bottom-0">
        <?php esc_html_e('Snapshot Change Details', 'duplicator-pro'); ?>
        <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
            data-tooltip-title="<?php esc_attr_e('Snapshot Change Details', 'duplicator-pro'); ?>"
            data-tooltip="<?php echo esc_attr($helpTooltip); ?>"></i>
    </h3>

    <p class="dupli-inc-change-subtitle"><?php echo esc_html($snapshotName); ?></p>

    <?php if (!$hasManifest) : ?>
        <p class="dupli-inc-change-message margin-bottom-0"><?php echo esc_html($message); ?></p>
    <?php else : ?>
        <div class="dupli-inc-change-summary">
            <?php foreach ($statuses as $status) : ?>
                <span class="dupli-inc-change-chip dupli-inc-chip-<?php echo esc_attr($status); ?>">
                    <?php
                    printf(
                        /* translators: %1$s: status label, %2$s: file count */
                        esc_html__('%1$s: %2$s', 'duplicator-pro'),
                        esc_html(ChangeTreeBuilder::getStatusLabel($status)),
                        esc_html(number_format_i18n((int) ($counts[$status] ?? 0)))
                    );
                    ?>
                </span>
            <?php endforeach; ?>
            <span class="dupli-inc-change-chip">
                <?php
                printf(
                    /* translators: %s: total number of changed files */
                    esc_html(_n('%s file total', '%s files total', $totalFiles, 'duplicator-pro')),
                    esc_html(number_format_i18n($totalFiles))
                );
                ?>
            </span>
            <?php if ($unwatchedFiles > 0) : ?>
                <span class="dupli-inc-change-chip dupli-inc-chip-unwatched">
                    <?php
                    printf(
                        /* translators: %s: number of changed files under unwatched paths */
                        esc_html(_n('%s in an unwatched path', '%s in unwatched paths', $unwatchedFiles, 'duplicator-pro')),
                        esc_html(number_format_i18n($unwatchedFiles))
                    );
                    ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($truncated) : ?>
            <p class="dupli-inc-change-truncated">
                <i class="fa-solid fa-circle-info"></i>
                <?php
                esc_html_e(
                    'This snapshot changed more files than the list can hold, so not every changed file is listed. The counts above are complete.',
                    'duplicator-pro'
                );
                ?>
            </p>
        <?php endif; ?>

        <div class="dupli-inc-change-section">
            <div class="dupli-inc-tree-section">
                <div class="tree-nav-bar">
                    <div class="container">
                        <span class="dupli-inc-tree-title"><?php esc_html_e('Changed files', 'duplicator-pro'); ?></span>
                        <span class="size"><?php esc_html_e('Size', 'duplicator-pro'); ?></span>
                        <span class="nodes"><?php esc_html_e('Files', 'duplicator-pro'); ?></span>
                    </div>
                </div>
                <div class="data">
                    <div id="dupli-inc-change-tree" class="dupli-inc-tree-wrapper"></div>
                </div>
            </div>

            <ul class="dupli-inc-change-legend no-bullet">
                <?php foreach ($statuses as $status) : ?>
                    <li>
                        <span class="dupli-inc-legend-dot dupli-inc-node-<?php echo esc_attr($status); ?>"></span>
                        <?php echo esc_html(ChangeTreeBuilder::getStatusLabel($status)); ?>
                    </li>
                <?php endforeach; ?>
                <?php if ($unwatchedFiles > 0) : ?>
                    <li>
                        <span class="dupli-inc-legend-dot dupli-inc-node-unwatched"></span>
                        <?php esc_html_e('In an unwatched path', 'duplicator-pro'); ?>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="dupli-inc-change-section">
            <h4 class="dupli-inc-change-heading"><?php esc_html_e('Database', 'duplicator-pro'); ?></h4>

            <?php if (count($tables) === 0) : ?>
                <p class="dupli-inc-change-message margin-bottom-0">
                    <?php esc_html_e('The database was unchanged, so no table data was included in this snapshot.', 'duplicator-pro'); ?>
                </p>
            <?php else : ?>
                <p class="dup-inc-dry-run-subtitle margin-bottom-1">
                    <?php if ($dumpRecorded) : ?>
                        <?php
                        printf(
                            /* translators: %s: number of changed tables whose data file is in the snapshot */
                            esc_html(_n(
                                '%s changed table is included in this snapshot:',
                                '%s changed tables are included in this snapshot:',
                                count($tables),
                                'duplicator-pro'
                            )),
                            esc_html(number_format_i18n(count($tables)))
                        );
                        ?>
                    <?php else : ?>
                        <?php esc_html_e('These tables differed from the previous snapshot:', 'duplicator-pro'); ?>
                    <?php endif; ?>
                </p>
                <div class="dup-inc-dry-run-scroll">
                    <table class="dup-inc-dry-run-table">
                        <thead>
                            <tr>
                                <th class="dup-inc-col-table"><?php esc_html_e('Table', 'duplicator-pro'); ?></th>
                                <th class="dup-inc-col-status"><?php esc_html_e('Status', 'duplicator-pro'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($renderTables as $tableName => $info) :
                                $status = (string) ($info['status'] ?? '');
                                $label  = $statusLabels[$status] ?? $status;
                                $cls    = $statusClasses[$status] ?? '';
                                ?>
                                <tr>
                                    <td class="dup-inc-col-table">
                                        <code><?php echo esc_html((string) $tableName); ?></code>
                                        <?php if (isset($info['watched']) && !$info['watched']) : ?>
                                            <span class="dup-inc-status-badge dup-inc-status-unwatched"><?php esc_html_e('Unwatched', 'duplicator-pro'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="dup-inc-col-status">
                                        <span class="dup-inc-status-badge <?php echo esc_attr($cls); ?>">
                                            <?php echo esc_html($label); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($hiddenTables > 0) : ?>
                    <p class="dup-inc-dry-run-hint margin-top-1 margin-bottom-0">
                        <?php
                        printf(
                            /* translators: %s: number of tables not listed */
                            esc_html(_n(
                                '%s more table is not listed here.',
                                '%s more tables are not listed here.',
                                $hiddenTables,
                                'duplicator-pro'
                            )),
                            esc_html(number_format_i18n($hiddenTables))
                        );
                        ?>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
