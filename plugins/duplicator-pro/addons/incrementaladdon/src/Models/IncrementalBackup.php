<?php // Release BBF0911518832B8E49443A28

/**
 * Incremental backup package model
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Utils\Logging\DupLog;
use Duplicator\Core\Exceptions\DupliException;
use Duplicator\Installer\Package\InstallerDescriptors;
use Duplicator\Libs\Index\FileIndexManager;
use Duplicator\Models\Storages\AbstractStorageEntity;
use Duplicator\Package\AbstractPackage;
use Duplicator\Package\DupPackage;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalSchedule;
use Duplicator\Addons\ScheduleAddon\Models\SchedulePackageRelation;

/**
 * One snapshot of the cloud incremental chain.
 */
class IncrementalBackup extends DupPackage
{
    /** @var string Execution type of every incremental backup, injected by overriding the core property default */
    public const EXECUTION_TYPE_INCREMENTAL = 'incremental';

    /** @var string Flag marking an incremental package cancelled by the "no changes" skip path (not a failure) */
    public const FLAG_SKIPPED = 'INCREMENTAL_SKIPPED';

    protected const PREV_INDEX_SUFFIX = '_prev_index.txt';

    protected const DELTA_INDEX_SUFFIX = '_delta_index.txt';

    /** @var string */
    protected const DEFAULT_EXECUTION_TYPE = self::EXECUTION_TYPE_INCREMENTAL;

    /** @var bool Whether the state_manager build step has completed */
    protected bool $stateManagerCompleted = false;

    /**
     * Which tables the database export leaves out. Reach it through
     * getDumpSelection(), which creates it on first use.
     *
     * @var ?TableDumpSelection
     */
    protected ?TableDumpSelection $dumpSelection = null;

    /**
     * What this snapshot captured. Null means never measured, which is what
     * separates a pre-feature row from a run that found nothing to report.
     *
     * @var ?ChangeSummary
     */
    protected ?ChangeSummary $changeSummary = null;

    /**
     * Cloud-side processing status after the transfer. Reach it through
     * getRemoteSync(), which creates it on first use.
     *
     * @var ?RemoteSyncStatus
     */
    protected ?RemoteSyncStatus $remoteSync = null;

    /**
     * Get backup type
     *
     * @return string
     */
    public static function getType(): string
    {
        return 'IncrementalBackup';
    }

    /**
     * Check if state_manager step has completed
     *
     * @return bool
     */
    public function isStateManagerCompleted(): bool
    {
        return $this->stateManagerCompleted;
    }

    /**
     * Mark state_manager step as completed
     *
     * @return void
     */
    public function completeStateManager(): void
    {
        $this->stateManagerCompleted = true;
    }

    /**
     * Get the table dump selection, created on first access
     *
     * @return TableDumpSelection
     */
    public function getDumpSelection(): TableDumpSelection
    {
        if ($this->dumpSelection === null) {
            $this->dumpSelection = new TableDumpSelection();
        }

        return $this->dumpSelection;
    }

    /**
     * Previous checksum of the tables carried forward from the previous backup
     *
     * A table is carried forward when the selection reused it and the export
     * left no data file for it, so the archive holds none.
     *
     * @return array<string,string> Checksums by table name
     */
    public function getCarriedForwardTables(): array
    {
        $notDumped = array_diff($this->db_build_progress->tablesToProcess, $this->db_build_progress->tablesToDump);

        return array_intersect_key($this->getDumpSelection()->getReusedTables(), array_flip($notDumped));
    }

    /**
     * Get the cloud-side processing status, created on first access
     *
     * @return RemoteSyncStatus
     */
    public function getRemoteSync(): RemoteSyncStatus
    {
        if ($this->remoteSync === null) {
            $this->remoteSync = new RemoteSyncStatus();
        }

        return $this->remoteSync;
    }

    /**
     * Record what this snapshot captured
     *
     * @param ChangeSummary $summary Counts gathered during the state-manager step
     *
     * @return void
     */
    public function setChangeSummary(ChangeSummary $summary): void
    {
        $this->changeSummary = $summary;
    }

    /**
     * Forget what this snapshot captured, once it has become the chain baseline
     *
     * @return void
     */
    public function clearChangeSummary(): void
    {
        $this->changeSummary = null;
    }

    /**
     * Get what this snapshot captured
     *
     * @return ?ChangeSummary Null when the snapshot never measured its changes
     */
    public function getChangeSummary(): ?ChangeSummary
    {
        return $this->changeSummary;
    }

    /**
     * The first phase of an incremental run is the change check, which can skip the run
     *
     * @return array{percent: float, message: string, phase: string, phaseName: string}
     */
    protected function getInitProgress(): array
    {
        $progress = parent::getInitProgress();

        $progress['message']   = __('Scanning files and comparing them and the database with the last snapshot', 'duplicator-pro');
        $progress['phaseName'] = __('Checking for Changes', 'duplicator-pro');

        return $progress;
    }

    /**
     * Register the snapshot's own nested objects so they hydrate as classes
     * instead of plain arrays.
     *
     * @return array<string,string>
     */
    protected static function getUnserializeMap(): array
    {
        return array_merge(parent::getUnserializeMap(), [
            'changeSummary' => '?cl:' . ChangeSummary::class,
            'remoteSync'    => '?cl:' . RemoteSyncStatus::class,
            'dumpSelection' => '?cl:' . TableDumpSelection::class,
        ]);
    }

    /**
     * Get schedule if is set
     *
     * @return ?IncrementalSchedule
     */
    public function getSchedule(): ?IncrementalSchedule
    {
        $scheduleId = SchedulePackageRelation::getScheduleIdByPackageId($this->getId());
        if ($scheduleId === 0) {
            return null;
        }

        if (($schedule = IncrementalSchedule::getById($scheduleId)) === false) {
            DupLog::traceBacktrace("No IncrementalSchedule found: id {$scheduleId}");
            return null;
        }

        return $schedule;
    }

    /**
     * Get the path for the delta index
     *
     * @return string The delta index
     */
    public function getDeltaIndexPath(): string
    {
        return DUPLICATOR_SSDIR_PATH_TMP . '/' . $this->getNameHash() . self::DELTA_INDEX_SUFFIX;
    }

    /**
     * Get the path for the previous index
     *
     * @return string The previous index path
     */
    public function getPrevIndexPath(): string
    {
        return DUPLICATOR_SSDIR_PATH_TMP . '/' . $this->getNameHash() . self::PREV_INDEX_SUFFIX;
    }

    /**
     * Size and modification time of the dump files the previous backup's index lists for the given tables
     *
     * The state-manager step downloads the index and leaves it in the tmp folder,
     * where the purge of the Backup's local files removes it with the other temp
     * files, so every later step can read it. The dump file name of a table
     * depends on the table alone, so it pairs the table with its previous file.
     *
     * @param string[] $tables Tables to look up
     *
     * @return array<string,array{size:int,mtime:int}> Entries by table name, the tables without a previous file left out
     */
    public function readPrevDumpIndexEntries(array $tables): array
    {
        $indexPath = $this->getPrevIndexPath();
        if (count($tables) === 0 || !file_exists($indexPath)) {
            return [];
        }

        $map     = $this->Database->getDumpFileMap();
        $tableOf = [];
        foreach ($tables as $table) {
            $name           = basename($map->getTableArchivePath($table));
            $tableOf[$name] = $table;
        }

        // The descriptors folder is hashed per Backup, so only the dump folder name is the same in the previous index
        $dumpDir = '/' . InstallerDescriptors::DB_DUMPS_FOLDER . '/';
        $index   = new FileIndexManager($indexPath, false);
        $entries = [];

        foreach ($index->iterate(FileIndexManager::LIST_TYPE_DESCRIPTORS) as $node) {
            $name = basename($node->getPath());
            if (strpos($node->getPath(), $dumpDir) === false || !isset($tableOf[$name])) {
                continue;
            }

            $entries[$tableOf[$name]] = [
                'size'  => $node->getSize(),
                'mtime' => $node->getMTime(),
            ];
        }

        return $entries;
    }

    /**
     * Extends the default local-files cleanup with the snapshot's change manifest.
     *
     * The manifest lives outside the `{nameHash}_*` glob on purpose: the storage
     * transfer purge deletes those root-level files after every cloud-only build and
     * calls this method non-forwarded (AbstractPackage::), so it never lands here.
     * Real package deletion dispatches via static:: and does.
     *
     * @param string $name_hash   Package name hash
     * @param bool   $delete_temp Whether temp files are deleted too
     *
     * @return void
     */
    public static function deleteDefaultLocalFiles($name_hash, $delete_temp): void
    {
        parent::deleteDefaultLocalFiles($name_hash, $delete_temp);
        IncrementalChangeManifest::deleteForNameHash((string) $name_hash);
    }

    /**
     * Delete the downloaded copy of this snapshot, the cloud copy stays.
     *
     * Runs the same purge as a cloud-only build, so the log and the change manifest are kept.
     *
     * @return bool True when no local archive remains
     */
    public function deleteLocalArchive(): bool
    {
        AbstractPackage::deleteDefaultLocalFiles($this->getNameHash(), false);
        clearstatcache();
        $deleted = !$this->haveLocalStorage();
        // Recalculates the flags, dropping HAVE_LOCAL
        $this->save(false);

        return $deleted;
    }

    /**
     * Incremental backups live in the cloud chain; a local archive is not part of that
     * chain. When no valid cloud storage remains, fail loudly instead of falling back
     * to local storage (the generic AbstractPackage behavior).
     *
     * @return AbstractStorageEntity
     */
    protected function getFallbackStorage(): AbstractStorageEntity
    {
        throw new DupliException(
            'Incremental backup cannot start: its cloud storage is unavailable.',
            DupliException::CODE_STORAGE_INVALID,
            __(
                'Incremental backup could not start because its Duplicator Cloud storage is unavailable. Please reconnect Duplicator Cloud and try again.',
                'duplicator-pro'
            )
        );
    }
}
