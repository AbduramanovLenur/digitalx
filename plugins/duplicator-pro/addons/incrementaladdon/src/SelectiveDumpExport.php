<?php

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

use Duplicator\Addons\IncrementalAddon\ChangeDetails\IncrementalChangeManifest;
use Duplicator\Addons\IncrementalAddon\ChangeDetails\TableChangeRows;
use Duplicator\Addons\IncrementalAddon\Models\IncrementalBackup;
use Duplicator\Addons\IncrementalAddon\Models\SnapshotMeta;
use Duplicator\Core\Exceptions\DupliException;
use Duplicator\Libs\Index\FileIndexManager;
use Duplicator\Libs\Index\FileNodeInfo;
use Duplicator\Package\AbstractPackage;
use Duplicator\Utils\Logging\DupLog;

/**
 * Hooks of the selective database export of incremental Backups.
 *
 * Which tables the dump writes, which data files it drops again once their
 * checksum proves them unchanged, how the reused files reach the file index,
 * the checksums the snapshot records for the next Backup to compare with, and
 * the tables the change manifest keeps as shipped.
 */
class SelectiveDumpExport
{
    /**
     * Register the hooks
     *
     * @return void
     */
    public static function register(): void
    {
        // The tables the selection reuses are left out of the dump, before it when the
        // timestamps prove them unchanged and at its end when their checksum does, and
        // their previous file is listed in the index instead
        add_filter('duplicator_database_tables_to_dump', [self::class, 'filterTablesToDump'], 10, 2);
        add_filter('duplicator_database_dumped_tables_to_discard', [self::class, 'filterTablesToDiscard'], 10, 2);
        add_action('duplicator_installer_extra_files_indexed', [self::class, 'indexCarriedForwardDumpFiles'], 10, 2);

        // The checksums of the tables only exist once they are dumped, so they join
        // the snapshot the cloud receives when the database export completes
        add_filter('duplicator_database_track_table_checksums', [self::class, 'filterTrackTableChecksums'], 10, 2);
        add_action('duplicator_build_database_completed', [self::class, 'recordTableChecksums']);

        // Which tables the export shipped is settled by then, so the change manifest
        // names them, after the checksums the rows are corrected against are in the snapshot
        add_action('duplicator_build_database_completed', [self::class, 'recordDumpedTables'], 20);
    }

    /**
     * Decide before the export which tables it can leave out
     *
     * Runs at the end of the state-manager step, once both snapshots are cached.
     *
     * @param IncrementalBackup $package The package being built
     *
     * @return void
     */
    public static function selectBeforeExport(IncrementalBackup $package): void
    {
        static::createTableDumpSelector($package)->selectBeforeExport();
    }

    /**
     * Create the selector deciding which tables the database export can leave out
     *
     * @param IncrementalBackup $package The incremental package
     *
     * @return TableDumpSelector
     */
    protected static function createTableDumpSelector(IncrementalBackup $package): TableDumpSelector
    {
        $currentCached  = IncrementalStateManager::getCachedSnapshotMeta();
        $previousCached = IncrementalStateManager::getCachedPreviousSnapshotMeta();
        if ($currentCached === null) {
            throw new DupliException(
                'The snapshot of the Backup is missing from the cache: the state-manager step must run before the database export.',
                DupliException::CODE_ERROR,
                __('The incremental Backup lost the snapshot of its database and cannot decide which tables to export.', 'duplicator-pro')
            );
        }

        return new TableDumpSelector(
            $package,
            SnapshotMeta::fromArray($currentCached),
            $previousCached === null ? null : SnapshotMeta::fromArray($previousCached)
        );
    }

    /**
     * Leave the tables the selection reuses out of the database export
     *
     * @param string[]        $tables  Tables the export would write a data file for
     * @param AbstractPackage $package The package being built
     *
     * @return string[]
     */
    public static function filterTablesToDump(array $tables, AbstractPackage $package): array
    {
        if (!($package instanceof IncrementalBackup) || !$package->getDumpSelection()->isCompleted()) {
            return $tables;
        }

        $reused = $package->getDumpSelection()->getReusedTables();
        if (count($reused) === 0) {
            return $tables;
        }

        return array_values(array_filter($tables, fn(string $table): bool => !isset($reused[$table])));
    }

    /**
     * Name the exported tables whose data file the previous backup already holds
     *
     * Core removes their file and takes them out of the export list before the
     * dump is measured and compressed, and persists the Backup right after, so
     * the verdicts added here reach the steps that list and upload the reused files.
     *
     * @param string[]        $tables  Tables other consumers already named
     * @param AbstractPackage $package The package being built
     *
     * @return string[]
     */
    public static function filterTablesToDiscard(array $tables, AbstractPackage $package): array
    {
        if (!($package instanceof IncrementalBackup) || !$package->getDumpSelection()->isCompleted()) {
            return $tables;
        }

        $reused = static::createTableDumpSelector($package)->selectAfterExport();

        return array_values(array_unique(array_merge($tables, $reused)));
    }

    /**
     * List the dump files carried forward from the previous backup in the file index
     *
     * The archive holds no data file for a table the export left out, but the
     * index must still describe it so the cloud can pair it with the copy it
     * already stores.
     *
     * @param FileIndexManager $indexManager Index of the Backup being built
     * @param AbstractPackage  $package      The package being built
     *
     * @return void
     */
    public static function indexCarriedForwardDumpFiles(FileIndexManager $indexManager, AbstractPackage $package): void
    {
        if (!($package instanceof IncrementalBackup)) {
            return;
        }

        $tables = array_keys($package->getCarriedForwardTables());
        if (count($tables) === 0) {
            return;
        }

        $map     = $package->Database->getDumpFileMap();
        $entries = $package->readPrevDumpIndexEntries($tables);

        foreach ($tables as $table) {
            if (!isset($entries[$table])) {
                throw new DupliException(
                    'The dump file of the carried forward table ' . $table . ' is missing from the previous index.',
                    DupliException::CODE_ERROR,
                    __('The Backup could not reuse a database table exported by the previous Backup.', 'duplicator-pro')
                );
            }

            $archivePath = $map->getTableArchivePath($table);
            $indexManager->add(
                FileIndexManager::LIST_TYPE_DESCRIPTORS,
                new FileNodeInfo($archivePath, FileNodeInfo::TYPE_FILE, $entries[$table]['size'], 1, $entries[$table]['mtime'])
            );
        }
    }

    /**
     * Ask the database export for the checksum of every table it dumps
     *
     * The chaining is off unless something reads the result, and the snapshot
     * of an incremental Backup is what reads it.
     *
     * @param bool            $track   Whether another consumer already asked
     * @param AbstractPackage $package The package being built
     *
     * @return bool
     */
    public static function filterTrackTableChecksums(bool $track, AbstractPackage $package): bool
    {
        return $package instanceof IncrementalBackup ? true : $track;
    }

    /**
     * Record the checksums of the exported tables in the snapshot the cloud receives
     *
     * The tables carried forward from the previous backup keep the checksum that
     * backup recorded, so the snapshot describes the whole database and not
     * only the part this Backup exported.
     *
     * @param AbstractPackage $package The Backup whose database export completed
     *
     * @return void
     */
    public static function recordTableChecksums(AbstractPackage $package): void
    {
        if (!$package instanceof IncrementalBackup) {
            return;
        }

        // The checksums only exist once the tables are dumped, well after the
        // snapshot was computed, so the cached payload is rewritten in place
        $checksums = array_merge($package->getCarriedForwardTables(), $package->db_build_progress->getTableChecksums());
        if (count($checksums) === 0 || ($cached = IncrementalStateManager::getCachedSnapshotMeta()) === null) {
            return;
        }

        IncrementalStateManager::setCachedSnapshotMeta(
            SnapshotMeta::fromArray($cached)->withTableChecksums($checksums)->toArray()
        );
    }

    /**
     * Narrow the change manifest down to the tables the export shipped
     *
     * Runs once the export has finished and the tables whose checksum proved them
     * unchanged are discarded, so the list of dumped tables is final. The summary
     * saved with the package follows the remaining rows.
     *
     * @param AbstractPackage $package The Backup whose database export completed
     *
     * @return void
     */
    public static function recordDumpedTables(AbstractPackage $package): void
    {
        if (!$package instanceof IncrementalBackup) {
            return;
        }

        // The baseline records no manifest, a Backup without its database component no table
        $manifest = new IncrementalChangeManifest($package);
        if ($package->isDBExcluded() || ($recorded = $manifest->read()) === null) {
            return;
        }

        $current  = IncrementalStateManager::getCachedSnapshotMeta();
        $previous = IncrementalStateManager::getCachedPreviousSnapshotMeta();
        if ($current === null || $previous === null) {
            DupLog::trace('Incremental: a cached snapshot is missing, the change manifest keeps the fingerprint diff');
            return;
        }

        $tables = TableChangeRows::withDumpOutcome(
            $recorded['tables'],
            $package->db_build_progress->tablesToDump,
            SnapshotMeta::fromArray($current),
            SnapshotMeta::fromArray($previous)
        );
        $manifest->updateTables($tables);

        if (($summary = $package->getChangeSummary()) !== null) {
            $package->setChangeSummary($summary->withTables(
                TableChangeRows::countChanged($tables),
                TableChangeRows::totalRowDelta($tables)
            ));
        }
    }
}
