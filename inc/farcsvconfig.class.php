<?php



/**

 * FAR CSV column → asset field mappings (stored in plugin config as JSON).

 */

class PluginAuchanequipmentFarcsvconfig

{

    public const CONFIG_KEY = 'far_csv_column_mappings';

    public const CONFIG_KEY_ASSET_TYPE = 'far_csv_asset_type';

    public const DEFAULT_ASSET_TYPE = 'Computer';

    public const PHYSICAL_CONTAINER_FIELD = 'plugin_auchanassettracker_containers_id';



    /**

     * @return array<string, array<string, mixed>>

     */

    public static function getAssetDefinitions(): array

    {

        return PluginAuchanequipmentAssetregistry::getAssetDefinitions();

    }



    /**

     * @return array<string, string> itemtype => label

     */

    public static function getAssetTypeChoices(): array

    {

        $choices = [];

        foreach (self::getAssetDefinitions() as $itemtype => $def) {

            if (!empty($def['label'])) {

                $choices[$itemtype] = (string) $def['label'];

                continue;

            }

            $class = (string) ($def['itemtype'] ?? $itemtype);

            if (class_exists($class) && method_exists($class, 'getTypeName')) {

                $choices[$itemtype] = $class::getTypeName(1);

            } else {

                $choices[$itemtype] = $itemtype;

            }

        }



        return $choices;

    }



    public static function normalizeAssetType(string $itemtype): string

    {

        $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);

        return $resolved ?? self::DEFAULT_ASSET_TYPE;

    }



    public static function getAssetType(): string

    {

        $raw = PluginAuchanequipmentPluginconfig::get(self::CONFIG_KEY_ASSET_TYPE, '');

        if ($raw === null || trim($raw) === '') {

            return self::DEFAULT_ASSET_TYPE;

        }



        return self::normalizeAssetType((string) $raw);

    }



    public static function saveAssetType(string $itemtype): void

    {

        PluginAuchanequipmentPluginconfig::set(

            self::CONFIG_KEY_ASSET_TYPE,

            self::normalizeAssetType($itemtype)

        );

    }



    /**

     * @return array<string, mixed>|null

     */

    public static function getAssetDefinition(string $itemtype): ?array

    {

        $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);

        if ($resolved === null) {

            return null;

        }



        return self::getAssetDefinitions()[$resolved] ?? null;

    }



    public static function getFieldPrefix(string $itemtype): string

    {

        $def = self::getAssetDefinition($itemtype);



        return (string) ($def['field_prefix'] ?? 'computer');

    }



    public static function getSerialFieldKey(string $itemtype): string

    {

        return self::getFieldPrefix($itemtype) . '.serial';

    }



    public static function getModelFieldKey(string $itemtype): string

    {

        $def = self::getAssetDefinition($itemtype);

        if ($def === null) {

            return 'computer.computermodels_id';

        }



        return self::getFieldPrefix($itemtype) . '.' . (string) $def['model_column'];

    }



    public static function canImportAssetType(string $itemtype): bool

    {

        $def = self::getAssetDefinition($itemtype);

        if ($def === null) {

            return false;

        }



        $class = (string) ($def['itemtype'] ?? '');

        if ($class === '' || !class_exists($class)) {

            return false;

        }



        if (!empty($def['rightname'])) {

            return Session::haveRight((string) $def['rightname'], CREATE);

        }



        $right = strtolower($class);

        if ($right === 'networkequipment') {

            return Session::haveRight('networking', CREATE);

        }



        return Session::haveRight($right, CREATE);

    }



    /**

     * @return array<string, string> field_key => label

     */

    public static function getAssetFieldChoices(?string $itemtype = null): array

    {

        $itemtype = self::normalizeAssetType($itemtype ?? self::getAssetType());

        $def      = self::getAssetDefinition($itemtype);

        if ($def === null) {

            return [];

        }



        $prefix  = (string) $def['field_prefix'];

        $choices = [];

        foreach (self::getAssetFieldLabels($itemtype) as $field => $label) {

            $choices[$prefix . '.' . $field] = $label;

        }



        foreach (self::getPluginFieldLabels() as $field => $label) {

            $choices['plugin.' . $field] = $label;

        }



        foreach (self::getTrackerFieldLabels() as $field => $label) {

            $choices['tracker.' . $field] = $label;

        }



        return $choices;

    }



    /**

     * @return array<string, array<string, string>>

     */

    public static function getAllAssetFieldChoices(): array

    {

        $all = [];

        foreach (array_keys(self::getAssetDefinitions()) as $itemtype) {

            $all[$itemtype] = self::getAssetFieldChoices($itemtype);

        }



        return $all;

    }



    /** @deprecated Use getAssetFieldChoices() */

    public static function getComputerFieldChoices(): array

    {

        return self::getAssetFieldChoices('Computer');

    }



    /**

     * @return array<string, string>

     */

    private static function getAssetFieldLabels(string $itemtype): array

    {

        $def = self::getAssetDefinition($itemtype);

        if ($def === null) {

            return [];

        }



        $typeLabel = class_exists((string) $def['itemtype'])

            ? call_user_func([(string) $def['itemtype'], 'getTypeName'], 1)

            : $itemtype;



        $modelClass = (string) ($def['model_class'] ?? '');

        $modelLabel = class_exists($modelClass) && method_exists($modelClass, 'getTypeName')

            ? $modelClass::getTypeName(1)

            : _n('Model', 'Models', 1);



        $typeColumn  = (string) ($def['type_column'] ?? '');

        $typeClass = (string) ($def['type_class'] ?? '');

        if ($typeClass === '' && $modelClass !== '') {

            $typeClass = (string) preg_replace('/Model$/', 'Type', $modelClass);

        }

        $typeLabelField = _n('Type', 'Types', 1);

        if ($typeClass !== '' && class_exists($typeClass)) {

            if (method_exists($typeClass, 'getFieldLabel')) {

                $typeLabelField = $typeClass::getFieldLabel();

            } elseif (method_exists($typeClass, 'getTypeName')) {

                $typeLabelField = $typeClass::getTypeName(1);

            }

        }



        $labels = [

            'name'           => __('Name'),

            'states_id'      => __('Status'),

            'locations_id'   => __('Location', 'auchanequipment'),

            'manufacturers_id' => class_exists('Manufacturer') ? Manufacturer::getTypeName(1) : __('Manufacturer'),

            'users_id_tech'  => __('Technician in charge'),

            'groups_id_tech' => __('Group in charge'),

            'contact_num'    => __('Alternate username number'),

            'serial'         => __('Serial number'),

            'contact'        => __('Alternate username'),

            'otherserial'    => __('Inventory number'),

            'users_id'       => class_exists('User') ? User::getTypeName(1) : __('User'),

            'groups_id'      => class_exists('Group') ? Group::getTypeName(1) : __('Group'),

            'uuid'           => __('UUID'),

            'comment'        => _n('Comment', 'Comments', Session::getPluralNumber()),

        ];



        if ($typeColumn !== '') {

            $labels[$typeColumn] = $typeLabelField;

        }

        $labels[(string) $def['model_column']] = $modelLabel;



        foreach ((array) ($def['extra_fields'] ?? []) as $extraField) {

            if ($extraField === 'networks_id') {

                $labels['networks_id'] = class_exists('Network') ? Network::getTypeName(1) : __('Network');

            }

            if ($extraField === 'autoupdatesystems_id') {

                $labels['autoupdatesystems_id'] = class_exists('AutoUpdateSystem')

                    ? AutoUpdateSystem::getTypeName(1)

                    : __('Update Source');

            }

        }



        $ordered = [];

        foreach ($def['fields'] as $field) {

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



    public static function getPhysicalContainerFieldKey(): string

    {

        return 'tracker.' . self::PHYSICAL_CONTAINER_FIELD;

    }



    /**

     * Physical container from Auchan Asset Tracker (native asset form field).

     *

     * @return array<string, string>

     */

    private static function getTrackerFieldLabels(): array

    {

        $label = __('Physical container', 'auchanequipment');

        if (class_exists('PluginAuchanassettrackerContainer')

            && method_exists('PluginAuchanassettrackerContainer', 'getTypeName')) {

            $trackerLabel = trim((string) PluginAuchanassettrackerContainer::getTypeName(1));

            if ($trackerLabel !== '') {

                $label = $trackerLabel;

            }

        }



        return [

            self::PHYSICAL_CONTAINER_FIELD => $label,

        ];

    }



    /**

     * @return array<int, array{csv_column: string, field_key: string}>

     */

    public static function getDefaultMappings(?string $itemtype = null): array

    {

        $itemtype = self::normalizeAssetType($itemtype ?? self::getAssetType());

        $prefix   = self::getFieldPrefix($itemtype);

        $def      = self::getAssetDefinition($itemtype);

        $modelCol = (string) ($def['model_column'] ?? 'computermodels_id');



        return [

            ['csv_column' => 'Magazin', 'field_key' => $prefix . '.locations_id'],

            ['csv_column' => 'Locatie in magazin', 'field_key' => 'plugin.position_id'],

            ['csv_column' => 'Serial number', 'field_key' => $prefix . '.serial'],

            ['csv_column' => 'Model cantar', 'field_key' => $prefix . '.' . $modelCol],

            ['csv_column' => 'OBS', 'field_key' => $prefix . '.comment'],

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

     * @param array<int, array{csv_column?: string, field_key?: string}> $rows

     */

    public static function saveImportSettingsFromPost(array $rows, string $assetType): void

    {

        self::saveAssetType($assetType);

        self::saveMappingsFromPost($rows);

    }



    /**

     * @param list<string> $headerRow

     * @param array<int, array{csv_column: string, field_key: string}> $mappings

     * @return array<string, int|null> field_key => column index

     */

    public static function buildHeaderIndexMap(array $headerRow, array $mappings, ?string $itemtype = null): array

    {

        $itemtype = self::normalizeAssetType($itemtype ?? self::getAssetType());

        $prefix   = self::getFieldPrefix($itemtype);

        $def      = self::getAssetDefinition($itemtype);

        $modelCol = (string) ($def['model_column'] ?? 'computermodels_id');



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

                if ($cell === $normTarget) {

                    $index = $idx;

                    break;

                }

            }



            $map[$fieldKey] = $index;

        }



        $legacyMap = [

            'store'             => $prefix . '.locations_id',

            'position_in_store' => 'plugin.position_id',

            'serial'            => $prefix . '.serial',

            'model'             => $prefix . '.' . $modelCol,

            'obs'               => $prefix . '.comment',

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

    public static function validateHeaderMap(array $headerMap, array $headerRow = [], ?string $itemtype = null): array

    {

        $itemtype  = self::normalizeAssetType($itemtype ?? self::getAssetType());

        $serialKey = self::getSerialFieldKey($itemtype);

        $modelKey  = self::getModelFieldKey($itemtype);

        $errors    = [];



        if (!isset($headerMap[$serialKey]) || $headerMap[$serialKey] === null) {

            $errors[] = __('CSV mapping must include the asset serial field.', 'auchanequipment');

        }



        if (!isset($headerMap[$modelKey]) || $headerMap[$modelKey] === null) {

            $errors[] = __('CSV mapping must include the asset model field.', 'auchanequipment');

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


