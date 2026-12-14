<?php

/**
 * WP-CLI maintenance commands of Tools > General
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\MaintenanceApi;
use WP_CLI;
use WP_Error;

/**
 * Purge orphaned Backup files, empty the temporary folder and remove the installer files.
 */
class ToolsCommand
{
    private MaintenanceApi $api;

    /**
     * @param MaintenanceApi $api Maintenance service
     */
    public function __construct(MaintenanceApi $api)
    {
        $this->api = $api;
    }

    /**
     * Delete the Backup files in the default local storage that no Backup owns, without confirmation.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator tools purge-orphans
     *
     * @subcommand purge-orphans
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function purgeOrphans($args, $assocArgs = []): void
    {
        self::finish($this->api->purgeOrphans(), CliOutput::getFormat($assocArgs));
    }

    /**
     * Remove the temporary build files. Refused while a backup runs.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator tools clean-temp
     *
     * @subcommand clean-temp
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function cleanTemp($args, $assocArgs = []): void
    {
        self::finish($this->api->cleanTemp(), CliOutput::getFormat($assocArgs));
    }

    /**
     * Remove the installer files left after an installation and purge the caches.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator tools remove-installer-files
     *
     * @subcommand remove-installer-files
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function removeInstallerFiles($args, $assocArgs = []): void
    {
        self::finish($this->api->removeInstallerFiles(), CliOutput::getFormat($assocArgs));
    }

    /**
     * Print the result: JSON, or the details as a Field/Value table and the message as the outcome; stop on a refusal
     *
     * @param array<string,mixed>|WP_Error $result Service result with a message, or its refusal
     * @param string                       $format One of CliOutput::FORMATS
     *
     * @return void
     */
    private static function finish($result, string $format): void
    {
        if ($result instanceof WP_Error) {
            WP_CLI::error($result->get_error_message());
            return;
        }
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($result));
            return;
        }
        $message = (string) $result['message'];
        unset($result['message']);
        if (count($result) > 0) {
            CliOutput::printItem($result, 'table');
        }
        // Files that could not be removed are reported, not an error: the others were removed
        if (($result['failed'] ?? []) === []) {
            WP_CLI::success($message);
            return;
        }
        WP_CLI::warning($message);
    }
}
