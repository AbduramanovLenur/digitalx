<?php

/**
 * Template for Incremental Backups Settings tab
 */

defined("ABSPATH") or die("");

use Duplicator\Addons\IncrementalAddon\Models\IncrementalTemplate;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$template        = $tplMng->getDataValueObjRequired('template', IncrementalTemplate::class);
$saveTemplateKey = $tplMng->getDataValueStringRequired('saveTemplateActionKey');
$settingsTabUrl  = $tplMng->getDataValueStringRequired('settingsTabUrl');
?>
<div class="dupli-inc-page">
    <form
        id="dupli-inc-template-form"
        class="dup-monitored-form"
        method="post"
        action="<?php echo esc_url($settingsTabUrl); ?>"
        data-parsley-validate data-parsley-ui-enabled="true">
        <?php $tplMng->getAction($saveTemplateKey)->getActionNonceFileds(); ?>
        <input type="hidden" name="secure-on" value="0">
        <input type="hidden" name="secure-pass" value="">
        <?php // The incremental template takes no notes; the stub keeps them at the default on save ?>
        <input type="hidden" name="package-notes" value="">

        <div class="dupli-inc-card margin-bottom-1">
            <div class="dupli-inc-card-head dupli-inc-card-head-stacked">
                <h2 class="dupli-inc-card-title"><?php esc_html_e('Backup Template', 'duplicator-pro'); ?></h2>
                <p class="dupli-inc-card-subtitle">
                    <?php
                    esc_html_e(
                        'Defines what every incremental snapshot archives, and how each database table and path
                        takes part in change detection. Anything excluded from the backup never triggers a snapshot.',
                        'duplicator-pro'
                    );
                    ?>
                </p>
            </div>

            <div class="dupli-inc-card-section">
                <?php
                $tplMng->render(
                    'admin_pages/packages/setup/name-format-controls',
                    ['nameFormat' => $template->package_name_format]
                );
                ?>
            </div>
        </div>

        <?php
        $tplMng->render(
            'parts/packages/filters/section_filters',
            [
                'isTemplateEdit' => true,
                'template'       => $template,
            ]
        );
        ?>

        <button type="submit" class="button primary small">
            <?php esc_html_e('Save Template', 'duplicator-pro'); ?>
        </button>
    </form>
</div>

<?php
$tplMng->render('incrementaladdon/incremental_template_scripts');
