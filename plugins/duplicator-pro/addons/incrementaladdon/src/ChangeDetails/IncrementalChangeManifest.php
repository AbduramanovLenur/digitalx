<?php

/**
 * Sidecar file recording what an incremental snapshot captured
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\ChangeDetails;

use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Libs\Snap\SnapIO;
use Duplicator\Libs\Snap\SnapJson;
use Duplicator\Utils\Logging\DupLog;
use Exception;

/**
 * Owns the per-snapshot change manifest: where it lives, how it is written and how
 * it is read back.
 *
 * The changed-file set only exists while the delta index does, so the manifest is
 * written during the state-manager step; its table rows are completed once the
 * database export has shown which tables it shipped. It lives in its own protected
 * subdirectory of the storage dir: cloud-only backups purge every root-level
 * `{nameHash}_*` file the moment their transfer completes, so the sidecar must sit
 * outside that glob's reach. Cleanup happens explicitly via deleteForNameHash(),
 * which the package model's local-files deletion invokes when a snapshot is removed.
 *
 * @phpstan-import-type FileEntry from FileChangeCollector
 * @phpstan-type        ManifestData array{
 *     version:int,
 *     files:array<string,array<int,FileEntry>>,
 *     counts:array<string,int>,
 *     total:int,
 *     unwatchedTotal:int,
 *     truncated:bool,
 *     tables:array<string,array<string,mixed>>,
 *     dumpRecorded:bool
 * }
 */
final class IncrementalChangeManifest
{
    /** @var string Subdirectory of the storage dir holding all manifests */
    private const SUBDIR_NAME = 'incremental-changes';

    /** @var int Payload shape; 2 added the watched flags and the dump outcome of the tables */
    private const VERSION = 2;

    /** @var int Maximum file entries stored per group, the watched ones and the unwatched ones */
    public const MAX_FILE_ENTRIES = 10000;

    /** @var string Status of a file present only in this snapshot */
    public const STATUS_ADDED = 'added';

    /** @var string Status of a file whose size or mtime changed */
    public const STATUS_MODIFIED = 'modified';

    /** @var string Status of a file gone since the previous snapshot */
    public const STATUS_DELETED = 'deleted';

    /** @var string Sidecar suffix appended to the package name hash */
    private const FILE_SUFFIX = '_changes.json';

    private IncrementalBackup $package;

    /**
     * Class constructor
     *
     * @param IncrementalBackup $package Snapshot the manifest belongs to
     */
    public function __construct(IncrementalBackup $package)
    {
        $this->package = $package;
    }

    /**
     * Absolute path of the directory holding all manifest sidecars
     *
     * @return string
     */
    public static function getDir(): string
    {
        return DUPLICATOR_SSDIR_PATH . '/' . self::SUBDIR_NAME;
    }

    /**
     * Absolute path of the manifest sidecar for a package name hash
     *
     * @param string $nameHash Package name hash
     *
     * @return string
     */
    public static function getPathForNameHash(string $nameHash): string
    {
        return self::getDir() . '/' . $nameHash . self::FILE_SUFFIX;
    }

    /**
     * Make sure the manifest directory exists with the standard protection files
     *
     * @return bool True when the directory is ready
     */
    public static function initDir(): bool
    {
        $dir = self::getDir();
        if (SnapIO::dirWriteCheckOrMkdir($dir, 'u+rwx', true) === false) {
            return false;
        }

        SnapIO::createSilenceIndex($dir);

        return true;
    }

    /**
     * Remove the manifest of a snapshot, if one was recorded
     *
     * @param string $nameHash Package name hash
     *
     * @return void
     */
    public static function deleteForNameHash(string $nameHash): void
    {
        if ($nameHash === '') {
            return;
        }

        SnapIO::rm(self::getPathForNameHash($nameHash));
    }

    /**
     * Absolute path of the manifest sidecar
     *
     * @return string
     */
    public function getPath(): string
    {
        return self::getPathForNameHash($this->package->getNameHash());
    }

    /**
     * Whether a manifest was recorded for this snapshot
     *
     * @return bool
     */
    public function exists(): bool
    {
        return file_exists($this->getPath());
    }

    /**
     * Write the manifest for this snapshot
     *
     * @param FileChangeCollector               $files  Classified file changes gathered during comparison
     * @param array<string,array<string,mixed>> $tables Per-table rows from TableChangeRows, every table the backup covers
     *
     * @return bool True when the sidecar was written
     */
    public function write(FileChangeCollector $files, array $tables): bool
    {
        return $this->store([
            'files'          => $files->getFiles(),
            'counts'         => $files->getCounts(),
            'total'          => $files->getTotalCount(),
            'unwatchedTotal' => $files->getUnwatchedCount(),
            'truncated'      => $files->isTruncated(),
            'tables'         => $tables,
            'dumpRecorded'   => false,
        ]);
    }

    /**
     * Replace the table rows once the database export has shown what it shipped
     *
     * @param array<string,array<string,mixed>> $tables Completed per-table rows
     *
     * @return bool True when the sidecar was rewritten
     */
    public function updateTables(array $tables): bool
    {
        if (($recorded = $this->read()) === null) {
            return false;
        }

        $recorded['tables']       = $tables;
        $recorded['dumpRecorded'] = true;

        return $this->store($recorded);
    }

    /**
     * Read the manifest back
     *
     * @return ?ManifestData Null when no readable manifest exists
     */
    public function read(): ?array
    {
        $path = $this->getPath();
        $raw  = SnapIO::safeFileGetContents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            DupLog::trace('Incremental: change manifest is not valid JSON: ' . $path);
            return null;
        }

        return self::normalize($decoded);
    }

    /**
     * Encode the payload and write the sidecar
     *
     * @param array<string,mixed> $payload Manifest payload without its version
     *
     * @return bool True when the sidecar was written
     */
    private function store(array $payload): bool
    {
        $payload['version'] = self::VERSION;

        // Paths can carry bytes that are not valid UTF-8; SnapJson sanitizes them
        // instead of failing the whole manifest the way a bare json_encode would.
        $json = SnapJson::jsonEncode($payload);
        if ($json === false) {
            DupLog::trace('Incremental: could not encode the change manifest');
            return false;
        }

        if (self::initDir() === false) {
            DupLog::trace('Incremental: could not create the change manifest directory');
            return false;
        }

        // Never let a sidecar problem break the build: the snapshot is valid either way
        // and the UI falls back to derived wording when the manifest is missing.
        try {
            SnapIO::filePutContents($this->getPath(), $json);
        } catch (Exception $e) {
            DupLog::trace('Incremental: could not write the change manifest — ' . $e->getMessage());
            return false;
        }

        return true;
    }

    /**
     * Fill in anything a manifest from an older shape is missing
     *
     * @param array<string,mixed> $decoded Raw decoded payload
     *
     * @return ManifestData
     */
    private static function normalize(array $decoded): array
    {
        $files  = [];
        $counts = [];
        foreach ([self::STATUS_ADDED, self::STATUS_MODIFIED, self::STATUS_DELETED] as $status) {
            $group = (isset($decoded['files'][$status]) && is_array($decoded['files'][$status]))
                ? array_filter($decoded['files'][$status], 'is_array')
                : [];

            $files[$status]  = array_values(array_map([self::class, 'normalizeEntry'], $group));
            $counts[$status] = (int) ($decoded['counts'][$status] ?? count($files[$status]));
        }

        return [
            'version'        => (int) ($decoded['version'] ?? 1),
            'files'          => $files,
            'counts'         => $counts,
            'total'          => (int) ($decoded['total'] ?? array_sum($counts)),
            'unwatchedTotal' => (int) ($decoded['unwatchedTotal'] ?? 0),
            'truncated'      => (bool) ($decoded['truncated'] ?? false),
            'tables'         => (isset($decoded['tables']) && is_array($decoded['tables']) ? $decoded['tables'] : []),
            'dumpRecorded'   => (bool) ($decoded['dumpRecorded'] ?? false),
        ];
    }

    /**
     * A file entry with every field, whatever shape it was stored in
     *
     * @param array<string,mixed> $entry Stored entry
     *
     * @return FileEntry
     */
    private static function normalizeEntry(array $entry): array
    {
        return [
            'path'    => (string) ($entry['path'] ?? ''),
            'size'    => (int) ($entry['size'] ?? 0),
            'mtime'   => (int) ($entry['mtime'] ?? 0),
            'watched' => (bool) ($entry['watched'] ?? true),
        ];
    }
}
