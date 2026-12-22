<?php

/**
 * TEMPLATE ADDON
 */

declare(strict_types=1);

namespace Duplicator\Addons\TemplateAddon;

use Duplicator\Addons\TemplateAddon\Controllers\TemplateToolsController;
use Duplicator\Addons\TemplateAddon\Core\LicenseTemplate;
use Duplicator\Core\Addons\AbstractAddonCore;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Models\Api\EntityApi;
use Duplicator\Core\Models\Api\OperationApi;
use Duplicator\Package\BackupRequestService;
use Duplicator\Models\TemplateEntity;

/**
 * Template addon class
 *
 * Adds multi-template management: create, edit, delete, and copy backup templates.
 */
class TemplateAddon extends AbstractAddonCore
{
    const ADDON_PATH = __DIR__;

    /**
     * Initialize the addon
     *
     * @return void
     */
    public function init(): void
    {
        TemplateToolsController::register();

        add_filter('duplicator_template_file', [self::class, 'getTemplateFile'], 10, 2);

        // Inject template selector dropdowns into package and schedule forms
        add_action('duplicator_package_general_area_after', [TemplateToolsController::class, 'renderPackageTemplateSelector']);
        add_action('duplicator_schedule_edit_after_name', [TemplateToolsController::class, 'renderScheduleTemplateSelector']);

        // Add "Templates" shortcut buttons to packages/schedules toolbars and dashboard widget
        add_action('duplicator_packages_toolbar_buttons', [TemplateToolsController::class, 'renderPackagesToolbarButton']);
        add_action('duplicator_schedules_toolbar_buttons', [TemplateToolsController::class, 'renderSchedulesToolbarButton']);
        add_action('duplicator_dashboard_widget_sections', [TemplateToolsController::class, 'renderDashboardSection']);

        // Map tools sub-tab slug to help context key for contextual help
        add_filter('duplicator_help_tools_context', [TemplateToolsController::class, 'filterHelpContext'], 10, 3);

        // Link template names to the edit page in recovery widget
        add_filter('duplicator_recovery_widget_template_name', [self::class, 'filterRecoveryWidgetTemplateName'], 10, 2);

        add_filter(EntityApi::ENTITIES_FILTER, function (array $classes): array {
            $classes[] = TemplateEntity::class;
            return $classes;
        });
        add_filter(EntityApi::UNAVAILABLE_REASON_FILTER, [self::class, 'filterApiUnavailableReason'], 10, 3);
        add_filter(OperationApi::INPUTS_FILTER, [self::class, 'addQueueInputs'], 10, 2);
        add_filter('duplicator_tools_ai_abilities', [self::class, 'filterToolsAbilities']);
    }

    /**
     * Templates are created, copied, changed and deleted only with a license that includes them
     *
     * @param ?string $reason    Reason the operation is refused, null when available
     * @param string  $class     Entity class
     * @param string  $operation An EntityApi::OP_* value or an action name
     *
     * @return ?string
     */
    public static function filterApiUnavailableReason(?string $reason, string $class, string $operation): ?string
    {
        if (
            $reason !== null ||
            $class !== TemplateEntity::class ||
            !in_array($operation, [EntityApi::OP_CREATE, EntityApi::OP_UPDATE, EntityApi::OP_COPY, EntityApi::OP_DELETE], true) ||
            LicenseTemplate::can()
        ) {
            return $reason;
        }
        return __('Your Duplicator license does not include Backup templates.', 'duplicator-pro');
    }

    /**
     * Offer the template choice to the backup queue of the AI ability and WP-CLI
     *
     * @param ApiField[] $inputs    Inputs added by earlier callbacks
     * @param string     $operation Operation name
     *
     * @return ApiField[]
     */
    public static function addQueueInputs(array $inputs, string $operation): array
    {
        if ($operation === BackupRequestService::QUEUE_OPERATION) {
            $inputs[] = (new ApiField(
                BackupRequestService::OPTION_TEMPLATE_ID,
                ApiField::TYPE_INTEGER,
                'Id of the template to build with, from template-list; leave it out for the default template.'
            ))->range(1);
        }
        return $inputs;
    }

    /**
     * Add to the Tools > AI list of backup abilities that a backup can be built from a template
     *
     * @param string[] $abilities Ability sentences
     *
     * @return string[]
     */
    public static function filterToolsAbilities(array $abilities): array
    {
        $abilities[] = __('Create a backup from one of your <b>templates</b>, with its exclusions.', 'duplicator-pro');
        return $abilities;
    }

    /**
     * Get template file path for addon templates
     *
     * @param string $path    current path
     * @param string $slugTpl template slug
     *
     * @return string
     */
    public static function getTemplateFile(string $path, string $slugTpl): string
    {
        if (strpos($slugTpl, 'templateaddon/') === 0) {
            return self::getAddonPath() . '/template/' . $slugTpl . '.php';
        }
        return $path;
    }

    /**
     * Wrap template name in a link to the template edit page (recovery widget filter)
     *
     * @param string         $nameHtml escaped template name HTML
     * @param TemplateEntity $template the template entity
     *
     * @return string
     */
    public static function filterRecoveryWidgetTemplateName(string $nameHtml, TemplateEntity $template): string
    {
        if ($template->getId() < 0) {
            return $nameHtml;
        }

        return '<a href="' . esc_url(TemplateToolsController::getTemplateEditURL($template->getId())) . '">'
            . $nameHtml
            . '</a>';
    }

    /**
     * Get addon path
     *
     * @return string
     */
    public static function getAddonPath(): string
    {
        return __DIR__;
    }

    /**
     * Get addon file
     *
     * @return string
     */
    public static function getAddonFile(): string
    {
        return __FILE__;
    }
}
