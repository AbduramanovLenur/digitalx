<?php

/**
 * WP-CLI commands of an entity the entity API can update
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands\Entity;

use Duplicator\Core\Models\Api\EntityApiException;
use WP_CLI;

/**
 * Adds the update subcommand to the entity commands.
 */
class UpdatableEntityCommand extends EntityCommand
{
    /**
     * Change the fields passed as --<field>=<value>; fields not passed keep their value.
     *
     * ## OPTIONS
     *
     * <id>
     * : Item id.
     *
     * [--<field>=<value>]
     * : Field values to change.
     *
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Field values
     *
     * @return void
     */
    public function update(array $args, array $assocArgs): void
    {
        try {
            $item = $this->api->update($this->class, self::getId($args), $assocArgs);
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }
        WP_CLI::success(sprintf('Updated %s %d.', $this->class::apiSlug(), $item['id']));
    }
}
