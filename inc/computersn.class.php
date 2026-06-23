<?php

/**
 * Serial number lookup against GLPI Computers (self-service / Phase 2).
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

    public static function findComputerBySerial(string $serial, int $entityId): ?Computer
    {
        global $DB;

        $serial = trim($serial);
        if ($serial === '' || !$DB->tableExists('glpi_computers')) {
            return null;
        }

        $entityIds = self::getEntityScope($entityId);
        $criteria = [
            'FROM'  => 'glpi_computers',
            'WHERE' => [
                'serial'     => $serial,
                'is_deleted' => 0,
            ],
            'LIMIT' => 1,
        ];
        if ($entityIds !== []) {
            $criteria['WHERE']['entities_id'] = $entityIds;
        }

        foreach ($DB->request($criteria) as $row) {
            $computer = new Computer();
            if ($computer->getFromDB((int) $row['id'])) {
                return $computer;
            }
        }

        return null;
    }

    /**
     * Data for helpdesk autofill and feedback panel.
     *
     * @return array<string, mixed>
     */
    public static function buildAutofillPayload(Computer $computer): array
    {
        $computerId = (int) $computer->getID();
        $locationId = (int) ($computer->fields['locations_id'] ?? 0);
        $modelId = (int) ($computer->fields['computermodels_id'] ?? 0);

        $positionLabel = '';
        $acquisitionDate = '';
        $warrantyExpiry = '';

        if ($computerId > 0) {
            $extra = PluginAuchanequipmentComputerfield::getForComputer($computerId);
            if ($extra !== []) {
                $positionId = (int) ($extra['position_id'] ?? 0);
                if ($positionId > 0) {
                    $positionLabel = Dropdown::getDropdownName(
                        PluginAuchanequipmentPosition::getTable(),
                        $positionId
                    );
                }
                $acquisitionDate = (string) ($extra['acquisition_date'] ?? '');
                $warrantyExpiry = (string) ($extra['warranty_expiry_date'] ?? '');
            }
        }

        $serial = (string) ($computer->fields['serial'] ?? '');
        $name = (string) ($computer->fields['name'] ?? '');
        $title = $name !== '' ? $name : $serial;
        $manufacturerId = (int) ($computer->fields['manufacturers_id'] ?? 0);
        $stateId = (int) ($computer->fields['states_id'] ?? 0);
        $userId = (int) ($computer->fields['users_id'] ?? 0);
        $typeId = (int) ($computer->fields['computertypes_id'] ?? 0);
        $comment = trim(strip_tags((string) ($computer->fields['comment'] ?? '')));

        return [
            'computers_id'      => $computerId,
            'serial'            => $serial,
            'name'              => $name,
            'locations_id'      => $locationId > 0 ? $locationId : null,
            'location'          => $locationId > 0
                ? (string) Dropdown::getDropdownName('glpi_locations', $locationId)
                : '',
            'model'             => $modelId > 0
                ? (string) Dropdown::getDropdownName('glpi_computermodels', $modelId)
                : '',
            'type'              => $typeId > 0
                ? (string) Dropdown::getDropdownName('glpi_computertypes', $typeId)
                : '',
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
     * @param array<string, mixed> $payload
     */
    public static function formatAssetSummaryForTicket(array $payload): string
    {
        $lines = [
            self::getFollowupMarker(),
        ];
        $fields = [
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
