<?php

/**
 * One row of the incremental snapshots list.
 *
 * Mirrors admin_pages/packages/package_row_complete.php and
 * package_row_incomplete.php: same row/cell classes, same action cells and the
 * same expandable details row. Only the column content is incremental-specific.
 */

defined("ABSPATH") or die("");

use Duplicator\Core\CapMng;
use Duplicator\Package\AbstractPackage;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshot   = $tplMng->getDataValueArrayRequired('snapshot');
$package    = $snapshot['package'];
$id         = (int) $snapshot['id'];
$status     = (int) $snapshot['status'];
$isComplete = (bool) $snapshot['isComplete'];
$available  = (bool) $snapshot['isBackupAvailable'];

// While Duplicator Cloud is still processing the backup, the completed row is
// replaced by a processing variant that keeps this table's column content and
// adds the progress sub-row the remote-sync polling scripts drive.
if (!empty($snapshot['isRemoteProcessing'])) {
    $tplMng->render(
        'incrementaladdon/parts/inc_snapshot_remote_processing_row',
        ['snapshot' => $snapshot]
    );
    return;
}

$rowClasses = [
    '',
    'dup-row',
    ($isComplete ? 'dup-row-complete' : 'dup-row-incomplete'),
];
$rowClasses = apply_filters('duplicator_package_row_classes', $rowClasses, $package);
$rowCSS     = trim(implode(' ', $rowClasses));

$txtBackupNotAvailable = __('Backup doesn\'t exist', 'duplicator-pro');
$hasChangeDetails      = !empty($snapshot['hasChangeDetails']);
$changeDetailsTooltip  = __('See the files and tables this snapshot captured', 'duplicator-pro');

// The remote-sync scripts update a marked size cell in place once the cloud settles the figure.
$sizeCellCSS = 'dup-size-column' . (!empty($snapshot['isSizeStale']) ? ' dupli-inc-size-recalculating' : '');
?>
<tr
    id="dup-row-pack-id-<?php echo (int) $id; ?>"
    data-package-id="<?php echo (int) $id; ?>"
    data-status="<?php echo (int) $status; ?>"
    <?php // The filename embeds the Backup hash; download and restore both need it ?>
    <?php if (CapMng::can(CapMng::CAP_EXPORT, false) || CapMng::can(CapMng::CAP_BACKUP_RESTORE, false)) : ?>
    data-archive-name="<?php echo esc_attr((string) $snapshot['archiveName']); ?>"
    <?php endif; ?>
    class="<?php echo esc_attr($rowCSS); ?>">
    <td class="dup-check-column dup-cell-chk"></td>
    <td class="dup-note-column">
        <?php if ($hasChangeDetails) : ?>
            <a
                href="#"
                class="dupli-inc-change-details-trigger link-style"
                data-package-id="<?php echo (int) $id; ?>"
                data-tooltip="<?php echo esc_attr($changeDetailsTooltip); ?>">
                <?php echo esc_html((string) $snapshot['changes']); ?>
            </a>
        <?php else : ?>
            <?php echo esc_html((string) $snapshot['changes']); ?>
        <?php endif; ?>
    </td>
    <td class="dup-storages-column">
    </td>
    <td class="dup-flags-column">
        <?php echo esc_html((string) $snapshot['typeLabel']); ?>
    </td>
    <td class="<?php echo esc_attr($sizeCellCSS); ?>">
        <?php echo esc_html((string) $snapshot['size']); ?>
    </td>
    <td
        class="dup-age-column"
        data-tooltip="<?php echo esc_attr((string) $snapshot['created']); ?>">
        <?php echo esc_html((string) $snapshot['age']); ?>
    </td>
    <td class="dupli-inc-local-column">
        <?php if (!empty($snapshot['isLocal'])) : ?>
            <i class="fa-solid fa-check success-color" aria-hidden="true"></i>
            <span class="screen-reader-text"><?php esc_html_e('Yes', 'duplicator-pro'); ?></span>
            <?php echo esc_html((string) $snapshot['localSize']); ?>
        <?php else : ?>
            <span aria-hidden="true">&ndash;</span>
            <span class="screen-reader-text"><?php esc_html_e('No', 'duplicator-pro'); ?></span>
        <?php endif; ?>
    </td>
    <?php if ($isComplete) : ?>
        <td class="dup-cell-btns dup-download-column" <?php echo $available ? '' : 'data-tooltip="' . esc_attr($txtBackupNotAvailable) . '"'; ?>>
            <?php $tplMng->render('admin_pages/packages/row_parts/download_buttons', ['package' => $package]); ?>
        </td>
        <td class="dup-cell-btns dup-restore-column" <?php echo $available ? '' : 'data-tooltip="' . esc_attr($txtBackupNotAvailable) . '"'; ?>>
            <?php $tplMng->render('admin_pages/packages/row_parts/restore_backup_button', ['package' => $package]); ?>
        </td>
        <td class="dup-cell-btns dup-cell-toggle-btn dup-toggle-details dup-details-column">
            <span class="full-cell-button link-style">
                <i class="fa-solid fa-plus"></i>
            </span>
        </td>
    <?php else : ?>
        <td class="dup-cell-incomplete no-select" colspan="3">
            <i><?php esc_html_e('Creating Backup ...', 'duplicator-pro'); ?></i>
        </td>
    <?php endif; ?>
</tr>
<?php
if ($isComplete) : ?>
    <tr id="dup-row-pack-id-<?php echo (int) $id; ?>-details" class="dup-row-details no-display">
        <?php $tplMng->render('admin_pages/packages/row_parts/details_package', ['package' => $package]); ?>
    </tr>
<?php endif;

if ($status > AbstractPackage::STATUS_PRE_PROCESS && $status < AbstractPackage::STATUS_COMPLETE) {
    $tplMng->render(
        'admin_pages/packages/package_row_building',
        [
            'package' => $package,
            'status'  => $status,
        ]
    );
}
