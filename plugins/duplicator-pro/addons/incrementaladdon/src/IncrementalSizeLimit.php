<?php

/**
 * Size limit of the sites Duplicator Cloud accepts as incremental backups
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\AbstractPackage;
use Duplicator\Utils\ExpireOptions;
use Duplicator\Utils\Logging\DupLog;
use Exception;

/**
 * Gets the scanned site size and the size limit Duplicator Cloud gives for
 * incremental backups.
 *
 * The cloud owns the limit: it sizes it from the disk one processing job may fill.
 */
final class IncrementalSizeLimit
{
    /** @var string ExpireOptions key for the site size limit the cloud gave */
    const KEY_MAX_SITE_SIZE = 'incr_max_site_size';

    /** @var int Seconds the site size limit stays cached */
    const CACHE_EXPIRATION = DAY_IN_SECONDS;

    /**
     * Size of the site a Backup holds: the scanned files plus the database tables
     *
     * The scan counts no table when the database component is excluded.
     *
     * @param AbstractPackage $package The scanned Backup
     *
     * @return int Size in bytes
     */
    public static function getSiteSize(AbstractPackage $package): int
    {
        return $package->Archive->scanSize + (int) $package->Database->info->tablesSizeOnDisk;
    }

    /**
     * Largest site an incremental backup may hold, asked from the cloud once a day
     *
     * A failed request is not cached, so the next run asks again.
     *
     * @return ?int Size in bytes, null when the cloud did not answer
     */
    public static function getMaxSiteSize(): ?int
    {
        $cached = (int) ExpireOptions::get(self::KEY_MAX_SITE_SIZE, 0);
        if ($cached > 0) {
            return $cached;
        }

        try {
            /** @var IncrementalStorage $storage */
            $storage     = StoragesUtil::getUniqueStorage(IncrementalStorage::class);
            $maxSiteSize = $storage->getMaxSiteSize();
        } catch (Exception $e) {
            DupLog::traceException($e, 'Incremental: could not get the site size limit from Duplicator Cloud');
            return null;
        }

        ExpireOptions::set(self::KEY_MAX_SITE_SIZE, $maxSiteSize, self::CACHE_EXPIRATION);

        return $maxSiteSize;
    }

    /**
     * Site size and limit of a site the size check found over the limit
     *
     * @param AbstractPackage $package The scanned Backup
     *
     * @return array{siteSize:int,maxSiteSize:int} Sizes in bytes
     *
     * @throws Exception When the limit is missing, which the check has just cached
     */
    public static function getExceededSizes(AbstractPackage $package): array
    {
        $maxSiteSize = self::getMaxSiteSize();
        if ($maxSiteSize === null) {
            throw new Exception('The incremental size limit the site was compared with is missing');
        }

        return [
            'siteSize'    => self::getSiteSize($package),
            'maxSiteSize' => $maxSiteSize,
        ];
    }
}
