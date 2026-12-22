<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Utils;

use Duplicator\Addons\DupCloudAddon\Utils\DupCloudClient;
use Duplicator\Addons\DupCloudAddon\Utils\DupCloudStorageAdapter;
use Duplicator\Utils\Logging\DupLog;
use Exception;

/**
 * Storage adapter for incremental backups.
 *
 * Configures the underlying DupCloudClient to advertise the incremental backup
 * type and layers two policy decisions on top of the standard adapter:
 *
 *  - Operations that don't fit the exploded-index layout (delete, list, scan)
 *    are blocked at the storage layer.
 *  - Downloads check for a server-side snapshot first and request reconstruction
 *    when one isn't available yet.
 */
class IncrementalStorageAdapter extends DupCloudStorageAdapter
{
    /**
     * Class constructor
     *
     * @param string $accessToken The access token
     * @param int    $maxBackups  The max backups
     * @param bool   $ipv4Only    If true, every request connects over IPv4 only
     */
    public function __construct(string $accessToken = '', int $maxBackups = 0, bool $ipv4Only = false)
    {
        parent::__construct($accessToken, $maxBackups, DupCloudClient::BACKUP_TYPE_INCREMENTAL, $ipv4Only);
    }

    /**
     * Delete relative path from storage root.
     *
     * @param string $path      The path to delete. (Accepts directories and files)
     * @param bool   $recursive Allows the deletion of nested directories specified in the pathname. Default to false.
     *
     * @return bool true on success or false on failure.
     */
    protected function realDelete(string $path, bool $recursive = false): bool
    {
        throw new Exception('This method is not supported in incremental backup mode');
    }

    /**
     * Get the list of files and directories inside the specified path.
     *
     * @param string $path    Relative storage path, if empty, scan root path.
     * @param bool   $files   If true, add files to the list. Default to true.
     * @param bool   $folders If true, add folders to the list. Default to true.
     *
     * @return string[] The list of files and directories, empty array if path is invalid.
     */
    public function scanDir(string $path, bool $files = true, bool $folders = true): array
    {
        throw new Exception('This method is not supported in incremental backup mode');
    }

    /**
     * Check if directory is empty.
     *
     * @param string   $path    The folder path
     * @param string[] $filters Filters to exclude files and folders from the check, if start and end with /, use regex.
     *
     * @return bool True is ok, false otherwise
     */
    public function isDirEmpty(string $path, array $filters = []): bool
    {
        throw new Exception('This method is not supported in incremental backup mode');
    }

    /**
     * Ask the server to generate a downloadable snapshot for the given incremental backup.
     *
     * @param string $filename Archive filename
     *
     * @return array{status:string}
     *
     * @throws Exception When the server rejects the request or the token is missing.
     */
    public function requestSnapshot(string $filename): array
    {
        return $this->client->requestSnapshot($filename);
    }

    /**
     * Get the latest incremental backup's snapshot metadata from cloud.
     *
     * @return array<string, mixed> Snapshot data or empty array if no previous backup
     */
    public function getSnapshotMeta(): array
    {
        return $this->client->getSnapshotMeta();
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
        $this->client->directDownload($url, $destPath);
    }

    /**
     * Reset the incremental backup chain on the cloud.
     *
     * @return int Number of incremental backups deleted
     *
     * @throws Exception When the token is missing or the server rejects the reset.
     */
    public function resetChain(): int
    {
        return $this->client->resetIncrementalChain();
    }

    /**
     * Trim the incremental backup chain on the cloud, keeping the named backup
     * as the new baseline.
     *
     * @param string $baseline Archive filename of the backup to keep as baseline
     *
     * @return array{target_baseline:string,trimmed_backup_names:string[]} The confirmed baseline and the names this run deletes
     *
     * @throws Exception When the token or baseline is invalid, or the server rejects the trim.
     */
    public function trimChain(string $baseline): array
    {
        return $this->client->trimIncrementalChain($baseline);
    }

    /**
     * Get the processing state of an upload on the cloud.
     *
     * @param string $uploadUuid The backup upload UUID
     *
     * @return array{state:string,percent:?int,stage:?string,filesProcessed:?int,totalFiles:?int}
     *
     * @throws Exception When the token or UUID is missing, or the request fails with a non-404 error.
     */
    public function getUploadStatus(string $uploadUuid): array
    {
        return $this->client->getUploadStatus($uploadUuid);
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
        return $this->client->getBackupStoredSize($archiveName);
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
        return $this->client->getIncrementalMaxSiteSize();
    }

    /**
     * Returns true when the server has a downloadable snapshot for the given
     * incremental backup.
     *
     * @param string $filename Archive filename
     *
     * @return bool True if the snapshot is available
     */
    public function isSnapshotAvailable(string $filename): bool
    {
        return $this->isFile($filename);
    }

    /**
     * Snapshot-aware download.
     *
     * If the snapshot hasn't been generated yet, asks the server to enqueue
     * creation and returns false — the build/restore engine resumes on the next
     * tick, by which point the snapshot is usually ready. UI callers detect
     * this state via {@see isSnapshotAvailable()} and surface a polling modal
     * instead of relying on the implicit retry.
     *
     * @param string              $storageFile      The storage file path
     * @param string              $destFile         The destination local file full path
     * @param int<0,max>          $offset           The offset where the data starts.
     * @param int                 $length           The maximum number of bytes read. Default to -1 (read all the remaining buffer).
     * @param int                 $timeout          The timeout for the copy operation in microseconds. Default to 0 (no timeout).
     * @param array<string,mixed> $extraData        Extra data to pass to copy function and updated during copy.
     *                                              This data is intended to be per-file and may be reset between files.
     * @param array<string,mixed> $generalExtraData Extra data to pass to copy function that persists across files
     *                                              during the entire transfer operation.
     *
     * @return false|int The number of bytes that were written to the file, or false on failure or pending-snapshot.
     */
    public function copyFromStorage(
        string $storageFile,
        string $destFile,
        int $offset = 0,
        int $length = -1,
        int $timeout = 0,
        array &$extraData = [],
        array &$generalExtraData = []
    ) {
        $filename = basename($storageFile);

        // Only short-circuit when the name passes the allow-list. Otherwise let
        // the parent run its full validation/error path.
        if (DupCloudClient::isAllowedFileName($storageFile) && !$this->isFile($filename)) {
            try {
                $this->requestSnapshot($filename);
                DupLog::infoTrace('Snapshot requested for ' . $filename . '; will retry on next tick');
            } catch (Exception $e) {
                DupLog::infoTraceException($e, 'IncrementalStorageAdapter::copyFromStorage failed to request snapshot');
            }

            return false;
        }

        return parent::copyFromStorage(
            $storageFile,
            $destFile,
            $offset,
            $length,
            $timeout,
            $extraData,
            $generalExtraData
        );
    }
}
