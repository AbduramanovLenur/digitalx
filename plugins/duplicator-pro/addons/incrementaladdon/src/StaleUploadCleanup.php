<?php

/**
 * Closes the cloud uploads that block a new incremental backup when no local Backup runs them
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\Models\IncrementalStorage;
use Duplicator\Package\AbstractPackage;
use Duplicator\Utils\Logging\DupLog;

/**
 * A worker killed mid-upload leaves its cloud upload open, and the cloud refuses every
 * later incremental start until that upload ends. Only the plugin knows whether a Backup
 * still runs the upload, so it closes the ones nothing runs.
 */
final class StaleUploadCleanup
{
    /** @var string The build-start answer's blocker value for open uploads */
    const BLOCKED_BY_UPLOAD = 'upload';

    private IncrementalStorage $storage;

    /**
     * @param IncrementalStorage $storage The storage that talks to the cloud
     */
    public function __construct(IncrementalStorage $storage)
    {
        $this->storage = $storage;
    }

    /**
     * Close the open uploads a blocked build-start answer lists, unless a local Backup runs one of them
     *
     * @param array<string,mixed> $snapshotData The build-start answer of the cloud
     *
     * @return bool True when every listed upload is now closed, so the cloud may allow a start.
     *              False when the cloud is blocked by something else, lists no usable upload,
     *              a local Backup runs one of them or the cloud refused to close one.
     */
    public function run(array $snapshotData): bool
    {
        $openUploads = self::getOpenUploads($snapshotData);
        if ($openUploads === []) {
            return false;
        }

        foreach ($openUploads as $upload) {
            if (self::isRunningLocally($upload['backup_name'])) {
                DupLog::trace('Incremental: the open cloud upload of ' . $upload['backup_name'] . ' belongs to a running Backup, left open');
                return false;
            }
        }

        foreach ($openUploads as $upload) {
            if (!$this->storage->abandonUpload($upload['uuid'])) {
                DupLog::infoTrace("Couldn't close the stale Duplicator Cloud upload of " . $upload['backup_name']);
                return false;
            }
            DupLog::infoTrace(
                'Closed the stale Duplicator Cloud upload of ' . $upload['backup_name'] .
                ' [UploadUuid: ' . $upload['uuid'] . ']: no local Backup is running it'
            );
        }

        return true;
    }

    /**
     * The open uploads of an answer blocked by them, empty when the answer is blocked by
     * something else or comes from a cloud that does not list them
     *
     * @param array<string,mixed> $snapshotData The build-start answer of the cloud
     *
     * @return array<array{uuid:string,backup_name:string}>
     */
    private static function getOpenUploads(array $snapshotData): array
    {
        if (
            ($snapshotData['blocked_by'] ?? '') !== self::BLOCKED_BY_UPLOAD ||
            !isset($snapshotData['open_uploads']) ||
            !is_array($snapshotData['open_uploads'])
        ) {
            return [];
        }

        $uploads = [];
        foreach ($snapshotData['open_uploads'] as $upload) {
            // An entry that can't be checked locally must not be closed
            if (
                !is_array($upload) ||
                !is_string($upload['uuid'] ?? null) || strlen($upload['uuid']) === 0 ||
                !is_string($upload['backup_name'] ?? null) || strlen($upload['backup_name']) === 0
            ) {
                return [];
            }

            $uploads[] = [
                'uuid'        => $upload['uuid'],
                'backup_name' => $upload['backup_name'],
            ];
        }

        return $uploads;
    }

    /**
     * Whether a local Backup of either type with this archive name is still active
     *
     * @param string $archiveName The archive file name
     *
     * @return bool
     */
    private static function isRunningLocally(string $archiveName): bool
    {
        $package = AbstractPackage::getByArchiveName($archiveName);

        return $package !== null &&
            $package->getStatus() >= AbstractPackage::STATUS_PRE_PROCESS &&
            $package->getStatus() < AbstractPackage::STATUS_COMPLETE;
    }
}
