<?php

/**
 * Snapshot-aware download/restore flow for incremental backups.
 *
 * Intercepts `.dup-remote-download` and `.dup-restore-backup` clicks on the
 * incremental backups page: if the server doesn't yet have a downloadable
 * snapshot for the archive, shows a "Request Archive" modal that POSTs to
 * the request-snapshot endpoint. The user is then notified via a dashboard
 * message that the snapshot is being generated; they can try the download
 * again once it is ready.
 *
 * Backups already downloaded locally are not intercepted — the core handlers
 * run as-is (restore opens the local restore modal).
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

$requestArchiveDlg                 = new UiDialog();
$requestArchiveDlg->width          = 550;
$requestArchiveDlg->height         = 260;
$requestArchiveDlg->title          = __('Generate downloadable archive', 'duplicator-pro');
$requestArchiveDlg->message        = __(
    'This incremental backup doesn\'t have a downloadable archive yet. Generating one can take several minutes for
    large backups. You will be notified by email once the archive is ready to download.',
    'duplicator-pro'
);
$requestArchiveDlg->okText         = __('Request Archive', 'duplicator-pro');
$requestArchiveDlg->cancelText     = __('Cancel', 'duplicator-pro');
$requestArchiveDlg->jsCallback     = 'DupliJs.IncrementalDownload.confirmRequest(this)';
$requestArchiveDlg->progressOn     = false;
$requestArchiveDlg->closeOnConfirm = true;
$requestArchiveDlg->boxClass       = 'dupli-incremental-request-archive-dlg';
$requestArchiveDlg->initConfirm();

$snapshotRequestedMsg = __(
    'Snapshot generation requested. You will be notified by email once the archive is ready to download.',
    'duplicator-pro'
);
?>

<script>
    jQuery(document).ready(function($) {
        const REQUEST_SNAPSHOT_ACTION = '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_REQUEST_SNAPSHOT); ?>';
        const SNAPSHOT_STATUS_ACTION  = '<?php echo esc_js(ServicesIncrementalBackup::AJAX_ACTION_SNAPSHOT_STATUS); ?>';
        const REQUEST_SNAPSHOT_NONCE  = '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_REQUEST_SNAPSHOT)); ?>';
        const SNAPSHOT_STATUS_NONCE   = '<?php echo esc_js(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_SNAPSHOT_STATUS)); ?>';

        DupliJs.IncrementalDownload = {
            currentFilename: '',
            currentPackageId: 0,
            currentRemoteAction: 'download',

            /**
             * Returns the archive filename advertised by the snapshot row.
             * Empty string for rows that aren't snapshot-aware.
             */
            getArchiveFilename: function(packageId) {
                const $row = $('tr[data-package-id="' + packageId + '"]');

                return $row.data('archive-name') ||
                    $row.find('input[type=checkbox]').data('archive-name') ||
                    '';
            },

            /**
             * Click handler bound on capture so it pre-empts the core
             * `.dup-remote-download` / `.dup-restore-backup` handlers in
             * packages_scripts.php.
             *
             * @param {object} event        Event-like object (real or synthetic)
             * @param {string} remoteAction 'download' or 'restore' — forwarded
             *                              to ShowRemoteDownloadOptions when
             *                              the snapshot is ready.
             */
            interceptClick: function(event, remoteAction) {
                const button = event.currentTarget;
                const packageId = $(button).data('package-id');
                if (!packageId) {
                    return;
                }

                // Archive already downloaded locally: no snapshot needed, let
                // the core handler run (restore opens the restore modal).
                if ($(button).data('needs-download') === false) {
                    return;
                }

                const filename = DupliJs.IncrementalDownload.getArchiveFilename(packageId);
                if (filename === '') {
                    return;
                }

                event.preventDefault();
                event.stopImmediatePropagation();

                DupliJs.IncrementalDownload.currentFilename = filename;
                DupliJs.IncrementalDownload.currentPackageId = packageId;
                DupliJs.IncrementalDownload.currentRemoteAction = remoteAction;

                DupliJs.IncrementalDownload.checkSnapshotStatus(function(available) {
                    if (available) {
                        DupliJs.IncrementalDownload.startRemoteDownload();
                    } else {
                        <?php $requestArchiveDlg->showConfirm(); ?>
                    }
                });

                return false;
            },

            /**
             * One-shot AJAX: is the snapshot file already on the server?
             */
            checkSnapshotStatus: function(onResult) {
                DupliJs.Util.ajaxWrapper({
                        action:   SNAPSHOT_STATUS_ACTION,
                        nonce:    SNAPSHOT_STATUS_NONCE,
                        filename: DupliJs.IncrementalDownload.currentFilename
                    },
                    function(result, data, funcData) {
                        onResult(!!funcData.available);
                        return '';
                    },
                    function(result, data) {
                        DupliJs.addAdminMessage(data.message, 'error', {'hideDelay': 5000});
                        return '';
                    }
                );
            },

            /**
             * User clicked "Request Archive" — enqueue server-side snapshot
             * generation and inform the user. The modal has already been closed
             * via closeOnConfirm; we either kick off the download (already
             * ready) or surface a dashboard notice (queued).
             */
            confirmRequest: function() {
                DupliJs.Util.ajaxWrapper({
                        action:   REQUEST_SNAPSHOT_ACTION,
                        nonce:    REQUEST_SNAPSHOT_NONCE,
                        filename: DupliJs.IncrementalDownload.currentFilename
                    },
                    function(result, data, funcData) {
                        if (funcData && funcData.status === 'ready') {
                            DupliJs.IncrementalDownload.startRemoteDownload();
                            return '';
                        }
                        DupliJs.addAdminMessage(
                            '<?php echo esc_js($snapshotRequestedMsg); ?>',
                            'notice',
                            {'hideDelay': 8000}
                        );
                        return '';
                    },
                    function(result, data) {
                        DupliJs.addAdminMessage(data.message, 'error', {'hideDelay': 5000});
                        return '';
                    }
                );
            },

            /**
             * Hand off to the standard download-options modal — same flow used
             * by full backups once the archive exists on the server.
             */
            startRemoteDownload: function() {
                DupliJs.Pack.ShowRemoteDownloadOptions(
                    DupliJs.IncrementalDownload.currentPackageId,
                    DupliJs.IncrementalDownload.currentRemoteAction
                );
            }
        };

        // Capture-phase delegation so we pre-empt the handlers bound by
        // packages_scripts.php on the same selectors. Both actions need the same
        // reconstructed archive, so both ask the server for it: a snapshot only
        // holds the changed files, which is not something either action can use
        // on its own.
        document.addEventListener('click', function(event) {
            const target = event.target.closest('.dup-remote-download, .dup-restore-backup');
            if (!target) {
                return;
            }

            DupliJs.IncrementalDownload.interceptClick({
                currentTarget: target,
                preventDefault: function() { event.preventDefault(); },
                stopImmediatePropagation: function() { event.stopImmediatePropagation(); }
            }, target.classList.contains('dup-restore-backup') ? 'restore' : 'download');
        }, true);
    });
</script>
