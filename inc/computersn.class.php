<?php

/**
 * Serial number lookup against all supported GLPI asset types (native + custom).
 */
class PluginAuchanequipmentComputersn
{
    public static function getNotFoundMessage(): string
    {
        return __(
            'The serial number (SN) does not exist in our database. If you are sure it is correct, please open a ticket to request adding the equipment to the database, using the category "Add equipment to Solaris". After the IT team confirms and adds the equipment to the database, you will be able to open a ticket for the defect encountered.',
            'auchanequipment'
        );
    }

    public static function getFollowupMarker(): string
    {
        return __('--- Associated equipment ---', 'auchanequipment');
    }

    public static function findAssetBySerial(string $serial, int $entityId): ?CommonDBTM
    {
        $serial = trim($serial);
        if ($serial === '') {
            return null;
        }

        foreach (PluginAuchanequipmentAssetregistry::getAssetDefinitions() as $def) {
            $asset = self::findSerialInDefinition($serial, $entityId, $def);
            if ($asset !== null) {
                return $asset;
            }
        }

        return null;
    }

    /** @deprecated Use findAssetBySerial() */
    public static function findComputerBySerial(string $serial, int $entityId): ?Computer
    {
        $asset = self::findAssetBySerial($serial, $entityId);

        return $asset instanceof Computer ? $asset : null;
    }

    /**
     * @param array<string, mixed> $def
     */
    private static function findSerialInDefinition(string $serial, int $entityId, array $def): ?CommonDBTM
    {
        global $DB;

        $table = (string) ($def['table'] ?? '');
        $itemtype = (string) ($def['itemtype'] ?? '');
        if ($table === '' || $itemtype === '' || !$DB->tableExists($table) || !class_exists($itemtype)) {
            return null;
        }

        $where = [
            'serial'     => $serial,
            'is_deleted' => 0,
        ];

        if (!empty($def['is_custom']) && !empty($def['definition_fk']) && !empty($def['definition_id'])) {
            $where[(string) $def['definition_fk']] = (int) $def['definition_id'];
        }

        $entityIds = self::getEntityScope($entityId);
        if ($entityIds !== []) {
            $where['entities_id'] = $entityIds;
        }

        foreach ($DB->request([
            'FROM'  => $table,
            'WHERE' => $where,
            'LIMIT' => 1,
        ]) as $row) {
            $asset = new $itemtype();
            if ($asset->getFromDB((int) ($row['id'] ?? 0))) {
                return $asset;
            }
        }

        return null;
    }

    /**
     * Data for helpdesk autofill and feedback panel.
     *
     * @return array<string, mixed>
     */
    public static function buildAutofillPayload(CommonDBTM $asset): array
    {
        $itemtype = $asset::getType();
        $itemsId  = (int) $asset->getID();
        $def      = PluginAuchanequipmentFarcsvconfig::getAssetDefinition($itemtype) ?? [];

        $modelColumn = (string) ($def['model_column'] ?? '');
        $typeColumn  = (string) ($def['type_column'] ?? '');

        $locationId = (int) ($asset->fields['locations_id'] ?? 0);
        $modelId    = $modelColumn !== '' ? (int) ($asset->fields[$modelColumn] ?? 0) : 0;
        $typeId     = $typeColumn !== '' ? (int) ($asset->fields[$typeColumn] ?? 0) : 0;

        $positionLabel   = '';
        $acquisitionDate = '';
        $warrantyExpiry  = '';

        if ($itemsId > 0) {
            $extra = PluginAuchanequipmentComputerfield::getForAsset($itemtype, $itemsId);
            if ($extra !== []) {
                $positionId = (int) ($extra['position_id'] ?? 0);
                if ($positionId > 0) {
                    $positionLabel = Dropdown::getDropdownName(
                        PluginAuchanequipmentPosition::getTable(),
                        $positionId
                    );
                }
                $acquisitionDate = (string) ($extra['acquisition_date'] ?? '');
                $warrantyExpiry  = (string) ($extra['warranty_expiry_date'] ?? '');
            }
        }

        $serial         = (string) ($asset->fields['serial'] ?? '');
        $name           = (string) ($asset->fields['name'] ?? '');
        $title          = $name !== '' ? $name : $serial;
        $manufacturerId = (int) ($asset->fields['manufacturers_id'] ?? 0);
        $stateId        = (int) ($asset->fields['states_id'] ?? 0);
        $userId         = (int) ($asset->fields['users_id'] ?? 0);
        $comment        = trim(strip_tags((string) ($asset->fields['comment'] ?? '')));

        $assetTypeLabel = class_exists($itemtype) && method_exists($itemtype, 'getTypeName')
            ? (string) $itemtype::getTypeName(1)
            : (string) ($def['label'] ?? $itemtype);

        return [
            'itemtype'          => $itemtype,
            'items_id'          => $itemsId,
            'computers_id'      => $itemsId,
            'serial'            => $serial,
            'name'              => $name,
            'asset_type'        => $assetTypeLabel,
            'locations_id'      => $locationId > 0 ? $locationId : null,
            'location'          => $locationId > 0
                ? (string) Dropdown::getDropdownName('glpi_locations', $locationId)
                : '',
            'model'             => self::dropdownLabelForField($modelColumn, $modelId, $def),
            'type'              => self::dropdownLabelForField($typeColumn, $typeId, $def),
            'manufacturer'      => $manufacturerId > 0
                ? (string) Dropdown::getDropdownName('glpi_manufacturers', $manufacturerId)
                : '',
            'state'             => $stateId > 0
                ? (string) Dropdown::getDropdownName('glpi_states', $stateId)
                : '',
            'user'              => $userId > 0 ? getUserName($userId) : '',
            'comment'           => $comment,
            'position'          => $positionLabel,
            'acquisition_date'  => $acquisitionDate,
            'warranty_expiry'   => $warrantyExpiry,
            'autofill'          => [
                'locations_id' => $locationId > 0 ? $locationId : '',
                'name'         => sprintf(
                    __('Problem - %1$s (%2$s)', 'auchanequipment'),
                    $title,
                    $serial
                ),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $def
     */
    private static function dropdownLabelForField(string $column, int $id, array $def): string
    {
        if ($id <= 0 || $column === '') {
            return '';
        }

        $class = '';
        if ($column === (string) ($def['model_column'] ?? '')) {
            $class = (string) ($def['model_class'] ?? '');
        } elseif ($column === (string) ($def['type_column'] ?? '')) {
            $class = (string) ($def['type_class'] ?? '');
        }

        if ($class !== '' && class_exists($class)) {
            return (string) Dropdown::getDropdownName($class::getTable(), $id);
        }

        if (function_exists('getTableNameForForeignKeyField')) {
            $table = getTableNameForForeignKeyField($column);
            if ($table !== '' && $table !== null) {
                return (string) Dropdown::getDropdownName($table, $id);
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function formatAssetSummaryForTicket(array $payload): string
    {
        $lines = [
            self::getFollowupMarker(),
        ];
        $fields = [
            __('Asset type', 'auchanequipment')          => (string) ($payload['asset_type'] ?? ''),
            __('Serial number', 'auchanequipment')     => (string) ($payload['serial'] ?? ''),
            __('Name', 'auchanequipment')               => (string) ($payload['name'] ?? ''),
            __('Model', 'auchanequipment')              => (string) ($payload['model'] ?? ''),
            __('Type', 'auchanequipment')               => (string) ($payload['type'] ?? ''),
            __('Manufacturer', 'auchanequipment')       => (string) ($payload['manufacturer'] ?? ''),
            __('Location', 'auchanequipment')           => (string) ($payload['location'] ?? ''),
            __('Position', 'auchanequipment')           => (string) ($payload['position'] ?? ''),
            __('Status', 'auchanequipment')             => (string) ($payload['state'] ?? ''),
            __('User', 'auchanequipment')               => (string) ($payload['user'] ?? ''),
            __('Acquisition date', 'auchanequipment')   => (string) ($payload['acquisition_date'] ?? ''),
            __('Warranty expiry', 'auchanequipment')    => (string) ($payload['warranty_expiry'] ?? ''),
        ];
        foreach ($fields as $label => $value) {
            if ($value !== '') {
                $lines[] = $label . ': ' . $value;
            }
        }
        $comment = (string) ($payload['comment'] ?? '');
        if ($comment !== '') {
            $lines[] = __('Comment', 'auchanequipment') . ': ' . $comment;
        }

        return implode("\n", $lines);
    }

    /** @return int[] */
    private static function getEntityScope(int $entityId): array
    {
        if ($entityId <= 0) {
            $entityId = (int) ($_SESSION['glpiactive_entity'] ?? 0);
        }
        if ($entityId <= 0) {
            return [];
        }

        return array_values(getSonsOf('glpi_entities', $entityId));
    }
}
