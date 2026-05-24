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
        $headerMap = PluginAuchanequipmentFarcsvconfig::buildHeaderIndexMap($headerRow, $mappings);
        foreach (PluginAuchanequipmentFarcsvconfig::validateHeaderMap($headerMap, $headerRow) as $msg) {
            fclose($fh);
            $out['errors'][] = $msg;

            return $out;
        }

        $line      = 1;
        $dataRows  = 0;
        while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            $line++;
            if (self::rowIsEmpty($row)) {
                continue;
            }
            $dataRows++;
            self::importCsvRow($row, $headerRow, $headerMap, $entities_id, $line, $out);
        }

        fclose($fh);

        if ($dataRows === 0 && $out['created'] === 0 && $out['updated'] === 0 && $out['skipped'] === 0) {
            $out['errors'][] = __('No data rows found in CSV (only the header row or empty lines).', 'auchanequipment');
        }

        return $out;
    }

    /**
     * @param list<string|null> $row
     * @param list<string> $headerRow
     * @param array<string, int|null> $headerMap
     * @param array{created:int,updated:int,skipped:int,models_created:int,locations_created:int,errors:list<string>} $out
     */
    private static function importCsvRow(
        array $row,
        array $headerRow,
        array $headerMap,
        int $entities_id,
        int $line,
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

        $cell = static function (string $fieldKey) use ($row, $headerMap): string {
            $idx = $headerMap[$fieldKey] ?? null;
            if ($idx === null || !isset($row[$idx])) {
                return '';
            }

            return trim((string) $row[$idx]);
        };

        $serial = $cell('computer.serial');
        if ($serial === '') {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: empty serial, skipped.', 'auchanequipment'), $line);

            return;
        }

        $storeName    = $cell('virtual.location_store');
        $positionName = $cell('virtual.location_position');
        if ($storeName === '' || $positionName === '') {
            $out['skipped']++;
            $out['errors'][] = sprintf(
                __('Line %d: empty store or position in store, skipped.', 'auchanequipment'),
                $line
            );

            return;
        }

        $locResult = self::resolveOrCreateLocationHierarchy($storeName, $positionName, $entities_id);
        if ($locResult['id'] === null) {
            $out['skipped']++;
            $out['errors'][] = sprintf(
                __('Line %d: could not resolve location "%s > %s".', 'auchanequipment'),
                $line,
                $storeName,
                $positionName
            ) . ($locResult['error'] !== '' ? ' ' . $locResult['error'] : '');

            return;
        }
        if ($locResult['created']) {
            $out['locations_created'] += $locResult['created_count'];
        }

        $input = [
            'name'                 => $serial,
            'serial'               => $serial,
            'entities_id'          => $entities_id,
            'locations_id'         => $locResult['id'],
            'users_id'             => 0,
            'autoupdatesystems_id' => 0,
            'states_id'            => 0,
        ];

        $pluginPost = [];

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

            if ($fieldKey === 'computer.computermodels_id') {
                $modelResult = self::resolveOrCreateComputerModelId($value);
                if ($modelResult['id'] === null) {
                    $out['skipped']++;
                    $out['errors'][] = sprintf(
                        __('Line %d: could not create computer model "%s".', 'auchanequipment'),
                        $line,
                        $value
                    ) . ($modelResult['error'] !== '' ? ' ' . $modelResult['error'] : '');

                    return;
                }
                if ($modelResult['created']) {
                    $out['models_created']++;
                }
                $input['computermodels_id'] = $modelResult['id'];
                continue;
            }

            if (str_starts_with($fieldKey, 'computer.')) {
                $column = substr($fieldKey, strlen('computer.'));
                if ($column === 'serial' || $column === 'entities_id') {
                    continue;
                }
                if ($column === 'locations_id') {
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
                    $pluginPost['auchan_position_id'] = self::resolvePositionIdFromValue($value);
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

        if (!isset($input['computermodels_id'])) {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: empty model, skipped.', 'auchanequipment'), $line);

            return;
        }

        if (!isset($input['comment'])) {
            $input['comment'] = '';
        }

        $computer = new Computer();
        $found    = false;
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_computers',
                'WHERE'  => [
                    'serial'      => $serial,
                    'entities_id' => $entities_id,
                    'is_deleted'  => 0,
                ],
                'LIMIT'  => 1,
            ]) as $r
        ) {
            if ($computer->getFromDB((int) $r['id'])) {
                $found = true;
            }
            break;
        }

        $computersId = 0;
        if ($found) {
            $input['id'] = $computer->getID();
            $computersId = (int) $computer->getID();
            if ($computer->update($input)) {
                $out['updated']++;
            } else {
                $out['skipped']++;
                $out['errors'][] = sprintf(__('Line %d: update failed for serial %s.', 'auchanequipment'), $line, $serial);

                return;
            }
        } elseif ($newId = $computer->add($input)) {
            $computersId = (int) $newId;
            $out['created']++;
        } else {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: create failed for serial %s.', 'auchanequipment'), $line, $serial);

            return;
        }

        if ($pluginPost !== [] && $computersId > 0) {
            PluginAuchanequipmentComputerfield::saveForComputer($computersId, $pluginPost);
        }
    }

    public static function resolvePositionIdFromValue(string $value): int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        global $DB;
        if (!$DB->tableExists(PluginAuchanequipmentPosition::getTable())) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => PluginAuchanequipmentPosition::getTable(),
            'WHERE'  => ['name' => $value],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['id'] ?? 0);
        }

        return 0;
    }

    public static function resolveDropdownIdFromValue(string $column, string $value, int $entities_id): int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $tableMap = [
            'computermodels_id'    => 'glpi_computermodels',
            'computertypes_id'     => 'glpi_computertypes',
            'manufacturers_id'     => 'glpi_manufacturers',
            'states_id'            => 'glpi_states',
            'users_id'             => 'glpi_users',
            'users_id_tech'        => 'glpi_users',
            'groups_id'            => 'glpi_groups',
            'groups_id_tech'       => 'glpi_groups',
            'locations_id'         => 'glpi_locations',
            'networks_id'          => 'glpi_networks',
            'autoupdatesystems_id' => 'glpi_autoupdatesystems',
        ];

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

    /**
     * Location leaf = child under store (completename like "Titan > Leg-Fru").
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
    public static function resolveOrCreateComputerModelId(string $name): array
    {
        $result = ['id' => null, 'created' => false, 'error' => ''];

        $existing = self::findComputerModelId($name);
        if ($existing !== null) {
            $result['id'] = $existing;
            return $result;
        }

        $model = new ComputerModel();
        $newId = $model->add(['name' => $name]);
        if ($newId) {
            $result['id']      = (int) $newId;
            $result['created'] = true;
            return $result;
        }

        $result['error'] = __('add failed', 'auchanequipment');
        return $result;
    }

    public static function findComputerModelId(string $name): ?int
    {
        global $DB;

        $m = new ComputerModel();
        if ($m->getFromDBByCrit(['name' => $name])) {
            return (int) $m->getID();
        }

        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_computermodels',
                'WHERE'  => ['name' => $name],
                'LIMIT'  => 1,
            ]) as $r
        ) {
            return (int) $r['id'];
        }

        return null;
    }
}
