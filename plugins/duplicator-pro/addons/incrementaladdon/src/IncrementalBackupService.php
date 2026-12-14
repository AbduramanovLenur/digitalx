<?php

/**
 * Incremental backup operations shared by the incremental page and the entity API
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Core\Models\Api\EntityApiException;
use Exception;

/**
 * Turns incremental backups on and off with the rules of a user action.
 * The AJAX handlers and the entity API actions call it and only shape its result.
 */
final class IncrementalBackupService
{
    private IncBackupMng $incBackupMng;

    /**
     * @param IncBackupMng $incBackupMng Incremental backup manager
     */
    public function __construct(IncBackupMng $incBackupMng)
    {
        $this->incBackupMng = $incBackupMng;
    }

    /**
     * Turn incremental backups on
     *
     * @return string Result message
     *
     * @throws EntityApiException When incremental work is blocked or the schedule can't be turned on
     */
    public function enable(): string
    {
        if ($this->incBackupMng->isActive()) {
            return __('Incremental backup is already active', 'duplicator-pro');
        }
        self::checkNotBlocked();

        $message = '';
        if (!$this->incBackupMng->activate($message)) {
            throw new EntityApiException(
                EntityApiException::CODE_UNAVAILABLE,
                ((string) $message !== '' ? (string) $message : __('Failed to activate incremental backup', 'duplicator-pro'))
            );
        }

        return __('Incremental backup activated successfully', 'duplicator-pro');
    }

    /**
     * Turn incremental backups off
     *
     * @return string Result message
     *
     * @throws EntityApiException When incremental work is blocked
     */
    public function disable(): string
    {
        if (!$this->incBackupMng->isActive()) {
            return __('Incremental backup is already inactive', 'duplicator-pro');
        }
        self::checkNotBlocked();

        if (!$this->incBackupMng->deactivate()) {
            throw new Exception(__('Failed to deactivate incremental backup', 'duplicator-pro'));
        }

        return __('Incremental backup deactivated successfully', 'duplicator-pro');
    }

    /**
     * Refuse a change while incremental work is blocked
     *
     * @return void
     *
     * @throws EntityApiException When incremental work is blocked
     */
    private static function checkNotBlocked(): void
    {
        $blockMessage = null;
        if (IncBackupMng::isIncrementalBackupBlocked($blockMessage)) {
            throw new EntityApiException(EntityApiException::CODE_CONFLICT, (string) $blockMessage);
        }
    }
}
