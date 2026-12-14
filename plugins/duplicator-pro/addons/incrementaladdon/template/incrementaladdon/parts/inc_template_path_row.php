<?php

/**
 * One editable row of the incremental path filter list
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$path  = $tplMng->getDataValueString('path');
$state = $tplMng->getDataValueStringRequired('state');

// Order of the segmented control; also the order the arrow keys walk.
$pathStates = [
    'unwatched' => __('Unwatch', 'duplicator-pro'),
    'exclude'   => __('Exclude', 'duplicator-pro'),
];
?>
<div
    class="dupli-inc-path-row dupli-inc-path-grid dupli-inc-state-<?php echo esc_attr($state); ?>"
    data-state="<?php echo esc_attr($state); ?>">
    <input
        type="text"
        class="dupli-inc-path-input"
        value="<?php echo esc_attr($path); ?>"
        placeholder="<?php esc_attr_e('/full/path/ or filename', 'duplicator-pro'); ?>"
        aria-label="<?php esc_attr_e('Path', 'duplicator-pro'); ?>"
        autocomplete="off" />
    <span class="dupli-inc-seg" role="radiogroup" aria-label="<?php esc_attr_e('Behavior', 'duplicator-pro'); ?>">
        <?php foreach ($pathStates as $optionState => $label) : ?>
            <?php $selected = ($state === $optionState); ?>
            <button
                type="button"
                role="radio"
                data-state="<?php echo esc_attr($optionState); ?>"
                aria-checked="<?php echo $selected ? 'true' : 'false'; ?>"
                tabindex="<?php echo $selected ? '0' : '-1'; ?>"
                class="<?php echo $selected ? 'on' : ''; ?>">
                <span class="dupli-inc-dot"></span><?php echo esc_html($label); ?>
            </button>
        <?php endforeach; ?>
    </span>
    <span class="dupli-inc-row-actions">
        <button type="button" class="dupli-inc-path-remove" aria-label="<?php esc_attr_e('Remove path', 'duplicator-pro'); ?>">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </span>
</div>
