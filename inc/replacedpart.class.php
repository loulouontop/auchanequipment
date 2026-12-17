<?php

/**
 * Replaced parts catalog (manageable dropdown).
 */
class PluginAuchanequipmentReplacedpart extends CommonDropdown
{
    public static $rightname = 'config';

    public static function getTypeName($nb = 0): string
    {
        return _n('Replaced part', 'Replaced parts', $nb, 'auchanequipment');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_replacedparts';
    }

    public static function canCreate(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }

    public static function canUpdate(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }

    public static function canDelete(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }

    public static function canPurge(): bool
    {
        return Session::haveRight(self::$rightname, UPDATE);
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::$rightname, READ);
    }

    /**
     * Default catalog from the client mockup (seeded once when the table is empty).
     *
     * @return list<string>
     */
    public static function getDefaultPartNames(): array
    {
        return [
            'Battery',
            'Display',
            'Keyboard',
            'Touchpad',
            'Power adapter',
            'Fan',
            'Hard drive / SSD',
            'Memory (RAM)',
            'Motherboard',
            'Other',
            'None',
        ];
    }

    /**
     * Insert default parts only when the catalog is empty (deleted defaults stay deleted).
     */
    public static function seedDefaults(): void
    {
        self::ensureSchema();
        if (self::getAllParts() !== []) {
            return;
        }

        foreach (self::getDefaultPartNames() as $name) {
            self::addPartByName($name);
        }
    }

    /**
     * Create a part from the plugin config form.
     */
    public static function addPartByName(string $name): int
    {
        global $DB;

        self::ensureSchema();
        $name = trim($name);
        if ($name === '' || !$DB->tableExists(self::getTable())) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['name' => $name],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        $obj = new self();
        $id = $obj->add(['name' => $name]);

        return $id ? (int) $id : 0;
    }

    /**
     * Rename a part from the plugin config form.
     */
    public static function renamePartById(int $partId, string $name): bool
    {
        global $DB;

        $name = trim($name);
        if ($partId <= 0 || $name === '' || !$DB->tableExists(self::getTable())) {
            return false;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'name' => $name,
                'NOT'  => ['id' => $partId],
            ],
            'LIMIT'  => 1,
        ]) as $row) {
            // Another part already uses this name.
            return false;
        }

        $obj = new self();
        if (!$obj->getFromDB($partId)) {
            return false;
        }

        return (bool) $obj->update([
            'id'   => $partId,
            'name' => $name,
        ]);
    }

    /**
     * Delete a part and its category / ticket links.
     */
    public static function deletePartById(int $partId): bool
    {
        global $DB;

        if ($partId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        if ($DB->tableExists(PluginAuchanequipmentCategoryreplacedpart::getTable())) {
            $DB->delete(PluginAuchanequipmentCategoryreplacedpart::getTable(), [
                'replacedparts_id' => $partId,
            ]);
        }
        if ($DB->tableExists(PluginAuchanequipmentTicketreplacedpart::getTable())) {
            $DB->delete(PluginAuchanequipmentTicketreplacedpart::getTable(), [
                'replacedparts_id' => $partId,
            ]);
        }

        $obj = new self();
        if (!$obj->getFromDB($partId)) {
            return false;
        }

        return (bool) $obj->delete(['id' => $partId], 1);
    }

    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        global $DB;

        $partsTable = self::getTable();
        if (!$DB->tableExists($partsTable)) {
            $DB->doQuery(
                "CREATE TABLE IF NOT EXISTS `$partsTable` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(255) NOT NULL DEFAULT '',
                    `comment` TEXT DEFAULT NULL,
                    `date_creation` TIMESTAMP NULL DEFAULT NULL,
                    `date_mod` TIMESTAMP NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `name` (`name`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }

        $categoryTable = PluginAuchanequipmentCategoryreplacedpart::getTable();
        if (!$DB->tableExists($categoryTable)) {
            $DB->doQuery(
                "CREATE TABLE IF NOT EXISTS `$categoryTable` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `itilcategories_id` INT UNSIGNED NOT NULL DEFAULT 0,
                    `replacedparts_id` INT UNSIGNED NOT NULL DEFAULT 0,
                    `date_creation` TIMESTAMP NULL DEFAULT NULL,
                    `date_mod` TIMESTAMP NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `category_part` (`itilcategories_id`, `replacedparts_id`),
                    KEY `itilcategories_id` (`itilcategories_id`),
                    KEY `replacedparts_id` (`replacedparts_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }

        $ticketTable = PluginAuchanequipmentTicketreplacedpart::getTable();
        if (!$DB->tableExists($ticketTable)) {
            $DB->doQuery(
                "CREATE TABLE IF NOT EXISTS `$ticketTable` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `tickets_id` INT UNSIGNED NOT NULL DEFAULT 0,
                    `replacedparts_id` INT UNSIGNED NOT NULL DEFAULT 0,
                    `date_creation` TIMESTAMP NULL DEFAULT NULL,
                    `date_mod` TIMESTAMP NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `ticket_part` (`tickets_id`, `replacedparts_id`),
                    KEY `tickets_id` (`tickets_id`),
                    KEY `replacedparts_id` (`replacedparts_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
    }

    /**
     * @return array<int, string> id => name
     */
    public static function getAllParts(): array
    {
        global $DB;

        $list = [];
        if (!$DB->tableExists(self::getTable())) {
            return $list;
        }

        foreach ($DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => self::getTable(),
            'ORDER'  => 'name',
        ]) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $name = '#' . (int) $row['id'];
            }
            $list[(int) $row['id']] = $name;
        }

        return $list;
    }
}
