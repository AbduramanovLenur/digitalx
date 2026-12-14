<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Core\Models\Api\EntityApiException;
use Duplicator\Addons\DupCloudAddon\Models\DupCloudStorage;
use Duplicator\Addons\DupCloudAddon\Utils\DupCloudClient;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\IncBackupMng;
use Duplicator\Addons\IncrementalAddon\IncrementalRemoteSync;
use Duplicator\Addons\IncrementalAddon\IncrementalStateManager;
use Duplicator\Addons\IncrementalAddon\Package\IncrementalBackupPackage;
use Duplicator\Addons\IncrementalAddon\Utils\IncrementalStorageAdapter;
use Duplicator\Models\GlobalEntity;
use Duplicator\Models\Storages\StoragesUtil;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\Restore\BackupPackage;
use Duplicator\Package\Storage\UploadInfo;
use Duplicator\Utils\Logging\DupLog;
use Exception;

class IncrementalStorage extends DupCloudStorage
{
    /** @var int Largest change manifest the cloud accepts as a direct upload */
    const MAX_CHANGE_MANIFEST_SIZE = 5 * MB_IN_BYTES;
    /** @var string Request field carrying the number of incremental backups to keep */
    const INPUT_MAX_BACKUPS = '_max_backups';
    /** @var int Smallest chain that can be trimmed: the just uploaded backup plus one completed baseline */
    const MIN_MAX_BACKUPS = 2;

    /**
     * Class constructor
     */
    public function __construct()
    {
        parent::__construct();
        $this->name = __('Incremental Storage', 'duplicator-pro');
    }

    /**
     * Return the storage type
     *
     * @return int
     */
    public static function getSType(): int
    {
        return 18; // Unique ID for Incremental Storage
    }

    /**
     * Get priority, used to sort storages.
     * 100 is neutral value, 0 is the highest priority
     *
     * @return int
     */
    public static function getPriority(): int
    {
        return 9000;
    }

    /**
     * Not auto-created on install — overrides parent DupCloudStorage's true.
     * Managed by IncrementalAddon lifecycle.
     *
     * @return bool
     */
    public static function isCreateOnInstall(): bool
    {
        return false;
    }

    /**
     * Only one incremental storage can exist.
     * Explicit override needed because isUnique() defaults to isCreateOnInstall() which is false.
     *
     * @return bool
     */
    public static function isUnique(): bool
    {
        return true;
    }

    /**
     * If true the storage type will not be shown in the storage list, and is not selectable
     *
     * @return bool
     */
    public static function isHidden(): bool
    {
        return true;
    }

    /**
     * Render global options
     *
     * @return void
     */
    public static function renderGlobalOptions(): void
    {
    }

    /**
     * Get the storage adapter
     *
     * @return IncrementalStorageAdapter
     */
    protected function getAdapter(): IncrementalStorageAdapter
    {
        if (!$this->adapter instanceof IncrementalStorageAdapter) {
            $this->adapter = new IncrementalStorageAdapter(
                self::getDupCloud()->getAccessToken(),
                0,
                GlobalEntity::getInstance()->isIpv4Only()
            );
        }

        return $this->adapter;
    }

    /**
     * Ask the server to generate a downloadable snapshot for an incremental backup.
     *
     * Idempotent on the server side — calling twice while a job is queued returns
     * `pending` both times.
     *
     * @param string $filename Archive filename
     *
     * @return array{status:string} 'pending' if queued, 'ready' if already on disk
     */
    public function requestSnapshot(string $filename): array
    {
        return $this->getAdapter()->requestSnapshot($filename);
    }

    /**
     * Returns true when the server has a downloadable snapshot for the given
     * incremental backup. UI callers poll this to detect when a queued
     * `requestSnapshot()` job has finished.
     *
     * @param string $filename Archive filename
     *
     * @return bool
     */
    public function isSnapshotAvailable(string $filename): bool
    {
        return $this->getAdapter()->isSnapshotAvailable($filename);
    }

    /**
     * Get general data for backup, including snapshot_meta and the change
     * summary for incremental backups
     *
     * @param AbstractPackage $package the Backup
     *
     * @return array<string,mixed>
     */
    protected function getGeneralExtraData(AbstractPackage $package): array
    {
        $data = parent::getGeneralExtraData($package);

        $snapshotMetaArray = IncrementalStateManager::getCachedSnapshotMeta();
        if ($snapshotMetaArray !== null) {
            $data['backup_details']['snapshot_meta'] = $snapshotMetaArray;
        }

        $summary = $package instanceof IncrementalBackup ? $package->getChangeSummary() : null;
        if ($summary !== null) {
            $data['backup_details']['change_summary'] = [
                'files_added'     => $summary->getFilesAdded(),
                'files_modified'  => $summary->getFilesModified(),
                'files_deleted'   => $summary->getFilesDeleted(),
                'changed_tables'  => $summary->getChangedTables(),
                'total_row_delta' => $summary->getTotalRowDelta(),
                'truncated'       => $summary->isTruncated(),
            ];
        }

        return $data;
    }

    /**
     * Get the snapshot meta
     *
     * @return array<string, mixed> Snapshot data or empty array if no previous backup
     */
    public function getSnapshotMeta(): array
    {
        return $this->getAdapter()->getSnapshotMeta();
    }

    /**
     * Download a file from a presigned URL directly to disk
     *
     * @param string $url      The presigned URL
     * @param string $destPath The destination path, overwritten if it exists
     *
     * @return void
     */
    public function directDownload(string $url, string $destPath): void
    {
        $this->getAdapter()->directDownload($url, $destPath);
    }

    /**
     * Reset the incremental backup chain on the cloud.
     *
     * @return int Number of incremental backups deleted
     */
    public function resetChain(): int
    {
        return $this->getAdapter()->resetChain();
    }

    /**
     * Get the processing state the cloud reports for an upload.
     *
     * @param string $uploadUuid The backup upload UUID
     *
     * @return array{state:string,percent:?int,stage:?string,filesProcessed:?int,totalFiles:?int}
     */
    public function getUploadStatus(string $uploadUuid): array
    {
        return $this->getAdapter()->getUploadStatus($uploadUuid);
    }

    /**
     * Get the bytes Duplicator Cloud stores for a finished Backup
     *
     * @param string $archiveName The Backup archive file name
     *
     * @return array{storedSize:?int,sizeFinal:bool}
     */
    public function getBackupStoredSize(string $archiveName): array
    {
        return $this->getAdapter()->getBackupStoredSize($archiveName);
    }

    /**
     * Copy the Backup to the cloud and, once the transfer has fully succeeded,
     * start tracking the processing the cloud still has to run on it.
     *
     * Runs before processStorages() flips the Backup to complete, so the UI never
     * sees a completed incremental Backup without a remote processing state.
     *
     * @param AbstractPackage $package     the Backup
     * @param UploadInfo      $upload_info the upload info
     *
     * @return void
     */
    public function copyFromDefault(AbstractPackage $package, UploadInfo $upload_info): void
    {
        parent::copyFromDefault($package, $upload_info);

        if (!$package instanceof IncrementalBackup) {
            return;
        }

        // Record the uuid on every request that still exposes it: a transfer
        // spanning requests no longer does on the one that completes it.
        if ($package->getRemoteSync()->rememberUploadUuid($upload_info)) {
            $package->update();
        }

        if (!$upload_info->hasCompleted(true)) {
            return;
        }

        IncrementalRemoteSync::markQueued($package, $upload_info);
    }

    /**
     * Get the largest site, files plus database, an incremental backup may hold
     *
     * @return int Size in bytes
     *
     * @throws Exception When the token is missing, the request fails or the answer carries no limit.
     */
    public function getMaxSiteSize(): int
    {
        return $this->getAdapter()->getMaxSiteSize();
    }

    /**
     * Return Backup transfer files
     *
     * @param AbstractPackage $package the Backup
     *
     * @return array<string,string> return array from => to
     */
    protected function getPackageUploadFiles(AbstractPackage $package): array
    {
        $files      = [$package->Archive->getSafeFilePath() => $package->Archive->getFileName()];
        $configPath = $this->createRestoreConfigFile($package);

        if ($configPath !== false) {
            // All direct files must be uploaded before the archive, order important
            $files = array_merge([$configPath => basename($configPath)], $files);
        }

        if (($manifestPath = $this->getChangeManifestPath($package)) !== '') {
            $files = array_merge([$manifestPath => basename($manifestPath)], $files);
        }

        return $files;
    }

    /**
     * Deployer that builds the restore params for the Backup
     *
     * @param string          $archivePath Archive path
     * @param AbstractPackage $package     the Backup
     *
     * @return BackupPackage
     */
    protected function getRestoreDeployer(string $archivePath, AbstractPackage $package): BackupPackage
    {
        return new IncrementalBackupPackage($archivePath, $package);
    }

    /**
     * Path of the change manifest sidecar to transfer with the Backup
     *
     * @param AbstractPackage $package the Backup
     *
     * @return string Empty when there is no manifest to send
     */
    private function getChangeManifestPath(AbstractPackage $package): string
    {
        if (!$package instanceof IncrementalBackup) {
            return '';
        }

        $manifest = new IncrementalChangeManifest($package);
        if (!$manifest->exists()) {
            return '';
        }

        $path = $manifest->getPath();
        $size = filesize($path);
        if ($size === false) {
            DupLog::infoTrace('Could not read the change manifest size, skipping it: ' . $path);
            return '';
        }

        if ($size > self::MAX_CHANGE_MANIFEST_SIZE) {
            DupLog::infoTrace('Change manifest exceeds the ' . self::MAX_CHANGE_MANIFEST_SIZE . ' byte cloud limit, skipping it: ' . $path);
            return '';
        }

        return $path;
    }

    /**
     * Is authorized
     *
     * @return bool
     */
    public function isAuthorized(): bool
    {
        return self::getDupCloud()->isAuthorized();
    }

    /**
     * Authorize — not supported for IncrementalStorage, use DupCloud settings instead
     *
     * @param string $token Token
     *
     * @throws Exception Always, IncrementalStorage should never be directly authorized
     *
     * @return bool
     */
    public function authorize(string $token): bool
    {
        throw new Exception('IncrementalStorage cannot be authorized directly. Use Duplicator Cloud settings.');
    }

    /**
     * Authorized from HTTP request — not supported, use DupCloud settings
     *
     * @param string $message Message
     *
     * @return bool Always false
     */
    public function authorizeFromRequest(&$message = ''): bool
    {
        $message = __('Please connect via Duplicator Cloud settings.', 'duplicator-pro');
        return false;
    }

    /**
     * Revokes authorization — not supported, use DupCloud settings
     *
     * @param string $message Message
     *
     * @return bool Always false
     */
    public function revokeAuthorization(&$message = ''): bool
    {
        $message = __('Please disconnect via Duplicator Cloud settings.', 'duplicator-pro');
        return false;
    }

    /**
     * The incremental storage has no form of its own, so a storage page save changes nothing;
     * the incremental schedule sets the number of backups to keep
     *
     * @return array<string,mixed>
     */
    protected function getRequestValues(): array
    {
        return [];
    }

    /**
     * Set the number of backups to keep, which the incremental schedule passes on from its settings
     *
     * @param int $maxBackups Number of backups to keep
     *
     * @return void
     */
    public function setMaxBackups(int $maxBackups): void
    {
        $this->setFromArray(['max_backups' => $maxBackups]);
    }

    /**
     * Set the passed values, refusing fewer backups to keep than the incremental chain needs
     *
     * @param array<string,mixed> $values Values by field name
     *
     * @return void
     */
    protected function setFromArray(array $values): void
    {
        if (array_key_exists('max_backups', $values) && (int) $values['max_backups'] < self::MIN_MAX_BACKUPS) {
            throw new EntityApiException(
                EntityApiException::CODE_INVALID_ARGUMENT,
                sprintf(
                    __('Enter a whole number of at least %d for the backups to keep.', 'duplicator-pro'),
                    self::MIN_MAX_BACKUPS
                )
            );
        }

        parent::setFromArray($values);
    }

    /**
     * Ask the cloud to trim the chain down to the number of backups to keep and
     * drop every local row older than the baseline it confirms.
     *
     * @param array<string> $exclude Ignored, the incremental upload path never excludes a Backup
     *
     * @return false|string[] false when the cloud rejected the request, otherwise the archive names removed locally
     */
    public function purgeOldPackages(array $exclude = [])
    {
        $maxBackups = $this->getMaxPackages();
        if ($maxBackups <= 0) {
            return [];
        }

        $rows = IncrementalBackup::getRowByStatus(
            [
                [
                    'op'     => '>=',
                    'status' => AbstractPackage::STATUS_PRE_PROCESS,
                ],
            ],
            $maxBackups + 1,
            0,
            '`id` DESC',
            [IncrementalBackup::getType()]
        );

        if (count($rows) <= $maxBackups) {
            DupLog::trace('Incremental chain is within the ' . $maxBackups . ' backups to keep, nothing to trim');
            return [];
        }

        $baseline = (string) $rows[$maxBackups - 1]->archive_name;

        try {
            $result = $this->getAdapter()->trimChain($baseline);
        } catch (Exception $e) {
            DupLog::traceException($e, 'Incremental chain trim request failed');
            return false;
        }

        $baselineBackup = IncrementalBackup::getByArchiveName($result['target_baseline']);
        if (!$baselineBackup instanceof IncrementalBackup) {
            DupLog::trace('The cloud confirmed the baseline ' . $result['target_baseline'] . ' but no local Backup carries that name');
            return false;
        }

        $removed = $this->promoteToBaseline($baselineBackup, $result['trimmed_backup_names'] !== []);

        DupLog::infoTrace(
            'Incremental chain trimmed to baseline ' . $result['target_baseline'] . ': ' .
            count($result['trimmed_backup_names']) . ' backups still deleted by the cloud, ' .
            count($removed) . ' local rows removed'
        );

        return $removed;
    }

    /**
     * Make the given Backup the local chain baseline: delete every older Backup, whatever
     * its status, drop its change manifest and summary since a baseline records no changes,
     * and flag its stored size as one the trim can still grow
     *
     * @param IncrementalBackup $baseline     The Backup that stays as the oldest one
     * @param bool              $cloudTrimmed Whether this run gave the cloud backups to delete
     *
     * @return string[] Archive names of the removed Backups
     */
    private function promoteToBaseline(IncrementalBackup $baseline, bool $cloudTrimmed): array
    {
        $ids = IncrementalBackup::dbSelect(
            '`id` < ' . $baseline->getId(),
            0,
            0,
            '`id` ASC',
            'ids',
            [IncrementalBackup::getType()],
            false,
            true
        );

        $removed = [];
        foreach ($ids as $id) {
            $backup = IncrementalBackup::getById($id);
            if ($backup instanceof IncrementalBackup && $backup->delete()) {
                $removed[] = $backup->getArchiveFilename();
            }
        }

        IncrementalChangeManifest::deleteForNameHash($baseline->getNameHash());

        // The cloud folds the deleted backups' carried bytes onto this one while the
        // trim job runs, so the figure recorded for it is under-counted until it ends.
        // A run the cloud found nothing to delete in moves no bytes.
        IncrementalRemoteSync::settlePromotedBaseline($baseline->getId(), $cloudTrimmed);

        return $removed;
    }

    /**
     * Check if storage is valid
     *
     * A full storage is still a connected, working storage: fullness is handled
     * as an explicit backup-time skip, not as an invalid storage, so the page
     * keeps rendering and builds reach the state-manager step.
     *
     * @param ?string $errorMsg Reference to store error message
     * @param bool    $force    Force the storage to be revalidated
     *
     * @return bool Return true if storage is valid and ready to use, false otherwise
     */
    protected function realIsValid(?string &$errorMsg = '', bool $force = false): bool
    {
        if (self::getDupCloud()->isValid($errorMsg, $force)) {
            return true;
        }

        if (self::isStorageFull()) {
            $errorMsg = '';
            return true;
        }

        return false;
    }

    /**
     * Whether the shared Duplicator Cloud storage has no free space left.
     *
     * Refreshes the cached quota first so the decision reflects the cloud's
     * current figures. An unknown quota never counts as full, and an
     * unauthorized storage is a connection problem, not a full one.
     *
     * @return bool
     */
    public static function isStorageFull(): bool
    {
        $dupCloud = self::getDupCloud();
        if (!$dupCloud->isAuthorized()) {
            return false;
        }

        IncBackupMng::refreshStorageQuota();

        return $dupCloud->getTotalSpace() > 0 && $dupCloud->getFreeSpace() <= 0;
    }

    /**
     * Get user name
     *
     * @return string
     */
    public function getUserName(): string
    {
        return self::getDupCloud()->getUserName();
    }

    /**
     * Get user email
     *
     * @return string
     */
    public function getUserEmail(): string
    {
        return self::getDupCloud()->getUserEmail();
    }

    /**
     * Get total space
     *
     * @return int
     */
    public function getTotalSpace(): int
    {
        return self::getDupCloud()->getTotalSpace();
    }

    /**
     * Get free space
     *
     * @return int
     */
    public function getFreeSpace(): int
    {
        return self::getDupCloud()->getFreeSpace();
    }

    /**
     * Get used space
     *
     * @return int
     */
    public function getUsedSpace(): int
    {
        return self::getDupCloud()->getUsedSpace();
    }

    /**
     * Get website UUID
     *
     * @return string
     */
    public function getWebsiteUuid(): string
    {
        return self::getDupCloud()->getWebsiteUuid();
    }

    /**
     * Returns URL to the incremental backups page of this website on the Duplicator Cloud dashboard.
     * The UUID is empty after a (re)connection until the next forced validity check stores it.
     *
     * @return string
     */
    public function getBackupsUrl(): string
    {
        return DupCloudClient::incrementalBackupsUrl($this->getWebsiteUuid());
    }

    /**
     * Get the shared DupCloudStorage instance
     *
     * @return DupCloudStorage
     */
    private static function getDupCloud(): DupCloudStorage
    {
        /** @var DupCloudStorage */
        return StoragesUtil::getUniqueStorage(DupCloudStorage::class);
    }
}
