<?php

/**
 * Central registry for native and GLPI custom asset types (GLPI 11 Asset Definitions).
 */
class PluginAuchanequipmentAssetregistry
{
    /**
     * @return list<string>
     */
    public static function getSupportedItemtypes(): array
    {
        return array_keys(self::getAssetDefinitions());
    }

    public static function isSupportedItemtype(string $itemtype): bool
    {
        return self::resolveItemtype($itemtype) !== null;
    }

    public static function resolveItemtype(string $itemtype): ?string
    {
        $itemtype = trim($itemtype);
        if ($itemtype === '') {
            return null;
        }

        $definitions = self::getAssetDefinitions();
        if (isset($definitions[$itemtype])) {
            return $itemtype;
        }

        foreach ($definitions as $key => $def) {
            if ($itemtype === $key) {
                return $key;
            }

            $class = (string) ($def['itemtype'] ?? '');
            if ($class !== '' && ($itemtype === $class || $itemtype === self::shortClassName($class))) {
                return $key;
            }

            if ($class !== '' && class_exists($class)) {
                try {
                    $resolvedType = $class::getType();
                    if ($itemtype === $resolvedType || $itemtype === self::shortClassName($resolvedType)) {
                        return $key;
                    }
                } catch (Throwable $e) {
                    continue;
                }
            }

            $systemName = (string) ($def['system_name'] ?? '');
            if ($systemName !== '' && strcasecmp($itemtype, $systemName) === 0) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function getAssetDefinitions(): array
    {
        return array_merge(
            self::getNativeAssetDefinitions(),
            self::getCustomAssetDefinitions()
        );
    }

    /**
     * @return list<string>
     */
    private static function getCommonFields(): array
    {
        return [
            'name',
            'states_id',
            'locations_id',
            'manufacturers_id',
            'users_id_tech',
            'groups_id_tech',
            'contact_num',
            'serial',
            'contact',
            'otherserial',
            'users_id',
            'groups_id',
            'uuid',
            'comment',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function getNativeAssetDefinitions(): array
    {
        $commonFields = self::getCommonFields();

        return [
            'Computer' => [
                'itemtype'     => 'Computer',
                'field_prefix' => 'computer',
                'model_column' => 'computermodels_id',
                'type_column'  => 'computertypes_id',
                'model_class'  => 'ComputerModel',
                'type_class'   => 'ComputerType',
                'table'        => 'glpi_computers',
                'fields'       => array_merge($commonFields, [
                    'computertypes_id',
                    'computermodels_id',
                    'networks_id',
                    'autoupdatesystems_id',
                ]),
                'extra_fields' => ['networks_id', 'autoupdatesystems_id'],
                'is_custom'    => false,
            ],
            'Monitor' => [
                'itemtype'     => 'Monitor',
                'field_prefix' => 'monitor',
                'model_column' => 'monitormodels_id',
                'type_column'  => 'monitortypes_id',
                'model_class'  => 'MonitorModel',
                'type_class'   => 'MonitorType',
                'table'        => 'glpi_monitors',
                'fields'       => array_merge($commonFields, ['monitortypes_id', 'monitormodels_id']),
                'extra_fields' => [],
                'is_custom'    => false,
            ],
            'Printer' => [
                'itemtype'     => 'Printer',
                'field_prefix' => 'printer',
                'model_column' => 'printermodels_id',
                'type_column'  => 'printertypes_id',
                'model_class'  => 'PrinterModel',
                'type_class'   => 'PrinterType',
                'table'        => 'glpi_printers',
                'fields'       => array_merge($commonFields, ['printertypes_id', 'printermodels_id']),
                'extra_fields' => [],
                'is_custom'    => false,
            ],
            'Phone' => [
                'itemtype'     => 'Phone',
                'field_prefix' => 'phone',
                'model_column' => 'phonemodels_id',
                'type_column'  => 'phonetypes_id',
                'model_class'  => 'PhoneModel',
                'type_class'   => 'PhoneType',
                'table'        => 'glpi_phones',
                'fields'       => array_merge($commonFields, ['phonetypes_id', 'phonemodels_id']),
                'extra_fields' => [],
                'is_custom'    => false,
            ],
            'NetworkEquipment' => [
                'itemtype'     => 'NetworkEquipment',
                'field_prefix' => 'networkequipment',
                'model_column' => 'networkequipmentmodels_id',
                'type_column'  => 'networkequipmenttypes_id',
                'model_class'  => 'NetworkEquipmentModel',
                'type_class'   => 'NetworkEquipmentType',
                'table'        => 'glpi_networkequipments',
                'fields'       => array_merge($commonFields, [
                    'networkequipmenttypes_id',
                    'networkequipmentmodels_id',
                ]),
                'extra_fields' => [],
                'is_custom'    => false,
            ],
            'Peripheral' => [
                'itemtype'     => 'Peripheral',
                'field_prefix' => 'peripheral',
                'model_column' => 'peripheralmodels_id',
                'type_column'  => 'peripheraltypes_id',
                'model_class'  => 'PeripheralModel',
                'type_class'   => 'PeripheralType',
                'table'        => 'glpi_peripherals',
                'fields'       => array_merge($commonFields, ['peripheraltypes_id', 'peripheralmodels_id']),
                'extra_fields' => [],
                'is_custom'    => false,
            ],
        ];
    }

    /**
     * GLPI boots custom asset definitions after plugin init; load them on demand here.
     */
    private static function ensureCustomAssetsBooted(): bool
    {
        if (!class_exists(\Glpi\Asset\AssetDefinitionManager::class)) {
            return false;
        }

        global $DB;
        if (!isset($DB)) {
            return false;
        }

        $definitionClass = \Glpi\Asset\AssetDefinition::class;
        if (!class_exists($definitionClass) || !$DB->tableExists($definitionClass::getTable())) {
            return false;
        }

        $manager = \Glpi\Asset\AssetDefinitionManager::getInstance();
        if ($manager->getDefinitions() !== []) {
            return true;
        }

        try {
            $manager->bootDefinitions();
        } catch (Throwable $e) {
            if (class_exists('PluginAuchanequipmentPluginlog', false)) {
                PluginAuchanequipmentPluginlog::error(
                    'Could not boot GLPI custom asset definitions: ' . $e->getMessage()
                );
            }

            return false;
        }

        return true;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function getCustomAssetDefinitions(): array
    {
        if (!self::ensureCustomAssetsBooted()) {
            return [];
        }

        $definitions = [];

        try {
            $manager = \Glpi\Asset\AssetDefinitionManager::getInstance();
            foreach ($manager->getDefinitions(true) as $definition) {
                if (!($definition instanceof \Glpi\Asset\AssetDefinition)) {
                    continue;
                }

                $built = self::buildCustomAssetDefinition($definition);
                if ($built === null) {
                    continue;
                }

                $definitions[$built['registry_key']] = $built;
            }
        } catch (Throwable $e) {
            if (class_exists('PluginAuchanequipmentPluginlog', false)) {
                PluginAuchanequipmentPluginlog::error(
                    'Custom asset discovery failed: ' . $e->getMessage()
                );
            }
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function buildCustomAssetDefinition(\Glpi\Asset\AssetDefinition $definition): ?array
    {
        $assetClass = $definition->getCustomObjectClassName();
        if (!class_exists($assetClass)) {
            return null;
        }

        try {
            $registryKey = $assetClass::getType();
            $typeInstance = $definition->getAssetTypeClassInstance();
            $modelInstance = $definition->getAssetModelClassInstance();
            $typeColumn = $typeInstance::getForeignKeyField();
            $modelColumn = $modelInstance::getForeignKeyField();
            $modelClass = $definition->getAssetModelClassName();
            $typeClass = $definition->getAssetTypeClassName();
            $systemName = strtolower((string) ($definition->fields['system_name'] ?? ''));
            $fieldPrefix = $systemName !== '' ? $systemName : strtolower(self::shortClassName($registryKey));

            $fields = array_merge(self::getCommonFields(), [$typeColumn, $modelColumn]);
            $extraFields = [];
            $allFields = $definition->getAllFields();

            if (array_key_exists('autoupdatesystems_id', $allFields)) {
                $fields[] = 'autoupdatesystems_id';
                $extraFields[] = 'autoupdatesystems_id';
            }
            if (array_key_exists('networks_id', $allFields)) {
                $fields[] = 'networks_id';
                $extraFields[] = 'networks_id';
            }

            return [
                'registry_key'       => $registryKey,
                'itemtype'           => $assetClass,
                'system_name'        => (string) ($definition->fields['system_name'] ?? ''),
                'definition_id'      => (int) ($definition->fields['id'] ?? 0),
                'field_prefix'       => $fieldPrefix,
                'model_column'       => $modelColumn,
                'type_column'        => $typeColumn,
                'model_class'        => $modelClass,
                'type_class'         => $typeClass,
                'table'              => $assetClass::getTable(),
                'definition_fk'      => $definition::getForeignKeyField(),
                'fields'             => array_values(array_unique($fields)),
                'extra_fields'       => $extraFields,
                'is_custom'          => true,
                'rightname'          => $definition->getCustomObjectRightname(),
                'label'              => (string) ($definition->fields['label'] ?? $registryKey),
            ];
        } catch (Throwable $e) {
            if (class_exists('PluginAuchanequipmentPluginlog', false)) {
                PluginAuchanequipmentPluginlog::warning(
                    sprintf(
                        'Skipped custom asset "%s": %s',
                        (string) ($definition->fields['system_name'] ?? '?'),
                        $e->getMessage()
                    )
                );
            }

            return null;
        }
    }

    private static function shortClassName(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }
}
