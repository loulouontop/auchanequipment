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
     * Default catalog from the client mockup.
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
     * Insert default parts when the catalog is empty (deleted catalogs stay empty only if
     * the admin removed every part after the initial seed; a fresh/empty table is filled).
     *
     * @return array{table_exists: bool, before: int, after: int, inserted: int, error: string}
     */
    public static function seedDefaults(): array
    {
        return self::loadDefaultParts();
    }

    /**
     * Fill an empty catalog with the default part names.
     *
     * @return array{table_exists: bool, before: int, after: int, inserted: int, error: string}
     */
    public static function loadDefaultParts(): array
    {
        global $DB;

        $result = [
            'table_exists' => false,
            'before'       => 0,
            'after'        => 0,
            'inserted'     => 0,
            'error'        => '',
        ];

        self::ensureSchema(false);
        $table = self::getTable();
        $result['table_exists'] = $DB->tableExists($table);
        if (!$result['table_exists']) {
            $result['error'] = 'table_missing';
            if (class_exists('PluginAuchanequipmentPluginlog', false)) {
                PluginAuchanequipmentPluginlog::error(
                    'Replaced parts seed failed: table ' . $table . ' is missing after ensureSchema()'
                );
            }

            return $result;
        }

        $existing = self::getAllParts();
        $result['before'] = count($existing);
        // Only auto-fill an empty catalog so intentionally deleted parts stay deleted.
        if ($existing !== []) {
            $result['after'] = $result['before'];

            return $result;
        }

        foreach (self::getDefaultPartNames() as $name) {
            $id = self::addPartByName($name);
            if ($id > 0) {
                $result['inserted']++;
            } else {
                $result['error'] = 'insert_failed:' . $name;
                if (class_exists('PluginAuchanequipmentPluginlog', false)) {
                    PluginAuchanequipmentPluginlog::error(
                        'Replaced parts seed insert failed for "' . $name . '"'
                    );
                }
            }
        }

        $result['after'] = count(self::getAllParts());

        return $result;
    }

    /**
     * Create a part from the plugin config form / seed.
     * Uses a direct SQL insert so it works even when CommonDropdown::add is blocked.
     */
    public static function addPartByName(string $name): int
    {
        global $DB;

        self::ensureSchema(false);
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

        // Prefer the same minimal insert shape as other plugin seeds.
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

    /**
     * @param bool $seedIfEmpty When true (default), fill defaults right after the table exists if empty.
     */
    public static function ensureSchema(bool $seedIfEmpty = true): void
    {
        global $DB;

        self::loadDependencyClasses();

        static $done = false;
        if ($done && $DB->tableExists(self::getTable())) {
            if ($seedIfEmpty) {
                self::loadDefaultParts();
            }

            return;
        }

        $partsTable = self::getTable();
        $createdNow = false;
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
            $createdNow = $DB->tableExists($partsTable);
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
            if ($seedIfEmpty) {
                self::loadDefaultParts();
            }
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
