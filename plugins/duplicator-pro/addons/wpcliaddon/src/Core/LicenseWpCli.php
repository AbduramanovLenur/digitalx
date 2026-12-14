<?php

/**
 * License gate and shared first step of the WP-CLI commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Core;

use Duplicator\Addons\ProBase\License\License;
use Duplicator\Addons\WpCliAddon\Commands\BackupCommand;
use Duplicator\Installer\Addons\ProBase\AbstractLicense;
use Duplicator\Models\ActivityLog\AbstractLogEvent;
use WP_CLI;

/**
 * License feature gate and shared first step of the WP-CLI commands.
 *
 * The commands are available on any plan, but only while the license is active. Before every command it also records
 * WP-CLI as the channel of the activity log events the command creates.
 */
final class LicenseWpCli
{
    const LICENSE_REQUIRED_MESSAGE = 'The Duplicator WP-CLI commands require an active license. '
        . 'Activate it in Duplicator > Settings > General.';

    /**
     * Return true if the WP-CLI commands are enabled for the current license
     *
     * @return bool
     */
    public static function can(): bool
    {
        return (int) License::getType() !== AbstractLicense::TYPE_UNLICENSED;
    }

    /**
     * Add the step every command runs first, beforeCommand(), to the arguments of a WP_CLI::add_command() call
     *
     * @param array<string,mixed> $args Command registration arguments
     *
     * @return array<string,mixed>
     */
    public static function guard(array $args = []): array
    {
        $args['before_invoke'] = [
            self::class,
            'beforeCommand',
        ];
        return $args;
    }

    /**
     * Check the license, then record WP-CLI as the channel of the activity log events the command creates
     *
     * @return void
     */
    public static function beforeCommand(): void
    {
        self::requireLicense();
        AbstractLogEvent::setCurrentVia(BackupCommand::REQUESTER);
    }

    /**
     * Stop the command with an error when the license is not active
     *
     * @return void
     */
    public static function requireLicense(): void
    {
        if (!self::can()) {
            WP_CLI::error(self::LICENSE_REQUIRED_MESSAGE);
        }
    }
}
