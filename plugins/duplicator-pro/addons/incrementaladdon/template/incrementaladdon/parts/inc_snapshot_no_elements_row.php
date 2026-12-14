<?php

/**
 * Empty-page row of the incremental snapshots list.
 *
 * Mirrors admin_pages/packages/no_elements_row.php. Reachable when a paged
 * request lands past the end of the chain or the "local" filter matches
 * nothing — an empty chain renders the empty state screen instead.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$isLocalFilter = $tplMng->getDataValueBool('isLocalFilter');
?>
<tr class="dupli-nopackages">
    <td colspan="10" class="dup-list-nopackages">
        <br />
        <i class="fa fa-archive fa-sm"></i>
        <?php esc_html_e("No Snapshots Found", 'duplicator-pro'); ?><br />
        <i>
            <?php if ($isLocalFilter) : ?>
                <?php esc_html_e("No snapshots have been downloaded to this site yet.", 'duplicator-pro'); ?>
            <?php else : ?>
                <?php esc_html_e("There are no snapshots on this page.", 'duplicator-pro'); ?>
            <?php endif; ?>
        </i>
    </td>
</tr>
