<?php

/**
 * Sell-up video modal content.
 * Injected into the shared DuplicatorModalBox by the sell-up scripts.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$videoUrl = $tplMng->getDataValueStringRequired('sellUpVideoUrl');
?>
<div class="dupli-inc-video-modal">
    <div class="dupli-inc-modal-head">
        <h2 class="dupli-inc-modal-title">
            <?php esc_html_e('Incremental Backups in Duplicator Cloud', 'duplicator-pro'); ?>
        </h2>
    </div>
    <div class="dupli-inc-video-frame">
        <iframe
            src="<?php echo esc_url($videoUrl); ?>"
            title="<?php esc_attr_e('Incremental Backups in Duplicator Cloud', 'duplicator-pro'); ?>"
            allow="autoplay; encrypted-media; picture-in-picture"
            referrerpolicy="strict-origin-when-cross-origin"
            allowfullscreen
        ></iframe>
    </div>
</div>
