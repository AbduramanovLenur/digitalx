<?php

/**
 * Filters tab content for the incremental Template editor
 *
 * Replaces the shared Filters panel: the components choice is reduced to the
 * one option incremental backups allow, and the plain path/table exclude
 * controls are swapped for the incremental variants that also drive change detection.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */
?>
<div class="filter-files-tab-content">
    <?php $tplMng->render('incrementaladdon/parts/inc_template_components'); ?>
    <?php $tplMng->render('incrementaladdon/parts/inc_template_paths'); ?>
    <?php $tplMng->render('incrementaladdon/parts/inc_template_tables'); ?>
</div>
