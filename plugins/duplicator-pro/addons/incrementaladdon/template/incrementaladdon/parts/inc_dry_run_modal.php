<?php

/**
 * Template for Incremental Backup Dry Run modal content
 */

defined('ABSPATH') || exit;

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$hasPreviousSnapshot = $tplMng->getDataValueBool('hasPreviousSnapshot', false);
$message             = $tplMng->getDataValueString('message', '');
$dbChanged           = $tplMng->getDataValueBool('dbChanged', false);
$tables              = $tplMng->getDataValueArray('tables', []);

$maxRenderedTables = ServicesIncrementalBackup::MAX_MODAL_TABLE_ROWS;

$statusLabels = [
    'modified' => __('Modified Rows', 'duplicator-pro'),
    'new'      => __('New Rows', 'duplicator-pro'),
    'dropped'  => __('Table Removed', 'duplicator-pro'),
];

$statusClasses = [
    'modified' => 'dup-inc-status-modified',
    'new'      => 'dup-inc-status-new',
    'dropped'  => 'dup-inc-status-dropped',
];

$changedTables = array_filter(
    $tables,
    static fn($info): bool => isset($info['status']) && $info['status'] !== 'unchanged'
);
$hiddenCount   = max(0, count($changedTables) - $maxRenderedTables);
$renderTables  = ($hiddenCount > 0 ? array_slice($changedTables, 0, $maxRenderedTables, true) : $changedTables);
?>
<div class="dup-inc-dry-run-modal padding-1">
    <h3 class="margin-bottom-1"><?php esc_html_e('Change Detection Results', 'duplicator-pro'); ?></h3>

    <?php if (!$hasPreviousSnapshot) : ?>
        <p class="dup-inc-dry-run-message margin-bottom-0"><?php echo esc_html($message); ?></p>
    <?php elseif (!$dbChanged) : ?>
        <p class="dup-inc-dry-run-message margin-bottom-0">
            <?php esc_html_e('No database changes detected since last backup.', 'duplicator-pro'); ?>
        </p>
    <?php else : ?>
        <p class="dup-inc-dry-run-subtitle margin-bottom-1">
            <?php esc_html_e('The following tables have changed since the last backup:', 'duplicator-pro'); ?>
        </p>
        <div class="dup-inc-dry-run-scroll">
            <table class="dup-inc-dry-run-table">
                <thead>
                    <tr>
                        <th class="dup-inc-col-table"><?php esc_html_e('Table', 'duplicator-pro'); ?></th>
                        <th class="dup-inc-col-status"><?php esc_html_e('Status', 'duplicator-pro'); ?></th>
                        <th class="dup-inc-col-unwatch">
                            <input type="checkbox" class="dup-inc-unwatch-all">
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($renderTables) === 0) : ?>
                        <tr>
                            <td colspan="3"><?php esc_html_e('No changed tables', 'duplicator-pro'); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($renderTables as $tableName => $info) :
                            $status = (string) $info['status'];
                            $label  = $statusLabels[$status] ?? $status;
                            $cls    = $statusClasses[$status] ?? '';
                            ?>
                            <tr>
                                <td class="dup-inc-col-table">
                                    <code><?php echo esc_html((string) $tableName); ?></code>
                                </td>
                                <td class="dup-inc-col-status">
                                    <span class="dup-inc-status-badge <?php echo esc_attr($cls); ?>">
                                        <?php echo esc_html($label); ?>
                                    </span>
                                </td>
                                <td class="dup-inc-col-unwatch">
                                    <input
                                        type="checkbox"
                                        class="dup-inc-unwatch-cb"
                                        value="<?php echo esc_attr((string) $tableName); ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($hiddenCount > 0) : ?>
            <p class="dup-inc-dry-run-hint margin-top-1 margin-bottom-0">
                <?php
                printf(
                    /* translators: %s: number of changed tables not listed */
                    esc_html(_n(
                        '%s more changed table is not listed here. It is still included in change detection and backups.',
                        '%s more changed tables are not listed here. They are still included in change detection and backups.',
                        $hiddenCount,
                        'duplicator-pro'
                    )),
                    esc_html(number_format_i18n($hiddenCount))
                );
                ?>
            </p>
        <?php endif; ?>

        <?php if (count($renderTables) > 0) : ?>
            <div class="dup-inc-dry-run-actions display-flex margin-top-1">
                <button type="button" class="button secondary small margin-bottom-0 dup-inc-unwatch-btn" disabled>
                    <?php esc_html_e('Unwatch Selected', 'duplicator-pro'); ?>
                </button>
                <span class="dup-inc-dry-run-hint">
                    <?php esc_html_e("Unwatched tables stay in the backup but won't trigger one.", 'duplicator-pro'); ?>
                </span>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <p class="dup-inc-dry-run-files-note">
        <?php esc_html_e(
            'File changes are not part of this check. They are detected while the backup runs, and each snapshot
            lists the files it added, changed or removed in its change details.',
            'duplicator-pro'
        ); ?>
    </p>
</div>
