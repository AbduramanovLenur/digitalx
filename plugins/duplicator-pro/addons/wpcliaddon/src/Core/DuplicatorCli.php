<?php

namespace Duplicator\Addons\WpCliAddon\Core;

use Duplicator\Addons\WpCliAddon\Commands\ActivityLogCommand;
use Duplicator\Addons\WpCliAddon\Commands\AutoTuneCommand;
use Duplicator\Addons\WpCliAddon\Commands\BackupCommand;
use Duplicator\Addons\WpCliAddon\Commands\Entity\EntityCommand;
use Duplicator\Addons\WpCliAddon\Commands\OperationCommand;
use Duplicator\Addons\WpCliAddon\Commands\RootCommand;
use Duplicator\Addons\WpCliAddon\Commands\SettingsCommand;
use Duplicator\Addons\WpCliAddon\Commands\ToolsCommand;
use Duplicator\Core\Models\Api\ActivityLogApi;
use Duplicator\Core\Models\Api\AutoTuneApi;
use Duplicator\Core\Models\Api\MaintenanceApi;
use Duplicator\Core\Models\Api\SettingsApi;
use Duplicator\Package\BackupRequestService;
use Duplicator\Package\ProtectionStatus;
use WP_CLI;

/**
 * Registers every wp duplicator command of the addon.
 */
class DuplicatorCli
{
    /**
     * Execution type injected into the packages created by the CLI.
     * The value matches the historical telemetry execution_type string.
     */
    const EXECUTION_TYPE_WP_CLI = 'wp-cli';

    /**
     * Register the root command and the command groups, and hook the commands generated from what the add-ons expose
     *
     * @return void
     */
    public static function registerAll(): void
    {
        WP_CLI::add_command('duplicator', RootCommand::class, LicenseWpCli::guard());
        $backup = new BackupCommand(new BackupRequestService(), new ProtectionStatus());
        WP_CLI::add_command('duplicator backup', $backup, LicenseWpCli::guard());
        // After every addon init, so queue has the options the add-ons offer
        add_action('init', static fn() => BackupCommand::registerQueue($backup));
        WP_CLI::add_command('duplicator settings', new SettingsCommand(new SettingsApi()), LicenseWpCli::guard());
        WP_CLI::add_command('duplicator activity-log', new ActivityLogCommand(new ActivityLogApi()), LicenseWpCli::guard());
        WP_CLI::add_command('duplicator autotune', new AutoTuneCommand(new AutoTuneApi()), LicenseWpCli::guard());
        WP_CLI::add_command('duplicator tools', new ToolsCommand(new MaintenanceApi()), LicenseWpCli::guard());
        // After every addon init, so all the entities and operations the add-ons expose are registered
        add_action('init', [EntityCommand::class, 'registerAll']);
        add_action('init', [OperationCommand::class, 'registerAll']);
    }
}
