<?php

/**
 * Row of a completed snapshot Duplicator Cloud is still processing: the same
 * column content as the normal snapshot row, paired with the build-style
 * progress sub-row. Keeps the row identity attributes and the dup-remote-*
 * hooks the remote-sync polling scripts target.
 */

defined("ABSPATH") or die("");

use Duplicator\Package\AbstractPackage;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshot = $tplMng->getDataValueArrayRequired('snapshot');
$id       = (int) $snapshot['id'];
$percent  = $snapshot['remotePercent'];
?>
<tr
    id="dup-row-pack-id-<?php echo (int) $id; ?>"
    data-package-id="<?php echo (int) $id; ?>"
    data-status="<?php echo (int) AbstractPackage::STATUS_COMPLETE; ?>"
    class="dup-row dup-row-incomplete dup-remote-processing-row">
    <td class="dup-check-column dup-cell-chk"></td>
    <td class="dup-note-column">
        <?php echo esc_html((string) $snapshot['changes']); ?>
    </td>
    <td class="dup-storages-column">
    </td>
    <td class="dup-flags-column">
        <?php echo esc_html((string) $snapshot['typeLabel']); ?>
    </td>
    <td class="dup-size-column">
        <?php echo esc_html((string) $snapshot['size']); ?>
    </td>
    <td
        class="dup-age-column"
        data-tooltip="<?php echo esc_attr((string) $snapshot['created']); ?>">
        <?php echo esc_html((string) $snapshot['age']); ?>
    </td>
    <td class="dupli-inc-local-column">
        <span aria-hidden="true">&ndash;</span>
        <span class="screen-reader-text"><?php esc_html_e('No', 'duplicator-pro'); ?></span>
    </td>
    <td class="dup-cell-incomplete no-select" colspan="3">
        <i><?php esc_html_e('Processing on Duplicator Cloud ...', 'duplicator-pro'); ?></i>
    </td>
</tr>
<tr class="dup-row-progress dup-remote-progress-row" data-package-id="<?php echo (int) $id; ?>">
    <td colspan="10">
        <div class="wp-filter dup-build-msg">
            <div class="dupli-progress-status-message">
                <div class="status-hdr">
                    <span><?php esc_html_e('Processing on Duplicator Cloud', 'duplicator-pro'); ?></span>&nbsp;
                    <i class="fa fa-gear fa-sm fa-spin"></i>&nbsp;
                    <span class="dup-remote-percent"><?php echo $percent === null ? '' : (int) $percent . '%'; ?></span>
                </div>
                <small class="xsmall dup-remote-message"><?php echo esc_html((string) $snapshot['remoteMessage']); ?></small>
            </div>
            <div class="dup-progress-bar-area">
                <div class="dupli-meter-wrapper">
                    <div class="dupli-meter green dupli-fullsize">
                        <span></span>
                    </div>
                    <span class="text"></span>
                </div>
            </div>
        </div>
    </td>
</tr>
