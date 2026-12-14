<?php

/**
 * WP-CLI root command: info and the deprecated top-level commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\SiteInfo;
use Duplicator\Package\BackupRequestService;
use WP_CLI;

/**
 * Manage Duplicator from the command line.
 */
class RootCommand
{
    /**
     * Overview of the site and of Duplicator: versions, server, last Backup, storages and what the add-ons add.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format, table or json. Default table.
     *
     * ## EXAMPLES
     *
     *     wp duplicator info
     *     wp duplicator info --format=json
     *
     * @param scalar[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function info($args = [], $assocArgs = []): void
    {
        $format = CliOutput::getFormat($assocArgs);
        $info   = (new SiteInfo(new BackupRequestService()))->get();
        CliOutput::printItem($format === 'json' ? $info : self::flatten($info), $format);
    }

    /**
     * @param array<string,mixed> $values Nested values
     * @param string              $prefix Key prefix
     *
     * @return array<string,string> Printable values by dotted key
     */
    private static function flatten(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $name = $prefix . $key;
            if (is_array($value) && $value !== [] && array_keys($value) !== range(0, count($value) - 1)) {
                $result += self::flatten($value, $name . '.');
            } else {
                $result[$name] = CliOutput::cell($value);
            }
        }
        return $result;
    }

    /**
     * Deprecated: use wp duplicator backup storages-update. Checks that finished Backups are still in their storages.
     *
     * @param scalar[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function storagesUpdate($args, $assocArgs = []): void
    {
        WP_CLI::warning('wp duplicator storagesUpdate is deprecated, use wp duplicator backup storages-update.');
        BackupCommand::runStoragesUpdate((array) $assocArgs);
    }

    /**
     * Deprecated: use wp duplicator backup build. Builds a Backup in the shell and waits until it is complete.
     *
     * @param scalar[]             $args      Command arguments
     * @param array<string,scalar> $assocArgs Command options
     *
     * @return void
     */
    public function build($args, $assocArgs = []): void
    {
        WP_CLI::warning('wp duplicator build is deprecated, use wp duplicator backup build.');
        BackupCommand::runBuild((array) $args, (array) $assocArgs);
    }

    /**
     * Deprecated: use wp duplicator backup cleanup. Removes every Backup and the temporary files.
     *
     * @return void
     */
    public function cleanup(): void
    {
        WP_CLI::warning('wp duplicator cleanup is deprecated, use wp duplicator backup cleanup.');
        BackupCommand::runCleanup();
    }
}
