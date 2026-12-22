<?php

/**
 * Comparator that produces a delta index from two file indexes
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Index;

use Duplicator\Addons\IncrementalAddon\ChangeDetails\FileChangeCollector;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Libs\Index\AbstractIndexComparator;
use Duplicator\Libs\Index\FileIndexManager;
use Duplicator\Libs\Index\FileNodeInfo;
use Iterator;

/**
 * Compares two sorted file index iterators (LIST_TYPE_FILES) and produces a delta index
 * containing only new, modified, and deleted files.
 *
 * The caller is responsible for calling save() on the delta index after run() completes.
 */
class DeltaIndexComparator extends AbstractIndexComparator
{
    /** @var FileIndexManager */
    private FileIndexManager $deltaIndex;

    /**
     * @var ?FileChangeCollector Optional listener for the per-status classification.
     *                           Only this pass knows whether a delta entry is new or
     *                           modified, so a caller that needs that distinction has
     *                           to observe it here.
     */
    private ?FileChangeCollector $collector;

    /** @var bool */
    private bool $hasChanges = false;

    /** @var int */
    private int $newCount = 0;

    /** @var int */
    private int $modifiedCount = 0;

    /** @var int */
    private int $deletedCount = 0;

    /** @var string[] Directory prefixes and exact paths whose changes are never counted */
    private array $unwatchedPathPrefixes = [];

    /** @var string[] Bare filenames matched against every directory */
    private array $unwatchedNames = [];

    /** @var bool True when the archive root itself is unwatched, so every node is */
    private bool $unwatchAll = false;

    /**
     * Constructor
     *
     * Unwatched changes stay in the delta and reach the collector flagged,
     * but are never counted.
     *
     * @param Iterator<FileNodeInfo> $oldIter               Iterator for the previous index's LIST_TYPE_FILES
     * @param Iterator<FileNodeInfo> $newIter               Iterator for the current index's LIST_TYPE_FILES
     * @param FileIndexManager       $deltaIndex            The delta index to populate
     * @param ?FileChangeCollector   $collector             Optional receiver of the per-status classification
     * @param string[]               $unwatchedPathPrefixes Index-relative paths matching the node or anything
     *                                                      below it; an empty entry is the archive root and
     *                                                      unwatches every node
     * @param string[]               $unwatchedNames        Bare filenames matched in every directory
     */
    public function __construct(
        Iterator $oldIter,
        Iterator $newIter,
        FileIndexManager $deltaIndex,
        ?FileChangeCollector $collector = null,
        array $unwatchedPathPrefixes = [],
        array $unwatchedNames = []
    ) {
        parent::__construct($oldIter, $newIter);
        $this->deltaIndex = $deltaIndex;
        $this->collector  = $collector;

        foreach ($unwatchedPathPrefixes as $prefix) {
            $prefix = rtrim(str_replace('\\', '/', trim($prefix)), '/');
            if ($prefix === '') {
                $this->unwatchAll = true;
                continue;
            }
            $this->unwatchedPathPrefixes[] = $prefix;
        }

        foreach ($unwatchedNames as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $this->unwatchedNames[] = $name;
        }
    }

    /**
     * Returns whether any changes (new, modified, or deleted files) were detected
     *
     * @return bool
     */
    public function hasChanges(): bool
    {
        return $this->hasChanges;
    }

    /**
     * Returns total number of file changes (new + modified + deleted)
     *
     * @return int
     */
    public function getFileChangeCount(): int
    {
        return $this->newCount + $this->modifiedCount + $this->deletedCount;
    }

    /**
     * Returns count of new files
     *
     * @return int
     */
    public function getNewCount(): int
    {
        return $this->newCount;
    }

    /**
     * Returns count of modified files
     *
     * @return int
     */
    public function getModifiedCount(): int
    {
        return $this->modifiedCount;
    }

    /**
     * Returns count of deleted files
     *
     * @return int
     */
    public function getDeletedCount(): int
    {
        return $this->deletedCount;
    }

    /**
     * Handle a new file — add to delta FILES list
     *
     * @param FileNodeInfo $node The new node
     *
     * @return void
     */
    protected function handleNew(FileNodeInfo $node): void
    {
        $this->deltaIndex->add(FileIndexManager::LIST_TYPE_FILES, $node);
        $unwatched = $this->isUnwatched($node);
        if (!$unwatched) {
            $this->hasChanges = true;
            $this->newCount++;
        }
        $this->collect(IncrementalChangeManifest::STATUS_ADDED, $node, !$unwatched);
    }

    /**
     * Handle a modified file — add new version to delta FILES list
     *
     * @param FileNodeInfo $newNode The new version of the node
     * @param FileNodeInfo $oldNode The old version of the node
     *
     * @return void
     */
    protected function handleModified(FileNodeInfo $newNode, FileNodeInfo $oldNode): void
    {
        $this->deltaIndex->add(FileIndexManager::LIST_TYPE_FILES, $newNode);
        $unwatched = $this->isUnwatched($newNode);
        if (!$unwatched) {
            $this->hasChanges = true;
            $this->modifiedCount++;
        }
        $this->collect(IncrementalChangeManifest::STATUS_MODIFIED, $newNode, !$unwatched);
    }

    /**
     * Handle a deleted file — add to delta DELETE list
     *
     * @param FileNodeInfo $node The deleted node
     *
     * @return void
     */
    protected function handleDeleted(FileNodeInfo $node): void
    {
        $this->deltaIndex->add(FileIndexManager::LIST_TYPE_DELETE, $node);
        $unwatched = $this->isUnwatched($node);
        if (!$unwatched) {
            $this->hasChanges = true;
            $this->deletedCount++;
        }
        $this->collect(IncrementalChangeManifest::STATUS_DELETED, $node, !$unwatched);
    }

    /**
     * Whether the node falls under an unwatched path
     *
     * @param FileNodeInfo $node The node to check
     *
     * @return bool
     */
    private function isUnwatched(FileNodeInfo $node): bool
    {
        if ($this->unwatchAll) {
            return true;
        }

        if (count($this->unwatchedPathPrefixes) === 0 && count($this->unwatchedNames) === 0) {
            return false;
        }

        $path = $node->getPath();

        foreach ($this->unwatchedPathPrefixes as $prefix) {
            if ($path === $prefix || strpos($path, $prefix . '/') === 0) {
                return true;
            }
        }

        if (count($this->unwatchedNames) > 0) {
            $name = basename($path);
            foreach ($this->unwatchedNames as $unwatchedName) {
                if ($name === $unwatchedName) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Handle an unchanged file — skip
     *
     * @param FileNodeInfo $node The unchanged node
     *
     * @return void
     */
    protected function handleUnchanged(FileNodeInfo $node): void
    {
        // Unchanged files are not added to the delta index
    }

    /**
     * Forward a classified node to the collector when one was provided
     *
     * @param string       $status  One of the IncrementalChangeManifest::STATUS_* values
     * @param FileNodeInfo $node    The classified node
     * @param bool         $watched Whether the node lies outside the unwatched paths
     *
     * @return void
     */
    private function collect(string $status, FileNodeInfo $node, bool $watched): void
    {
        if ($this->collector === null) {
            return;
        }

        $this->collector->add($status, $node, $watched);
    }
}
