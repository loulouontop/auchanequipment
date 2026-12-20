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
        ];

        $pluginPost = [];
        $assetPrefix = $prefix . '.';
        $physicalContainerRaw = null;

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
                    $resolvedId = self::resolveDropdownIdFromValue($column, $value, $entities_id);
                    if ($resolvedId <= 0 && $value !== '0') {
                        $out['errors'][] = sprintf(
                            __('Line %d: could not resolve %s "%s".', 'auchanequipment'),
                            $line,
                            self::importFieldLabel($column),
                            $value
                        );
                        continue;
                    }
                    $input[$column] = $resolvedId;
                    continue;
                }
                $input[$column] = $value;
                if ($column === 'name') {
                    $input['name'] = $value;
                }
                continue;
            }

            if ($fieldKey === PluginAuchanequipmentFarcsvconfig::getPhysicalContainerFieldKey()
                || $fieldKey === 'tracker.' . PluginAuchanequipmentFarcsvconfig::PHYSICAL_CONTAINER_FIELD
                || $fieldKey === PluginAuchanequipmentFarcsvconfig::PHYSICAL_CONTAINER_FIELD) {
                $physicalContainerRaw = $value;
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
        if (!$found) {
            if (!isset($input['users_id'])) {
                $input['users_id'] = 0;
            }
            if (!isset($input['states_id'])) {
                $input['states_id'] = 0;
            }
            if (in_array('autoupdatesystems_id', (array) ($def['fields'] ?? []), true)
                && !isset($input['autoupdatesystems_id'])) {
                $input['autoupdatesystems_id'] = 0;
            }
        }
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

            if ($physicalContainerRaw !== null && $assetId > 0) {
                self::applyPhysicalContainerFromImport(
                    $asset,
                    $assetId,
                    $physicalContainerRaw,
                    $line,
                    $serial,
                    $out
                );
            }

            self::forceImportedOwnerFields($assetTable, $assetId, $input, $line, $serial, $out);

            $out['updated']++;
        } elseif ($newId = $asset->add($input)) {
            $assetId = (int) $newId;
            $out['created']++;

            if ($pluginPost !== [] && $assetId > 0) {
                PluginAuchanequipmentComputerfield::saveForAsset($assetType, $assetId, $pluginPost);
            }

            if ($physicalContainerRaw !== null && $assetId > 0) {
                self::applyPhysicalContainerFromImport(
                    $asset,
                    $assetId,
                    $physicalContainerRaw,
                    $line,
                    $serial,
                    $out
                );
            }

            self::forceImportedOwnerFields($assetTable, $assetId, $input, $line, $serial, $out);
        } else {
            $out['skipped']++;
            $out['errors'][] = sprintf(__('Line %d: create failed for serial %s.', 'auchanequipment'), $line, $serial);

            return;
        }
    }

    /**
     * Save the Asset Tracker physical container after the native asset row exists.
     *
     * @param array{created:int,updated:int,skipped:int,models_created:int,locations_created:int,errors:list<string>} $out
     */
    private static function applyPhysicalContainerFromImport(
        CommonDBTM $asset,
        int $assetId,
        string $rawValue,
        int $line,
        string $serial,
        array &$out
    ): void {
        if (!class_exists('PluginAuchanassettrackerEquipment')
            || !method_exists('PluginAuchanassettrackerEquipment', 'ensureFromGlpiAsset')) {
            $out['errors'][] = sprintf(
                __('Line %d: physical container was not saved because Auchan Asset Tracker is not available.', 'auchanequipment'),
                $line
            );

            return;
        }

        if (!$asset->getFromDB($assetId)) {
            $out['errors'][] = sprintf(
                __('Line %d: physical container update failed for serial %s.', 'auchanequipment'),
                $line,
                $serial
            );

            return;
        }

        $locationsId = (int) ($asset->fields['locations_id'] ?? 0);
        if ($locationsId <= 0) {
            $out['errors'][] = sprintf(
                __('Line %d: physical container was not saved because the asset has no location.', 'auchanequipment'),
                $line
            );

            return;
        }

        $resolved = self::resolvePhysicalContainerIdFromValue($rawValue, $locationsId);
        if ($resolved['id'] === null) {
            $out['errors'][] = sprintf(
                __('Line %d: could not resolve physical container "%s".', 'auchanequipment'),
                $line,
                $rawValue
            );

            return;
        }

        $containerId = (int) $resolved['id'];
        if ($containerId > 0
            && class_exists('PluginAuchanassettrackerEquipment')
            && method_exists('PluginAuchanassettrackerEquipment', 'containerBelongsToLocation')
            && !PluginAuchanassettrackerEquipment::containerBelongsToLocation($containerId, $locationsId)) {
            $out['errors'][] = sprintf(
                __('Line %d: physical container "%s" is not at the asset location.', 'auchanequipment'),
                $line,
                $rawValue
            );

            return;
        }

        $itemtype = $asset->getType();
        $equipmentId = (int) PluginAuchanassettrackerEquipment::ensureFromGlpiAsset(
            $itemtype,
            $assetId,
            $containerId
        );
        $savedId = -1;
        if (method_exists('PluginAuchanassettrackerEquipment', 'findByGlpiAsset')) {
            $equipment = PluginAuchanassettrackerEquipment::findByGlpiAsset($itemtype, $assetId);
            if (is_array($equipment)) {
                $savedId = (int) ($equipment['plugin_auchanassettracker_containers_id'] ?? -1);
            }
        }

        if ($equipmentId <= 0 || ($savedId >= 0 && $savedId !== $containerId)) {
            $out['errors'][] = sprintf(
                __('Line %d: physical container update failed for serial %s.', 'auchanequipment'),
                $line,
                $serial
            );
        }
    }

    /**
     * Resolve a CSV cell to a physical container id.
     * Accepts id, code, name, or the dropdown label "Name (CODE)". 0 means none.
     *
     * @return array{id:?int}
     */
    public static function resolvePhysicalContainerIdFromValue(string $value, int $locationsId = 0): array
    {
        $value = trim($value);
        if ($value === '') {
            return ['id' => null];
        }
        if ($value === '0') {
            return ['id' => 0];
        }

        global $DB;
        $table = 'glpi_plugin_auchanassettracker_containers';
        if (!isset($DB) || !$DB->tableExists($table)) {
            return ['id' => null];
        }

        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0) {
                foreach ($DB->request([
                    'SELECT' => ['id', 'is_deleted'],
                    'FROM'   => $table,
                    'WHERE'  => ['id' => $id],
                    'LIMIT'  => 1,
                ]) as $row) {
                    if ((int) ($row['is_deleted'] ?? 0) === 0) {
                        return ['id' => $id];
                    }
                }
            }

            return ['id' => null];
        }

        $matches = self::findPhysicalContainerMatches($value);
        if ($matches === []) {
            return ['id' => null];
        }

        if ($locationsId > 0) {
            $atLocation = [];
            foreach ($matches as $row) {
                if ((int) ($row['locations_id'] ?? 0) === $locationsId) {
                    $atLocation[] = $row;
                }
            }
            if ($atLocation !== []) {
                $matches = $atLocation;
            }
        }

        $active = [];
        foreach ($matches as $row) {
            if ((int) ($row['is_active'] ?? 1) === 1) {
                $active[] = $row;
            }
        }
        if ($active !== []) {
            $matches = $active;
        }

        return ['id' => (int) ($matches[0]['id'] ?? 0) ?: null];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function findPhysicalContainerMatches(string $value): array
    {
        global $DB;

        $table = 'glpi_plugin_auchanassettracker_containers';
        $needle = mb_strtolower($value);
        $parsedName = '';
        $parsedCode = '';
        if (preg_match('/^(.*)\s+\(([^)]+)\)\s*$/u', $value, $m)) {
            $parsedName = trim((string) $m[1]);
            $parsedCode = trim((string) $m[2]);
        }

        $matches = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'code', 'locations_id', 'is_active', 'is_deleted'],
            'FROM'   => $table,
            'WHERE'  => ['is_deleted' => 0],
        ]) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            $label = $name;
            if ($code !== '') {
                $label .= ' (' . $code . ')';
            }

            $hit = ($code !== '' && mb_strtolower($code) === $needle)
                || ($name !== '' && mb_strtolower($name) === $needle)
                || ($label !== '' && mb_strtolower($label) === $needle);
            if (!$hit && $parsedCode !== '' && $code !== '' && strcasecmp($code, $parsedCode) === 0) {
                $hit = $parsedName === '' || strcasecmp($name, $parsedName) === 0;
            }
            if ($hit) {
                $matches[] = $row;
            }
        }

        return $matches;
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

    /**
     * Write manufacturer and user onto the asset after GLPI add/update.
     * Other plugins can sync the asset afterwards and clear those columns.
     *
     * @param array<string, mixed> $input
     * @param array{created:int,updated:int,skipped:int,models_created:int,locations_created:int,errors:list<string>} $out
     */
    private static function forceImportedOwnerFields(
        string $assetTable,
        int $assetId,
        array $input,
        int $line,
        string $serial,
        array &$out
    ): void {
        global $DB;

        if ($assetId <= 0 || $assetTable === '' || !isset($DB) || !$DB->tableExists($assetTable)) {
            return;
        }

        $patch = [];
        foreach (['manufacturers_id', 'users_id'] as $column) {
            if (!array_key_exists($column, $input)) {
                continue;
            }
            $wanted = (int) $input[$column];
            if ($wanted < 0) {
                continue;
            }
            if (!$DB->fieldExists($assetTable, $column)) {
                continue;
            }
            $patch[$column] = $wanted;
        }
        if ($patch === []) {
            return;
        }

        $DB->update($assetTable, $patch, ['id' => $assetId]);

        foreach ($patch as $column => $wanted) {
            $stored = null;
            foreach ($DB->request([
                'SELECT' => [$column],
                'FROM'   => $assetTable,
                'WHERE'  => ['id' => $assetId],
                'LIMIT'  => 1,
            ]) as $row) {
                $stored = (int) ($row[$column] ?? 0);
                break;
            }
            if ($stored !== $wanted) {
                $out['errors'][] = sprintf(
                    __('Line %d: could not save %s for serial %s.', 'auchanequipment'),
                    $line,
                    self::importFieldLabel($column),
                    $serial
                );
            }
        }
    }

    public static function resolveDropdownIdFromValue(string $column, string $value, int $entities_id): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if ($value === '0') {
            return 0;
        }

        if ($column === 'users_id' || $column === 'users_id_tech') {
            return self::resolveUserIdFromValue($value);
        }
        if ($column === 'manufacturers_id') {
            return self::resolveOrCreateManufacturerIdFromValue($value, $entities_id);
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
        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0 && self::dropdownIdExists($table, $id)) {
                return $id;
            }
        }

        $byName = self::findDropdownIdByName($table, $value, $entities_id);
        if ($byName > 0) {
            return $byName;
        }

        if (class_exists('Dropdown') && method_exists('Dropdown', 'getDropdownIDByName')) {
            $id = (int) Dropdown::getDropdownIDByName($table, $value, $entities_id);

            return $id > 0 ? $id : 0;
        }

        return 0;
    }

    public static function resolveUserIdFromValue(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '0') {
            return 0;
        }

        global $DB;
        if (!isset($DB) || !$DB->tableExists('glpi_users')) {
            return 0;
        }

        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0 && self::userIdExists($id)) {
                return $id;
            }
        }

        $needle = mb_strtolower($value);
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'realname', 'firstname', 'is_deleted', 'is_active'],
            'FROM'   => 'glpi_users',
        ]) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0 || (int) ($row['is_deleted'] ?? 0) === 1) {
                continue;
            }

            $login = trim((string) ($row['name'] ?? ''));
            $realname = trim((string) ($row['realname'] ?? ''));
            $firstname = trim((string) ($row['firstname'] ?? ''));
            $labels = array_filter([
                $login,
                $realname,
                trim($realname . ' ' . $firstname),
                trim($firstname . ' ' . $realname),
            ], static fn($label) => $label !== '');

            foreach ($labels as $label) {
                if (mb_strtolower($label) === $needle) {
                    return $id;
                }
            }
        }

        if ($DB->tableExists('glpi_useremails')) {
            foreach ($DB->request([
                'SELECT' => ['users_id', 'email'],
                'FROM'   => 'glpi_useremails',
            ]) as $row) {
                $email = trim((string) ($row['email'] ?? ''));
                $id = (int) ($row['users_id'] ?? 0);
                if ($id > 0 && $email !== '' && mb_strtolower($email) === $needle && self::userIdExists($id)) {
                    return $id;
                }
            }
        }

        return 0;
    }

    public static function resolveOrCreateManufacturerIdFromValue(string $value, int $entities_id): int
    {
        $value = trim($value);
        if ($value === '' || $value === '0') {
            return 0;
        }

        global $DB;
        if (!isset($DB) || !$DB->tableExists('glpi_manufacturers')) {
            return 0;
        }

        if (ctype_digit($value)) {
            $id = (int) $value;
            if ($id > 0 && self::dropdownIdExists('glpi_manufacturers', $id)) {
                return $id;
            }
        }

        $found = self::findDropdownIdByName('glpi_manufacturers', $value, $entities_id);
        if ($found > 0) {
            return $found;
        }

        if (class_exists('Manufacturer')) {
            $manufacturer = new Manufacturer();
            $newId = (int) $manufacturer->add([
                'name'        => $value,
                'entities_id' => $entities_id,
            ]);
            if ($newId > 0) {
                return $newId;
            }
        }

        $inserted = $DB->insert('glpi_manufacturers', [
            'name'        => $value,
            'entities_id' => $entities_id,
        ]);
        if (is_int($inserted) && $inserted > 0) {
            return $inserted;
        }
        if ($inserted && method_exists($DB, 'insertId')) {
            return (int) $DB->insertId();
        }

        return 0;
    }

    private static function importFieldLabel(string $column): string
    {
        if ($column === 'manufacturers_id') {
            return __('Manufacturer');
        }
        if ($column === 'users_id') {
            return class_exists('User') ? User::getTypeName(1) : __('User');
        }
        if ($column === 'users_id_tech') {
            return __('Technician in charge');
        }

        return $column;
    }

    private static function userIdExists(int $id): bool
    {
        global $DB;
        if ($id <= 0 || !isset($DB) || !$DB->tableExists('glpi_users')) {
            return false;
        }

        foreach ($DB->request([
            'SELECT' => ['id', 'is_deleted'],
            'FROM'   => 'glpi_users',
            'WHERE'  => ['id' => $id],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['is_deleted'] ?? 0) === 0;
        }

        return false;
    }

    private static function dropdownIdExists(string $table, int $id): bool
    {
        global $DB;
        if ($id <= 0 || $table === '' || !isset($DB) || !$DB->tableExists($table)) {
            return false;
        }

        $where = ['id' => $id];
        if (method_exists($DB, 'fieldExists') && $DB->fieldExists($table, 'is_deleted')) {
            $where['is_deleted'] = 0;
        }

        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => $where,
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['id'] ?? 0) === $id;
        }

        return false;
    }

    private static function findDropdownIdByName(string $table, string $value, int $entities_id): int
    {
        global $DB;
        if ($table === '' || $value === '' || !isset($DB) || !$DB->tableExists($table)) {
            return 0;
        }

        $needle = mb_strtolower($value);
        $hasName = !method_exists($DB, 'fieldExists') || $DB->fieldExists($table, 'name');
        $hasComplete = method_exists($DB, 'fieldExists') && $DB->fieldExists($table, 'completename');
        $hasDeleted = method_exists($DB, 'fieldExists') && $DB->fieldExists($table, 'is_deleted');
        $hasEntity = method_exists($DB, 'fieldExists') && $DB->fieldExists($table, 'entities_id');
        $hasRecursive = method_exists($DB, 'fieldExists') && $DB->fieldExists($table, 'is_recursive');

        if (!$hasName && !$hasComplete) {
            return 0;
        }

        $select = ['id'];
        if ($hasName) {
            $select[] = 'name';
        }
        if ($hasComplete) {
            $select[] = 'completename';
        }
        if ($hasEntity) {
            $select[] = 'entities_id';
        }
        if ($hasRecursive) {
            $select[] = 'is_recursive';
        }
        if ($hasDeleted) {
            $select[] = 'is_deleted';
        }

        $fallback = 0;
        foreach ($DB->request([
            'SELECT' => $select,
            'FROM'   => $table,
        ]) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            if ($hasDeleted && (int) ($row['is_deleted'] ?? 0) === 1) {
                continue;
            }

            $name = $hasName ? trim((string) ($row['name'] ?? '')) : '';
            $complete = $hasComplete ? trim((string) ($row['completename'] ?? '')) : '';
            $matched = ($name !== '' && mb_strtolower($name) === $needle)
                || ($complete !== '' && mb_strtolower($complete) === $needle);
            if (!$matched) {
                continue;
            }

            if ($hasEntity) {
                $rowEntity = (int) ($row['entities_id'] ?? 0);
                $recursive = $hasRecursive && (int) ($row['is_recursive'] ?? 0) === 1;
                if ($rowEntity === $entities_id || $recursive || $rowEntity === 0) {
                    return $id;
                }
                if ($fallback === 0) {
                    $fallback = $id;
                }
                continue;
            }

            return $id;
        }

        return $fallback;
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
