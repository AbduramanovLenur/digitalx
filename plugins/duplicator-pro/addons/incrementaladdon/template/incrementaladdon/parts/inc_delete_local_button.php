<?php

/**
 * "Delete Local Copy" button of the snapshot details section.
 *
 * Disabled when the snapshot has no archive on this site.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$packageId = $tplMng->getDataValueIntRequired('packageId');
$isLocal   = $tplMng->getDataValueBoolRequired('isLocal');
?>
<?php if ($isLocal) : ?>
    <button
        type="button"
        class="button hollow alert small dupli-inc-delete-local"
        aria-label="<?php esc_attr_e('Delete the local copy of this snapshot', 'duplicator-pro'); ?>"
        data-package-id="<?php echo (int) $packageId; ?>">
        <i class="fas fa-trash-alt fa-sm"></i> <?php esc_html_e('Delete Local Copy', 'duplicator-pro'); ?>
    </button>
<?php else : ?>
    <span data-tooltip="<?php esc_attr_e('This snapshot has no local copy on this site.', 'duplicator-pro'); ?>">
        <button type="button" class="button hollow alert small dupli-inc-delete-local disabled" disabled>
            <i class="fas fa-trash-alt fa-sm"></i> <?php esc_html_e('Delete Local Copy', 'duplicator-pro'); ?>
        </button>
    </span>
<?php endif; ?>
