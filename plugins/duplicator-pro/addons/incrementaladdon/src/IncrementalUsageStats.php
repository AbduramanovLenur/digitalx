<?php

/**
 * Incremental backup usage statistics
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon;

/**
 * Contributes incremental backup filter settings and size-limit skips to the telemetry snapshot.
 *
 * Reads current configuration at report time; the size-limit counters are the only state it keeps.
 */
class IncrementalUsageStats
{
    /** @var string WP option holding the size-limit skip counters (dupli_opt_ prefix: removed on uninstall) */
    const SIZE_LIMIT_STATS_OPTION = 'dupli_opt_incremental_size_limit_stats';

    /**
     * Register hooks
     *
     * @return void
     */
    public static function register(): void
    {
        add_filter('duplicator_telemetry_snapshot', [self::class, 'addTelemetryData']);
    }

    /**
     * Count a run skipped because the site is over the incremental size limit.
     *
     * Kept apart from the notice data, so dismissing the notice keeps the counters.
     *
     * @param int $siteSize Size of the site in bytes
     *
     * @return void
     */
    public static function recordSizeLimitHit(int $siteSize): void
    {
        $stats = self::getSizeLimitStats();
        update_option(
            self::SIZE_LIMIT_STATS_OPTION,
            [
                'hits'      => $stats['hits'] + 1,
                'lastBytes' => $siteSize,
            ],
            false
        );
    }

    /**
     * Add incremental-backup configuration to telemetry.
     *
     * @param array<string, mixed> $data Current snapshot
     *
     * @return array<string, mixed>
     */
    public static function addTelemetryData(array $data): array
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $tables    = IncrementalStateManager::getUserUnwatchedTables() ?? [];
        $prefix    = $wpdb->prefix;
        $prefixLen = strlen($prefix);

        // Strip table prefix for privacy
        $strippedTables = array_map(function (string $table) use ($prefix, $prefixLen): string {
            if (strpos($table, $prefix) === 0) {
                return substr($table, $prefixLen);
            }
            return $table;
        }, $tables);

        $sizeLimitStats = self::getSizeLimitStats();

        $data['incremental_unwatched_tables_count'] = count($tables);
        $data['incremental_unwatched_tables']       = json_encode($strippedTables);
        $data['incremental_unwatched_paths_count']  = count(IncrementalStateManager::getUnwatchedPaths());
        $data['incremental_size_limit_hits']        = $sizeLimitStats['hits'];
        $data['incremental_size_limit_last_bytes']  = $sizeLimitStats['lastBytes'];

        return $data;
    }

    /**
     * The size-limit skip counters
     *
     * @return array{hits:int,lastBytes:int}
     */
    private static function getSizeLimitStats(): array
    {
        $stats = (array) get_option(self::SIZE_LIMIT_STATS_OPTION, []);

        return [
            'hits'      => (int) ($stats['hits'] ?? 0),
            'lastBytes' => (int) ($stats['lastBytes'] ?? 0),
        ];
    }
}
