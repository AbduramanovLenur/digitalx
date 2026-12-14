<?php

/**
 * Template for Incremental Backups page (Backups tab)
 */

defined("ABSPATH") or die("");

use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$isStorageValid = $tplMng->getDataValueBoolRequired('isStorageValid');

if (!$isStorageValid && !$tplMng->getDataValueBoolRequired('isStorageConnected')) {
    $tplMng->render('incrementaladdon/parts/inc_sell_up');
    $tplMng->render('incrementaladdon/incremental_sell_up_scripts');
    return;
}

$snapshotCount = $tplMng->getDataValueIntRequired('snapshotCount');
$hasSnapshots  = ($snapshotCount > 0);
?>
<div class="dupli-inc-page">
    <?php if ($tplMng->getDataValueBoolRequired('isLicenseBlocked')) {
        $tplMng->render('incrementaladdon/parts/inc_license_blocked');
    } ?>

    <?php if (!$isStorageValid) {
        $tplMng->render('incrementaladdon/parts/inc_storage_unavailable');
    } ?>

    <?php if ($hasSnapshots) : ?>
        <div class="dupli-inc-grid">
            <?php
            $tplMng->render('incrementaladdon/parts/inc_chain_card');
            $tplMng->render('incrementaladdon/parts/inc_changes_card');
            ?>
        </div>

        <?php $tplMng->render('incrementaladdon/parts/inc_snapshots_list'); ?>
    <?php else : ?>
        <?php $tplMng->render('incrementaladdon/parts/inc_empty_state'); ?>
    <?php endif; ?>
</div>

<?php
$tplMng->render('incrementaladdon/incremental_scripts');
$tplMng->render('incrementaladdon/incremental_run_now_scripts');
$tplMng->render('incrementaladdon/incremental_dry_run_scripts');

if ($hasSnapshots) {
    if ($tplMng->getDataValueBoolRequired('canResetChain')) {
        $tplMng->render('incrementaladdon/incremental_reset_chain_scripts');
    }
    $tplMng->render('incrementaladdon/incremental_download_scripts');
    $tplMng->render('incrementaladdon/incremental_change_details_scripts');
    $tplMng->render('incrementaladdon/incremental_delete_local_scripts');
    $tplMng->render(
        'admin_pages/packages/packages_scripts',
        [
            'stattiBackupType' => IncrementalBackup::getType(),
            'isFilteredList'   => $tplMng->getDataValueBool('isLocalFilter'),
        ]
    );
}
