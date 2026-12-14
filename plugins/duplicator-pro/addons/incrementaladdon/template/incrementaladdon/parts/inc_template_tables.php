<?php

/**
 * Three-state table list for the incremental Template editor
 *
 * Every table takes part in incremental backups in one of three ways:
 * "Backup" (archived, changes trigger a snapshot), "Unwatch" (archived,
 * changes never trigger) or "Exclude" (left out of the archive, never
 * triggers).
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$tables             = $tplMng->getDataValueArrayRequired('tables');
$dbPrefix           = $tplMng->getDataValueStringRequired('dbPrefix');
$isMultisite        = $tplMng->getDataValueBoolRequired('isMultisite');
$prefixFilterForced = $tplMng->getDataValueBoolRequired('prefixFilterForced');

$template          = $tplMng->getDataValueObjRequired('template', Duplicator\Models\TemplateEntity::class);
$dbPrefixFilter    = $template->databasePrefixFilter || $prefixFilterForced;
$dbPrefixSubFilter = $template->databasePrefixSubFilter;

$requiredTooltip = __(
    'Duplicator writes to this table while the backup runs, so it can never be used for change detection.',
    'duplicator-pro'
);
$coreTooltip     = __(
    'WordPress core table — excluding it from the backup can cause your site or plugins to not work correctly after install.',
    'duplicator-pro'
);
$tablesTooltip   = __(
    'Excluded tables are left out of the backup entirely and never trigger a snapshot.
    Tables set to Unwatch stay in the backup but never trigger one.',
    'duplicator-pro'
) . '<br><br>' . __(
    'WordPress core tables in red with an * can be unwatched but not excluded.',
    'duplicator-pro'
);

$toolTipPrefixFilterContent = sprintf(
    __(
        'By enabling this option all tables that do not start with the prefix <b>"%s"</b> are excluded from the Backup.',
        'duplicator-pro'
    ),
    esc_html($dbPrefix)
) . ' ' .
    __(
        'This option is useful for multiple WordPress installs in the same database or if several applications are installed in the same database.',
        'duplicator-pro'
    );

$toolTipSubsiteFilterContent =
    __('Enabling this option excludes all tables associated with deleted sites from the Backup.', 'duplicator-pro') . '<br><br>' .
    __('With this option only the tables of currently existing sites will be included in the backup.', 'duplicator-pro');

$coreLockTooltip = __('WordPress core tables can be unwatched but not excluded.', 'duplicator-pro');

// Order of the segmented control; also the order the arrow keys walk.
$tableStates = [
    'include'   => __('Backup', 'duplicator-pro'),
    'unwatched' => __('Unwatch', 'duplicator-pro'),
    'exclude'   => __('Exclude', 'duplicator-pro'),
];
?>
<div class="filter-db-tab-content">
    <hr>
    <label class="lbl-larger">
        <?php esc_html_e("Table Prefixes:", 'duplicator-pro') ?>
        <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
            title="<?php echo esc_attr($toolTipPrefixFilterContent); ?>"
            aria-expanded="false"></i>
    </label>
    <div class="margin-bottom-1">
        <label>
            <input
                type="checkbox"
                id="db-prefix-filter"
                name="db-prefix-filter"
                class="margin-0"
                <?php checked($dbPrefixFilter); ?>
                <?php disabled($prefixFilterForced); ?>
                <?php echo $prefixFilterForced ? 'data-force-checked="1"' : ''; ?> />
            <?php
            esc_html_e('Filter tables without current WordPress prefix', 'duplicator-pro');
            echo $dbPrefix !== '' ? '&nbsp;<i>(' . esc_html($dbPrefix) . ')</i>&nbsp;' : '';
            if ($prefixFilterForced) {
                echo '<i>&mdash;&nbsp;' . esc_html__('always enabled on this site', 'duplicator-pro') . '</i>';
            }
            ?>
        </label>
    </div>

    <?php if ($isMultisite) : ?>
        <label class="lbl-larger">
            <?php esc_html_e("Subsites:", 'duplicator-pro') ?>
            <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
                data-tooltip-title="<?php esc_attr_e("Multisite-Subsite Filters", 'duplicator-pro'); ?>"
                data-tooltip="<?php echo esc_attr($toolTipSubsiteFilterContent); ?>">
            </i>
        </label>
        <div class="margin-bottom-1">
            <label>
                <input
                    type="checkbox"
                    id="db-prefix-sub-filter"
                    name="db-prefix-sub-filter"
                    class="margin-0"
                    <?php checked($dbPrefixSubFilter); ?>>
                <?php esc_html_e("Filter/Hide Tables of Deleted Multisite-Subsites", 'duplicator-pro') ?>
            </label>
        </div>
    <?php endif; ?>

    <div class="dupli-inc-filter-block">
        <div>
            <div class="dupli-inc-filter-title">
                <?php esc_html_e('Table Filters', 'duplicator-pro'); ?>
                <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
                    data-tooltip-title="<?php esc_attr_e('Table Filters', 'duplicator-pro'); ?>"
                    data-tooltip="<?php echo esc_attr($tablesTooltip); ?>"
                    aria-expanded="false"></i>
            </div>
            <p class="dupli-inc-filter-desc">
                <?php esc_html_e('Choose how each database table is treated during incremental backups.', 'duplicator-pro'); ?>
            </p>
        </div>
        <div class="dupli-inc-filter-main">
            <div class="dupli-inc-list-toolbar">
                <div class="dupli-inc-table-search-wrap">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input
                        type="search"
                        id="dupli-inc-table-search"
                        class="dupli-inc-table-search"
                        placeholder="<?php esc_attr_e('Search tables', 'duplicator-pro'); ?>"
                        aria-label="<?php esc_attr_e('Search tables', 'duplicator-pro'); ?>" />
                </div>
                <div class="dupli-inc-setall">
                    <span class="dupli-inc-setall-label"><?php esc_html_e('Set all:', 'duplicator-pro'); ?></span>
                    <?php foreach ($tableStates as $state => $label) : ?>
                        <button type="button" class="dupli-inc-mini dupli-inc-tables-bulk" data-bulk-state="<?php echo esc_attr($state); ?>">
                            <?php echo esc_html($label); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="dupli-inc-list dupli-inc-list-tables">
                <div class="dupli-inc-list-scroll">
                    <div class="dupli-inc-list-head dupli-inc-table-grid">
                        <div><?php esc_html_e('Table', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-col-right"><?php esc_html_e('Rows', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-col-right"><?php esc_html_e('Size', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-col-center"><?php esc_html_e('Behavior', 'duplicator-pro'); ?></div>
                    </div>
                    <div id="dupli-inc-tables-body">
                        <?php foreach ($tables as $table) : ?>
                            <div
                                class="dupli-inc-table-row dupli-inc-table-grid dupli-inc-state-<?php echo esc_attr((string) $table['state']); ?>"
                                data-table="<?php echo esc_attr((string) $table['name']); ?>"
                                data-state="<?php echo esc_attr((string) $table['state']); ?>"
                                data-required="<?php echo $table['isRequired'] ? '1' : '0'; ?>"
                                data-core-locked="<?php echo $table['canExclude'] ? '0' : '1'; ?>"
                                data-no-prefix="<?php echo $table['noPrefix'] ? '1' : '0'; ?>"
                                data-missing-subsite="<?php echo $table['missingSubsite'] ? '1' : '0'; ?>"
                                data-size-bytes="<?php echo esc_attr((string) $table['sizeBytes']); ?>">
                                <span class="dupli-inc-table-main">
                                    <span class="dupli-inc-table-name">
                                        <?php
                                        echo esc_html((string) $table['name']);
                                        if ($table['isCore']) {
                                            echo '<span class="dupli-inc-core-mark" title="' . esc_attr($coreTooltip) . '">*</span>';
                                        }
                                        ?>
                                    </span>
                                    <?php if ($table['isRequired']) : ?>
                                        <span
                                            class="dupli-inc-tag"
                                            data-tooltip="<?php echo esc_attr($requiredTooltip); ?>">
                                            <?php esc_html_e('Required', 'duplicator-pro'); ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                                <span class="dupli-inc-num"><?php echo esc_html((string) $table['rowsLabel']); ?></span>
                                <span class="dupli-inc-num"><?php echo esc_html((string) $table['sizeLabel']); ?></span>
                                <span class="dupli-inc-seg" role="radiogroup" aria-label="<?php esc_attr_e('Behavior', 'duplicator-pro'); ?>">
                                    <?php foreach ($tableStates as $state => $label) : ?>
                                        <?php
                                        $selected = ($table['state'] === $state);
                                        // Duplicator writes to required tables mid-backup, so they can never be watched.
                                        $requiredLock = ($table['isRequired'] && $state === 'include');
                                        $coreLock     = (!$table['canExclude'] && $state === 'exclude');
                                        $locked       = ($requiredLock || $coreLock);
                                        ?>
                                        <button
                                            type="button"
                                            role="radio"
                                            data-state="<?php echo esc_attr($state); ?>"
                                            aria-checked="<?php echo $selected ? 'true' : 'false'; ?>"
                                            tabindex="<?php echo $selected ? '0' : '-1'; ?>"
                                            class="<?php echo $selected ? 'on' : ''; ?>"
                                            <?php disabled($locked); ?>
                                            <?php echo $locked ? 'title="' . esc_attr($requiredLock ? $requiredTooltip : $coreLockTooltip) . '"' : ''; ?>>
                                            <span class="dupli-inc-dot"></span><?php echo esc_html($label); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="dupli-inc-list-foot">
                    <div id="dupli-inc-tables-summary"></div>
                    <div id="dupli-inc-tables-size-summary"></div>
                </div>
            </div>

            <input type="hidden" name="dbtables-list" id="dupli-inc-dbtables-list" value="">
            <input type="hidden" name="_unwatched_tables" id="dupli-inc-unwatched-tables" value="">
        </div>
    </div>
</div>
