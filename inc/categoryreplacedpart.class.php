<?php

/**
 * Maps ITIL categories to available replaced parts.
 */
class PluginAuchanequipmentCategoryreplacedpart extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_categoryreplacedparts';
    }

    /**
     * @return int[]
     */
    public static function getPartIdsForCategory(int $itilcategoriesId): array
    {
        global $DB;

        if ($itilcategoriesId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $ids = [];
        foreach ($DB->request([
            'SELECT' => ['replacedparts_id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['itilcategories_id' => $itilcategoriesId],
        ]) as $row) {
            $id = (int) ($row['replacedparts_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array<int, int[]> categoryId => partIds
     */
    public static function getPartsByCategoryMap(): array
    {
        global $DB;

        $map = [];
        if (!$DB->tableExists(self::getTable())) {
            return $map;
        }

        foreach ($DB->request([
            'SELECT' => ['itilcategories_id', 'replacedparts_id'],
            'FROM'   => self::getTable(),
        ]) as $row) {
            $catId = (int) ($row['itilcategories_id'] ?? 0);
            $partId = (int) ($row['replacedparts_id'] ?? 0);
            if ($catId <= 0 || $partId <= 0) {
                continue;
            }
            if (!isset($map[$catId])) {
                $map[$catId] = [];
            }
            $map[$catId][] = $partId;
        }

        foreach ($map as $catId => $ids) {
            $map[$catId] = array_values(array_unique($ids));
        }

        return $map;
    }

    /**
     * @return array<int, string> partId => name for the category
     */
    public static function getPartsForCategory(int $itilcategoriesId): array
    {
        $allowedIds = self::getPartIdsForCategory($itilcategoriesId);
        if ($allowedIds === []) {
            return [];
        }

        $all = PluginAuchanequipmentReplacedpart::getAllParts();
        $parts = [];
        foreach ($allowedIds as $id) {
            if (isset($all[$id])) {
                $parts[$id] = $all[$id];
            }
        }

        asort($parts, SORT_NATURAL | SORT_FLAG_CASE);

        return $parts;
    }

    /**
     * Replace all part mappings for one category.
     *
     * @param int[] $partIds
     */
    public static function savePartsForCategory(int $itilcategoriesId, array $partIds): void
    {
        global $DB;

        if ($itilcategoriesId <= 0 || !$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), ['itilcategories_id' => $itilcategoriesId]);

        $partIds = array_values(array_unique(array_filter(array_map('intval', $partIds))));
        $validParts = PluginAuchanequipmentReplacedpart::getAllParts();
        foreach ($partIds as $partId) {
            if ($partId > 0 && isset($validParts[$partId])) {
                $DB->insert(self::getTable(), [
                    'itilcategories_id' => $itilcategoriesId,
                    'replacedparts_id'  => $partId,
                ]);
            }
        }
    }

    /**
     * @return array<int, int[]> categoryId => selected part ids (for config form)
     */
    public static function getMappingsForForm(): array
    {
        return self::getPartsByCategoryMap();
    }
}
