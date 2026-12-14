<?php

/**
 * Incremental snapshots list.
 *
 * Same table shell, classes and footer/pagination presentation as the standard
 * Backups list (admin_pages/packages/main.php); only the column content differs.
 */

defined("ABSPATH") or die("");

use Duplicator\Views\PackageListTable;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshots      = $tplMng->getDataValueArrayRequired('snapshots');
$total          = $tplMng->getDataValueIntRequired('totalSnapshots');
$perPage        = $tplMng->getDataValueIntRequired('perPage');
$isRunning      = $tplMng->getDataValueBoolRequired('isPackageRunning');
$isBlocked      = $tplMng->getDataValueBoolRequired('incrementalBlocked');
$blockedTooltip = $tplMng->getDataValueStringRequired('incrementalBlockedMessage');
$canCreate      = $tplMng->getDataValueBoolRequired('canCreate');
$canResetChain  = $tplMng->getDataValueBoolRequired('canResetChain');
$resetBlocked   = $tplMng->getDataValueBoolRequired('resetChainBlocked');
$resetBlockMsg  = $tplMng->getDataValueStringRequired('resetChainBlockedMessage');
$snapshotCount  = $tplMng->getDataValueIntRequired('snapshotCount');
$pager          = $tplMng->getDataValueObjRequired('pager', PackageListTable::class);
$stopBuildKey   = $tplMng->getDataValueStringRequired('stopBuildActionKey');
$isLocalFilter  = $tplMng->getDataValueBoolRequired('isLocalFilter');
$localCount     = $tplMng->getDataValueIntRequired('localSnapshotCount');
$listAllUrl     = $tplMng->getDataValueStringRequired('listAllUrl');
$listLocalUrl   = $tplMng->getDataValueStringRequired('listLocalUrl');
$rendered       = count($snapshots);

$runNowTooltip = __(
    'Creates one extra snapshot of the files and database tables changed since the last snapshot.
    It is added to the same chain and the schedule is left untouched.',
    'duplicator-pro'
);
$resetTooltip  = sprintf(
    /* translators: %d: number of snapshots in the chain */
    _n(
        'Deletes the %d snapshot in this chain and starts a new baseline on the next run. Use it after a major site
        rebuild, when old change history is no longer worth keeping. This cannot be undone.',
        'Deletes all %d snapshots in this chain and starts a new baseline on the next run. Use it after a major site
        rebuild, when old change history is no longer worth keeping. This cannot be undone.',
        $snapshotCount,
        'duplicator-pro'
    ),
    $snapshotCount
);
?>
<div class="margin-top-2">
    <div class="dupli-inc-snapshots-head">
        <h3 class="title margin-bottom-0"><?php esc_html_e('Snapshots', 'duplicator-pro'); ?></h3>
        <div class="dupli-inc-snapshots-actions margin-top-1">
            <span class="dupli-inc-snapshot-filter">
                <label for="dupli-inc-snapshot-filter"><?php esc_html_e('Show:', 'duplicator-pro'); ?></label>
                <select id="dupli-inc-snapshot-filter" class="small margin-bottom-0">
                    <option value="<?php echo esc_url($listAllUrl); ?>" <?php selected(!$isLocalFilter); ?>>
                        <?php
                        printf(
                            /* translators: %s: number of snapshots */
                            esc_html__('All (%s)', 'duplicator-pro'),
                            esc_html(number_format_i18n($snapshotCount))
                        );
                        ?>
                    </option>
                    <option value="<?php echo esc_url($listLocalUrl); ?>" <?php selected($isLocalFilter); ?>>
                        <?php
                        printf(
                            /* translators: %s: number of snapshots with an archive on this site */
                            esc_html__('Local (%s)', 'duplicator-pro'),
                            esc_html(number_format_i18n($localCount))
                        );
                        ?>
                    </option>
                </select>
            </span>

            <?php if ($canCreate) : ?>
                <span
                    class="dupli-inc-tooltip-wrap"
                    data-tooltip-title="<?php esc_attr_e('Back Up Changes Now', 'duplicator-pro'); ?>"
                    data-tooltip="<?php echo esc_attr($isBlocked ? $blockedTooltip : $runNowTooltip); ?>">
                    <button
                        type="button"
                        id="dupli-inc-run-now"
                        class="button hollow secondary small margin-bottom-0"
                        <?php disabled($isBlocked); ?>>
                        <?php esc_html_e('Back Up Changes Now', 'duplicator-pro'); ?>
                    </button>
                </span>
            <?php endif; ?>

            <?php if ($canResetChain) : ?>
                <span
                    class="dupli-inc-tooltip-wrap"
                    data-tooltip-title="<?php esc_attr_e('Reset Backup Chain', 'duplicator-pro'); ?>"
                    data-tooltip="<?php echo esc_attr($resetBlocked ? $resetBlockMsg : $resetTooltip); ?>">
                    <button
                        type="button"
                        id="dupli-inc-reset-chain"
                        class="button hollow small margin-bottom-0 dupli-inc-btn-danger"
                        <?php disabled($snapshotCount === 0 || $resetBlocked); ?>>
                        <?php esc_html_e('Reset Backup Chain…', 'duplicator-pro'); ?>
                    </button>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <form id="form-duplicator" method="post">
        <?php $tplMng->getAction($stopBuildKey)->getActionNonceFileds(); ?>
        <input type="hidden" id="stop-backup-id" name="stop-backup-id" />

        <table
            class="widefat dup-table-list dup-packtbl striped dupli-inc-snapshots-table"
            aria-label="<?php esc_attr_e('Snapshot List', 'duplicator-pro'); ?>">
            <?php
            $tplMng->render('incrementaladdon/parts/inc_snapshot_table_head');

            if ($rendered === 0) {
                $tplMng->render('incrementaladdon/parts/inc_snapshot_no_elements_row', ['isLocalFilter' => $isLocalFilter]);
            } else {
                foreach ($snapshots as $snapshot) {
                    $tplMng->render('incrementaladdon/parts/inc_snapshot_row', ['snapshot' => $snapshot]);
                }
            }

            $tplMng->render('incrementaladdon/parts/inc_snapshot_table_foot');
            ?>
        </table>
    </form>

    <?php if ($total > $perPage) { ?>
        <form id="form-duplicator-nav" method="post">
            <div class="dup-paged-nav tablenav">
                <?php if ($isRunning) { ?>
                    <div id="dupli-paged-progress" class="padding-right-half">
                        <i class="fas fa-circle-notch fa-spin fa-lg fa-fw"></i>
                        <i><?php esc_html_e('Paging disabled during build...', 'duplicator-pro'); ?></i>
                    </div>
                <?php } else { ?>
                    <div id="dupli-paged-buttons">
                        <?php $pager->display_pagination($total, $perPage); ?>
                    </div>
                <?php } ?>
            </div>
        </form>
    <?php } else { ?>
        <div class="float-right padding-half">
            <?php echo esc_html(sprintf(_n('%s item', '%s items', $total, 'duplicator-pro'), number_format_i18n($total))); ?>
        </div>
    <?php } ?>
</div>
