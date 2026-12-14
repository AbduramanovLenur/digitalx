<?php

/**
 * Template for Incremental Backup Dry Run Scripts
 *
 * The same endpoint feeds two surfaces: the "Changes since last snapshot" card
 * (summary counts) and the change-list modal (rendered HTML).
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
        DupliJs.IncrementalDryRun = {
            modalBox: null,
            lastHtml: '',

            l10n: {
                changed: <?php echo wp_json_encode(__('Changed — only changed tables included', 'duplicator-pro')); ?>,
                unchanged: <?php echo wp_json_encode(__('Unchanged — left out', 'duplicator-pro')); ?>,
                noBaseline: <?php echo wp_json_encode(__('No previous snapshot to compare', 'duplicator-pro')); ?>,
                checking: <?php echo wp_json_encode(__('Checking...', 'duplicator-pro')); ?>,
                checkedAt: <?php echo wp_json_encode(__('Checked at %s', 'duplicator-pro')); ?>,
                dash: '—'
            },

            init: function() {
                this.modalBox = new DuplicatorModalBox({closeColor: '#000', closeInContent: true});

                $('#dupli-inc-check-changes').on('click', function() {
                    DupliJs.IncrementalDryRun.dryRun(false);
                });

                $('#dupli-inc-view-changes').on('click', function() {
                    DupliJs.IncrementalDryRun.dryRun(true);
                });
            },

            /**
             * @param {boolean} openModal Whether to open the change list once loaded
             */
            dryRun: function(openModal) {
                const $buttons = $('#dupli-inc-check-changes, #dupli-inc-view-changes');

                const $checked = $('#dupli-inc-changes-checked');
                const checkedText = $checked.text();

                $buttons.prop('disabled', true);
                $checked.text(this.l10n.checking);

                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_DRY_RUN); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_DRY_RUN)); ?>'
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $buttons.prop('disabled', false);
                        if (funcData.cloudBusy) {
                            // Nothing was compared, so the card keeps its last result
                            $checked.text(checkedText);
                            DupliJs.addAdminMessage(funcData.message, 'warning', {
                                'hideDelay': 8000
                            });
                            return '';
                        }
                        DupliJs.IncrementalDryRun.lastHtml = funcData.html;
                        DupliJs.IncrementalDryRun.updateCard(funcData.summary);
                        if (openModal) {
                            DupliJs.IncrementalDryRun.showResults(funcData);
                        }
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $buttons.prop('disabled', false);
                        $('#dupli-inc-changes-checked').text(DupliJs.IncrementalDryRun.l10n.dash);
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            },

            /**
             * Populate the "Changes since last snapshot" card.
             *
             * @param {object} summary Summary payload from the dry-run endpoint
             */
            updateCard: function(summary) {
                if (!summary || $('#dupli-inc-changes-card').length === 0) {
                    return;
                }

                $('#dupli-inc-changes-checked').text(
                    DupliJs.IncrementalDryRun.l10n.checkedAt.replace('%s', summary.checkedAt)
                );

                if (!summary.hasPreviousSnapshot) {
                    $('#dupli-inc-changes-db').text(DupliJs.IncrementalDryRun.l10n.noBaseline);
                    $('#dupli-inc-changes-tables').text(DupliJs.IncrementalDryRun.l10n.dash);
                    $('#dupli-inc-changes-rowdelta').text(DupliJs.IncrementalDryRun.l10n.dash);
                    return;
                }

                $('#dupli-inc-changes-db').text(
                    summary.dbChanged ?
                    DupliJs.IncrementalDryRun.l10n.changed :
                    DupliJs.IncrementalDryRun.l10n.unchanged
                );
                $('#dupli-inc-changes-tables').text(Number(summary.changedTables).toLocaleString());
                $('#dupli-inc-changes-rowdelta').text(Number(summary.totalRowDelta).toLocaleString());
            },

            showResults: function(data) {
                this.modalBox.setOptions({htmlContent: data.html, closeInContent: true });
                this.modalBox.open();
                // Bind after open() so elements are in the DOM
                this.bindUnwatchEvents();
            },

            bindUnwatchEvents: function() {
                var $modal = $('.dup-inc-dry-run-modal');
                var $allCb = $modal.find('.dup-inc-unwatch-all');
                var $btn   = $modal.find('.dup-inc-unwatch-btn');

                if ($btn.length === 0) {
                    return;
                }

                $allCb.on('change', function() {
                    $modal.find('.dup-inc-unwatch-cb').prop('checked', this.checked);
                    $btn.prop('disabled', !this.checked);
                });

                $modal.on('change', '.dup-inc-unwatch-cb', function() {
                    var checked = $modal.find('.dup-inc-unwatch-cb:checked').length;
                    var total   = $modal.find('.dup-inc-unwatch-cb').length;
                    $allCb.prop('checked', checked === total);
                    $btn.prop('disabled', checked === 0);
                });

                $btn.on('click', function() {
                    DupliJs.IncrementalDryRun.unwatchSelected();
                });
            },

            unwatchSelected: function() {
                var $modal = $('.dup-inc-dry-run-modal');
                var tables = [];
                $modal.find('.dup-inc-unwatch-cb:checked').each(function() {
                    tables.push($(this).val());
                });

                if (tables.length === 0) {
                    return;
                }

                var $btn = $modal.find('.dup-inc-unwatch-btn');
                $btn.prop('disabled', true).text('<?php echo esc_js(__('Saving...', 'duplicator-pro')); ?>');

                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_UNWATCH_TABLES); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_UNWATCH_TABLES)); ?>',
                        'tables': JSON.stringify(tables)
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        DupliJs.IncrementalDryRun.modalBox.close();
                        DupliJs.addAdminMessage(funcData.message, 'success', {
                            'hideDelay': 4000
                        });
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $btn.prop('disabled', false).text('<?php echo esc_js(__('Unwatch Selected', 'duplicator-pro')); ?>');
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            }
        };

        DupliJs.IncrementalDryRun.init();
    });
</script>
