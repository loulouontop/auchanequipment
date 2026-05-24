<?php

/**
 * ITIL category → manager (GLPI user) for email notifications.
 */
class PluginAuchanequipmentCategorymanager extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_categorymanagers';
    }

    public static function getManagerUserIdForCategory(int $itilcategoriesId): int
    {
        if ($itilcategoriesId <= 0) {
            return 0;
        }

        global $DB;
        if (!$DB->tableExists(self::getTable())) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['users_id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['itilcategories_id' => $itilcategoriesId],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['users_id'] ?? 0);
        }

        return 0;
    }

    /**
     * @return array<int, int> categoryId => usersId
     */
    public static function getAllMappings(): array
    {
        global $DB;

        $map = [];
        if (!$DB->tableExists(self::getTable())) {
            return $map;
        }

        foreach ($DB->request([
            'SELECT' => ['itilcategories_id', 'users_id'],
            'FROM'   => self::getTable(),
            'ORDER'  => 'itilcategories_id',
        ]) as $row) {
            $catId = (int) ($row['itilcategories_id'] ?? 0);
            $userId = (int) ($row['users_id'] ?? 0);
            if ($catId > 0 && $userId > 0) {
                $map[$catId] = $userId;
            }
        }

        return $map;
    }

    /**
     * @return array<int, string> userId => display name
     */
    public static function getActiveUsersWithEmail(): array
    {
        global $DB;

        $users = [];
        if (!$DB->tableExists('glpi_users')) {
            return $users;
        }

        $criteria = [
            'SELECT' => ['glpi_users.id', 'glpi_useremails.email'],
            'FROM'   => 'glpi_users',
            'WHERE'  => [
                'glpi_users.is_active'  => 1,
                'glpi_users.is_deleted' => 0,
                'glpi_useremails.is_default' => 1,
                'NOT' => ['glpi_useremails.email' => ''],
            ],
            'ORDER'  => ['glpi_users.realname', 'glpi_users.name'],
        ];
        if ($DB->tableExists('glpi_useremails')) {
            $criteria['INNER JOIN'] = [
                'glpi_useremails' => [
                    'ON' => [
                        'glpi_users'      => 'id',
                        'glpi_useremails' => 'users_id',
                    ],
                ],
            ];
        } else {
            $criteria = [
                'SELECT' => ['id', 'email'],
                'FROM'   => 'glpi_users',
                'WHERE'  => [
                    'is_active'  => 1,
                    'is_deleted' => 0,
                    'NOT'        => ['email' => ''],
                ],
                'ORDER'  => 'realname, name',
            ];
        }

        foreach ($DB->request($criteria) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $email = trim((string) ($row['email'] ?? ''));
            if ($email === '') {
                $user = new User();
                if ($user->getFromDB($id)) {
                    $email = trim((string) $user->getDefaultEmail());
                }
            }
            if ($email === '') {
                continue;
            }
            $users[$id] = getUserName($id) . ' (' . $email . ')';
        }

        return $users;
    }

    /**
     * @param array<int, array{itilcategories_id?: int|string, users_id?: int|string}> $rows
     */
    public static function saveMappingsFromPost(array $rows): void
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), [1 => 1]);

        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $catId  = (int) ($row['itilcategories_id'] ?? 0);
            $userId = (int) ($row['users_id'] ?? 0);
            if ($catId <= 0 || $userId <= 0 || isset($seen[$catId])) {
                continue;
            }
            $seen[$catId] = true;
            $DB->insert(self::getTable(), [
                'itilcategories_id' => $catId,
                'users_id'          => $userId,
            ]);
        }
    }

    /**
     * @return array<int, array{itilcategories_id: int, users_id: int}>
     */
    public static function getMappingsForForm(): array
    {
        $rows = [];
        foreach (self::getAllMappings() as $catId => $userId) {
            $rows[] = [
                'itilcategories_id' => $catId,
                'users_id'          => $userId,
            ];
        }
        if ($rows === []) {
            $rows[] = [
                'itilcategories_id' => 0,
                'users_id'          => 0,
            ];
        }

        return $rows;
    }
}
