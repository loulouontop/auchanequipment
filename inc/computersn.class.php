<?php

/**
 * Serial number lookup against GLPI Computers (self-service / Phase 2).
 */
class PluginAuchanequipmentComputersn
{
    public const MSG_NOT_FOUND_DEFAULT = 'Numărul de serie (SN) nu există în baza noastră de date. Dacă sunteți sigur că este corect, vă rugăm să deschideți un tichet pentru solicitarea adăugării echipamentului în baza de date, folosind categoria „Adăugare echipament în Solaris”. După confirmarea și adăugarea echipamentului în baza de date de către echipa IT, veți putea deschide un tichet pentru defectul întâmpinat.';

    public const FOLLOWUP_MARKER = '--- Echipament asociat ---';

    public static function getNotFoundMessage(): string
    {
        return self::MSG_NOT_FOUND_DEFAULT;
    }

    public static function getFollowupMarker(): string
    {
        return self::FOLLOWUP_MARKER;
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
                    'Problemă - %1$s (%2$s)',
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
            self::FOLLOWUP_MARKER,
        ];
        $fields = [
            'Număr de serie'     => (string) ($payload['serial'] ?? ''),
            'Nume'               => (string) ($payload['name'] ?? ''),
            'Model'              => (string) ($payload['model'] ?? ''),
            'Tip'                => (string) ($payload['type'] ?? ''),
            'Producător'         => (string) ($payload['manufacturer'] ?? ''),
            'Locație'            => (string) ($payload['location'] ?? ''),
            'Poziție'            => (string) ($payload['position'] ?? ''),
            'Stare'              => (string) ($payload['state'] ?? ''),
            'Utilizator'         => (string) ($payload['user'] ?? ''),
            'Data achiziție'     => (string) ($payload['acquisition_date'] ?? ''),
            'Expirare garanție'  => (string) ($payload['warranty_expiry'] ?? ''),
        ];
        foreach ($fields as $label => $value) {
            if ($value !== '') {
                $lines[] = $label . ': ' . $value;
            }
        }
        $comment = (string) ($payload['comment'] ?? '');
        if ($comment !== '') {
            $lines[] = 'Comentariu: ' . $comment;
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
