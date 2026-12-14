<?php

/**
 * Components option of the incremental Template editor
 *
 * Incremental backups always cover the whole site; the only part that can be
 * left out is the non-WordPress content of the root directory.
 */

use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$template = $tplMng->getDataValueObjRequired('template', IncrementalTemplate::class);
?>
<div class="dup-package-components">
    <label class="lbl-larger">
        <?php esc_html_e('Components:', 'duplicator-pro'); ?>
        <i class="fa-solid fa-question-circle fa-sm dark-gray-color"
            title="<?php esc_attr_e('Incremental backups always include the database, WordPress core, plugins, themes and media.', 'duplicator-pro'); ?>"
            aria-expanded="false"></i>
    </label>
    <div class="margin-bottom-1">
        <label>
            <input
                type="checkbox"
                id="dupli-inc-exclude-other"
                name="<?php echo esc_attr(IncrementalTemplate::INPUT_EXCLUDE_OTHER); ?>"
                class="margin-0"
                <?php checked($template->isOtherExcluded()); ?>>
            <?php esc_html_e('Exclude non-WordPress files and folders in the root directory', 'duplicator-pro'); ?>
        </label>
    </div>
</div>
