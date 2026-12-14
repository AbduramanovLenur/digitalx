<?php

/**
 * Template for the sell-up video scripts (Backups tab, Duplicator Cloud not connected)
 *
 * Opens the video in the shared DuplicatorModalBox. Closing the modal removes
 * the player, so the video stops.
 */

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
        DupliJs.IncrementalSellUpVideo = {
            modalBox: null,
            content: <?php echo wp_json_encode($tplMng->render('incrementaladdon/parts/inc_sell_up_video_modal', [], false)); ?>,

            init: function() {
                if ($('#dupli-inc-video-open').length === 0) {
                    return;
                }

                this.modalBox = new DuplicatorModalBox({
                    htmlContent: this.content,
                    closeColor: '#000',
                    closeInContent: true,
                    openCallback: function(content, modalBox) {
                        // A click on the backdrop around the content closes the modal
                        $(content.parentElement).on('click', function(e) {
                            if (e.target === this) {
                                modalBox.close();
                            }
                        });
                    }
                });

                $('#dupli-inc-video-open').on('click', function() {
                    DupliJs.IncrementalSellUpVideo.modalBox.open();
                });
            }
        };

        DupliJs.IncrementalSellUpVideo.init();
    });
</script>
