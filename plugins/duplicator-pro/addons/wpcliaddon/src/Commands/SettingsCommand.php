<?php

/**
 * WP-CLI settings commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Core\Models\Api\SettingsApi;
use WP_CLI;

use function WP_CLI\Utils\format_items;

/**
 * Manage the Duplicator settings: list, get and update them by key.
 */
class SettingsCommand
{
    private SettingsApi $api;

    /**
     * @param SettingsApi $api Settings API service
     */
    public function __construct(SettingsApi $api)
    {
        $this->api = $api;
    }

    /**
     * List every setting with its value and the values it can't take on this server.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator settings list
     *
     * @subcommand list
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function listSettings($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        try {
            $rows = $this->api->list();
        } catch (EntityApiException $e) {
            WP_CLI::error($e->getMessage());
            return;
        }

        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($rows));
            return;
        }
        format_items('table', array_map([self::class, 'toTableRow'], $rows), ['key', 'value', 'unavailable']);
    }

    /**
     * Show one setting.
     *
     * ## OPTIONS
     *
     * <key>
     * : The setting key.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator settings get archive_engine
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function get($args, $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        try {
            $row = $this->api->get((string) ($args[0] ?? ''));
        } catch (EntityApiException $e) {
            WP_CLI::error($e->getMessage());
            return;
        }

        CliOutput::printItem($format === 'json' ? $row : self::toTableRow($row), $format);
    }

    /**
     * Change the settings passed as --<key>=<value>; the others keep their value. See the keys with settings list.
     *
     * ## OPTIONS
     *
     * [--<field>=<value>]
     * : Setting values.
     *
     * ## EXAMPLES
     *
     *     wp duplicator settings update --archive_engine=dup_archive --trace_log=false
     *
     * @param string[]                  $args      Command arguments
     * @param array<string,string|bool> $assocArgs Setting values
     *
     * @return void
     */
    public function update($args, $assocArgs = []): void
    {
        try {
            $rows = $this->api->update($assocArgs);
        } catch (EntityApiException $e) {
            WP_CLI::error($e->getMessage());
            return;
        }
        WP_CLI::success('Updated settings: ' . implode(', ', array_column($rows, 'key')) . '.');
    }

    /**
     * @param array{key:string,value:mixed,description:string,unavailable:array<string,string>} $row Setting
     *
     * @return array<string,string> Values printable in a table cell
     */
    private static function toTableRow(array $row): array
    {
        $unavailable = [];
        foreach ($row['unavailable'] as $name => $reason) {
            $unavailable[] = $name . ': ' . $reason;
        }
        return [
            'key'         => $row['key'],
            'value'       => CliOutput::cell($row['value']),
            'unavailable' => implode('; ', $unavailable),
            'description' => $row['description'],
        ];
    }
}
