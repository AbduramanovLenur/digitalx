<?php

declare(strict_types=1);

namespace Duplicator\Addons\RecoveryAddon;

use Duplicator\Addons\RecoveryAddon\Core\LicenseRecovery;
use Duplicator\Addons\RecoveryAddon\Package\RecoveryPackage;
use Duplicator\Addons\RecoveryAddon\Package\RecoveryStatus;
use Duplicator\Core\CapMng;
use Duplicator\Core\Models\Api\ApiField;
use Duplicator\Core\Models\Api\ApiOperation;
use Duplicator\Core\Models\Api\OperationApi;
use Duplicator\Package\AbstractPackage;
use Duplicator\Libs\Snap\SnapString;
use Duplicator\Package\ProtectionStatus;
use Duplicator\Package\DupPackage;
use Duplicator\Utils\Logging\DupLog;
use WP_Error;

/**
 * Declares the recovery-get and recovery-set operations, which AiReadyAddon and WpCliAddon expose as abilities and commands.
 *
 * @phpstan-import-type Status from ProtectionStatus
 */
class RecoveryAbilityIntegration
{
    /**
     * Register hooks. Called from RecoveryAddon::init().
     *
     * @return void
     */
    public static function register(): void
    {
        add_filter(OperationApi::OPERATIONS_FILTER, [self::class, 'addOperations']);
        add_filter(ProtectionStatus::FILTER, [self::class, 'filterProtectionStatus']);
        add_filter('duplicator_tools_ai_ability_groups', [self::class, 'filterToolsAbilityGroups']);
    }

    /**
     * Declare the recovery point operations
     *
     * @param ApiOperation[] $operations Operations declared by earlier callbacks
     *
     * @return ApiOperation[]
     */
    public static function addOperations(array $operations): array
    {
        $recoveryUrl = static fn(string $when): array => [
            'type'        => 'string',
            'description' => 'Link that launches the recovery of the site from ' . $when . '; give it only to the user.',
        ];
        $message     = [
            'type'        => 'string',
            'description' => 'One sentence to quote to the user.',
        ];

        $operations[] = (new ApiOperation(
            'recovery',
            'get',
            __('Get Recovery Point', 'duplicator-pro'),
            SnapString::oneLine(__(
                'Returns the backup that is the recovery point, the one the recovery link restores when the site is broken
                and wp-admin is unreachable, with recovery_url, that link; is_set is false when there is none.',
                'duplicator-pro'
            )),
            CapMng::CAP_BACKUP_RESTORE,
            static fn(array $values) => self::getRecoveryPoint()
        ))->output([
            'is_set'       => [
                'type'        => 'boolean',
                'description' => 'Whether a recovery point is set.',
            ],
            'id'           => [
                'type'        => [
                    'integer',
                    'null',
                ],
                'description' => 'Backup id of the recovery point; null when none is set.',
            ],
            'created'      => [
                'type'        => 'string',
                'description' => 'Creation time of the backup, GMT; empty when none is set.',
            ],
            'recovery_url' => $recoveryUrl('the recovery point, empty when none is set'),
            'message'      => $message,
        ])->readonly()->sensitive();

        $operations[] = (new ApiOperation(
            'recovery',
            'set',
            __('Set Recovery Point', 'duplicator-pro'),
            SnapString::oneLine(__(
                'Sets an existing backup as the recovery point: the backup the recovery link restores when the site
                is broken and wp-admin is unreachable. The backup must be complete, kept on this server and a full-site
                backup, with no WP core directory, prefixed table or subsite filters; with backup-queue use scope all.
                Setting it replaces the current recovery point. Returns recovery_url, the link that launches the recovery.',
                'duplicator-pro'
            )),
            CapMng::CAP_BACKUP_RESTORE,
            static fn(array $values) => self::setRecoveryPoint($values['id'])
        ))->input(
            (new ApiField('id', ApiField::TYPE_INTEGER, 'The backup id from backup-list or backup-queue.'))->range(1),
            true
        )->output([
            'id'           => [
                'type'        => 'integer',
                'description' => 'Backup id of the recovery point.',
            ],
            'name'         => [
                'type'        => 'string',
                'description' => 'Backup name.',
            ],
            'created'      => [
                'type'        => 'string',
                'description' => 'Creation time, GMT.',
            ],
            'changed'      => [
                'type'        => 'boolean',
                'description' => 'False when the backup already was the recovery point.',
            ],
            'previous_id'  => [
                'type'        => [
                    'integer',
                    'null',
                ],
                'description' => 'Backup id of the replaced recovery point; null when there was none or nothing changed.',
            ],
            'recovery_url' => $recoveryUrl('this backup'),
            'message'      => $message,
        ])->sensitive()->idempotent();

        return $operations;
    }

    /**
     * Add the recovery point to the protection verdict: which backup it is and when it was made, never its link, which only
     * the recovery point abilities return; without one, a sentence suggesting to set it
     *
     * @param Status $status Protection status
     *
     * @return array<string,mixed> The status with recovery_point
     */
    public static function filterProtectionStatus(array $status): array
    {
        if (RecoveryPackage::isDisallow() || !LicenseRecovery::can()) {
            return $status;
        }

        // The admin reads the point on the main site; the recovery folder is shared by every site
        $switched = is_multisite() && !is_main_site() && switch_to_blog(get_main_site_id());
        try {
            $recoverPackage = RecoveryPackage::getRecoverPackage(true);
            $package        = ($recoverPackage instanceof RecoveryPackage ? DupPackage::getById($recoverPackage->getPackageId()) : false);
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }

        if (!$package instanceof DupPackage) {
            $status['recovery_point'] = [
                'is_set'    => false,
                'backup_id' => null,
                'created'   => '',
            ];
            $status['summary']       .= ' ' . SnapString::oneLine(__(
                'No recovery point is set: set a recent full backup as the recovery point, so the site can be restored even
                when wp-admin is unreachable.',
                'duplicator-pro'
            ));
            return $status;
        }

        $status['recovery_point'] = [
            'is_set'    => true,
            'backup_id' => $package->getId(),
            'created'   => $package->getCreated(),
        ];
        return $status;
    }

    /**
     * Add the Recovery Point group to the Tools > AI list of what an assistant can do, after Backups
     *
     * @param array<string,array{title:string,items:string[]}> $groups Groups by key
     *
     * @return array<string,array{title:string,items:string[]}>
     */
    public static function filterToolsAbilityGroups(array $groups): array
    {
        $position = array_search('backups', array_keys($groups), true);
        $position = ($position === false ? 0 : $position + 1);
        $recovery = [
            'recovery' => [
                'title' => __('Recovery Point', 'duplicator-pro'),
                'items' => [
                    __('<b>Get</b> the recovery point and its recovery link.', 'duplicator-pro'),
                    __('<b>Set</b> a full backup as the recovery point.', 'duplicator-pro'),
                ],
            ],
        ];
        return array_slice($groups, 0, $position, true) + $recovery + array_slice($groups, $position, null, true);
    }

    /**
     * The current recovery point, as the admin UI sees it, with the link that launches the recovery.
     *
     * @return array{is_set:bool,id:int|null,created:string,recovery_url:string,message:string}|WP_Error
     */
    public static function getRecoveryPoint()
    {
        // The admin reads the point on the main site; the recovery folder is shared by every site
        $switched = is_multisite() && !is_main_site() && switch_to_blog(get_main_site_id());
        try {
            $unavailable = self::getUnavailableError();
            if ($unavailable !== null) {
                return $unavailable;
            }

            $recoverPackage = RecoveryPackage::getRecoverPackage(true);
            $package        = ($recoverPackage instanceof RecoveryPackage ? DupPackage::getById($recoverPackage->getPackageId()) : false);
            if (!$recoverPackage instanceof RecoveryPackage || !$package instanceof DupPackage) {
                return [
                    'is_set'       => false,
                    'id'           => null,
                    'created'      => '',
                    'recovery_url' => '',
                    'message'      => __('No recovery point is set. Set a complete full-site backup as the recovery point first.', 'duplicator-pro'),
                ];
            }

            $url = self::recoveryUrl($recoverPackage);
            return [
                'is_set'       => true,
                'id'           => $package->getId(),
                'created'      => $package->getCreated(),
                'recovery_url' => $url,
                'message'      => sprintf(
                    /* translators: %d: Backup id */
                    __('Backup %d is the recovery point.', 'duplicator-pro'),
                    $package->getId()
                ) . ' ' . self::urlSentence($url),
            ];
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }
    }

    /**
     * Make a backup the recovery point.
     *
     * @param int $id Backup id
     *
     * @return array{id:int,name:string,created:string,changed:bool,previous_id:int|null,recovery_url:string,message:string}|WP_Error
     */
    public static function setRecoveryPoint(int $id)
    {
        if ($id <= 0) {
            return self::invalidArgument(__('The backup id must be a positive integer.', 'duplicator-pro'));
        }

        // The admin reads the point on the main site; the recovery folder is shared by every site
        $switched = is_multisite() && !is_main_site() && switch_to_blog(get_main_site_id());
        try {
            $unavailable = self::getUnavailableError();
            if ($unavailable !== null) {
                return $unavailable;
            }

            $package = DupPackage::getById($id);
            if ($package === false) {
                return self::invalidArgument(__('No backup with this id.', 'duplicator-pro'));
            }

            $previousId = self::currentPointId(true);
            if ($id === $previousId) {
                return self::success(
                    $package,
                    false,
                    null,
                    sprintf(
                        __('Backup %d already is the recovery point.', 'duplicator-pro'),
                        $id
                    )
                );
            }

            $error = '';
            if (!RecoveryPackage::setRecoveablePackage($id, $error)) {
                // The set rebuilt the recoverable list, so this reads the cache
                if (!RecoveryPackage::isPackageIdRecoverable($id)) {
                    return self::ineligible($package);
                }
                DupLog::traceError('Set recovery point failed: ' . $error);
                $kept = $previousId !== null && self::currentPointId(false) === $previousId;
                return new WP_Error(
                    'duplicator_backup_failed',
                    $kept
                        ? __('The backup could not be set as the recovery point; the current recovery point was kept.', 'duplicator-pro')
                        : __('The backup could not be set as the recovery point, and no recovery point is set now.', 'duplicator-pro'),
                    ['status' => 500]
                );
            }

            return self::success(
                $package,
                true,
                $previousId,
                sprintf(
                    __('Backup %d is now the recovery point.', 'duplicator-pro'),
                    $id
                )
            );
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }
    }

    /**
     * The link that launches the recovery; empty when the point's archive can't be read or no folder of the site can
     * run the recovery installer, as when the host blocks PHP in the backups folder and no custom recovery path is set
     *
     * @param mixed $recoverPackage Recovery point from RecoveryPackage::getRecoverPackage()
     *
     * @return string
     */
    private static function recoveryUrl($recoverPackage): string
    {
        if (
            !$recoverPackage instanceof RecoveryPackage ||
            !$recoverPackage->isValid() ||
            $recoverPackage->getInstallerFolderUrl() === false
        ) {
            return '';
        }
        return $recoverPackage->getInstallLink();
    }

    /**
     * @param string $url Recovery link, empty when there is none
     *
     * @return string What the user does with the recovery link, or why there is none
     */
    private static function urlSentence(string $url): string
    {
        if ($url === '') {
            return __('No recovery link is available now: check Tools > Recovery.', 'duplicator-pro');
        }
        return __('Open recovery_url to restore the site from it.', 'duplicator-pro');
    }

    /**
     * Current recovery point as the admin UI sees it: a stored id whose backup is no longer recoverable counts as none.
     *
     * @param bool $reset Re-read the stored point instead of the per-request cache
     *
     * @return int|null
     */
    private static function currentPointId(bool $reset): ?int
    {
        $recoverPackage = RecoveryPackage::getRecoverPackage($reset);

        return $recoverPackage instanceof RecoveryPackage ? $recoverPackage->getPackageId() : null;
    }

    /**
     * Explain why a backup can't be the recovery point.
     *
     * @param DupPackage $package Backup that failed the recovery rule
     *
     * @return WP_Error
     */
    private static function ineligible(DupPackage $package): WP_Error
    {
        $status = $package->getStatus();
        if ($status < AbstractPackage::STATUS_PRE_PROCESS) {
            return self::invalidArgument(__('The backup failed or was cancelled, so it cannot be used.', 'duplicator-pro'));
        }
        if ($status < AbstractPackage::STATUS_COMPLETE) {
            return new WP_Error(
                'duplicator_backup_conflict',
                __('The backup is still being created or transferred.', 'duplicator-pro'),
                ['status' => 409]
            );
        }

        $reasons = [];
        (new RecoveryStatus($package))->isRecoverable($reasons);
        $messages = RecoveryStatus::reasonsToMessages($reasons);
        if ($messages === []) {
            $messages[] = sprintf(
                __('The backup is not among the newest %d complete backups.', 'duplicator-pro'),
                RecoveryPackage::MAX_PACKAGES_LIST
            );
        }

        return self::invalidArgument(implode(' ', $messages));
    }

    /**
     * Build the success response.
     *
     * @param DupPackage $package    Recovery point backup
     * @param bool       $changed    Whether the recovery point changed
     * @param int|null   $previousId Replaced recovery point id
     * @param string     $message    Sentence for the assistant
     *
     * @return array{id:int,name:string,created:string,changed:bool,previous_id:int|null,recovery_url:string,message:string}
     */
    private static function success(DupPackage $package, bool $changed, ?int $previousId, string $message): array
    {
        $url = self::recoveryUrl(RecoveryPackage::getRecoverPackage(true));
        return [
            'id'           => $package->getId(),
            'name'         => $package->getName(),
            'created'      => $package->getCreated(),
            'changed'      => $changed,
            'previous_id'  => $previousId,
            'recovery_url' => $url,
            'message'      => $message . ' ' . self::urlSentence($url),
        ];
    }

    /**
     * Why the site can't read or set the recovery point: recovery disabled by configuration, or not in the license
     *
     * @return ?WP_Error The refusal, null when recovery points are available
     */
    private static function getUnavailableError(): ?WP_Error
    {
        if (RecoveryPackage::isDisallow()) {
            return self::unavailable(__('Recovery is disabled on this site by configuration.', 'duplicator-pro'));
        }
        if (!LicenseRecovery::can()) {
            return self::unavailable(
                __('Recovery points need an active Duplicator Pro license.', 'duplicator-pro') . ' ' . LicenseRecovery::getUpsellURL()
            );
        }
        return null;
    }

    /**
     * Site-level refusal.
     *
     * @param string $message Error message
     *
     * @return WP_Error
     */
    private static function unavailable(string $message): WP_Error
    {
        return new WP_Error('duplicator_backup_unavailable', $message, ['status' => 403]);
    }

    /**
     * Invalid id or unusable backup.
     *
     * @param string $message Error message
     *
     * @return WP_Error
     */
    private static function invalidArgument(string $message): WP_Error
    {
        return new WP_Error('duplicator_invalid_argument', $message, ['status' => 400]);
    }
}
