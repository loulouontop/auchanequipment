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

    private static function loadDependencyClasses(): void
    {
        $map = [
            'categoryreplacedpart' => 'PluginAuchanequipmentCategoryreplacedpart',
            'ticketreplacedpart'   => 'PluginAuchanequipmentTicketreplacedpart',
        ];
        foreach ($map as $file => $class) {
            if (class_exists($class, false)) {
                continue;
            }
            $path = dirname(__DIR__) . '/inc/' . $file . '.class.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
    }

    /**
     * Create a part from the plugin config form.
     * Uses a direct SQL insert so it works even when CommonDropdown::add is blocked.
     */
    public static function addPartByName(string $name): int
    {
        global $DB;

        self::ensureSchema();
        $name = trim($name);
        $table = self::getTable();
        if ($name === '' || !$DB->tableExists($table)) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => ['name' => $name],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        $ok = $DB->insert($table, [
            'name' => $name,
        ]);
        if ($ok) {
            $id = (int) $DB->insertId();
            if ($id > 0) {
                return $id;
            }
        }

        // Fallback for environments where insert()/insertId() misbehave.
        $escaped = method_exists($DB, 'escape')
            ? $DB->escape($name)
            : addslashes($name);
        $DB->doQuery(
            "INSERT INTO `$table` (`name`) VALUES ('$escaped')"
        );
        $id = (int) $DB->insertId();
        if ($id > 0) {
            return $id;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => ['name' => $name],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        return 0;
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
            return false;
        }

        return (bool) $DB->update(
            self::getTable(),
            ['name' => $name],
            ['id' => $partId]
        );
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

        self::loadDependencyClasses();

        if (class_exists('PluginAuchanequipmentCategoryreplacedpart', false)
            && $DB->tableExists(PluginAuchanequipmentCategoryreplacedpart::getTable())) {
            $DB->delete(PluginAuchanequipmentCategoryreplacedpart::getTable(), [
                'replacedparts_id' => $partId,
            ]);
        }
        if (class_exists('PluginAuchanequipmentTicketreplacedpart', false)
            && $DB->tableExists(PluginAuchanequipmentTicketreplacedpart::getTable())) {
            $DB->delete(PluginAuchanequipmentTicketreplacedpart::getTable(), [
                'replacedparts_id' => $partId,
            ]);
        }

        return (bool) $DB->delete(self::getTable(), ['id' => $partId]);
    }

    public static function ensureSchema(): void
    {
        global $DB;

        self::loadDependencyClasses();

        static $done = false;
        if ($done && $DB->tableExists(self::getTable())) {
            return;
        }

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

        if (class_exists('PluginAuchanequipmentCategoryreplacedpart', false)) {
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
        }

        if (class_exists('PluginAuchanequipmentTicketreplacedpart', false)) {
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

        if ($DB->tableExists($partsTable)) {
            $done = true;
        } elseif (class_exists('PluginAuchanequipmentPluginlog', false)) {
            PluginAuchanequipmentPluginlog::error(
                'Replaced parts ensureSchema could not create table ' . $partsTable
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
