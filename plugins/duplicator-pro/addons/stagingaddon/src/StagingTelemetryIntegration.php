<?php

declare(strict_types=1);

namespace Duplicator\Addons\StagingAddon;

use Duplicator\Utils\UsageStatistics\Telemetry\TelemetryEvents;
use Duplicator\Addons\StagingAddon\Models\StagingEntity;

/**
 * Bridges StagingAddon into the core telemetry pipeline.
 *
 * Core has no compile-time view of staging entities; emitting the events here
 * keeps the dependency one-way (staging -> core, never the reverse).
 */
class StagingTelemetryIntegration
{
    /**
     * Register hooks. Called from StagingAddon::init().
     *
     * @return void
     */
    public static function register(): void
    {
        add_action('duplicator_staging_ready', [self::class, 'onStagingReady'], 100, 1);
        add_action('duplicator_staging_failed', [self::class, 'onStagingFailed'], 100, 1);
    }

    /**
     * Emit `staging/created` when a staging site reaches the ready state.
     *
     * @param StagingEntity $entity Newly ready staging entity
     *
     * @return void
     */
    public static function onStagingReady(StagingEntity $entity): void
    {
        TelemetryEvents::track('staging', 'created', [
            'total_active_staging_sites' => self::countActiveStagingSites($entity),
        ]);
    }

    /**
     * Emit `staging/failed` when a staging build transitions to failed.
     *
     * @param StagingEntity $entity Failed staging entity
     *
     * @return void
     */
    public static function onStagingFailed(StagingEntity $entity): void
    {
        TelemetryEvents::track('staging', 'failed', [
            'total_active_staging_sites' => self::countActiveStagingSites($entity),
        ]);
    }

    /**
     * Count staging entities in the ready state. Cheap: the count
     * is bounded by license tier (a handful at most).
     *
     * The hooks fire inside setStatus(), before the caller saves, so the
     * transitioning entity is counted from memory, not from its stored row.
     *
     * @param StagingEntity $current Entity whose status just changed
     *
     * @return int
     */
    private static function countActiveStagingSites(StagingEntity $current): int
    {
        $active   = $current->isReady() ? 1 : 0;
        $entities = StagingEntity::getAll();
        if (!is_array($entities)) {
            return $active;
        }

        foreach ($entities as $entity) {
            if ($entity instanceof StagingEntity && $entity->getId() !== $current->getId() && $entity->isReady()) {
                $active++;
            }
        }
        return $active;
    }
}
