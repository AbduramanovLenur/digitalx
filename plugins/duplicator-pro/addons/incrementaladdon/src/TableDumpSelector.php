<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\SnapshotMeta;
use Duplicator\Utils\Logging\DupLog;

/**
 * Decides which tables the database export can leave out because the dump file
 * the previous backup shipped is still valid.
 *
 * Before the export a table is reused only on proof: an unchanged fingerprint,
 * a checksum and a dump file in the previous backup, and a modification time
 * old enough to be trusted. After the export the checksum the dump produced is
 * the proof, so a table that wrote the same bytes as last time loses its data
 * file again before the dump is compressed.
 */
class TableDumpSelector
{
    /** @var IncrementalBackup */
    private IncrementalBackup $package;
    /** @var SnapshotMeta */
    private SnapshotMeta $current;
    /** @var ?SnapshotMeta */
    private ?SnapshotMeta $previous;

    /**
     * Class constructor
     *
     * @param IncrementalBackup $package  Backup being built
     * @param SnapshotMeta      $current  Snapshot of the current state
     * @param ?SnapshotMeta     $previous Snapshot of the previous backup, null on the first backup
     */
    public function __construct(
        IncrementalBackup $package,
        SnapshotMeta $current,
        ?SnapshotMeta $previous
    ) {
        $this->package  = $package;
        $this->current  = $current;
        $this->previous = $previous;
    }

    /**
     * Reuse the tables the fingerprints alone prove unchanged
     *
     * @return void
     */
    public function selectBeforeExport(): void
    {
        if ($this->previous === null) {
            DupLog::trace('Incremental: no previous snapshot to compare against, exporting every table');
            $this->package->getDumpSelection()->complete([]);
            return;
        }

        $reused = $this->trustedTables();
        DupLog::infoTrace('Incremental: the fingerprints prove ' . count($reused) . ' tables unchanged, the database export leaves them out');
        $this->package->getDumpSelection()->complete($reused);
    }

    /**
     * Reuse the exported tables whose checksum matches the previous backup's
     *
     * The equal checksum is the whole proof: what the export just wrote is byte
     * for byte what the previous backup shipped, so its data file can go.
     *
     * @return string[] Tables the dump can throw away
     */
    public function selectAfterExport(): array
    {
        if ($this->previous === null) {
            return [];
        }

        $previousTables = $this->previous->getTables();
        $selection      = $this->package->getDumpSelection();
        $dumped         = $this->package->db_build_progress->tablesToDump;
        $prevFiles      = $this->package->readPrevDumpIndexEntries($dumped);
        $checksums      = $this->package->db_build_progress->getTableChecksums();
        $reused         = [];

        foreach ($dumped as $table) {
            // Only a table the previous backup shipped has a file to pair the reuse with
            if (!isset($previousTables[$table]) || !isset($prevFiles[$table])) {
                continue;
            }

            $checksum = $checksums[$table] ?? '';
            if ($checksum === '' || $checksum !== $previousTables[$table]['checksum']) {
                continue;
            }

            $reused[$table] = $checksum;
        }

        DupLog::infoTrace('Incremental: the export drops ' . count($reused) . ' tables the previous backup already holds');
        $selection->addReused($reused);

        return array_keys($reused);
    }

    /**
     * Previous checksum of the tables an unchanged fingerprint and a trusted
     * modification time prove identical to the previous backup's
     *
     * @return array<string,string> Checksums by table name
     */
    private function trustedTables(): array
    {
        /** @var SnapshotMeta $previous */
        $previous       = $this->previous;
        $previousTables = $previous->getTables();
        $currentTables  = $this->current->getTables();
        $prevFiles      = $this->package->readPrevDumpIndexEntries(array_map('strval', array_keys($currentTables)));
        $details        = $this->current->getDbChangedDetails($previous, IncrementalStateManager::getAllUnwatchedTables());
        $trusted        = [];

        foreach ($currentTables as $table => $fingerprint) {
            $table = (string) $table;
            if (($details['tables'][$table]['status'] ?? '') !== 'unchanged') {
                continue;
            }

            if (!isset($prevFiles[$table])) {
                continue;
            }

            // The reuse hands the next Backup this checksum to verify the table against,
            // so a table the previous backup recorded none for is exported once to get one
            $previousChecksum = $previousTables[$table]['checksum'] ?? '';
            if ($previousChecksum === '') {
                continue;
            }

            if ($this->isUpdateTimeTrusted($fingerprint['Update_time'])) {
                $trusted[$table] = $previousChecksum;
            }
        }

        return $trusted;
    }

    /**
     * Whether the modification time of an unchanged table proves its content
     * did not change since the previous backup was captured
     *
     * The table timestamps and the capture times all come from the database
     * clock. A server restarted after the previous capture may have lost
     * in-memory timestamps, so its tables are never trusted.
     *
     * @param ?string $updateTime Modification time of the table
     *
     * @return bool
     */
    private function isUpdateTimeTrusted(?string $updateTime): bool
    {
        /** @var SnapshotMeta $previous */
        $previous = $this->previous;

        $updated     = self::normalizeTime($updateTime);
        $capturedAt  = self::normalizeTime($previous->getCapturedAt());
        $serverStart = self::normalizeTime($this->current->getServerStartedAt());

        if ($updated === null || $capturedAt === null || $serverStart === null) {
            return false;
        }

        return $updated < $capturedAt && $serverStart <= $capturedAt;
    }

    /**
     * Database clock time in a form two values can be compared as strings
     *
     * @param ?string $time Raw time value
     *
     * @return ?string Null when there is no usable value
     */
    private static function normalizeTime(?string $time): ?string
    {
        if ($time === null) {
            return null;
        }

        $time = substr(trim($time), 0, 19);

        return $time === '' ? null : $time;
    }
}
