<?php

/**
 * FAR CSV → GLPI Computers.
 *
 * Columns: Magazin + Locatie in magazin → Location "Magazin > Locatie".
 * Serial → computer serial. Model → ComputerModel (created if missing).
 * OBS → comment. Entity → active entity of the importing user.
 */

class PluginAuchanequipmentFarCsvImport
{
    /**
     * @return array<string, list<string>>
     */
    public static function headerAliases(): array
    {
        return [
            'store' => [
                'magazin',
                'store',
                'magasin',
            ],
            'position_in_store' => [
                'locatie in magazin',
                'location in the store',
                'pozitie',
            ],
            'serial' => [
                'serial number',
                'serial',
                'numar serie',
                'serie',
            ],
            'model' => [
                'model cantar',
                'model',
                'scales model',
                'computer model',
            ],
            'obs' => [
                'obs',
                'observatii',
                'observator',
            ],
        ];
    }

    /**
     * @return array{created:int,updated:int,skipped:int,models_created:int,locations_created:int,errors:list<string>}
     */
    public static function importFromPath(string $path, int $entities_id): array
    {
        global $DB;

        $out = [
            'created'           => 0,
            'updated'           => 0,
            'skipped'           => 0,
            'models_created'    => 0,
            'locations_created' => 0,
            'errors'            => [],
        ];

        if (!is_readable($path)) {
            $out['errors'][] = __('Cannot read uploaded file.', 'auchanequipment');
            return $out;
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            $out['errors'][] = __('Cannot open CSV.', 'auchanequipment');
            return $out;
        }

        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }

        $delimiter = self::detectCsvDelimiter($fh);
        $headerRow = fgetcsv($fh, 0, $delimiter);
        if ($headerRow === false || $headerRow === [null] || $headerRow === ['']) {
            fclose($fh);
            $out['errors'][] = __('Missing header row in CSV.', 'auchanequipment');
            return $out;
        }

        $mappings  = PluginAuchanequipmentFarcsvconfig::getMappings();
        $assetType = PluginAuchanequipmentFarcsvconfig::getAssetType();
        $headerMap = PluginAuchanequipmentFarcsvconfig::buildHeaderIndexMap($headerRow, $mappings, $assetType);
        foreach (PluginAuchanequipmentFarcsvconfig::validateHeaderMap($headerMap, $headerRow, $assetType) as $msg) {
            fclose($fh);
            $out['errors'][] = $msg;

            return $out;
        }

        $serialKey         = PluginAuchanequipmentFarcsvconfig::getSerialFieldKey($assetType);
        $duplicateSerials  = self::collectDuplicateSerialsInFile($fh, $delimiter, $headerMap, $serialKey);
        $reportedDupSerial = [];

        $line     = 1;
        $dataRows = 0;
        while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            $line++;
            if (self::rowIsEmpty($row)) {
                continue;
            }
            $dataRows++;
            self::importCsvRow(
                $row,
                $headerRow,
                $headerMap,
                $entities_id,
                $assetType,
                $line,
                $duplicateSerials,
                $reportedDupSerial,
                $out
            );
        }

        fclose($fh);

        if ($dataRows === 0 && $out['created'] === 0 && $out['updated'] === 0 && $out['skipped'] === 0) {
            $out['errors'][] = __('No data rows found in CSV (only the header row or empty lines).', 'auchanequipment');
        }

        return $out;
    }

    /**
     * @param resource $fh
     * @param array<string, int|null> $headerMap
     * @return array<string, true> serial => true for duplicates in file
     */
    private static function collectDuplicateSerialsInFile($fh, string $delimiter, array $headerMap, string $serialFieldKey): array
    {
        $pos = ftell($fh);
        if ($pos === false) {
            return [];
        }

        $counts = [];
        while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            if (self::rowIsEmpty($row)) {
                continue;
            }
            $serial = self::readMappedCell($row, $headerMap, $serialFieldKey);
            if ($serial === '') {
                continue;
            }
            if (!isset($counts[$serial])) {
                $counts[$serial] = 0;
            }
            $counts[$serial]++;
        }

        fseek($fh, $pos);

        $duplicates = [];
        foreach ($counts as $serial => $count) {
            if ($count > 1) {
                $duplicates[$serial] = true;
            }
        }

        return $duplicates;
    }

    /**
     * @param list<string|null> $row
     * @param array<string, int|null> $headerMap
     */
    private static function readMappedCell(array $row, array $headerMap, string $fieldKey): string
    {
        $idx = $headerMap[$fieldKey] ?? null;
        if ($idx === null || !isset($row[$idx])) {
            return '';
        }

        return trim((string) $row[$idx]);
    }

    /**
     * @param list<string|null> $row
     * @param list<string> $headerRow
     * @param array<string, int|null> $headerMap
     * @param array<string, true> $duplicateSerials
     * @param array<string, true> $reportedDupSerial
     * @param array{created:int,updated:int,skipped:int,models_created:int,locations_created:int,errors:list<string>} $out
     */
    private static function importCsvRow(
        array $row,
        array $headerRow,
        array $headerMap,
        int $entities_id,
        string $assetType,
        int $line,
        array $duplicateSerials,
        array &$reportedDupSerial,
        array &$out
    ): void {
        global $DB;

        if (self::rowIsEmpty($row)) {
            return;
        }
        if (count($row) < count($headerRow)) {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: not enough columns, skipped.', 'auchanequipment'), $line);

            return;
        }

        $def = PluginAuchanequipmentFarcsvconfig::getAssetDefinition($assetType);
        if ($def === null) {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: unsupported asset type, skipped.', 'auchanequipment'), $line);

            return;
        }

        $prefix     = (string) $def['field_prefix'];
        $modelCol   = (string) $def['model_column'];
        $modelKey   = $prefix . '.' . $modelCol;
        $serialKey  = $prefix . '.serial';
        $assetClass = (string) $def['itemtype'];
        $assetTable = (string) $def['table'];

        $cell = static function (string $fieldKey) use ($row, $headerMap): string {
            return self::readMappedCell($row, $headerMap, $fieldKey);
        };

        $serial = $cell($serialKey);
        if ($serial === '') {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: empty serial, skipped.', 'auchanequipment'), $line);

            return;
        }

        if (isset($duplicateSerials[$serial])) {
            $out['skipped']++;
            if (!isset($reportedDupSerial[$serial])) {
                $out['errors'][] = sprintf(
                    __('Serial number %s is duplicated in this file. Fix it and re-upload the CSV.', 'auchanequipment'),
                    $serial
                );
                $reportedDupSerial[$serial] = true;
            }

            return;
        }

        $otherType = self::findSerialOnOtherAssetType($serial, $assetType, $entities_id);
        if ($otherType !== null) {
            $out['skipped']++;
            $out['errors'][] = sprintf(
                __('Line %d: serial %s already exists on asset type %s.', 'auchanequipment'),
                $line,
                $serial,
                $otherType
            );

            return;
        }

        $input = [
            'name'          => $serial,
            'serial'        => $serial,
            'entities_id'   => $entities_id,
            'users_id'      => 0,
            'states_id'     => 0,
        ];
        if (in_array('autoupdatesystems_id', (array) ($def['fields'] ?? []), true)) {
            $input['autoupdatesystems_id'] = 0;
        }

        $pluginPost = [];
        $assetPrefix = $prefix . '.';

        foreach ($headerMap as $fieldKey => $idx) {
            if ($idx === null) {
                continue;
            }
            $value = $cell($fieldKey);
            if ($value === '') {
                continue;
            }

            if (str_starts_with($fieldKey, 'virtual.')) {
                continue;
            }

            if ($fieldKey === $modelKey) {
                $modelResult = self::resolveOrCreateModelId($value, (string) $def['model_class']);
                if ($modelResult['id'] === null) {
                    $out['skipped']++;
                    $out['errors'][] = sprintf(
                        __('Line %d: could not create model "%s".', 'auchanequipment'),
                        $line,
                        $value
                    ) . ($modelResult['error'] !== '' ? ' ' . $modelResult['error'] : '');

                    return;
                }
                if ($modelResult['created']) {
                    $out['models_created']++;
                }
                $input[$modelCol] = $modelResult['id'];
                continue;
            }

            if (str_starts_with($fieldKey, $assetPrefix)) {
                $column = substr($fieldKey, strlen($assetPrefix));
                if ($column === 'serial' || $column === 'entities_id') {
                    continue;
                }
                if ($column === 'locations_id') {
                    $locResult = self::resolveOrCreateLocationFromValue($value, $entities_id);
                    if ($locResult['id'] === null) {
                        $out['skipped']++;
                        $out['errors'][] = sprintf(
                            __('Line %d: could not resolve location "%s".', 'auchanequipment'),
                            $line,
                            $value
                        ) . ($locResult['error'] !== '' ? ' ' . $locResult['error'] : '');

                        return;
                    }
                    if ($locResult['created']) {
                        $out['locations_created'] += $locResult['created_count'];
                    }
                    $input['locations_id'] = $locResult['id'];
                    continue;
                }
                if (str_ends_with($column, '_id')) {
                    $input[$column] = self::resolveDropdownIdFromValue($column, $value, $entities_id);
                    continue;
                }
                $input[$column] = $value;
                if ($column === 'name') {
                    $input['name'] = $value;
                }
                continue;
            }

            if (str_starts_with($fieldKey, 'plugin.')) {
                $pluginField = substr($fieldKey, strlen('plugin.'));
                if ($pluginField === 'position_id') {
                    $pluginPost['auchan_position_id'] = self::resolveOrCreatePositionIdFromValue($value);
                } elseif ($pluginField === 'warranty_expiry_date') {
                    $normalized = PluginAuchanequipmentFormui::normalizeDateToYmd($value);
                    if ($normalized !== null) {
                        $pluginPost['auchan_warranty_expiry_date'] = $normalized;
                    }
                } else {
                    $pluginPost['auchan_' . $pluginField] = $value;
                }
            }
        }

        if (!isset($input[$modelCol])) {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: empty model, skipped.', 'auchanequipment'), $line);

            return;
        }

        if (!isset($input['comment'])) {
            $input['comment'] = '';
        }

        if (!class_exists($assetClass)) {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: asset class unavailable, skipped.', 'auchanequipment'), $line);

            return;
        }

        /** @var CommonDBTM $asset */
        $asset = new $assetClass();
        $found = false;
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $assetTable,
                'WHERE'  => [
                    'serial'      => $serial,
                    'entities_id' => $entities_id,
                    'is_deleted'  => 0,
                ],
                'LIMIT'  => 1,
            ]) as $r
        ) {
            if ($asset->getFromDB((int) $r['id'])) {
                $found = true;
            }
            break;
        }

        $assetId = 0;
        if ($found) {
            $input['id'] = $asset->getID();
            $assetId     = (int) $asset->getID();
            // GLPI returns false when native fields are unchanged (no-op), not only on hard failure.
            // Plugin fields (acquisition date/price, warranty, position) must still be saved.
            $nativeUpdated = (bool) $asset->update($input);
            if (!$nativeUpdated && $asset->input === false) {
                $out['skipped']++;
                $out['errors'][] = sprintf(__('Line %d: update failed for serial %s.', 'auchanequipment'), $line, $serial);

                return;
            }

            if ($pluginPost !== [] && $assetId > 0) {
                if (!PluginAuchanequipmentComputerfield::saveForAsset($assetType, $assetId, $pluginPost)) {
                    $out['skipped']++;
                    $out['errors'][] = sprintf(
                        __('Line %d: plugin fields update failed for serial %s.', 'auchanequipment'),
                        $line,
                        $serial
                    );

                    return;
                }
            }

            $out['updated']++;
        } elseif ($newId = $asset->add($input)) {
            $assetId = (int) $newId;
            $out['created']++;

            if ($pluginPost !== [] && $assetId > 0) {
                PluginAuchanequipmentComputerfield::saveForAsset($assetType, $assetId, $pluginPost);
            }
        } else {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: create failed for serial %s.', 'auchanequipment'), $line, $serial);

            return;
        }
    }

    public static function resolveOrCreatePositionIdFromValue(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0) {
                $position = new PluginAuchanequipmentPosition();
                if ($position->getFromDB($id)) {
                    return $id;
                }
            }

            return 0;
        }

        global $DB;
        if (!$DB->tableExists(PluginAuchanequipmentPosition::getTable())) {
            return 0;
        }

        $table = PluginAuchanequipmentPosition::getTable();
        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => ['name' => $value],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['id'] ?? 0);
        }

        $needle = mb_strtolower($value);
        foreach ($DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => $table,
        ]) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '' && mb_strtolower($name) === $needle) {
                return (int) ($row['id'] ?? 0);
            }
        }

        $position = new PluginAuchanequipmentPosition();
        $newId = (int) $position->add(['name' => $value]);

        return $newId > 0 ? $newId : 0;
    }

    /** @deprecated Use resolveOrCreatePositionIdFromValue() */
    public static function resolvePositionIdFromValue(string $value): int
    {
        return self::resolveOrCreatePositionIdFromValue($value);
    }

    public static function resolveDropdownIdFromValue(string $column, string $value, int $entities_id): int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $tableMap = [
            'computermodels_id'           => 'glpi_computermodels',
            'computertypes_id'            => 'glpi_computertypes',
            'monitormodels_id'            => 'glpi_monitormodels',
            'monitortypes_id'             => 'glpi_monitortypes',
            'printermodels_id'            => 'glpi_printermodels',
            'printertypes_id'             => 'glpi_printertypes',
            'phonemodels_id'              => 'glpi_phonemodels',
            'phonetypes_id'               => 'glpi_phonetypes',
            'networkequipmentmodels_id'   => 'glpi_networkequipmentmodels',
            'networkequipmenttypes_id'    => 'glpi_networkequipmenttypes',
            'peripheralmodels_id'         => 'glpi_peripheralmodels',
            'peripheraltypes_id'          => 'glpi_peripheraltypes',
            'manufacturers_id'            => 'glpi_manufacturers',
            'states_id'                   => 'glpi_states',
            'users_id'                    => 'glpi_users',
            'users_id_tech'               => 'glpi_users',
            'groups_id'                   => 'glpi_groups',
            'groups_id_tech'              => 'glpi_groups',
            'locations_id'                => 'glpi_locations',
            'networks_id'                 => 'glpi_networks',
            'autoupdatesystems_id'        => 'glpi_autoupdatesystems',
        ];

        if (!isset($tableMap[$column])) {
            if (function_exists('getTableNameForForeignKeyField')) {
                $table = getTableNameForForeignKeyField($column);
            } elseif (function_exists('getTableForForeignKeyField')) {
                $table = getTableForForeignKeyField($column);
            } else {
                $table = '';
            }

            if ($table !== '' && $table !== null) {
                $tableMap[$column] = $table;
            }
        }

        if (!isset($tableMap[$column])) {
            return 0;
        }

        $table = $tableMap[$column];
        if (class_exists('Dropdown') && method_exists('Dropdown', 'getDropdownIDByName')) {
            $id = Dropdown::getDropdownIDByName($table, $value, $entities_id);

            return (int) $id;
        }

        return 0;
    }

    /**
     * @param list<string> $headerRow
     * @return array{store:?int,position_in_store:?int,serial:?int,model:?int,obs:?int}
     */
    public static function resolveHeaderMap(array $headerRow): array
    {
        $norm = [];
        foreach ($headerRow as $i => $h) {
            $norm[$i] = self::normalizeHeader($h);
        }

        $aliases = self::headerAliases();
        $found   = [
            'store'             => null,
            'position_in_store' => null,
            'serial'            => null,
            'model'             => null,
            'obs'               => null,
        ];

        foreach ($norm as $idx => $cell) {
            if ($cell === '') {
                continue;
            }
            if (str_contains($cell, 'id magazin')) {
                continue;
            }

            foreach ($aliases as $key => $list) {
                $matched = false;
                foreach ($list as $alias) {
                    if ($cell === $alias || str_contains($cell, $alias)) {
                        if ($key === 'store' && str_contains($cell, 'locatie')) {
                            continue;
                        }
                        $matched = true;
                        break;
                    }
                }
                if ($matched && $found[$key] === null) {
                    $found[$key] = $idx;
                    break;
                }
            }
        }

        return $found;
    }

    public static function normalizeHeader(string $h): string
    {
        $h = trim($h);
        $h = mb_strtolower($h, 'UTF-8');
        $h = str_replace(["\xC2\xA0", '(', ')'], [' ', ' ', ''], $h);
        return trim(preg_replace('/\s+/', ' ', $h) ?? '');
    }

    /**
     * @param resource $fh
     */
    public static function detectCsvDelimiter($fh): string
    {
        $pos  = ftell($fh);
        $line = fgets($fh);
        if ($pos !== false) {
            fseek($fh, $pos);
        }

        if ($line === false || $line === '') {
            return ',';
        }

        $counts = [
            ';'  => substr_count($line, ';'),
            ','  => substr_count($line, ','),
            "\t" => substr_count($line, "\t"),
        ];
        arsort($counts);

        $best = (string) array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * @param list<string|null> $row
     */
    public static function rowIsEmpty(array $row): bool
    {
        foreach ($row as $c) {
            if (trim((string) $c) !== '') {
                return false;
            }
        }
        return true;
    }

    public static function findSerialOnOtherAssetType(string $serial, string $currentItemtype, int $entities_id): ?string
    {
        global $DB;

        $serial = trim($serial);
        if ($serial === '') {
            return null;
        }

        foreach (PluginAuchanequipmentFarcsvconfig::getAssetDefinitions() as $itemtype => $def) {
            if ($itemtype === $currentItemtype) {
                continue;
            }

            $table = (string) ($def['table'] ?? '');
            if ($table === '' || !$DB->tableExists($table)) {
                continue;
            }

            foreach ($DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => [
                    'serial'      => $serial,
                    'entities_id' => $entities_id,
                    'is_deleted'  => 0,
                ],
                'LIMIT'  => 1,
            ]) as $row) {
                if ((int) ($row['id'] ?? 0) > 0) {
                    return $itemtype;
                }
            }
        }

        return null;
    }

    /**
     * Resolve GLPI location by name or completename suffix (e.g. CSV "Leg-Fru" matches "Store > Leg-Fru").
     *
     * @return array{id:?int,created:bool,created_count:int,error:string}
     */
    public static function resolveOrCreateLocationFromValue(string $value, int $entities_id): array
    {
        $result = ['id' => null, 'created' => false, 'created_count' => 0, 'error' => ''];

        $value = trim($value);
        if ($value === '') {
            return $result;
        }

        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0) {
                $loc = new Location();
                if ($loc->getFromDB($id)) {
                    $result['id'] = $id;

                    return $result;
                }
            }

            return $result;
        }

        $foundId = self::findLocationIdByLabel($value, $entities_id);
        if ($foundId !== null) {
            $result['id'] = $foundId;

            return $result;
        }

        $loc = new Location();
        $newId = $loc->add([
            'name'        => $value,
            'entities_id' => $entities_id,
        ]);
        if (!$newId) {
            $result['error'] = __('failed to create location', 'auchanequipment');

            return $result;
        }

        $result['id']            = (int) $newId;
        $result['created']       = true;
        $result['created_count'] = 1;

        return $result;
    }

    public static function findLocationIdByLabel(string $value, int $entities_id): ?int
    {
        global $DB;

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $needle = mb_strtolower($value);

        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'completename'],
            'FROM'   => 'glpi_locations',
            'WHERE'  => ['entities_id' => $entities_id],
        ]) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $complete = trim((string) ($row['completename'] ?? ''));

            if ($name !== '' && mb_strtolower($name) === $needle) {
                return $id;
            }
            if ($complete !== '' && mb_strtolower($complete) === $needle) {
                return $id;
            }
            if ($complete !== '' && str_ends_with(mb_strtolower($complete), ' > ' . $needle)) {
                return $id;
            }
        }

        if (class_exists('Dropdown') && method_exists('Dropdown', 'getDropdownIDByName')) {
            $id = (int) Dropdown::getDropdownIDByName('glpi_locations', $value, $entities_id);

            return $id > 0 ? $id : null;
        }

        return null;
    }

    /**
     * @deprecated Use resolveOrCreateLocationFromValue()
     *
     * @return array{id:?int,created:bool,created_count:int,error:string}
     */
    public static function resolveOrCreateLocationHierarchy(
        string $storeName,
        string $positionName,
        int $entities_id
    ): array {
        $result = ['id' => null, 'created' => false, 'created_count' => 0, 'error' => ''];

        $storeId = self::findLocationByNameAndParent($storeName, 0, $entities_id);
        if ($storeId === null) {
            $loc = new Location();
            $newId = $loc->add([
                'name'        => $storeName,
                'entities_id' => $entities_id,
            ]);
            if (!$newId) {
                $result['error'] = __('failed to create store location', 'auchanequipment');
                return $result;
            }
            $storeId = (int) $newId;
            $result['created']       = true;
            $result['created_count']++;
        }

        $childId = self::findLocationByNameAndParent($positionName, $storeId, $entities_id);
        if ($childId === null) {
            $loc = new Location();
            $newId = $loc->add([
                'name'         => $positionName,
                'locations_id' => $storeId,
                'entities_id'  => $entities_id,
            ]);
            if (!$newId) {
                $result['error'] = __('failed to create position location', 'auchanequipment');
                return $result;
            }
            $childId = (int) $newId;
            $result['created']       = true;
            $result['created_count']++;
        }

        $result['id'] = $childId;
        return $result;
    }

    public static function findLocationByNameAndParent(string $name, int $parentId, int $entities_id): ?int
    {
        global $DB;

        $criteria = [
            'name'        => $name,
            'entities_id' => $entities_id,
        ];
        if ($parentId > 0) {
            $criteria['locations_id'] = $parentId;
        } else {
            $criteria['locations_id'] = 0;
        }

        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_locations',
                'WHERE'  => $criteria,
                'LIMIT'  => 1,
            ]) as $r
        ) {
            return (int) $r['id'];
        }

        $completename = $parentId > 0
            ? self::getLocationCompletename($parentId) . ' > ' . $name
            : $name;

        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_locations',
                'WHERE'  => [
                    'completename' => $completename,
                    'entities_id'  => $entities_id,
                ],
                'LIMIT'  => 1,
            ]) as $r
        ) {
            return (int) $r['id'];
        }

        return null;
    }

    public static function getLocationCompletename(int $locations_id): string
    {
        $loc = new Location();
        if ($loc->getFromDB($locations_id)) {
            return (string) ($loc->fields['completename'] ?? $loc->fields['name'] ?? '');
        }
        return '';
    }

    /**
     * @return array{id:?int,created:bool,error:string}
     */
    public static function resolveOrCreateModelId(string $name, string $modelClass): array
    {
        $result = ['id' => null, 'created' => false, 'error' => ''];

        if ($name === '' || !class_exists($modelClass)) {
            $result['error'] = __('invalid model class', 'auchanequipment');

            return $result;
        }

        $existing = self::findModelIdByName($name, $modelClass);
        if ($existing !== null) {
            $result['id'] = $existing;

            return $result;
        }

        /** @var CommonDropdown $model */
        $model = new $modelClass();
        $newId = $model->add(['name' => $name]);
        if ($newId) {
            $result['id']      = (int) $newId;
            $result['created'] = true;

            return $result;
        }

        $result['error'] = __('add failed', 'auchanequipment');

        return $result;
    }

    public static function findModelIdByName(string $name, string $modelClass): ?int
    {
        global $DB;

        if (!class_exists($modelClass)) {
            return null;
        }

        $model = new $modelClass();
        if ($model->getFromDBByCrit(['name' => $name])) {
            return (int) $model->getID();
        }

        $table = $model->getTable();
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => ['name' => $name],
                'LIMIT'  => 1,
            ]) as $r
        ) {
            return (int) $r['id'];
        }

        return null;
    }

    /**
     * @return array{id:?int,created:bool,error:string}
     */
    public static function resolveOrCreateComputerModelId(string $name): array
    {
        return self::resolveOrCreateModelId($name, 'ComputerModel');
    }

    public static function findComputerModelId(string $name): ?int
    {
        return self::findModelIdByName($name, 'ComputerModel');
    }
}
