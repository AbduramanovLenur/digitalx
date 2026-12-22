<?php

/**
 * Path filter list for the incremental Template editor
 *
 * Each row is one path filter with a behavior: "Unwatch" keeps the
 * path in every snapshot but its changes never trigger one, "Exclude" leaves
 * it out of the archive entirely. Paths not listed are backed up and counted.
 */

use Duplicator\Libs\Snap\SnapIO;
use Duplicator\Libs\WpUtils\WpArchiveUtils;
use Duplicator\Models\TemplateEntity;

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$template       = $tplMng->getDataValueObjRequired('template', TemplateEntity::class);
$excludedPaths  = $tplMng->getDataValueArrayRequired('excludedPaths');
$unwatchedPaths = $tplMng->getDataValueArrayRequired('unwatchedPaths');

$filtersTooltip = __(
    'Add a row with the + button or a shortcut, type the path, then pick whether it is unwatched or excluded entirely.',
    'duplicator-pro'
) . ' ' . __('Use full paths for directories or specific files, or a bare filename to match it in every directory.', 'duplicator-pro');

$pathRows = array_merge(
    array_map(fn(string $path): array => [
        'path'  => $path,
        'state' => 'unwatched',
    ], $unwatchedPaths),
    array_map(fn(string $path): array => [
        'path'  => $path,
        'state' => 'exclude',
    ], $excludedPaths)
);

$quickPaths = [
    __('root path', 'duplicator-pro') => SnapIO::trailingslashit(WpArchiveUtils::getOriginalPaths('home')),
    'wp-content'                  => SnapIO::trailingslashit(WpArchiveUtils::getOriginalPaths('wpcontent')),
    'wp-uploads'                  => SnapIO::trailingslashit(WpArchiveUtils::getOriginalPaths('uploads')),
    __('cache', 'duplicator-pro')     => SnapIO::trailingslashit(WpArchiveUtils::getOriginalPaths('wpcontent')) . 'cache/',
];

$extensionFilterTooltip = __(
    "File extension filters allow you to exclude files with certain file extensions from the backup e.g. zip;rar;pdf etc.",
    'duplicator-pro'
) . ' ' . __("Enter the file extensions you want to exclude from the backup as a semicolon (;) separated list.", 'duplicator-pro');
?>
<div class="files-filter-section">
    <hr>
    <div class="dupli-inc-filter-block">
        <div>
            <div class="dupli-inc-filter-title">
                <?php esc_html_e('Path Filters', 'duplicator-pro'); ?>
                <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
                    title="<?php echo esc_attr($filtersTooltip); ?>"
                    aria-expanded="false"></i>
            </div>
            <p class="dupli-inc-filter-desc">
                <?php esc_html_e('Choose how specific files and folders are treated during incremental backups.', 'duplicator-pro'); ?>
            </p>
        </div>
        <div class="dupli-inc-filter-main">
            <div class="dupli-inc-shortcuts">
                <span class="dupli-inc-shortcuts-label"><?php esc_html_e('Shortcuts:', 'duplicator-pro'); ?></span>
                <?php foreach ($quickPaths as $label => $path) : ?>
                    <button type="button" class="dupli-inc-chip" data-inc-filter-path="<?php echo esc_attr($path); ?>">
                        <?php echo esc_html((string) $label); ?>
                    </button>
                <?php endforeach; ?>
                <button type="button" class="dupli-inc-chip dupli-inc-chip-quiet" id="dupli-inc-clear-paths">
                    <?php esc_html_e('clear', 'duplicator-pro'); ?>
                </button>
            </div>

            <div class="dupli-inc-list dupli-inc-list-paths">
                <div class="dupli-inc-list-scroll">
                    <div class="dupli-inc-list-head dupli-inc-path-grid">
                        <div><?php esc_html_e('Path', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-col-center"><?php esc_html_e('Behavior', 'duplicator-pro'); ?></div>
                        <div></div>
                    </div>
                    <div id="dupli-inc-path-list">
                        <?php foreach ($pathRows as $row) : ?>
                            <?php $tplMng->render('incrementaladdon/parts/inc_template_path_row', $row); ?>
                        <?php endforeach; ?>
                        <div class="dupli-inc-list-empty"><?php esc_html_e('No path filters yet.', 'duplicator-pro'); ?></div>
                    </div>
                </div>
                <div class="dupli-inc-list-foot">
                    <button type="button" class="dupli-inc-mini" id="dupli-inc-add-path">
                        <i class="fa-solid fa-plus"></i> <?php esc_html_e('Add path', 'duplicator-pro'); ?>
                    </button>
                </div>
            </div>

            <template id="dupli-inc-path-row-tpl">
                <?php
                $tplMng->render(
                    'incrementaladdon/parts/inc_template_path_row',
                    [
                        'path'  => '',
                        'state' => 'unwatched',
                    ]
                );
                ?>
            </template>

            <input type="hidden" name="filter-paths" id="dupli-inc-filter-paths" value="">
            <input type="hidden" name="_unwatched_paths" id="dupli-inc-unwatched-paths" value="">
        </div>
    </div>

    <label class="lbl-larger">
        <?php esc_html_e('File Extensions', 'duplicator-pro'); ?>
        <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
            data-tooltip-title="<?php esc_attr_e('File Extensions', 'duplicator-pro'); ?>"
            data-tooltip="<?php echo esc_attr($extensionFilterTooltip); ?>"
            aria-expanded="false"></i>
    </label>
    <div>
        <textarea
            id="dupli-inc-filter-exts"
            name="filter-exts"
            class="margin-bottom-0"
            placeholder="ext1;ext2;ext3;"><?php echo esc_textarea($template->archive_filter_exts); ?></textarea>
    </div>
</div>
