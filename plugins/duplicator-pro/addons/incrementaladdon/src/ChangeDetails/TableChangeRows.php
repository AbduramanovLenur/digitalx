<?php

/**
 * The per-table rows of a snapshot's change manifest
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\ChangeDetails;

use Duplicator\Addons\IncrementalAddon\Models\SnapshotMeta;
use Duplicator\Libs\WpUtils\WpDbUtils;

/**
 * Builds the table section of the manifest: one row per table, first for every
 * table the backup covers from the fingerprint diff during the state-manager step,
 * then narrowed down to the tables whose data file the database export shipped.
 *
 * @phpstan-type TableRow array{
 *     status:string,
 *     fields:array<string,array{old:mixed,new:mixed}>,
 *     watched:bool
 * }
 */
final class TableChangeRows
{
    /** @var string Status of a table present only in the current snapshot */
    public const STATUS_NEW = 'new';

    /** @var string Status of a table whose fingerprint or checksum differs */
    public const STATUS_MODIFIED = 'modified';

    /** @var string Status of a table present only in the previous snapshot */
    public const STATUS_DROPPED = 'dropped';

    /** @var string Status of a table with no difference to report */
    public const STATUS_UNCHANGED = 'unchanged';

    /**
     * Rows from the fingerprint diff of the two snapshots
     *
     * @param SnapshotMeta $current         Snapshot being built
     * @param SnapshotMeta $previous        Snapshot compared against
     * @param string[]     $excludedTables  Tables the backup leaves out entirely
     * @param string[]     $unwatchedTables Tables whose changes never wake a backup
     *
     * @return array<string,TableRow> By table name, sorted
     */
    public static function fromFingerprints(
        SnapshotMeta $current,
        SnapshotMeta $previous,
        array $excludedTables,
        array $unwatchedTables
    ): array {
        $unwatched = self::nameMap($unwatchedTables);
        $rows      = [];

        foreach ($current->getDbChangedDetails($previous, $excludedTables)['tables'] as $table => $info) {
            $rows[(string) $table] = [
                'status'  => $info['status'],
                'fields'  => $info['fields'],
                'watched' => !isset($unwatched[$table]),
            ];
        }

        return $rows;
    }

    /**
     * Keep the rows of the tables whose data file is in this backup, plus the
     * dropped ones
     *
     * A table the export wrote whose fingerprints looked unchanged is a change only
     * its checksum revealed. The tables reused from the previous backup have no
     * data file in the archive and leave the list; a dropped table has none either,
     * but the drop is part of what changed, so its row stays in the record.
     *
     * @param array<string,TableRow> $rows         Rows from the fingerprint diff
     * @param string[]               $dumpedTables Tables whose data file is in this backup
     * @param SnapshotMeta           $current      Snapshot being built, carrying the checksums of the export
     * @param SnapshotMeta           $previous     Snapshot compared against
     *
     * @return array<string,TableRow>
     */
    public static function withDumpOutcome(array $rows, array $dumpedTables, SnapshotMeta $current, SnapshotMeta $previous): array
    {
        $dumped         = self::nameMap($dumpedTables);
        $currentTables  = $current->getTables();
        $previousTables = $previous->getTables();
        $result         = [];

        foreach ($rows as $table => $row) {
            $table = (string) $table;
            if ($row['status'] === self::STATUS_DROPPED) {
                $result[$table] = $row;
                continue;
            }
            if (!isset($dumped[$table])) {
                continue;
            }

            if ($row['status'] === self::STATUS_UNCHANGED) {
                $old = $previousTables[$table]['checksum'] ?? null;
                $new = $currentTables[$table]['checksum'] ?? null;
                if ($old !== null && $new !== null && $old !== $new) {
                    $row['status'] = self::STATUS_MODIFIED;
                    $row['fields'] = [
                        'checksum' => [
                            'old' => $old,
                            'new' => $new,
                        ],
                    ];
                }
            }

            $result[$table] = $row;
        }

        return $result;
    }

    /**
     * Number of rows reporting a difference
     *
     * @param array<string,array<string,mixed>> $rows Manifest table rows
     *
     * @return int
     */
    public static function countChanged(array $rows): int
    {
        $changed = 0;
        foreach ($rows as $row) {
            if (($row['status'] ?? '') !== self::STATUS_UNCHANGED) {
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Sum of the absolute row-count deltas
     *
     * @param array<string,array<string,mixed>> $rows Manifest table rows
     *
     * @return int
     */
    public static function totalRowDelta(array $rows): int
    {
        $delta = 0;
        foreach ($rows as $row) {
            $delta += abs((int) ($row['fields']['Rows']['new'] ?? 0) - (int) ($row['fields']['Rows']['old'] ?? 0));
        }

        return $delta;
    }

    /**
     * Table names keyed the way the fingerprints are
     *
     * @param string[] $tables Table names
     *
     * @return array<string,int>
     */
    private static function nameMap(array $tables): array
    {
        return array_flip(array_map(fn(string $table): string => WpDbUtils::updateCaseSensitivePrefix($table), $tables));
    }
}
