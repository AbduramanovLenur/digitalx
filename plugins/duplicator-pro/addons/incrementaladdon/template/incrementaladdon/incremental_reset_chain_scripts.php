<?php

/**
 * Template for Incremental Backup Reset Chain Scripts (Backups tab)
 *
 * Opens the confirmation content in the shared DuplicatorModalBox: the confirm
 * button stays disabled until the user types the confirmation word rendered in
 * the modal.
 */

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;

defined('ABSPATH') || defined('DUPXABSPATH') || exit;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */
?>

<script>
    jQuery(document).ready(function($) {
        DupliJs.IncrementalResetChain = {
            modalBox: null,
            content: <?php echo wp_json_encode($tplMng->render('incrementaladdon/parts/inc_reset_chain_modal', [], false)); ?>,

            init: function() {
                if ($('#dupli-inc-reset-chain').length === 0) {
                    return;
                }

                this.modalBox = new DuplicatorModalBox({closeColor: '#000', closeInContent: true});

                $('#dupli-inc-reset-chain').on('click', function() {
                    DupliJs.IncrementalResetChain.open();
                });
            },

            open: function() {
                this.modalBox.setOptions({htmlContent: this.content, closeInContent: true});
                this.modalBox.open();
                // Bound after open() because the modal HTML is injected there.
                this.bindModalEvents();
                this.syncGate();
                $('#dupli-inc-reset-confirm').trigger('focus');
            },

            bindModalEvents: function() {
                $('.dupli-inc-modal-cancel').on('click', function() {
                    DupliJs.IncrementalResetChain.modalBox.close();
                });

                $('#dupli-inc-reset-confirm').on('input', function() {
                    DupliJs.IncrementalResetChain.syncGate();
                });

                $('#dupli-inc-reset-confirm-btn').on('click', function() {
                    DupliJs.IncrementalResetChain.resetChain();
                });
            },

            /**
             * Enable the confirm button only on an exact match of the word the
             * modal asks for (case-insensitive, surrounding spaces ignored).
             */
            syncGate: function() {
                var expected = String($('.dupli-inc-reset-modal').data('confirm-word') || '').toUpperCase();
                var typed = String($('#dupli-inc-reset-confirm').val() || '').trim().toUpperCase();

                $('#dupli-inc-reset-confirm-btn').prop('disabled', typed !== expected);
            },

            resetChain: function() {
                var $btn = $('#dupli-inc-reset-confirm-btn');
                if ($btn.prop('disabled')) {
                    return;
                }

                $btn.prop('disabled', true);
                $('#dupli-inc-reset-confirm').prop('disabled', true);

                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_RESET_CHAIN); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_RESET_CHAIN)); ?>'
                    },
                    function(result, data, funcData) {
                        if (funcData.success) {
                            window.location.reload();
                        } else {
                            $('#dupli-inc-reset-confirm').prop('disabled', false);
                            DupliJs.IncrementalResetChain.syncGate();
                            DupliJs.addAdminMessage(funcData.message, 'error', {'hideDelay': 5000});
                        }
                        return '';
                    },
                    function(result, data, funcData) {
                        $('#dupli-inc-reset-confirm').prop('disabled', false);
                        DupliJs.IncrementalResetChain.syncGate();
                        DupliJs.addAdminMessage(data.message, 'error', {'hideDelay': 5000});
                        return '';
                    }
                );
            }
        };

        DupliJs.IncrementalResetChain.init();
    });
</script>
