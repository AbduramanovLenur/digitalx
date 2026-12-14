<?php

/**
 * WP-CLI logger that keeps standard output for the result
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\WpCliAddon\Utils;

use WP_CLI\Loggers\Regular;

/**
 * Writes the informational and success messages to standard error, as warnings and errors already are,
 * so a command can print its JSON result alone on standard output.
 */
final class StderrLogger extends Regular
{
    /**
     * Write an informational message to standard error
     *
     * @param string $message Message
     * @param bool   $newline Whether to end the message with a newline
     *
     * @return void
     */
    public function info($message, $newline = true)
    {
        $this->write(STDERR, $message . ($newline ? "\n" : ''));
    }

    /**
     * Write a success message to standard error
     *
     * @param string $message Message
     *
     * @return void
     */
    public function success($message)
    {
        $this->_line($message, 'Success', '%G', STDERR);
    }
}
