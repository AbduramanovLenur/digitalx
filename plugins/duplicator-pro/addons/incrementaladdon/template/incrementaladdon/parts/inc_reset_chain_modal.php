<?php

/**
 * Reset-chain confirmation modal content, gated by typing the confirmation word.
 * Injected into the shared DuplicatorModalBox by the reset-chain scripts.
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$snapshotCount = $tplMng->getDataValueIntRequired('snapshotCount');
$baselineDate  = $tplMng->getDataValueStringRequired('baselineDateTime');
$newestDate    = $tplMng->getDataValueStringRequired('lastSnapshotDateTime');

/*
 * The word the user must type. Kept untranslated so the JS comparison and the
 * rendered hint can never drift apart across locales.
 */
$confirmWord = 'RESET';
?>
<div class="dupli-inc-reset-modal" data-confirm-word="<?php echo esc_attr($confirmWord); ?>">
    <div class="dupli-inc-modal-head">
        <span class="dupli-inc-modal-icon">!</span>
        <h2 class="dupli-inc-modal-title">
            <?php esc_html_e('Reset the backup chain?', 'duplicator-pro'); ?>
        </h2>
    </div>

    <div class="dupli-inc-modal-body">
        <div class="dupli-inc-modal-warning">
            <div class="dupli-inc-modal-warning-title">
                <?php
                if ($baselineDate !== '') {
                    printf(
                        /* translators: %1$s: number of snapshots, %2$s: date the chain started */
                        esc_html(
                            _n(
                                'This deletes %1$s snapshot created since %2$s.',
                                'This deletes %1$s snapshots created since %2$s.',
                                $snapshotCount,
                                'duplicator-pro'
                            )
                        ),
                        esc_html(number_format_i18n($snapshotCount)),
                        esc_html($baselineDate)
                    );
                } else {
                    printf(
                        /* translators: %s: number of snapshots */
                        esc_html(
                            _n(
                                'This deletes %s snapshot from this chain.',
                                'This deletes %s snapshots from this chain.',
                                $snapshotCount,
                                'duplicator-pro'
                            )
                        ),
                        esc_html(number_format_i18n($snapshotCount))
                    );
                }
                ?>
            </div>
            <div class="dupli-inc-modal-warning-text">
                <?php esc_html_e(
                    'Every recovery point in this chain is removed from Duplicator Cloud, including the baseline.
                    You will not be able to restore your site to any moment before the next run.
                    Standard backups are not affected.',
                    'duplicator-pro'
                ); ?>
            </div>
        </div>

        <ul class="dupli-inc-modal-facts">
            <?php if ($baselineDate !== '') : ?>
                <li>
                    <?php
                    printf(
                        /* translators: %s: date and time of the oldest snapshot */
                        esc_html__('Oldest snapshot: %s', 'duplicator-pro'),
                        esc_html($baselineDate)
                    );
                    ?>
                </li>
            <?php endif; ?>
            <?php if ($newestDate !== '') : ?>
                <li>
                    <?php
                    printf(
                        /* translators: %s: date and time of the newest snapshot */
                        esc_html__('Newest snapshot: %s', 'duplicator-pro'),
                        esc_html($newestDate)
                    );
                    ?>
                </li>
            <?php endif; ?>
            <li>
                <?php esc_html_e(
                    'The next run creates a fresh full baseline — expect a larger, slower first snapshot.',
                    'duplicator-pro'
                ); ?>
            </li>
        </ul>

        <label class="dupli-inc-modal-label" for="dupli-inc-reset-confirm">
            <?php
            printf(
                /* translators: %1$s and %2$s wrap the word that must be typed in a code tag */
                esc_html__('Type %1$sRESET%2$s to confirm', 'duplicator-pro'),
                '<code class="dupli-inc-code">',
                '</code>'
            );
            ?>
        </label>
        <input
            type="text"
            id="dupli-inc-reset-confirm"
            class="dupli-inc-modal-input margin-bottom-0"
            autocomplete="off"
            placeholder="<?php echo esc_attr($confirmWord); ?>" />
    </div>

    <div class="dupli-inc-modal-foot">
        <button type="button" class="button hollow secondary margin-bottom-0 dupli-inc-modal-cancel">
            <?php esc_html_e('Cancel', 'duplicator-pro'); ?>
        </button>
        <button
            type="button"
            id="dupli-inc-reset-confirm-btn"
            class="button margin-bottom-0 dupli-inc-btn-danger-solid"
            disabled>
            <?php
            printf(
                /* translators: %s: number of snapshots that will be deleted */
                esc_html(_n('Delete %s Snapshot', 'Delete %s Snapshots', $snapshotCount, 'duplicator-pro')),
                esc_html(number_format_i18n($snapshotCount))
            );
            ?>
        </button>
    </div>
</div>
