<?php

/**
 * ITIL categories where self-service SN check applies (Phase 2).
 */
class PluginAuchanequipmentSncategory extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_sncategories';
    }

    /**
     * SN check runs only for ITIL categories selected in plugin config.
     */
    public static function shouldValidateForCategory(int $itilcategoriesId): bool
    {
        $monitored = self::getMonitoredCategoryIds();
        if ($monitored === []) {
            return false;
        }
        if ($itilcategoriesId <= 0) {
            return false;
        }
        return self::isMonitored($itilcategoriesId);
    }

    public static function isSnCheckEnabled(): bool
    {
        return self::getMonitoredCategoryIds() !== [];
    }

    public static function isMonitored(int $itilcategoriesId): bool
    {
        if ($itilcategoriesId <= 0) {
            return false;
        }
        global $DB;
        if (!$DB->tableExists(self::getTable())) {
            return false;
        }
        $iter = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => self::getTable(),
            'WHERE' => ['itilcategories_id' => $itilcategoriesId],
        ]);
        foreach ($iter as $row) {
            return ((int) $row['cnt']) > 0;
        }
        return false;
    }

    /** @return int[] */
    public static function getMonitoredCategoryIds(): array
    {
        global $DB;

        $ids = [];
        if (!$DB->tableExists(self::getTable())) {
            return $ids;
        }
        foreach ($DB->request([
            'SELECT' => ['itilcategories_id'],
            'FROM'   => self::getTable(),
        ]) as $row) {
            $ids[] = (int) $row['itilcategories_id'];
        }
        return $ids;
    }

    /** @return array<int, string> id => completename */
    public static function getAllItilCategories(): array
    {
        global $DB;

        $list = [];
        if (!$DB->tableExists('glpi_itilcategories')) {
            return $list;
        }
        foreach ($DB->request([
            'SELECT' => ['id', 'completename', 'name'],
            'FROM'   => 'glpi_itilcategories',
            'ORDER'  => 'completename',
        ]) as $row) {
            $label = trim((string) ($row['completename'] ?? $row['name'] ?? ''));
            if ($label === '') {
                $label = '#' . (int) $row['id'];
            }
            $list[(int) $row['id']] = $label;
        }
        return $list;
    }

    /** @param int[] $categoryIds */
    public static function saveMonitoredCategoryIds(array $categoryIds): void
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), [1 => 1]);

        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        foreach ($categoryIds as $catId) {
            if ($catId > 0) {
                $DB->insert(self::getTable(), [
                    'itilcategories_id' => $catId,
                ]);
            }
        }
    }
}
