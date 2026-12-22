<?php

declare(strict_types=1);

namespace Duplicator\Addons\RecoveryAddon\Package;

use Duplicator\Package\AbstractPackage;
use Duplicator\Package\AbstractPackageDeployer;
use Duplicator\Package\DupPackage;
use Duplicator\Package\FullBackupStatus;

/**
 * Extends FullBackupStatus with recovery-specific checks.
 *
 * A package is "recoverable" when it is a full backup, has local storage,
 * and meets the minimum version requirement for deployment.
 *
 * @phpstan-import-type IneligibilityReasons from FullBackupStatus
 * @phpstan-type        RecoveryIneligibilityReasons array{
 *     missing_components?: string[],
 *     db_only?: bool,
 *     filtered_wp_dirs?: string[],
 *     filtered_db_tables?: string[],
 *     filtered_subsites?: int[],
 *     version_too_old?: bool,
 *     not_local?: bool
 * }
 */
class RecoveryStatus extends FullBackupStatus
{
    /**
     * Return true if current object is recoverable.
     *
     * Recoverable = full backup + local storage + version compatible.
     *
     * @param RecoveryIneligibilityReasons $reasons Populated by reference with the first failing condition(s)
     *
     * @return bool
     */
    public function isRecoverable(array &$reasons = []): bool
    {
        if (
            ($this->object instanceof DupPackage) &&
            version_compare($this->object->getVersion(), AbstractPackageDeployer::DEPLOY_ENABLE_MIN_VERSION, '<')
        ) {
            $reasons['version_too_old'] = true;
            return false;
        }

        if (!$this->isLocalStorageEnabled()) {
            $reasons['not_local'] = true;
            return false;
        }

        return $this->isFullBackup($reasons);
    }

    /**
     * Convert recovery ineligibility reasons into human-readable messages.
     *
     * @param RecoveryIneligibilityReasons $reasons Reasons from isRecoverable()
     *
     * @return string[]
     */
    public static function reasonsToMessages(array $reasons): array
    {
        $messages = [];
        if (!empty($reasons['version_too_old'])) {
            $messages[] = __('The backup was created by a version too old to restore.', 'duplicator-pro');
        }
        if (!empty($reasons['not_local'])) {
            $messages[] = __('The backup archive is not on this server.', 'duplicator-pro');
        }

        return array_merge($messages, parent::reasonsToMessages($reasons));
    }

    /**
     * Backward-compatible alias for isFullBackup().
     *
     * @param IneligibilityReasons $reasons Populated by reference with ineligibility data
     *
     * @return bool
     */
    public function meetsRecoveryRequirements(array &$reasons = []): bool
    {
        return $this->isFullBackup($reasons);
    }

    /**
     * Is the local storage type enabled for the various object types
     *
     * @return bool Returns true if the object type has a local default storage associated with it
     *
     * @notes:
     * Templates do not have local storage associations so the result will always be true for that type
     */
    public function isLocalStorageEnabled(): bool
    {
        if ($this->object instanceof DupPackage) {
            return $this->object->getLocalPackageFilePath(AbstractPackage::FILE_TYPE_ARCHIVE) !== false;
        }

        // Templates do not have local storage associations so the result will always be true
        return true;
    }
}
