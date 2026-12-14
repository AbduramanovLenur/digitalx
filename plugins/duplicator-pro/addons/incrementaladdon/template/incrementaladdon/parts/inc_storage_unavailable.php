<?php

/**
 * Permanent notice shown when Duplicator Cloud is connected but its storage cannot be used
 */

defined("ABSPATH") or die("");

use Duplicator\Views\AdminNotices;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$storageMessage   = $tplMng->getDataValueStringRequired('storageInvalidMessage');
$isActive         = $tplMng->getDataValueBoolRequired('isActive');
$canManageStorage = $tplMng->getDataValueBoolRequired('canManageStorage');
$connectUrl       = $tplMng->getDataValueStringRequired('connectUrl');
$dashboardUrl     = $tplMng->getDataValueStringRequired('cloudDashboardUrl');

ob_start();
?>
<p><strong><?php esc_html_e('Incremental backups are paused', 'duplicator-pro'); ?></strong></p>
<p><?php echo esc_html($storageMessage); ?></p>
<?php if ($isActive) : ?>
    <p>
        <?php esc_html_e('Scheduled incremental backups resume on their own once the storage is available again.', 'duplicator-pro'); ?>
    </p>
<?php endif; ?>
<p>
    <?php if ($canManageStorage) : ?>
        <a href="<?php echo esc_url($dashboardUrl); ?>" target="_blank">
            <?php esc_html_e('Open the Duplicator Cloud dashboard', 'duplicator-pro'); ?>
        </a>
        &nbsp;|&nbsp;
    <?php endif; ?>
    <a href="<?php echo esc_url($connectUrl); ?>">
        <?php esc_html_e('Duplicator Cloud settings', 'duplicator-pro'); ?>
    </a>
</p>
<?php
$content = (string) ob_get_clean();
AdminNotices::displayGeneralAdminNotice($content, AdminNotices::GEN_ERROR_NOTICE, false, [], [], true);
