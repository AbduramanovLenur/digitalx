<?php

/**
 * Permanent notice shown when the license does not allow incremental backups
 */

defined("ABSPATH") or die("");

use Duplicator\Views\AdminNotices;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$licenseMessage     = $tplMng->getDataValueStringRequired('licenseBlockedMessage');
$isActive           = $tplMng->getDataValueBoolRequired('isActive');
$canManageLicense   = $tplMng->getDataValueBoolRequired('canManageLicense');
$licenseSettingsUrl = $tplMng->getDataValueStringRequired('licenseSettingsUrl');

ob_start();
?>
<p><strong><?php esc_html_e('Incremental backups are not available with this license', 'duplicator-pro'); ?></strong></p>
<p><?php echo esc_html($licenseMessage); ?></p>
<?php if ($isActive) : ?>
    <p>
        <?php esc_html_e('Scheduled incremental backups resume on their own once the license allows them.', 'duplicator-pro'); ?>
    </p>
<?php endif; ?>
<p>
    <?php if ($canManageLicense) : ?>
        <a href="<?php echo esc_url($licenseSettingsUrl); ?>">
            <?php esc_html_e('License settings', 'duplicator-pro'); ?>
        </a>
    <?php else : ?>
        <?php esc_html_e('Please contact the Duplicator license manager to activate it.', 'duplicator-pro'); ?>
    <?php endif; ?>
</p>
<?php
$content = (string) ob_get_clean();
AdminNotices::displayGeneralAdminNotice($content, AdminNotices::GEN_ERROR_NOTICE, false, [], [], true);
