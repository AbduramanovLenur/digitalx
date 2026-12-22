<?php

/**
 * WP-CLI commands of an entity the entity API can create and update
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands\Entity;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Core\Models\Api\EntityApiException;
use WP_CLI;

/**
 * Adds the create subcommand to the entity commands.
 */
final class CreatableEntityCommand extends UpdatableEntityCommand
{
    /**
     * Create an item from the --<field>=<value> options; see the fields in the help of the parent command.
     *
     * ## OPTIONS
     *
     * [--<field>=<value>]
     * : Field values.
     *
     * [--format=<format>]
     * : Output format, table or json. Default table, a success message; json prints the created item as get does.
     *
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Field values and the format
     *
     * @return void
     */
    public function create(array $args, array $assocArgs): void
    {
        $format = (string) ($assocArgs['format'] ?? 'table');
        unset($assocArgs['format']);
        try {
            if (!CliOutput::isFormat($format)) {
                throw new EntityApiException(EntityApiException::CODE_INVALID_ARGUMENT, 'The format must be table or json.');
            }
            $item = $this->api->create($this->class, $assocArgs);
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }

        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($item));
            return;
        }
        WP_CLI::success(sprintf('Created %s %d.', $this->class::apiSlug(), $item['id']));
    }
}
