<?php

/**
 * Confirm dialog and ajax call of the "Delete Local Copy" button
 */

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;
use Duplicator\Views\UI\UiDialog;

defined('ABSPATH') || defined('DUPXABSPATH') || exit;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$confirm               = new UiDialog();
$confirm->height       = 250;
$confirm->title        = __('Delete Local Copy?', 'duplicator-pro');
$confirm->message      = __('Delete the copy of this snapshot stored on this site?', 'duplicator-pro');
$confirm->message     .= '<br/><br/>';
$confirm->message     .= '<small><i>' . __(
    'The snapshot stays in Duplicator Cloud, and you can download it again at any time.',
    'duplicator-pro'
) . '</i></small>';
$confirm->progressText = __('Deleting the local copy, please wait...', 'duplicator-pro');
$confirm->jsCallback   = 'DupliJs.IncrementalDeleteLocal.run()';
$confirm->initConfirm();
?>
<script>
    jQuery(document).ready(function($) {
        DupliJs.IncrementalDeleteLocal = {
            packageId: 0,

            init: function() {
                $(document).on('click', '.dupli-inc-delete-local:not(.disabled)', function(event) {
                    event.preventDefault();
                    DupliJs.IncrementalDeleteLocal.packageId = $(this).data('package-id');
                    // A failed attempt leaves the dialog in its progress state
                    $('#<?php echo esc_js($confirm->getID()); ?>-progress').hide();
                    $('#<?php echo esc_js($confirm->getID()); ?>-confirm, #<?php echo esc_js($confirm->getID()); ?>-cancel').removeAttr('disabled');
                    <?php $confirm->showConfirm(); ?>
                });
            },

            run: function() {
                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_DELETE_LOCAL); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_DELETE_LOCAL)); ?>',
                        'package_id': this.packageId
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        window.location.reload();
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        tb_remove();
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            }
        };

        DupliJs.IncrementalDeleteLocal.init();
    });
</script>
