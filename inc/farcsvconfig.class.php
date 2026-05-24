<?php

/**
 * FAR CSV column → Computer field mappings (stored in plugin config as JSON).
 */
class PluginAuchanequipmentFarcsvconfig
{
    public const CONFIG_KEY = 'far_csv_column_mappings';

    /** GLPI Computer form fields available for CSV mapping (column name => order). */
    private const COMPUTER_CSV_FIELDS = [
        'name',
        'states_id',
        'locations_id',
        'computertypes_id',
        'users_id_tech',
        'manufacturers_id',
        'groups_id_tech',
        'computermodels_id',
        'contact_num',
        'serial',
        'contact',
        'otherserial',
        'users_id',
        'networks_id',
        'groups_id',
        'uuid',
        'comment',
        'autoupdatesystems_id',
    ];

    /**
     * @return array<string, string> field_key => label
     */
    public static function getComputerFieldChoices(): array
    {
        $choices = [
            'virtual.location_store'    => __('Location (store)', 'auchanequipment'),
            'virtual.location_position' => __('Location (position in store)', 'auchanequipment'),
        ];

        foreach (self::getGlpiComputerFieldLabels() as $field => $label) {
            $choices['computer.' . $field] = $label;
        }

        foreach (self::getPluginFieldLabels() as $field => $label) {
            $choices['plugin.' . $field] = $label;
        }

        return $choices;
    }

    /**
     * @return array<string, string> column name => label (same labels as the Computer form)
     */
    private static function getGlpiComputerFieldLabels(): array
    {
        $labels = [
            'name'                 => __('Name'),
            'states_id'            => __('Status'),
            'locations_id'         => class_exists('Location') ? Location::getTypeName(1) : __('Location'),
            'computertypes_id'     => _n('Type', 'Types', 1),
            'users_id_tech'        => __('Technician in charge'),
            'manufacturers_id'     => class_exists('Manufacturer') ? Manufacturer::getTypeName(1) : __('Manufacturer'),
            'groups_id_tech'       => __('Group in charge'),
            'computermodels_id'    => _n('Model', 'Models', 1),
            'contact_num'          => __('Alternate username number'),
            'serial'               => __('Serial number'),
            'contact'              => __('Alternate username'),
            'otherserial'          => __('Inventory number'),
            'users_id'             => class_exists('User') ? User::getTypeName(1) : __('User'),
            'networks_id'          => class_exists('Network') ? Network::getTypeName(1) : __('Network'),
            'groups_id'            => class_exists('Group') ? Group::getTypeName(1) : __('Group'),
            'uuid'                 => __('UUID'),
            'comment'              => _n('Comment', 'Comments', Session::getPluralNumber()),
            'autoupdatesystems_id' => class_exists('AutoUpdateSystem')
                ? AutoUpdateSystem::getTypeName(1)
                : __('Update Source'),
        ];

        $ordered = [];
        foreach (self::COMPUTER_CSV_FIELDS as $field) {
            if (isset($labels[$field])) {
                $ordered[$field] = $labels[$field];
            }
        }

        return $ordered;
    }

    /**
     * @return array<string, string>
     */
    private static function getPluginFieldLabels(): array
    {
        if (!class_exists('PluginAuchanequipmentComputerfield')) {
            return [];
        }

        global $DB;
        if (!$DB->tableExists(PluginAuchanequipmentComputerfield::getTable())) {
            return [];
        }

        return [
            'acquisition_date'     => __('Acquisition date', 'auchanequipment'),
            'acquisition_price'    => __('Acquisition price', 'auchanequipment'),
            'warranty_months'      => __('Warranty period (months)', 'auchanequipment'),
            'warranty_expiry_date' => __('Warranty expiry date', 'auchanequipment'),
            'position_id'          => __('Position', 'auchanequipment'),
        ];
    }

    /**
     * @return array<int, array{csv_column: string, field_key: string}>
     */
    public static function getDefaultMappings(): array
    {
        return [
            ['csv_column' => 'Magazin', 'field_key' => 'virtual.location_store'],
            ['csv_column' => 'Locatie in magazin', 'field_key' => 'virtual.location_position'],
            ['csv_column' => 'Serial number', 'field_key' => 'computer.serial'],
            ['csv_column' => 'Model cantar', 'field_key' => 'computer.computermodels_id'],
            ['csv_column' => 'OBS', 'field_key' => 'computer.comment'],
        ];
    }

    /**
     * @return array<int, array{csv_column: string, field_key: string}>
     */
    public static function getMappings(): array
    {
        $raw = PluginAuchanequipmentPluginconfig::get(self::CONFIG_KEY, '');
        if ($raw === null || trim($raw) === '') {
            return self::getDefaultMappings();
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::getDefaultMappings();
        }

        $rows = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $csv = trim((string) ($row['csv_column'] ?? ''));
            $key = trim((string) ($row['field_key'] ?? ''));
            if ($csv === '' || $key === '') {
                continue;
            }
            $rows[] = [
                'csv_column' => $csv,
                'field_key'  => $key,
            ];
        }

        return $rows !== [] ? $rows : self::getDefaultMappings();
    }

    /**
     * @return array<int, array{csv_column: string, field_key: string}>
     */
    public static function getMappingsForForm(): array
    {
        $rows = self::getMappings();
        if ($rows === []) {
            $rows[] = ['csv_column' => '', 'field_key' => ''];
        }

        return $rows;
    }

    /**
     * @param array<int, array{csv_column?: string, field_key?: string}> $rows
     */
    public static function saveMappingsFromPost(array $rows): void
    {
        $clean = [];
        $seenKeys = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $csv = trim((string) ($row['csv_column'] ?? ''));
            $key = trim((string) ($row['field_key'] ?? ''));
            if ($csv === '' || $key === '') {
                continue;
            }
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $clean[] = [
                'csv_column' => $csv,
                'field_key'  => $key,
            ];
        }

        PluginAuchanequipmentPluginconfig::set(
            self::CONFIG_KEY,
            json_encode($clean, JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * @param list<string> $headerRow
     * @param array<int, array{csv_column: string, field_key: string}> $mappings
     * @return array<string, int|null> field_key => column index
     */
    public static function buildHeaderIndexMap(array $headerRow, array $mappings): array
    {
        $normHeaders = [];
        foreach ($headerRow as $i => $h) {
            $normHeaders[$i] = PluginAuchanequipmentFarCsvImport::normalizeHeader((string) $h);
        }

        $map = [];
        foreach ($mappings as $mapping) {
            $fieldKey = (string) ($mapping['field_key'] ?? '');
            $csvCol   = trim((string) ($mapping['csv_column'] ?? ''));
            if ($fieldKey === '' || $csvCol === '') {
                continue;
            }

            $normTarget = PluginAuchanequipmentFarCsvImport::normalizeHeader($csvCol);
            $index      = null;

            foreach ($normHeaders as $idx => $cell) {
                if ($cell === '') {
                    continue;
                }
                if ($cell === $normTarget || str_contains($cell, $normTarget) || str_contains($normTarget, $cell)) {
                    $index = $idx;
                    break;
                }
            }

            $map[$fieldKey] = $index;
        }

        $legacyMap = [
            'store'             => 'virtual.location_store',
            'position_in_store' => 'virtual.location_position',
            'serial'            => 'computer.serial',
            'model'             => 'computer.computermodels_id',
            'obs'               => 'computer.comment',
        ];
        $legacy = PluginAuchanequipmentFarCsvImport::resolveHeaderMap($headerRow);
        foreach ($legacyMap as $legacyKey => $fieldKey) {
            if (($map[$fieldKey] ?? null) !== null) {
                continue;
            }
            $idx = $legacy[$legacyKey] ?? null;
            if ($idx !== null) {
                $map[$fieldKey] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param array<string, int|null> $headerMap
     * @param list<string|null> $headerRow
     * @return list<string>
     */
    public static function validateHeaderMap(array $headerMap, array $headerRow = []): array
    {
        $errors = [];

        if (!isset($headerMap['computer.serial']) || $headerMap['computer.serial'] === null) {
            $errors[] = __('CSV mapping must include the computer serial field.', 'auchanequipment');
        }

        $hasStore = isset($headerMap['virtual.location_store']) && $headerMap['virtual.location_store'] !== null;
        $hasPos   = isset($headerMap['virtual.location_position']) && $headerMap['virtual.location_position'] !== null;
        if (!$hasStore || !$hasPos) {
            $errors[] = __(
                'CSV mapping must include location store and position in store columns.',
                'auchanequipment'
            );
        }

        if (!isset($headerMap['computer.computermodels_id']) || $headerMap['computer.computermodels_id'] === null) {
            $errors[] = __('CSV mapping must include the computer model field.', 'auchanequipment');
        }

        if ($errors !== []) {
            $headers = array_map(
                static fn($h) => trim((string) $h),
                array_filter($headerRow, static fn($h) => trim((string) $h) !== '')
            );
            if ($headers !== []) {
                $errors[] = sprintf(
                    __('CSV headers in file: %s', 'auchanequipment'),
                    implode(', ', $headers)
                );
            }
        }

        return $errors;
    }
}
