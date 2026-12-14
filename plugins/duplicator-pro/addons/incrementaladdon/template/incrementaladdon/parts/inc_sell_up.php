<?php

/**
 * Sell-up screen shown when Duplicator Cloud is not connected
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$connectUrl = $tplMng->getDataValueStringRequired('connectUrl');
$docsUrl    = $tplMng->getDataValueStringRequired('docsUrl');
$duration   = $tplMng->getDataValueStringRequired('sellUpVideoDuration');

$steps = [
    [
        'title' => __('Baseline snapshot', 'duplicator-pro'),
        'text'  => __('One complete copy of your files and database is uploaded to the cloud.', 'duplicator-pro'),
    ],
    [
        'title' => __('Hourly change detection', 'duplicator-pro'),
        'text'  => __(
            'Duplicator scans for changed files and checks the database. Nothing changed means nothing is uploaded.',
            'duplicator-pro'
        ),
    ],
    [
        'title' => __('Restore to any point in the chain', 'duplicator-pro'),
        'text'  => __(
            'Pick any snapshot; Duplicator rebuilds the full site from the baseline plus everything captured up to that moment.',
            'duplicator-pro'
        ),
    ],
];

$benefits = [
    __('Recovery points every hour instead of once a day', 'duplicator-pro'),
    __('No repeated full archives, so far less server load', 'duplicator-pro'),
    __('Restores rebuild the whole site — you never restore a partial one', 'duplicator-pro'),
];
?>
<div class="dupli-inc-page">
    <div class="dupli-inc-card dupli-inc-sellup">
        <div class="dupli-inc-sellup-main">
            <span class="dupli-inc-badge"><?php esc_html_e('Duplicator Cloud feature', 'duplicator-pro'); ?></span>
            <h2 class="dupli-inc-sellup-title">
                <?php esc_html_e('Back up only what changed, every hour.', 'duplicator-pro'); ?>
            </h2>
            <p class="dupli-inc-sellup-intro">
                <?php esc_html_e(
                    'An incremental backup compares your site to the last snapshot and stores just the files and database
                    tables that changed. The first run stores a full baseline; every run after it takes seconds and a
                    fraction of the space.',
                    'duplicator-pro'
                ); ?>
            </p>

            <div class="dupli-inc-steps">
                <?php foreach ($steps as $index => $step) : ?>
                    <div class="dupli-inc-step">
                        <span class="dupli-inc-step-num"><?php echo (int) ($index + 1); ?></span>
                        <div>
                            <div class="dupli-inc-step-title"><?php echo esc_html($step['title']); ?></div>
                            <div class="dupli-inc-step-text"><?php echo esc_html($step['text']); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="dupli-inc-sellup-cta">
                <a class="button primary margin-bottom-0" href="<?php echo esc_url($connectUrl); ?>">
                    <?php esc_html_e('Connect Duplicator Cloud', 'duplicator-pro'); ?>
                </a>
                <a href="<?php echo esc_url($docsUrl); ?>" target="_blank">
                    <?php esc_html_e('Read the incremental backups guide', 'duplicator-pro'); ?>
                </a>
            </div>
        </div>

        <div class="dupli-inc-sellup-side">
            <div class="dupli-inc-compare">
                <div class="dupli-inc-compare-head">
                    <?php esc_html_e('Typical daily run on a 74 MB site', 'duplicator-pro'); ?>
                </div>
                <div class="dupli-inc-compare-cols">
                    <div class="dupli-inc-compare-col">
                        <div class="dupli-inc-stat-label"><?php esc_html_e('Full backup', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-compare-value">74.6 MB</div>
                        <div class="dupli-inc-compare-unit"><?php esc_html_e('per run', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-meter">
                            <span class="dupli-inc-meter-fill dupli-inc-meter-fill-neutral dupli-inc-meter-full"></span>
                        </div>
                        <div class="dupli-inc-compare-unit">
                            <?php esc_html_e('~11 min · 1× per day', 'duplicator-pro'); ?>
                        </div>
                    </div>
                    <div class="dupli-inc-compare-col">
                        <div class="dupli-inc-stat-label dupli-inc-stat-label-accent">
                            <?php esc_html_e('Incremental', 'duplicator-pro'); ?>
                        </div>
                        <div class="dupli-inc-compare-value">12.4 MB</div>
                        <div class="dupli-inc-compare-unit"><?php esc_html_e('per run', 'duplicator-pro'); ?></div>
                        <div class="dupli-inc-meter">
                            <span class="dupli-inc-meter-fill dupli-inc-meter-fill-accent dupli-inc-meter-sixth"></span>
                        </div>
                        <div class="dupli-inc-compare-unit">
                            <?php esc_html_e('~1 min · 24× per day', 'duplicator-pro'); ?>
                        </div>
                    </div>
                </div>
                <ul class="dupli-inc-benefits no-bullet">
                    <?php foreach ($benefits as $benefit) : ?>
                        <li>
                            <i class="fa-solid fa-check success-color"></i>
                            <span><?php echo esc_html($benefit); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <button type="button" id="dupli-inc-video-open" class="dupli-inc-video-teaser">
                <span class="dupli-inc-video-thumb">
                    <img
                        class="dupli-inc-video-logo"
                        src="<?php echo esc_url(DUPLICATOR_IMG_URL . '/duplicator-logo-icon.svg'); ?>"
                        alt="">
                    <span class="dupli-inc-video-play"><i class="fa-solid fa-play"></i></span>
                    <span class="dupli-inc-video-duration"><?php echo esc_html($duration); ?></span>
                </span>
                <span class="dupli-inc-video-text">
                    <span class="dupli-inc-video-title"><?php esc_html_e('Watch The Video', 'duplicator-pro'); ?></span>
                    <span class="dupli-inc-video-desc">
                        <?php esc_html_e(
                            'Discover how incremental backups capture only what changed and restore your full site
                            from any point.',
                            'duplicator-pro'
                        ); ?>
                    </span>
                </span>
            </button>
        </div>
    </div>

    <div class="dupli-inc-notice-info">
        <strong><?php esc_html_e('Storage Status: Disconnected.', 'duplicator-pro'); ?></strong>
        <?php esc_html_e(
            'Incremental backups keep the chain in Duplicator Cloud so a single corrupted local file
            can\'t break your history. Local and third-party storages are still available for standard backups.',
            'duplicator-pro'
        ); ?>
    </div>
</div>
