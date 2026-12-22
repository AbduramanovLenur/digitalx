<?php

/**
 * WP-CLI AutoTune commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\AutoTuneApi;
use WP_CLI;
use WP_Error;

use function WP_CLI\Utils\format_items;

/**
 * Read, start and abort AutoTune, which runs test Backups to find the build settings that work on this server.
 */
class AutoTuneCommand
{
    private AutoTuneApi $api;

    /**
     * @param AutoTuneApi $api AutoTune service
     */
    public function __construct(AutoTuneApi $api)
    {
        $this->api = $api;
    }

    /**
     * Show the AutoTune session and its attempts.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator autotune status
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function status($args, $assocArgs = []): void
    {
        $this->printStatus($this->api->getStatus(), CliOutput::getFormat($assocArgs));
    }

    /**
     * Start an AutoTune session: it runs test Backups, changing the build settings until one succeeds.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator autotune start
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function start($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        $result = $this->api->start();
        self::stopOnError($result);
        $this->printStatus($result, $format);
    }

    /**
     * Abort the running AutoTune session and cancel its test Backup at the next step of the worker; until then
     * the session stays running with its stop reason set.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator autotune abort
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function abort($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        $result = $this->api->abort();
        self::stopOnError($result);
        $this->printStatus($result, $format);
    }

    /**
     * @param mixed $result Service result
     *
     * @return void
     */
    private static function stopOnError($result): void
    {
        if ($result instanceof WP_Error) {
            WP_CLI::error($result->get_error_message());
        }
    }

    /**
     * Print the session as a Field/Value table followed by its attempts, or as JSON
     *
     * @param array<string,mixed> $status AutoTuneApi status
     * @param string              $format One of CliOutput::FORMATS
     *
     * @return void
     */
    private function printStatus(array $status, string $format): void
    {
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($status));
            return;
        }
        $attempts = (array) $status['attempts'];
        unset($status['attempts']);
        CliOutput::printItem($status, 'table');
        if (count($attempts) > 0) {
            format_items('table', $attempts, ['number', 'backup_id', 'configuration', 'outcome', 'failure']);
        }
    }
}
