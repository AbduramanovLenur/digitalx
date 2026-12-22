<?php

/**
 * Snapshot metadata value object for incremental backup state comparison
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Libs\WpUtils\WpDbUtils;
use wpdb;

/**
 * Holds snapshot metadata (plugin version, capture context and DB table fingerprints)
 * and provides comparison methods to detect changes between backups.
 *
 * record() is the one entry point that reads the database; the constructor and
 * fromArray() work on pre-fetched or serialized data and have no side effects.
 *
 * Not every fingerprint field triggers a change: the engine and the checksum
 * are carried for later comparison, only the tracked fields decide whether a table changed.
 *
 * Every table is recorded, the ones left out of change detection too: the
 * comparison methods take the unwatched list, so a table taken off it later
 * has fingerprints to compare against.
 *
 * @phpstan-type TableFingerprint array{
 *     Update_time: ?string,
 *     Create_time: ?string,
 *     Auto_increment: ?int,
 *     Data_length: int,
 *     Index_length: int,
 *     Rows: int,
 *     Engine: ?string,
 *     checksum: ?string,
 *     structure: string
 * }
 * @phpstan-type CaptureContext array{
 *     captured_at: ?string,
 *     server_started_at: ?string,
 *     db_flavor: string,
 *     db_version: string
 * }
 */
class SnapshotMeta
{
    /** @var string[] Fields whose change marks a table as modified */
    private const TRACKED_FIELDS = [
        'Update_time',
        'Create_time',
        'Auto_increment',
        'Data_length',
        'Index_length',
        'Rows',
        'structure',
    ];

    /** @var string */
    private string $pluginVersion;

    /** @var array<string, TableFingerprint> */
    private array $tables;

    /** @var CaptureContext State of the database server when the snapshot was taken */
    private array $capture;

    /**
     * Constructor
     *
     * @param string                              $pluginVersion Current plugin version
     * @param array<string, array<string, mixed>> $tables        Table fingerprint fields keyed by table name
     * @param array<string, mixed>                $capture       Capture context fields
     */
    public function __construct(string $pluginVersion, array $tables, array $capture = [])
    {
        $this->pluginVersion = $pluginVersion;
        $this->capture       = self::normalizeCapture($capture);
        $this->tables        = [];

        foreach ($tables as $name => $fields) {
            $this->tables[$name] = self::normalizeFingerprint($fields);
        }
    }

    /**
     * Snapshot of the current database
     *
     * The one place the class reads the database: the table status with fresh
     * statistics, the definition digest of every table and the state of the
     * server.
     *
     * @return self
     */
    public static function record(): self
    {
        $tables = self::rowsByTable(WpDbUtils::getTableStatusRows(true));

        foreach ($tables as $name => $row) {
            $create                     = WpDbUtils::getCreateTableQuery((string) $name);
            $tables[$name]['structure'] = $create === null ? '' : self::definitionDigest($create);
        }

        return new self(DUPLICATOR_VERSION, $tables, self::readCaptureContext());
    }

    /**
     * SHOW TABLE STATUS rows keyed by table name
     *
     * @param array<int, array<string, mixed>> $rows Rows from SHOW TABLE STATUS
     *
     * @return array<string, array<string, mixed>>
     */
    private static function rowsByTable(array $rows): array
    {
        $tables = [];

        foreach ($rows as $row) {
            $name = (string) ($row['Name'] ?? '');
            if ($name === '') {
                continue;
            }

            // The dump names the tables with the prefix casing of wpdb, so the fingerprints must too
            $tables[WpDbUtils::updateCaseSensitivePrefix($name)] = $row;
        }

        return $tables;
    }

    /**
     * Unwatched tables keyed the way the fingerprints are
     *
     * @param string[] $unwatchedTables Tables to leave out
     *
     * @return array<string, int>
     */
    private static function unwatchedMap(array $unwatchedTables): array
    {
        return array_flip(array_map(fn(string $table): string => WpDbUtils::updateCaseSensitivePrefix($table), $unwatchedTables));
    }

    /**
     * Digest of a table definition as SHOW CREATE TABLE prints it
     *
     * The AUTO_INCREMENT counter moves with every insert, so it is left out: the
     * digest of a table whose definition did not change stays the same.
     *
     * @param string $createStatement CREATE TABLE statement
     *
     * @return string 32 hex characters
     */
    public static function definitionDigest(string $createStatement): string
    {
        $definition = preg_replace('/ AUTO_INCREMENT=\d+/', '', $createStatement);

        return substr(hash('sha256', (string) $definition), 0, 32);
    }

    /**
     * State of the database server the snapshot is taken against
     *
     * The capture time comes from the server clock, so it is comparable with the
     * table timestamps; the start time derived from the uptime is what tells a
     * restart apart from a quiet server.
     *
     * @return CaptureContext
     */
    private static function readCaptureContext(): array
    {
        /** @var wpdb $wpdb */
        global $wpdb;

        $capturedAt = $wpdb->get_var("SELECT NOW()");
        $capturedAt = is_string($capturedAt) ? $capturedAt : null;
        $uptime     = $wpdb->get_var("SHOW GLOBAL STATUS LIKE 'Uptime'", 1);

        return [
            'captured_at'       => $capturedAt,
            'server_started_at' => self::serverStartTime($capturedAt, $uptime),
            'db_flavor'         => WpDbUtils::getDbEngine(),
            'db_version'        => (string) WpDbUtils::getVersion(true),
        ];
    }

    /**
     * Server start time on the database clock, or null when the uptime is unavailable
     *
     * @param ?string $capturedAt Capture time on the database clock
     * @param mixed   $uptime     Seconds the server has been running
     *
     * @return ?string
     */
    private static function serverStartTime(?string $capturedAt, $uptime): ?string
    {
        if ($capturedAt === null || !is_numeric($uptime)) {
            return null;
        }

        if (($captureTime = strtotime($capturedAt)) === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $captureTime - (int) $uptime);
    }

    /**
     * Serialize to array for ExpireOptions storage
     *
     * @return array{
     *     plugin_version: string,
     *     captured_at: ?string,
     *     server_started_at: ?string,
     *     db_flavor: string,
     *     db_version: string,
     *     tables: array<string, TableFingerprint>
     * }
     */
    public function toArray(): array
    {
        return [
            'plugin_version'    => $this->pluginVersion,
            'captured_at'       => $this->capture['captured_at'],
            'server_started_at' => $this->capture['server_started_at'],
            'db_flavor'         => $this->capture['db_flavor'],
            'db_version'        => $this->capture['db_version'],
            'tables'            => $this->tables,
        ];
    }

    /**
     * Deserialize from array (e.g., from ExpireOptions)
     *
     * Payloads written before a field existed simply carry no value for it.
     *
     * @param array<string, mixed> $data Serialized data
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['plugin_version'] ?? ''),
            (array) ($data['tables'] ?? []),
            $data
        );
    }

    /**
     * Copy of this snapshot carrying another snapshot's database state
     *
     * A Backup built without its database component captures no tables, so its
     * snapshot must not advance the DB baseline: it carries the previous
     * snapshot's fingerprints and capture context forward, none on a first backup.
     *
     * @param ?self $source Snapshot whose database state to carry, null for none
     *
     * @return self
     */
    public function withDbStateOf(?self $source): self
    {
        $updated          = clone $this;
        $updated->tables  = ($source === null ? [] : $source->tables);
        $updated->capture = ($source === null ? self::normalizeCapture([]) : $source->capture);

        return $updated;
    }

    /**
     * Attach checksums to a copy of this snapshot
     *
     * The checksums are a byproduct of the database export, which runs after the
     * snapshot is taken; tables the snapshot does not hold are ignored.
     *
     * @param array<string, string> $checksumsByTable checksums keyed by table name
     *
     * @return self
     */
    public function withTableChecksums(array $checksumsByTable): self
    {
        $updated = clone $this;

        foreach ($checksumsByTable as $name => $checksum) {
            if (!isset($updated->tables[$name])) {
                continue;
            }

            $updated->tables[$name]['checksum'] = $checksum;
        }

        return $updated;
    }

    /**
     * Normalize raw field values into a typed TableFingerprint
     *
     * @param array<string, mixed> $fields Raw fields from SHOW TABLE STATUS row or serialized data
     *
     * @return TableFingerprint
     */
    private static function normalizeFingerprint(array $fields): array
    {
        return [
            'Update_time'    => isset($fields['Update_time']) ? (string) $fields['Update_time'] : null,
            'Create_time'    => isset($fields['Create_time']) ? (string) $fields['Create_time'] : null,
            'Auto_increment' => isset($fields['Auto_increment']) ? (int) $fields['Auto_increment'] : null,
            'Data_length'    => (int) ($fields['Data_length'] ?? 0),
            'Index_length'   => (int) ($fields['Index_length'] ?? 0),
            'Rows'           => (int) ($fields['Rows'] ?? 0),
            'Engine'         => isset($fields['Engine']) ? (string) $fields['Engine'] : null,
            'checksum'       => isset($fields['checksum']) ? (string) $fields['checksum'] : null,
            'structure'      => (string) ($fields['structure'] ?? ''),
        ];
    }

    /**
     * Normalize the raw capture context of a snapshot
     *
     * @param array<string, mixed> $fields Raw capture fields from the caller or serialized data
     *
     * @return CaptureContext
     */
    private static function normalizeCapture(array $fields): array
    {
        return [
            'captured_at'       => isset($fields['captured_at']) ? (string) $fields['captured_at'] : null,
            'server_started_at' => isset($fields['server_started_at']) ? (string) $fields['server_started_at'] : null,
            'db_flavor'         => (string) ($fields['db_flavor'] ?? ''),
            'db_version'        => (string) ($fields['db_version'] ?? ''),
        ];
    }

    /**
     * Compare DB fingerprints against a previous snapshot
     *
     * @param self     $previous        Previous snapshot to compare against
     * @param string[] $unwatchedTables Tables to leave out of the comparison
     *
     * @return bool True if DB has changed, false if unchanged
     */
    public function hasDbChanged(self $previous, array $unwatchedTables = []): bool
    {
        $unwatchedMap   = self::unwatchedMap($unwatchedTables);
        $currentTables  = array_diff_key($this->tables, $unwatchedMap);
        $previousTables = array_diff_key($previous->tables, $unwatchedMap);

        if (count($currentTables) !== count($previousTables)) {
            return true;
        }

        foreach ($currentTables as $tableName => $currentFields) {
            if (!isset($previousTables[$tableName])) {
                return true;
            }

            $previousFields = $previousTables[$tableName];
            foreach (self::TRACKED_FIELDS as $field) {
                if ($currentFields[$field] !== $previousFields[$field]) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get detailed per-table DB change information
     *
     * Unlike hasDbChanged() which short-circuits on first change, this method
     * examines all tables and returns structured detail for each.
     *
     * @param self     $previous        Previous snapshot to compare against
     * @param string[] $unwatchedTables Tables to leave out of the comparison
     *
     * @return array{
     *     changed: bool,
     *     totalRowDelta: int,
     *     tables: array<string, array{
     *         status: string,
     *         fields: array<string, array{old: mixed, new: mixed}>
     *     }>
     * }
     */
    public function getDbChangedDetails(self $previous, array $unwatchedTables = []): array
    {
        $unwatchedMap   = self::unwatchedMap($unwatchedTables);
        $currentTables  = array_diff_key($this->tables, $unwatchedMap);
        $previousTables = array_diff_key($previous->tables, $unwatchedMap);

        $changed       = false;
        $totalRowDelta = 0;
        $tables        = [];

        $allTableNames = array_unique(array_merge(
            array_keys($currentTables),
            array_keys($previousTables)
        ));
        sort($allTableNames);

        foreach ($allTableNames as $tableName) {
            $inCurrent  = isset($currentTables[$tableName]);
            $inPrevious = isset($previousTables[$tableName]);

            if ($inCurrent && !$inPrevious) {
                $changed            = true;
                $totalRowDelta     += $currentTables[$tableName]['Rows'];
                $tables[$tableName] = [
                    'status' => 'new',
                    'fields' => $this->buildFieldDiffs(null, $currentTables[$tableName]),
                ];
                continue;
            }

            if (!$inCurrent && $inPrevious) {
                $changed            = true;
                $totalRowDelta     += $previousTables[$tableName]['Rows'];
                $tables[$tableName] = [
                    'status' => 'dropped',
                    'fields' => $this->buildFieldDiffs($previousTables[$tableName], null),
                ];
                continue;
            }

            $currentFields  = $currentTables[$tableName];
            $previousFields = $previousTables[$tableName];
            $diffs          = [];

            foreach (self::TRACKED_FIELDS as $field) {
                if ($currentFields[$field] !== $previousFields[$field]) {
                    $diffs[$field] = [
                        'old' => $previousFields[$field],
                        'new' => $currentFields[$field],
                    ];
                }
            }

            if (count($diffs) > 0) {
                $changed            = true;
                $totalRowDelta     += abs($currentFields['Rows'] - $previousFields['Rows']);
                $tables[$tableName] = [
                    'status' => 'modified',
                    'fields' => $diffs,
                ];
            } else {
                $tables[$tableName] = [
                    'status' => 'unchanged',
                    'fields' => [],
                ];
            }
        }

        return [
            'changed'       => $changed,
            'totalRowDelta' => $totalRowDelta,
            'tables'        => $tables,
        ];
    }

    /**
     * Build field diffs for new or dropped tables
     *
     * @param ?TableFingerprint $old Previous fingerprint (null for new tables)
     * @param ?TableFingerprint $new Current fingerprint (null for dropped tables)
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function buildFieldDiffs(?array $old, ?array $new): array
    {
        $diffs = [];
        foreach (self::TRACKED_FIELDS as $field) {
            $diffs[$field] = [
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ];
        }
        return $diffs;
    }

    /**
     * Check if plugin version changed compared to a previous snapshot
     *
     * @param self $previous Previous snapshot to compare against
     *
     * @return bool True if version differs
     */
    public function isVersionChanged(self $previous): bool
    {
        return $this->pluginVersion !== $previous->pluginVersion;
    }

    /**
     * Get plugin version
     *
     * @return string
     */
    public function getPluginVersion(): string
    {
        return $this->pluginVersion;
    }

    /**
     * Get tables fingerprint data
     *
     * @return array<string, TableFingerprint>
     */
    public function getTables(): array
    {
        return $this->tables;
    }

    /**
     * Get the database clock time the snapshot was taken at
     *
     * @return ?string Null when the server clock could not be read
     */
    public function getCapturedAt(): ?string
    {
        return $this->capture['captured_at'];
    }

    /**
     * Get the database clock time the server was started at
     *
     * @return ?string Null when the uptime could not be read
     */
    public function getServerStartedAt(): ?string
    {
        return $this->capture['server_started_at'];
    }
}
