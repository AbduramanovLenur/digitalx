<?php

/**
 * Template for Incremental Backup Scripts (Backups tab)
 */

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;

defined('ABSPATH') || defined('DUPXABSPATH') || exit;

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$lastSkippedRun  = $tplMng->getDataValueArray('lastSkippedRun');
$showSkipNotice  = ($lastSkippedRun !== [] && $lastSkippedRun['showNotice']);
$skipNoticeLevel = ($showSkipNotice && $lastSkippedRun['isWarning']) ? 'warning' : 'notice';
?>

<script>
    jQuery(document).ready(function($) {
        DupliJs.Incremental = {
            l10n: {
                activate: <?php echo wp_json_encode(__('Activate', 'duplicator-pro')); ?>,
                deactivate: <?php echo wp_json_encode(__('Deactivate', 'duplicator-pro')); ?>,
                enabled: <?php echo wp_json_encode(__('Incremental backups enabled', 'duplicator-pro')); ?>,
                deactivated: <?php echo wp_json_encode(__('Incremental backups deactivated', 'duplicator-pro')); ?>,
                paused: <?php echo wp_json_encode(__('paused', 'duplicator-pro')); ?>,
                pausedTooltip: <?php echo wp_json_encode(__('Activate incremental backups to schedule the next run.', 'duplicator-pro')); ?>,
                active: <?php echo wp_json_encode(__('Active', 'duplicator-pro')); ?>,
                inactive: <?php echo wp_json_encode(__('Inactive', 'duplicator-pro')); ?>
            },

            init: function() {
                this.initMeters();
                this.initScheduleActivation();
                this.initScheduleFields();
                this.initSnapshotFilter();
            },

            /**
             * Each filter option's value is the URL of that view.
             */
            initSnapshotFilter: function() {
                $('#dupli-inc-snapshot-filter').on('change', function() {
                    window.location.href = $(this).val();
                });
            },

            /**
             * Server-rendered percentages arrive as data attributes so the
             * markup stays free of inline styles.
             */
            initMeters: function() {
                $('.dupli-inc-meter-fill[data-percent]').each(function() {
                    $(this).css('width', parseFloat($(this).data('percent')) + '%');
                });
            },

            initScheduleActivation: function() {
                $('#dupli-inc-schedule-activate').on('click', function() {
                    var $btn = $(this);
                    if ($btn.prop('disabled')) {
                        return;
                    }
                    $btn.prop('disabled', true);
                    DupliJs.Incremental.changeScheduleStatus($btn.data('active') !== 1, $btn);
                });
            },

            /**
             * The schedule fields save themselves on change, so there is no save button.
             */
            initScheduleFields: function() {
                $('#dupli-inc-run-every-hours, #dupli-inc-max-backups').each(function() {
                    var $field = $(this);
                    $field.data('prev', $field.val());
                    $field.on('change', function() {
                        DupliJs.Incremental.saveScheduleField($(this));
                    });
                });
            },

            /**
             * Repaint every element that reflects the schedule state.
             *
             * @param {object} state Response carrying isActive and nextRunLabel
             */
            applyScheduleState: function(state) {
                var l10n = DupliJs.Incremental.l10n;
                var isActive = !!state.isActive;

                $('#dupli-inc-schedule-activate')
                    .data('active', isActive ? 1 : 0)
                    .text(isActive ? l10n.deactivate : l10n.activate);
                $('#dupli-inc-schedule-status-text').text(isActive ? l10n.enabled : l10n.deactivated);
                $('#dupli-inc-next-run')
                    .text(isActive ? state.nextRunLabel : l10n.paused)
                    .attr('data-tooltip', isActive ? state.nextRunDateTime : l10n.pausedTooltip);
                $('#dupli-inc-status-pill')
                    .toggleClass('dupli-inc-status-pill-active', isActive)
                    .toggleClass('dupli-inc-status-pill-inactive', !isActive)
                    .text(isActive ? l10n.active : l10n.inactive);
                // The plural form comes from the server: client-side singular/plural
                // switching cannot handle languages with more than two forms.
                if (state.hoursWord) {
                    $('.dupli-inc-hours-word').text(state.hoursWord);
                }
                if (state.maxBackupsWord) {
                    $('.dupli-inc-max-backups-word').text(state.maxBackupsWord);
                }
                if (state.coverageLabel) {
                    $('#dupli-inc-coverage').text(state.coverageLabel);
                }
                // The server clamps the value, so the field shows what was stored.
                if (typeof state.maxBackups !== 'undefined') {
                    $('#dupli-inc-max-backups').val(state.maxBackups);
                }
            },

            changeScheduleStatus: function(activate, $btn) {
                const action = (
                    !activate ?
                    '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_DEACTIVATE); ?>' :
                    '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_ACTIVATE); ?>'
                );
                const nonce = (
                    !activate ?
                    '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_DEACTIVATE)); ?>' :
                    '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_ACTIVATE)); ?>'
                );

                DupliJs.Util.ajaxWrapper({
                        'action': action,
                        'nonce': nonce
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $btn.prop('disabled', false);
                        if (funcData.success) {
                            DupliJs.Incremental.applyScheduleState(funcData);
                            DupliJs.addAdminMessage(funcData.message, 'success', {
                                'hideDelay': 4000
                            });
                        } else {
                            DupliJs.addAdminMessage(funcData.message, 'error', {
                                'hideDelay': 5000
                            });
                        }
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $btn.prop('disabled', false);
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            },

            saveScheduleField: function($field) {
                var requestData = {
                    'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_UPDATE_SCHEDULE); ?>',
                    'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_UPDATE_SCHEDULE)); ?>'
                };
                requestData[$field.attr('name')] = $field.val();

                $field.prop('disabled', true);

                DupliJs.Util.ajaxWrapper(
                    requestData,
                    function(result, data, funcData, textStatus, jqXHR) {
                        $field.prop('disabled', false);
                        if (funcData.success) {
                            DupliJs.Incremental.applyScheduleState(funcData);
                            $field.data('prev', $field.val());
                            DupliJs.addAdminMessage(funcData.message, 'success', {
                                'hideDelay': 4000
                            });
                        } else {
                            $field.val($field.data('prev'));
                            DupliJs.addAdminMessage(funcData.message, 'error', {
                                'hideDelay': 5000
                            });
                        }
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        $field.prop('disabled', false).val($field.data('prev'));
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            }
        };

        DupliJs.Incremental.init();

        <?php if ($showSkipNotice) : ?>
            DupliJs.addAdminMessage(<?php echo wp_json_encode(esc_html((string) $lastSkippedRun['message'])); ?>, '<?php echo esc_js($skipNoticeLevel); ?>', {
                'hideDelay': 6000
            });
        <?php endif; ?>
    });
</script>
