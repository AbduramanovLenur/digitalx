<?php

/**
 * Column headers of the incremental snapshots list.
 *
 * Mirrors admin_pages/packages/packages_table_head.php: same column classes and
 * order, with the Backup-specific headings relabelled for snapshots.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$totalElements = $tplMng->getDataValueIntRequired('totalSnapshots');

$tooltipTypeContent = $tplMng->render('incrementaladdon/parts/inc_snapshot_type_legend', [], false);

$tooltipSizeContent = __(
    'Space the snapshot occupies on Duplicator Cloud, which is what counts against your storage quota.
    Snapshots are stored extracted, so this differs from the size of the archive that was uploaded.
    A snapshot Duplicator Cloud reported no size for shows its archive size instead.',
    'duplicator-pro'
);

$tooltipLocalContent = __(
    'Snapshots whose archive is stored on this site, ready to restore without fetching it from Duplicator Cloud.
    The size is that of the full archive rebuilt for the download, so it is larger than the snapshot size.',
    'duplicator-pro'
);
?>
<h2 class="screen-reader-text"><?php esc_html_e('Snapshots list', 'duplicator-pro') ?></h2>
<thead>
    <tr>
        <th class="dup-check-column"></th>
        <th class="dup-note-column">
            <?php esc_html_e("Changes captured", 'duplicator-pro') ?>
        </th>
        <th class="dup-storages-column">
            <?php esc_html_e("Storages", 'duplicator-pro') ?>
        </th>
        <th class="dup-flags-column">
            <?php esc_html_e("Type", 'duplicator-pro') ?>&nbsp;
            <i
                class="fa-solid fa-circle-info"
                data-tooltip-title="<?php esc_attr_e("Snapshot Types", 'duplicator-pro'); ?>"
                data-tooltip="<?php echo esc_attr($tooltipTypeContent); ?>"
            ></i>
        </th>
        <th class="dup-size-column">
            <?php esc_html_e("Size", 'duplicator-pro') ?>&nbsp;
            <i
                class="fa-solid fa-circle-info"
                data-tooltip="<?php echo esc_attr($tooltipSizeContent); ?>"
            ></i>
        </th>
        <th class="dup-age-column">
            <?php esc_html_e("Age", 'duplicator-pro') ?>
        </th>
        <th class="dupli-inc-local-column">
            <?php esc_html_e("Local", 'duplicator-pro') ?>&nbsp;
            <i
                class="fa-solid fa-circle-info"
                data-tooltip="<?php echo esc_attr($tooltipLocalContent); ?>"
            ></i>
        </th>
        <th class="dup-download-column"></th>
        <th class="dup-restore-column"></th>
        <th id="dup-header-chkall" class="dup-details-column">
            <?php if ($totalElements > 0) { ?>
                <span class="link-style" title="<?php esc_attr_e('Expand/Collapse All', 'duplicator-pro'); ?>">
                    <i class="fa-solid fa-plus"></i>
                </span>
            <?php } ?>
        </th>
    </tr>
</thead>
