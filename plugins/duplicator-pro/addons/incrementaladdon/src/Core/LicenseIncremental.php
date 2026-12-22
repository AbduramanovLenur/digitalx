<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Core;

use Duplicator\Addons\ProBase\License\License;
use Duplicator\Addons\ProBase\Models\LicenseData;
use Duplicator\Addons\ScheduleAddon\Core\ScheduleDrmHandler;
use Duplicator\Installer\Addons\ProBase\AbstractLicense;

/**
 * License feature gate for incremental backups.
 *
 * Decides which plans include incremental backups, NOT which users can
 * perform them (that is a WordPress capability).
 */
final class LicenseIncremental
{
    /**
     * Return true if incremental backups are enabled for the current license
     *
     * Includes the grace period of scheduled backups after the license expires.
     *
     * @return bool
     */
    public static function can(): bool
    {
        $plans = [
            AbstractLicense::TYPE_PRO,
            AbstractLicense::TYPE_ELITE,
            AbstractLicense::TYPE_ENTERPRISE,
        ];
        if (in_array((int) License::getType(), $plans, true)) {
            return true;
        }

        // The grace period only covers an expired license whose stored plan includes incremental backups
        return in_array((int) LicenseData::getInstance()->getLicenseType(), $plans, true)
            && ScheduleDrmHandler::getDaysTillScheduleDRM() >= 0;
    }
}
