<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Package;

use Duplicator\Package\Restore\BackupPackage;

/**
 * Deployer for incremental archives, which can leave out the static installer files
 */
class IncrementalBackupPackage extends BackupPackage
{
    /**
     * Incremental archives are never encrypted: the cloud has to extract them
     *
     * @return bool
     */
    public function isEncrypted()
    {
        return false;
    }

    /**
     * Incremental archives are never encrypted, so there is no password to check.
     * Skips the parent probe, which needs main.installer.php and deltas leave it out.
     *
     * @param null|string $password Unused
     *
     * @return bool
     */
    public function passwordCheck($password = null): bool
    {
        return true;
    }
}
