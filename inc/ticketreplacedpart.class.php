<?php

/**
 * Selected replaced parts for a ticket intervention.
 */
class PluginAuchanequipmentTicketreplacedpart extends CommonDBTM
{
    public static $rightname = 'ticket';

    public const FIELD_NAME = 'auchan_replaced_parts';
    public const PRESENT_FIELD_NAME = 'auchan_replaced_parts_present';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_ticketreplacedparts';
    }

    /**
     * @return int[]
     */
    public static function getPartIdsForTicket(int $ticketsId): array
    {
        global $DB;

        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $ids = [];
        foreach ($DB->request([
            'SELECT' => ['replacedparts_id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['tickets_id' => $ticketsId],
        ]) as $row) {
            $id = (int) ($row['replacedparts_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function deleteForTicket(int $ticketsId): void
    {
        global $DB;

        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), ['tickets_id' => $ticketsId]);
    }

    /**
     * @param array<string, mixed> $post
     * @return int[]|null null when the field was not submitted
     */
    public static function extractPartIdsFromPost(array $post): ?array
    {
        if (!array_key_exists(self::PRESENT_FIELD_NAME, $post)
            && !array_key_exists(self::FIELD_NAME, $post)
            && !array_key_exists(self::FIELD_NAME . '[]', $post)) {
            return null;
        }

        $raw = $post[self::FIELD_NAME] ?? $post[self::FIELD_NAME . '[]'] ?? [];
        if (!is_array($raw)) {
            $raw = trim((string) $raw) === '' ? [] : preg_split('/\s*,\s*/', (string) $raw);
        }

        $ids = [];
        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Persist selected parts, keeping only those allowed for the ticket category.
     *
     * @param int[] $partIds
     * @return int[] saved part ids
     */
    public static function saveForTicket(int $ticketsId, array $partIds, int $itilcategoriesId = 0): array
    {
        global $DB;

        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $partIds = array_values(array_unique(array_filter(array_map('intval', $partIds))));
        if ($itilcategoriesId > 0) {
            $allowed = PluginAuchanequipmentCategoryreplacedpart::getPartIdsForCategory($itilcategoriesId);
            $allowedSet = array_fill_keys($allowed, true);
            $partIds = array_values(array_filter(
                $partIds,
                static fn(int $id): bool => isset($allowedSet[$id])
            ));
        }

        $validParts = PluginAuchanequipmentReplacedpart::getAllParts();
        $partIds = array_values(array_filter(
            $partIds,
            static fn(int $id): bool => isset($validParts[$id])
        ));

        self::deleteForTicket($ticketsId);
        foreach ($partIds as $partId) {
            $DB->insert(self::getTable(), [
                'tickets_id'       => $ticketsId,
                'replacedparts_id' => $partId,
            ]);
        }

        return $partIds;
    }
}
