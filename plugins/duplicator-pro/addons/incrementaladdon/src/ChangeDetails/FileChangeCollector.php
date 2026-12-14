<?php

/**
 * Collects the changed-file paths of one incremental snapshot, capped
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\ChangeDetails;

use Duplicator\Libs\Index\FileNodeInfo;

/**
 * Accumulates the classified file changes produced during index comparison.
 *
 * Counts are always exact; the stored entries stop at the cap so a churn-heavy site
 * cannot blow up memory or the manifest. The changes under unwatched paths are stored
 * under a cap of their own, so a noisy unwatched folder never crowds out the entries
 * that woke the backup. Once a cap is hit the collector reports itself as truncated
 * and keeps counting.
 *
 * @phpstan-type FileEntry array{path:string,size:int,mtime:int,watched:bool}
 */
final class FileChangeCollector
{
    /** @var int Maximum entries kept per group, the watched ones and the unwatched ones */
    private int $maxEntries;

    /** @var array<string,array<int,FileEntry>> */
    private array $files = [
        IncrementalChangeManifest::STATUS_ADDED    => [],
        IncrementalChangeManifest::STATUS_MODIFIED => [],
        IncrementalChangeManifest::STATUS_DELETED  => [],
    ];

    /** @var array<string,int> Every change, the ones under unwatched paths included */
    private array $counts = [
        IncrementalChangeManifest::STATUS_ADDED    => 0,
        IncrementalChangeManifest::STATUS_MODIFIED => 0,
        IncrementalChangeManifest::STATUS_DELETED  => 0,
    ];

    /** @var int Changes under an unwatched path */
    private int $unwatchedCount = 0;

    /** @var int Stored entries that count toward the change decision */
    private int $stored = 0;

    /** @var int Stored entries under an unwatched path */
    private int $unwatchedStored = 0;

    /**
     * Class constructor
     *
     * @param int $maxEntries Maximum entries to keep per group, 0 or less means keep none
     */
    public function __construct(int $maxEntries = IncrementalChangeManifest::MAX_FILE_ENTRIES)
    {
        $this->maxEntries = $maxEntries;
    }

    /**
     * Record one classified file
     *
     * @param string       $status  One of the IncrementalChangeManifest::STATUS_* values
     * @param FileNodeInfo $node    The node as it exists in the snapshot being built
     * @param bool         $watched Whether the file lies outside the unwatched paths
     *
     * @return void
     */
    public function add(string $status, FileNodeInfo $node, bool $watched = true): void
    {
        if (!isset($this->counts[$status])) {
            return;
        }

        $this->counts[$status]++;
        if (!$watched) {
            $this->unwatchedCount++;
        }

        if (($watched ? $this->stored : $this->unwatchedStored) >= $this->maxEntries) {
            return;
        }

        $this->files[$status][] = [
            'path'    => $node->getPath(),
            'size'    => $node->getSize(),
            'mtime'   => $node->getMtime(),
            'watched' => $watched,
        ];
        if ($watched) {
            $this->stored++;
        } else {
            $this->unwatchedStored++;
        }
    }

    /**
     * Stored entries grouped by status
     *
     * @return array<string,array<int,FileEntry>>
     */
    public function getFiles(): array
    {
        return $this->files;
    }

    /**
     * Exact per-status counts, unaffected by the cap
     *
     * @return array<string,int>
     */
    public function getCounts(): array
    {
        return $this->counts;
    }

    /**
     * Exact total number of changed files
     *
     * @return int
     */
    public function getTotalCount(): int
    {
        return array_sum($this->counts);
    }

    /**
     * Exact number of changed files under an unwatched path
     *
     * @return int
     */
    public function getUnwatchedCount(): int
    {
        return $this->unwatchedCount;
    }

    /**
     * Whether entries were dropped because a cap was reached
     *
     * @return bool
     */
    public function isTruncated(): bool
    {
        return $this->getTotalCount() > $this->stored + $this->unwatchedStored;
    }
}
