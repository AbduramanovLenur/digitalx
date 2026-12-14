<?php

/**
 * WP-CLI commands of the operations addons declare
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Commands;

use Duplicator\Addons\WpCliAddon\Utils\CliOutput;
use Duplicator\Addons\WpCliAddon\Core\LicenseWpCli;
use Duplicator\Core\Models\Api\ApiOperation;
use Duplicator\Core\Models\Api\OperationApi;
use WP_CLI;

/**
 * Registers wp duplicator <group> <command> for every operation declared through OperationApi: the required inputs are
 * positional arguments, the others --<input>=<value> options.
 */
final class OperationCommand
{
    /**
     * Register the commands of every declared operation
     *
     * @return void
     */
    public static function registerAll(): void
    {
        foreach ((new OperationApi())->getOperations() as $operation) {
            $synopsis = [];
            foreach ($operation->getInputs() as $name => $field) {
                $required   = in_array($name, $operation->getRequired(), true);
                $synopsis[] = [
                    'type'        => ($required ? 'positional' : 'assoc'),
                    'name'        => $name,
                    'optional'    => !$required,
                    'description' => $field->getDescription(),
                ];
            }
            $synopsis[] = [
                'type'        => 'assoc',
                'name'        => 'format',
                'optional'    => true,
                'description' => 'Output format, table or json. Default table.',
            ];

            WP_CLI::add_command(
                'duplicator ' . $operation->getGroup() . ' ' . $operation->getCommand(),
                static function (array $args, array $assocArgs) use ($operation): void {
                    self::run($operation, $args, $assocArgs);
                },
                LicenseWpCli::guard([
                    'shortdesc' => $operation->getDescription(),
                    'synopsis'  => $synopsis,
                ])
            );
        }
    }

    /**
     * Run an operation: a write prints its message, a read the whole result; json prints the whole result
     *
     * @param ApiOperation         $operation Operation
     * @param string[]             $args      Positional arguments, the required inputs in order
     * @param array<string,scalar> $assocArgs Options
     *
     * @return void
     */
    public static function run(ApiOperation $operation, array $args, array $assocArgs): void
    {
        $format = CliOutput::getFormat($assocArgs);
        unset($assocArgs['format']);
        $input = $assocArgs;
        foreach ($operation->getRequired() as $index => $name) {
            if (isset($args[$index])) {
                $input[$name] = $args[$index];
            }
        }

        $result = $operation->execute($input);
        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
            return;
        }

        if ($format === 'table' && !$operation->isReadonly() && is_string($result['message'] ?? null)) {
            WP_CLI::success($result['message']);
            return;
        }
        CliOutput::printItem($result, $format);
    }
}
