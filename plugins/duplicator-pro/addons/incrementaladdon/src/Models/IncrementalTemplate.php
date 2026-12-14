<?php

/**
 * Incremental Template for incremental backups
 */

declare(strict_types=1);

namespace Duplicator\Addons\IncrementalAddon\Models;

use Duplicator\Libs\Snap\SnapWP;
use Duplicator\Models\TemplateEntity;
use Duplicator\Package\Create\BuildComponents;

/**
 * Incremental Template for incremental backups
 * This class extends the TemplateEntity class and is used for incremental backup templates
 */
class IncrementalTemplate extends TemplateEntity
{
    /** @var string Settings checkbox that leaves the non-WordPress root files out of the backup */
    const INPUT_EXCLUDE_OTHER = '_exclude_other';

    /**
     * Entity type
     *
     * @return string
     */
    public static function getType(): string
    {
        return 'IncrementalTemplate';
    }

    /**
     * Constructor for IncrementalTemplate
     */
    public function __construct()
    {
        parent::__construct();
        $this->name = self::defaultName();
        $this->enforceIncrementalRules();
    }

    /**
     * The values of the incremental settings form: the template fields plus the root files switch
     *
     * @param array<string,mixed> $input Form input
     *
     * @return array<string,mixed>
     */
    protected function getFormValues(array $input): array
    {
        $values               = parent::getFormValues($input);
        $values['components'] = self::getSiteComponents(isset($input[self::INPUT_EXCLUDE_OTHER]));
        return $values;
    }

    /**
     * Set the passed values with the template rules and the incremental ones: a blank name takes the default name
     * and the template is held to what incremental backups support
     *
     * @param array<string,mixed> $values Values by field name
     *
     * @return void
     */
    protected function setFromArray(array $values): void
    {
        if (array_key_exists('name', $values) && trim((string) $values['name']) === '') {
            $values['name'] = self::defaultName();
        }
        parent::setFromArray($values);
        $this->enforceIncrementalRules();
    }

    /**
     * Whether the non-WordPress files in the root directory are left out of the backup
     *
     * @return bool
     */
    public function isOtherExcluded(): bool
    {
        return !in_array(BuildComponents::COMP_OTHER, $this->components, true);
    }

    /**
     * Hold the template to what incremental backups support: the whole site, where only
     * the non-WordPress root files can be left out, filters that are always active and
     * WordPress core tables that are never excluded
     *
     * @return bool Whether anything had to change
     */
    public function enforceIncrementalRules(): bool
    {
        $components = self::getSiteComponents($this->isOtherExcluded());
        $changed    = ($components !== $this->components || !$this->archive_filter_on || !$this->database_filter_on);

        $this->components         = $components;
        $this->archive_filter_on  = true;
        $this->database_filter_on = true;

        return $this->keepCoreTables() || $changed;
    }

    /**
     * Whether a table may be excluded from incremental backups.
     *
     * WordPress core tables can only be unwatched, except those of a deleted subsite.
     *
     * @param string $table   Table name
     * @param string $prefix  WordPress table prefix
     * @param int[]  $siteIds Ids of the existing sites
     *
     * @return bool
     */
    public static function isExcludableTable(string $table, string $prefix, array $siteIds): bool
    {
        $info = SnapWP::getTableInfoByName($table, $prefix);

        return !$info['isCore'] || ($info['subsiteId'] > 1 && !in_array($info['subsiteId'], $siteIds));
    }

    /**
     * Drop the WordPress core tables from the excluded tables, they go back to being backed up
     *
     * @return bool Whether any table was dropped
     */
    private function keepCoreTables(): bool
    {
        global $wpdb;

        $tables = $this->getDatabaseFilterTablesList();
        if (count($tables) === 0) {
            return false;
        }

        $prefix  = (string) $wpdb->prefix;
        $siteIds = SnapWP::getSitesIds();
        $kept    = array_values(array_filter(
            $tables,
            static fn(string $table): bool => self::isExcludableTable($table, $prefix, $siteIds)
        ));

        if (count($kept) === count($tables)) {
            return false;
        }

        $this->database_filter_tables = implode(',', $kept);

        return true;
    }

    /**
     * The whole site, optionally without the non-WordPress root files
     *
     * @param bool $excludeOther Whether to leave the non-WordPress root files out
     *
     * @return string[]
     */
    private static function getSiteComponents(bool $excludeOther): array
    {
        if (!$excludeOther) {
            return BuildComponents::COMPONENTS_DEFAULT;
        }

        return array_values(array_diff(BuildComponents::COMPONENTS_DEFAULT, [BuildComponents::COMP_OTHER]));
    }

    /**
     * Tables named by the template's database filter
     *
     * @return string[]
     */
    public function getDatabaseFilterTablesList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->database_filter_tables))));
    }

    /**
     * Name given to the template when none is submitted
     *
     * @return string
     */
    private static function defaultName(): string
    {
        return __('Incremental Backup Template', 'duplicator-pro');
    }
}
