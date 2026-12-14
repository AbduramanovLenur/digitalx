<?php

/**
 * Scripts of the Backups page rows waiting on Duplicator Cloud processing or
 * on a recalculated stored size
 */

use Duplicator\Addons\IncrementalAddon\Ajax\ServicesIncrementalBackup;

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

?>
<script>
    jQuery(function ($) {
        const POLL_DELAY = 15000;
        const ERROR_RETRY_DELAY = 30000;
        const REQUEST_TIMEOUT = 30000;
        const SIZE_CELL_CLASS = 'dupli-inc-size-recalculating';
        let progressIds = $('tr.dup-remote-progress-row').map(function () {
            return $(this).data('package-id');
        }).get();

        function getRecalculatingIds() {
            return $('td.' + SIZE_CELL_CLASS).map(function () {
                return $(this).closest('tr').data('package-id');
            }).get();
        }

        if (!progressIds.length && !getRecalculatingIds().length) {
            return;
        }

        function updateProgressRow(packageId, message, percent) {
            let row = $('tr.dup-remote-progress-row[data-package-id="' + packageId + '"]');
            let hasPercent = percent !== null && percent !== undefined && percent !== '';

            row.find('.dup-remote-message').text(message || '');
            row.find('.dup-remote-percent').text(hasPercent ? percent + '%' : '');
        }

        function poll() {
            let sizeIds = getRecalculatingIds();
            // On a timeout or a server error the wrapper calls neither callback, so any answer cancels this retry.
            let retry = setTimeout(poll, REQUEST_TIMEOUT + ERROR_RETRY_DELAY);

            DupliJs.Util.ajaxWrapper(
                {
                    action: <?php echo wp_json_encode(ServicesIncrementalBackup::AJAX_ACTION_REMOTE_SYNC_STATUS); ?>,
                    nonce: <?php echo wp_json_encode(wp_create_nonce(ServicesIncrementalBackup::AJAX_ACTION_REMOTE_SYNC_STATUS)); ?>,
                    package_ids: progressIds.concat(sizeIds)
                },
                function (result, data, funcData) {
                    clearTimeout(retry);
                    let statuses = {};
                    funcData.packages.forEach(function (info) {
                        statuses[info.id] = info;
                    });

                    // A Backup missing from the answer was deleted since the page was drawn.
                    let reloadNeeded = progressIds.some(function (id) {
                        let info = statuses[id];
                        return !info || (info.state !== 'queued' && info.state !== 'processing');
                    });
                    if (reloadNeeded) {
                        window.location = window.location.href;
                        return;
                    }

                    progressIds.forEach(function (id) {
                        updateProgressRow(id, statuses[id].message, statuses[id].percent);
                    });

                    // A settled size is written in place, not by a reload: the page actions are
                    // usable, and a reload would drop an unsaved schedule edit or an open modal.
                    sizeIds.forEach(function (id) {
                        let info = statuses[id];
                        let cell = $('tr[data-package-id="' + id + '"] > td.' + SIZE_CELL_CLASS);
                        if (info) {
                            cell.text(info.size);
                        }
                        if (!info || !info.sizeStale) {
                            cell.removeClass(SIZE_CELL_CLASS);
                        }
                    });

                    if (progressIds.length || getRecalculatingIds().length) {
                        setTimeout(poll, POLL_DELAY);
                    }
                },
                function () {
                    clearTimeout(retry);
                    setTimeout(poll, ERROR_RETRY_DELAY);
                },
                {showProgress: false, silentError: true, timeout: REQUEST_TIMEOUT}
            );
        }

        setTimeout(poll, POLL_DELAY);
    });
</script>
