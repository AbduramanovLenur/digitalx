<?php

/**
 * Items a snapshot captured, shown next to the Backup totals
 */

defined("ABSPATH") or die("");

/**
 * Variables
 *
 * @var Duplicator\Core\Controllers\ControllersManager $ctrlMng
 * @var Duplicator\Core\Views\TplMng $tplMng
 */

$count = $tplMng->getDataValueIntRequired('count');
?>
<span
    class="dupli-inc-change-chip dupli-inc-chip-modified margin-right-half"
    data-tooltip="<?php esc_attr_e('Changed since the previous Backup', 'duplicator-pro'); ?>">
    <?php
    printf(
        /* translators: %s: number of changed items */
        esc_html(_n('%s changed', '%s changed', $count, 'duplicator-pro')),
        esc_html(number_format_i18n($count))
    );
    ?>
</span>
