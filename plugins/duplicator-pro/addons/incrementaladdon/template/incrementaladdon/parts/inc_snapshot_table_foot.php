<?php

/**
 * Footer of the incremental snapshots list.
 *
 * Mirrors admin_pages/packages/packages_table_foot.php: same status-info bar with
 * the total on the left and the age of the newest entry on the right.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$totalElements   = $tplMng->getDataValueIntRequired('totalSnapshots');
$lastSnapshotAge = $tplMng->getDataValueStringRequired('lastSnapshotAge');
?>
<tfoot>
    <tr>
        <th colspan="10">
            <div class="dup-pack-status-info">
                <span class="float-right">
                    <?php
                    printf(
                        /* translators: %s: total number of snapshots in the chain */
                        esc_html(_n('Total: %s snapshot', 'Total: %s snapshots', $totalElements, 'duplicator-pro')),
                        esc_html(number_format_i18n($totalElements))
                    );
                    ?>
                </span>
            </div>
        </th>
    </tr>
</tfoot>
