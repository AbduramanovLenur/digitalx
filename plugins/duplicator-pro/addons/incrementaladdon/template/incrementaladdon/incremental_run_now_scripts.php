<?php

/**
 * Template for Incremental Backup Run Now Scripts (shared across tabs)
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

$runNowConfirm               = new UiDialog();
$runNowConfirm->title        = __('BACK UP CHANGES NOW?', 'duplicator-pro');
$runNowConfirm->message      = __(
    'This adds one extra snapshot to the current chain. The schedule is not affected.',
    'duplicator-pro'
);
$runNowConfirm->progressText = __('Running Incremental Backup, Please Wait...', 'duplicator-pro');
$runNowConfirm->jsCallback   = 'DupliJs.IncrementalRunNow.runSchedule()';
$runNowConfirm->initConfirm();
?>

<script>
    jQuery(document).ready(function($) {
        DupliJs.IncrementalRunNow = {
            buttonSelector: '#dupli-inc-run-now',
            originalLabel: '',

            init: function() {
                var $btn = $(this.buttonSelector);
                if ($btn.length === 0) {
                    return;
                }
                this.originalLabel = $btn.html();
                $btn.on('click', function() {
                    DupliJs.IncrementalRunNow.runNow();
                });
            },

            runNow: function() {
                <?php $runNowConfirm->showConfirm(); ?>
            },

            resetButton: function() {
                $(this.buttonSelector).prop('disabled', false).html(this.originalLabel);
            },

            runSchedule: function() {
                $(this.buttonSelector)
                    .prop('disabled', true)
                    .html("<?php echo esc_js(__('Running...', 'duplicator-pro')); ?>");

                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_RUN_NOW); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_RUN_NOW)); ?>'
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        if (funcData.success) {
                            window.location.reload();
                        } else {
                            DupliJs.IncrementalRunNow.resetButton();
                            DupliJs.addAdminMessage(funcData.message, 'error', {
                                'hideDelay': 5000
                            });
                        }
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        DupliJs.IncrementalRunNow.resetButton();
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            }
        };

        DupliJs.IncrementalRunNow.init();
    });
</script>
