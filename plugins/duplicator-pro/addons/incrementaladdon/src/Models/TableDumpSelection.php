<?php

/**
 * Which tables the database export of one incremental snapshot leaves out
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

/**
 * State of the table dump selection of one snapshot.
 *
 * The state-manager step closes the selection with the tables it can reuse;
 * the end of the export adds the ones its checksums proved identical. This
 * travels with the package row, so every step after the export reads the
 * same verdicts.
 */
class TableDumpSelection
{
    /** @var bool Whether the selection has finished */
    protected bool $completed = false;

    /** @var array<string,string> Previous checksum of the tables whose dump file of the previous backup this Backup reuses, by table name */
    protected array $reusedTables = [];

    /**
     * Whether the selection has finished
     *
     * @return bool
     */
    public function isCompleted(): bool
    {
        return $this->completed;
    }

    /**
     * Close the selection with the tables reused before the export
     *
     * @param array<string,string> $reusedTables Previous checksum of the reused tables, by table name
     *
     * @return void
     */
    public function complete(array $reusedTables): void
    {
        $this->reusedTables = $reusedTables;
        $this->completed    = true;
    }

    /**
     * Add tables to the ones this Backup reuses
     *
     * @param array<string,string> $tables Previous checksum of the reused tables, by table name
     *
     * @return void
     */
    public function addReused(array $tables): void
    {
        $this->reusedTables = array_merge($this->reusedTables, $tables);
    }

    /**
     * Previous checksum of the tables this Backup reuses
     *
     * @return array<string,string> Checksums by table name
     */
    public function getReusedTables(): array
    {
        return $this->reusedTables;
    }
}
