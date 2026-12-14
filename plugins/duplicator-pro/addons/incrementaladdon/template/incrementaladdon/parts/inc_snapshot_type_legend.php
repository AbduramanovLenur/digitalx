<?php

/**
 * Snapshot type legend rendered inside the Type column tooltip.
 *
 * Mirrors admin_pages/packages/packages_table_head_status_icons.php.
 */

use Duplicator\Views\KsesHelper;

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$entries = [
    __('<b>Baseline</b> — the first full copy the rest of the chain is built on', 'duplicator-pro'),
    __('<b>Scheduled</b> — created automatically by the incremental schedule', 'duplicator-pro'),
    __('<b>Manual</b> — started with the Back Up Changes Now button', 'duplicator-pro'),
];
?>
<ul class="no-bullet">
    <?php foreach ($entries as $entry) { ?>
        <li><?php echo wp_kses($entry, KsesHelper::GEN_TAGS); ?></li>
    <?php } ?>
</ul>
