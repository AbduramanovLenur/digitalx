<?php

/**
 * Scalar summary of what one incremental snapshot captured
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

/**
 * Immutable counts describing a single snapshot's captured changes.
 *
 * Only scalars live here: the package row's JSON blob is rewritten on every status
 * update, so the path lists stay in the manifest sidecar and never in the entity.
 */
final class ChangeSummary
{
    private int $filesAdded;
    private int $filesModified;
    private int $filesDeleted;
    private int $changedTables;
    private int $totalRowDelta;
    private bool $truncated;

    /**
     * Class constructor
     *
     * @param int  $filesAdded    Files present only in this snapshot
     * @param int  $filesModified Files whose size or mtime changed
     * @param int  $filesDeleted  Files gone since the previous snapshot
     * @param int  $changedTables Tables reported as new, modified or dropped
     * @param int  $totalRowDelta Sum of absolute row-count deltas
     * @param bool $truncated     Whether the manifest hit the file-entry cap
     */
    public function __construct(
        int $filesAdded,
        int $filesModified,
        int $filesDeleted,
        int $changedTables,
        int $totalRowDelta,
        bool $truncated
    ) {
        $this->filesAdded    = max(0, $filesAdded);
        $this->filesModified = max(0, $filesModified);
        $this->filesDeleted  = max(0, $filesDeleted);
        $this->changedTables = max(0, $changedTables);
        $this->totalRowDelta = max(0, $totalRowDelta);
        $this->truncated     = $truncated;
    }

    /**
     * @return int
     */
    public function getFilesAdded(): int
    {
        return $this->filesAdded;
    }

    /**
     * @return int
     */
    public function getFilesModified(): int
    {
        return $this->filesModified;
    }

    /**
     * @return int
     */
    public function getFilesDeleted(): int
    {
        return $this->filesDeleted;
    }

    /**
     * Files added plus modified plus deleted
     *
     * @return int
     */
    public function getFilesTotal(): int
    {
        return $this->filesAdded + $this->filesModified + $this->filesDeleted;
    }

    /**
     * @return int
     */
    public function getChangedTables(): int
    {
        return $this->changedTables;
    }

    /**
     * @return int
     */
    public function getTotalRowDelta(): int
    {
        return $this->totalRowDelta;
    }

    /**
     * Whether the snapshot captured a database change.
     *
     * Derived rather than stored: a table row is only kept once the export has
     * shown the backup carries that table, so a non-empty list is the change.
     *
     * @return bool
     */
    public function isDbChanged(): bool
    {
        return $this->changedTables > 0;
    }

    /**
     * @return bool
     */
    public function isTruncated(): bool
    {
        return $this->truncated;
    }

    /**
     * Copy with the table counts the completed database export settled
     *
     * @param int $changedTables Tables reported as new, modified or dropped
     * @param int $totalRowDelta Sum of absolute row-count deltas
     *
     * @return self
     */
    public function withTables(int $changedTables, int $totalRowDelta): self
    {
        $copy                = clone $this;
        $copy->changedTables = max(0, $changedTables);
        $copy->totalRowDelta = max(0, $totalRowDelta);

        return $copy;
    }
}
