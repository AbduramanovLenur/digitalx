<?php

/**
 * WP-CLI Activity Log commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\ActivityLogApi;
use WP_CLI;

use function WP_CLI\Utils\format_items;

/**
 * Read the Duplicator Activity Log.
 */
class ActivityLogCommand
{
    private ActivityLogApi $api;

    /**
     * @param ActivityLogApi $api Activity Log API service
     */
    public function __construct(ActivityLogApi $api)
    {
        $this->api = $api;
    }

    /**
     * List the newest Activity Log events, or the events of one Backup.
     *
     * ## OPTIONS
     *
     * [--limit=<n>]
     * : Maximum number of events to list. Default 20, at most 100.
     *
     * [--backup=<id>]
     * : Only the scan and build events of this Backup, each followed by its steps.
     *
     * [--severity=<severity>]
     * : Only the events with this severity: info, warning or error.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator activity-log list
     *     wp duplicator activity-log list --backup=12 --format=json
     *     wp duplicator activity-log list --severity=error --limit=100
     *
     * @subcommand list
     *
     * @param string[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function listEvents($args, $assocArgs = []): void
    {
        $format   = CliOutput::getFormat($assocArgs);
        $backupId = 0;
        if (isset($assocArgs['backup'])) {
            $value = trim((string) $assocArgs['backup']);
            if (preg_match('/^[1-9]\d*$/', $value) !== 1) {
                WP_CLI::error("Invalid backup id: '{$value}'.");
            }
            $backupId = (int) $value;
        }

        // Shell access is the authorization: every event type is listed
        $rows = $this->api->list(
            (int) ($assocArgs['limit'] ?? ActivityLogApi::LIST_LIMIT),
            $backupId,
            false,
            (string) ($assocArgs['severity'] ?? '')
        );
        if (is_wp_error($rows)) {
            WP_CLI::error($rows->get_error_message());
            return;
        }

        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($rows));
            return;
        }
        format_items('table', $rows, ['id', 'parent_id', 'created', 'type', 'severity', 'title', 'description']);
    }
}
