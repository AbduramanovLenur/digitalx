<?php

/**
 * Output of the wp duplicator commands
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Utils;

use WP_CLI;

use function WP_CLI\Utils\format_items;

/**
 * The output formats of the commands and how a value prints in a table.
 */
final class CliOutput
{
    const FORMATS = [
        'table',
        'json',
    ];

    /**
     * The --format option, ending the command with an error on an unknown format
     *
     * @param array<string,mixed> $assocArgs Command options
     *
     * @return string One of FORMATS
     */
    public static function getFormat(array $assocArgs): string
    {
        $format = (string) ($assocArgs['format'] ?? 'table');
        if (!self::isFormat($format)) {
            WP_CLI::error('The format must be table or json.');
        }
        return $format;
    }

    /**
     * @param string $format Format name
     *
     * @return bool Whether the format is one of FORMATS
     */
    public static function isFormat(string $format): bool
    {
        return in_array($format, self::FORMATS, true);
    }

    /**
     * A value as a table cell: lists joined with commas, booleans as true or false
     *
     * @param mixed $value Value
     *
     * @return string
     */
    public static function cell($value): string
    {
        if (is_array($value)) {
            return implode(',', array_map([self::class, 'cell'], $value));
        }
        if (is_bool($value)) {
            return ($value ? 'true' : 'false');
        }
        return (string) $value;
    }

    /**
     * Print one item as JSON or as a Field/Value table
     *
     * @param array<string,mixed> $item   Item
     * @param string              $format One of FORMATS
     *
     * @return void
     */
    public static function printItem(array $item, string $format): void
    {
        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($item));
            return;
        }

        $rows = [];
        foreach ($item as $field => $value) {
            $rows[] = [
                'Field' => (string) $field,
                'Value' => self::cell($value),
            ];
        }
        format_items('table', $rows, ['Field', 'Value']);
    }
}
