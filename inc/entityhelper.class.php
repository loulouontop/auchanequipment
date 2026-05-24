<?php

/**
 * Resolve which GLPI entity to use for imports when the config UI has no active entity in session.
 */
class PluginAuchanequipmentEntityhelper
{
    /**
     * Entity for FAR CSV import: GLPI active entity from session (including 0), else technician defaults.
     */
    public static function resolveImportEntityId(): int
    {
        if (array_key_exists('glpiactive_entity', $_SESSION)) {
            $sessionEntity = (int) $_SESSION['glpiactive_entity'];
            if (self::userCanUseEntity($sessionEntity)) {
                return $sessionEntity;
            }
        }

        $userDefault = self::getUserDefaultEntityId();
        if ($userDefault >= 0 && self::userCanUseEntity($userDefault)) {
            return $userDefault;
        }

        $active = Session::getActiveEntities();
        if ($active !== []) {
            $ids = array_map(intval(...), array_values($active));
            sort($ids);
            foreach ($ids as $id) {
                if (self::userCanUseEntity($id)) {
                    return $id;
                }
            }
        }

        $profileEntity = self::getFirstProfileEntityId();
        if ($profileEntity >= 0 && self::userCanUseEntity($profileEntity)) {
            return $profileEntity;
        }

        return 0;
    }

    public static function getEntityDisplayName(int $entitiesId): string
    {
        if ($entitiesId < 0) {
            return '';
        }

        $name = (string) Dropdown::getDropdownName('glpi_entities', $entitiesId);
        if ($name !== '' && $name !== '&nbsp;') {
            return $name;
        }

        $entity = new Entity();
        if ($entity->getFromDB($entitiesId)) {
            return (string) ($entity->fields['completename'] ?? $entity->fields['name'] ?? '');
        }

        return '';
    }

    private static function getUserDefaultEntityId(): int
    {
        $userId = Session::getLoginUserID();
        if ($userId <= 0) {
            return -1;
        }

        $user = new User();
        if (!$user->getFromDB($userId)) {
            return -1;
        }

        return (int) ($user->fields['entities_id'] ?? -1);
    }

    private static function getFirstProfileEntityId(): int
    {
        $profileEntities = $_SESSION['glpiactiveprofile']['entities'] ?? [];
        if (!is_array($profileEntities) || $profileEntities === []) {
            return -1;
        }

        $first = reset($profileEntities);
        if (is_array($first)) {
            return (int) ($first['id'] ?? -1);
        }

        return (int) $first;
    }

    private static function userCanUseEntity(int $entityId): bool
    {
        if ($entityId < 0) {
            return false;
        }

        if (method_exists('Session', 'haveAccessToEntity')) {
            return Session::haveAccessToEntity($entityId);
        }

        return true;
    }
}
