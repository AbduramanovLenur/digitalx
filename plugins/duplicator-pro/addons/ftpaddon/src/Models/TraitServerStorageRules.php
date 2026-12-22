<?php

/**
 * Rules shared by the storages that connect to a server with a username
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\FtpAddon\Models;

use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Libs\Snap\SnapUtil;

/**
 * Server, username, port, folder and timeout of the FTP and SFTP storages, with the check of their connection.
 * The using class declares CONNECTION_KEYS.
 */
trait TraitServerStorageRules
{
    /**
     * Set the passed server, username, port, folder and timeout
     *
     * @param array<string,mixed> $values Values by field name
     *
     * @return void
     */
    protected function setServerValues(array $values): void
    {
        foreach (['server', 'username'] as $key) {
            if (array_key_exists($key, $values)) {
                $this->config[$key] = SnapUtil::sanitizeNSCharsNewlineTrim((string) $values[$key]);
            }
        }
        if (array_key_exists('port', $values)) {
            $this->config['port'] = (int) $values['port'];
        }
        if (array_key_exists('storage_folder', $values)) {
            $this->config['storage_folder'] = self::sanitizeFolder((string) $values['storage_folder'], 'add');
        }
        if (array_key_exists('timeout_in_secs', $values)) {
            $this->config['timeout_in_secs'] = max(10, (int) $values['timeout_in_secs']);
        }
    }

    /**
     * Refuse a missing server or username, then connect when a connection value is passed
     *
     * @param array<string,mixed> $values   Values by field name
     * @param string              $protocol Protocol name shown in the messages
     *
     * @return void
     *
     * @throws EntityApiException When a value is missing or the connection fails
     */
    protected function checkServerConnection(array $values, string $protocol): void
    {
        if (strlen($this->config['server']) === 0) {
            /* translators: %s: protocol name, FTP or SFTP */
            throw new EntityApiException(EntityApiException::CODE_INVALID_ARGUMENT, sprintf(__('%s Server is required.', 'duplicator-pro'), $protocol));
        }
        if (strlen($this->config['username']) === 0) {
            /* translators: %s: protocol name, FTP or SFTP */
            throw new EntityApiException(EntityApiException::CODE_INVALID_ARGUMENT, sprintf(__('%s Username is required.', 'duplicator-pro'), $protocol));
        }
        if (count(array_intersect_key($values, array_flip(static::CONNECTION_KEYS))) === 0) {
            return;
        }

        $this->resetAdapter();
        $errorMsg = '';
        if ($this->getAdapter()->initialize($errorMsg) === false) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                /* translators: 1: protocol name, FTP or SFTP, 2: error message */
                sprintf(__('Failed to connect to %1$s server with message: %2$s', 'duplicator-pro'), $protocol, $errorMsg)
            );
        }
    }
}
