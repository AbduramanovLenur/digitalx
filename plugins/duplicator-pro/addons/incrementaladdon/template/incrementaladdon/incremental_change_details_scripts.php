<?php

/**
 * Template for the snapshot change-details modal scripts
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
        DupliJs.IncrementalChangeDetails = {
            modalBox: null,

            init: function() {
                this.modalBox = new DuplicatorModalBox({closeColor: '#000', closeInContent: true});

                // Delegated: the rows are re-rendered by the list, not by this script.
                $(document).on('click', '.dupli-inc-change-details-trigger', function(event) {
                    event.preventDefault();
                    DupliJs.IncrementalChangeDetails.open($(this).data('package-id'));
                });
            },

            /**
             * @param {number} packageId Snapshot to load the recorded changes of
             */
            open: function(packageId) {
                if (!packageId) {
                    return;
                }

                DupliJs.Util.ajaxWrapper({
                        'action': '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_CHANGE_DETAILS); ?>',
                        'nonce': '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_CHANGE_DETAILS)); ?>',
                        'package_id': packageId
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        DupliJs.IncrementalChangeDetails.show(funcData);
                        return '';
                    },
                    function(result, data, funcData, textStatus, jqXHR) {
                        DupliJs.addAdminMessage(data.message, 'error', {
                            'hideDelay': 5000
                        });
                        return '';
                    }
                );
            },

            /**
             * @param {object} funcData Payload carrying the modal html and the tree nodes
             */
            show: function(funcData) {
                this.modalBox.setOptions({htmlContent: funcData.html, closeInContent: true});
                this.modalBox.open();
                // The html is injected by open(), so the container only exists now.
                this.initTree(funcData.tree);
                if (window.DuplicatorTooltip && typeof window.DuplicatorTooltip.loadSelector === 'function') {
                    window.DuplicatorTooltip.loadSelector('.dupli-inc-change-modal [data-tooltip]');
                }

            },

            /**
             * Render the recorded paths.
             *
             * The scan page's tree lazy-loads because it walks the live filesystem; this
             * one describes a stored snapshot, so the whole structure is supplied inline
             * and the checkbox/contextmenu plugins are left out.
             *
             * @param {Array} nodes Fully loaded jsTree node list
             */
            initTree: function(nodes) {
                var $tree = $('#dupli-inc-change-tree');
                if ($tree.length === 0 || !nodes || nodes.length === 0) {
                    return;
                }

                $tree.jstree('destroy');
                $tree.jstree({
                    'core': {
                        'check_callback': true,
                        'cache': false,
                        'data': nodes,
                        'themes': {
                            'name': 'snap',
                            'dots': true,
                            'icons': true,
                            'stripes': true
                        }
                    },
                    'types': {
                        'folder': {
                            'icon': 'jstree-icon jstree-folder',
                            'li_attr': {'class': 'folder-node'}
                        },
                        'file': {
                            'icon': 'jstree-icon jstree-file',
                            'li_attr': {'class': 'file-node'}
                        },
                        'info-text': {
                            'icon': 'jstree-noicon',
                            'li_attr': {'class': 'info-node'}
                        }
                    },
                    'plugins': [
                        'types'
                    ]
                });
            }
        };

        DupliJs.IncrementalChangeDetails.init();
    });
</script>
