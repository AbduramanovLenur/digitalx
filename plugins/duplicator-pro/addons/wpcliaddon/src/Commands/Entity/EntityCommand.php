<?php

/**
 * WP-CLI commands of the entities exposed by the entity API
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands\Entity;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Addons\WpCliAddon\Core\LicenseWpCli;
use Duplicator\Core\Models\Api\AbstractApiEntity;
use Duplicator\Core\Models\Api\ApiAction;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Models\Api\EntityApi;
use Duplicator\Core\Models\Api\EntityApiException;
use WP_CLI;

use function WP_CLI\Utils\format_items;

/**
 * Manage the items of one entity type: wp duplicator <slug> list|get|delete and the entity actions.
 * UpdatableEntityCommand adds update and CreatableEntityCommand adds create, for the entities that support them;
 * delete is registered only for the entities that can be deleted.
 *
 * Every public method is a subcommand. The site availability of the entity is checked; the user is not,
 * shell access being the authorization.
 */
class EntityCommand
{
    /** @var class-string<AbstractApiEntity> */
    protected string $class;
    protected EntityApi $api;

    /**
     * @param class-string<AbstractApiEntity> $class Entity class
     * @param EntityApi                       $api   Entity API service
     */
    public function __construct(string $class, EntityApi $api)
    {
        $this->class = $class;
        $this->api   = $api;
    }

    /**
     * The command of an entity, with the write subcommands the entity supports
     *
     * @param class-string<AbstractApiEntity> $class Entity class
     * @param EntityApi                       $api   Entity API service
     *
     * @return self
     */
    public static function forClass(string $class, EntityApi $api): self
    {
        if ($class::apiCanCreate()) {
            return new CreatableEntityCommand($class, $api);
        }
        if ($class::apiHasWritableFields()) {
            return new UpdatableEntityCommand($class, $api);
        }
        return new self($class, $api);
    }

    /**
     * Register the commands of every entity exposed by the entity API
     *
     * @return void
     */
    public static function registerAll(): void
    {
        $api = new EntityApi();
        foreach ($api->getEntityClasses() as $slug => $class) {
            $command = self::forClass($class, $api);
            WP_CLI::add_command('duplicator ' . $slug, $command, LicenseWpCli::guard([
                'shortdesc' => sprintf('Manage %s.', $class::apiLabels()['plural']),
                'longdesc'  => $command->getFieldsHelp(),
            ]));

            if ($class::apiCanDelete()) {
                WP_CLI::add_command(
                    'duplicator ' . $slug . ' delete',
                    static function (array $args) use ($command): void {
                        $command->delete($args);
                    },
                    LicenseWpCli::guard([
                        'shortdesc' => 'Delete an item.',
                        'synopsis'  => '<id>',
                    ])
                );
            }

            if ($class::apiCanCopy()) {
                WP_CLI::add_command(
                    'duplicator ' . $slug . ' copy',
                    static function (array $args, array $assocArgs) use ($command): void {
                        $command->copy($args, $assocArgs);
                    },
                    LicenseWpCli::guard([
                        'shortdesc' => sprintf(
                            'Copy a %s as the admin copy does; the fields passed as --<field>=<value> are set on the copy.',
                            $slug
                        ),
                        'synopsis'  => '<id> [--<field>=<value>]',
                    ])
                );
            }

            foreach ($class::apiActions() as $action) {
                WP_CLI::add_command(
                    'duplicator ' . $slug . ' ' . $action->getName(),
                    static function (array $args, array $assocArgs) use ($command, $action): void {
                        $command->runAction($action, $args, $assocArgs);
                    },
                    LicenseWpCli::guard([
                        'shortdesc' => $action->getDescription(),
                        'synopsis'  => '<id> [--format=<format>]',
                    ])
                );
            }
        }
    }

    /**
     * List the items.
     *
     * ## OPTIONS
     *
     * [--<field>=<value>]
     * : Only the items with this value; any readable field that is not a list.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * @subcommand list
     *
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Options
     *
     * @return void
     */
    public function listItems(array $args, array $assocArgs): void
    {
        $filters = $assocArgs;
        unset($filters['format']);
        try {
            $format = self::getFormat(array_diff_key($assocArgs, $filters));
            $items  = $this->api->list($this->class, $filters);
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }

        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($items));
            return;
        }
        format_items('table', array_map(static fn(array $item): array => self::toTableRow($item), $items), $this->getReadableFieldNames());
    }

    /**
     * Show one item.
     *
     * ## OPTIONS
     *
     * <id>
     * : Item id.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     * ---
     *
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Options
     *
     * @return void
     */
    public function get(array $args, array $assocArgs): void
    {
        try {
            $format = self::getFormat($assocArgs);
            $item   = $this->api->get($this->class, self::getId($args));
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }

        CliOutput::printItem($item, $format);
    }

    /**
     * Delete an item, registered by registerAll() only for the entities that can be deleted
     *
     * @param string[] $args Positional arguments, the id
     *
     * @return void
     */
    private function delete(array $args): void
    {
        try {
            $id = self::getId($args);
            $this->api->delete($this->class, $id);
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }
        WP_CLI::success(sprintf('Deleted %s %d.', $this->class::apiSlug(), $id));
    }

    /**
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Field values to set on the copy
     *
     * @return void
     */
    private function copy(array $args, array $assocArgs): void
    {
        try {
            $item = $this->api->copy($this->class, self::getId($args), $assocArgs);
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }
        WP_CLI::success(sprintf('Copied %1$s %2$d to %1$s %3$d.', $this->class::apiSlug(), (int) $args[0], $item['id']));
    }

    /**
     * @param ApiAction                 $action    Action to run
     * @param string[]                  $args      Positional arguments
     * @param array<string,string|bool> $assocArgs Options
     *
     * @return void
     */
    private function runAction(ApiAction $action, array $args, array $assocArgs): void
    {
        try {
            $format = self::getFormat($assocArgs);
            $result = $this->api->runAction($this->class, $action, self::getId($args));
        } catch (EntityApiException $e) {
            self::fail($e);
            return;
        }

        if ($format === 'json') {
            WP_CLI::line((string) wp_json_encode($result));
            return;
        }
        WP_CLI::success((string) $result['message']);
    }

    /**
     * @return string Help listing the fields create and update accept
     */
    private function getFieldsHelp(): string
    {
        if ($this->class::apiCanCreate()) {
            $help = "## FIELDS\n\ncreate, update and copy take the fields as --<field>=<value>; lists are comma separated.\n";
        } elseif ($this->class::apiHasWritableFields()) {
            $help = "## FIELDS\n\nupdate takes the fields as --<field>=<value>; these items can't be created from the command line.\n";
        } else {
            $help = "## FIELDS\n\nThese items can't be created or updated from the command line.\n";
        }
        $notice = $this->class::apiWriteNotice();
        if ($notice !== '') {
            $help .= "\n" . $notice . "\n";
        }
        $help .= "\nlist filters on any readable field that is not a list, as --<field>=<value>.\n";
        foreach ($this->class::apiFields() as $field) {
            $flags = [self::getTypeLabel($field)];
            if ($field->isRequiredOnCreate()) {
                $flags[] = 'required on create';
            }
            if (!$field->isWritable()) {
                $flags[] = 'read-only';
            }
            if (!$field->isReadable()) {
                $flags[] = 'write-only';
            }
            $help .= "\n* " . $field->getName() . ' (' . implode(', ', $flags) . '): ' . $field->getDescription();
        }
        return $help;
    }

    /**
     * @return string[] Column names of the list table
     */
    private function getReadableFieldNames(): array
    {
        $names = ['id'];
        foreach ($this->class::apiFields() as $field) {
            if ($field->isReadable()) {
                $names[] = $field->getName();
            }
        }
        return $names;
    }

    /**
     * @param ApiField $field Field
     *
     * @return string
     */
    private static function getTypeLabel(ApiField $field): string
    {
        $schema = $field->getSchema();
        $item   = ($schema['items'] ?? $schema);
        $label  = (isset($item['enum']) ? implode('|', $item['enum']) : $item['type']);
        return (isset($schema['items']) ? 'list of ' . $label : $label);
    }

    /**
     * @param array<string,mixed> $item Item as the entity API returns it
     *
     * @return array<string,string> Values printable in a table cell
     */
    private static function toTableRow(array $item): array
    {
        return array_map([CliOutput::class, 'cell'], $item);
    }

    /**
     * @param array<string,string|bool> $assocArgs Options, only the format is accepted
     *
     * @return string
     */
    protected static function getFormat(array $assocArgs): string
    {
        $format = ($assocArgs['format'] ?? 'table');
        unset($assocArgs['format']);
        if (count($assocArgs) > 0 || !CliOutput::isFormat((string) $format)) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                'The only option accepted is --format=' . implode('|', CliOutput::FORMATS) . '.'
            );
        }
        return $format;
    }

    /**
     * @param string[] $args Positional arguments, the id first
     *
     * @return int
     */
    protected static function getId(array $args): int
    {
        $id = (string) ($args[0] ?? '');
        if (preg_match('/^[1-9]\d*$/', $id) !== 1 || count($args) > 1) {
            throw new EntityApiException(EntityApiException::CODE_INVALID_ARGUMENT, 'Pass the id as the only argument.');
        }
        return (int) $id;
    }

    /**
     * @param EntityApiException $e Failure
     *
     * @return void
     */
    protected static function fail(EntityApiException $e): void
    {
        if ($e->getPrevious() !== null) {
            WP_CLI::debug($e->getPrevious()->getMessage(), 'duplicator');
        }
        WP_CLI::error($e->getMessage());
    }
}
