<?php

/**
 * License section of the site overview
 *
 * @package   Duplicator
 * @copyright (c) 2026, Snap Creek LLC
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GPLv3
 */

declare(strict_types=1);

namespace Duplicator\Addons\ProBase\License;

use Duplicator\Addons\ProBase\Core\CapLicense;
use Duplicator\Addons\ProBase\Models\LicenseData;
use Duplicator\Core\CapMng;
use Duplicator\Models\DynamicGlobalEntity;

/**
 * License state as the overview shows it: never the key.
 */
final class LicenseInfo
{
    /** @var string Status when no key is set */
    const STATUS_NO_KEY = 'no_key';

    /**
     * Add the license section to the overview, unless the license visibility hides the license info or, outside
     * WP-CLI, the user can't manage the license
     *
     * @param array<string,mixed> $info Sections
     *
     * @return array<string,mixed>
     */
    public static function addSiteInfo(array $info): array
    {
        if (DynamicGlobalEntity::getInstance()->getValInt('license_key_visible') === License::VISIBILITY_NONE) {
            return $info;
        }
        if (!(defined('WP_CLI') && WP_CLI) && !CapMng::can(CapLicense::CAP_LICENSE, false)) {
            return $info;
        }
        $info['license'] = self::get();
        return $info;
    }

    /**
     * License state from the local license data, refreshed from the licensing server only when its cache expired
     *
     * @return array{status:string,type:string,expires:string,site_count:int,site_limit:int}
     */
    public static function get(): array
    {
        $licenseData = LicenseData::getInstance();
        $data        = $licenseData->getLicenseData();

        if ($licenseData->getKey() === '') {
            $status = self::STATUS_NO_KEY;
        } else {
            $status = (string) $data['license'];
        }

        if ($data['expires'] === 'lifetime') {
            $expires = 'lifetime';
        } elseif (empty($data['expires']) || ($expiresTime = strtotime((string) $data['expires'])) === false) {
            $expires = '';
        } else {
            $expires = gmdate(DATE_ATOM, $expiresTime);
        }

        return [
            'status'     => $status,
            'type'       => License::getLicenseToString(),
            'expires'    => $expires,
            'site_count' => $licenseData->getSiteCount(),
            'site_limit' => (int) $data['license_limit'],
        ];
    }
}
