<?php

class PluginAuchanequipmentComputerfield extends CommonDBTM
{
    public static $rightname = 'computer';

    /** @var list<string> */
    public const ASSET_FIELD_POST_KEYS = [
        'auchan_acquisition_date',
        'auchan_acquisition_price',
        'auchan_warranty_months',
        'auchan_position_id',
    ];

    public static function getSupportedItemtypes(): array
    {
        return PluginAuchanequipmentAssetregistry::getSupportedItemtypes();
    }

    public static function isSupportedItemtype(string $itemtype): bool
    {
        return PluginAuchanequipmentAssetregistry::isSupportedItemtype($itemtype);
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_computerfields';
    }

    public static function ensureSchema(): void
    {
        global $DB;

        $table = self::getTable();
        if (!$DB->tableExists($table)) {
            return;
        }

        if (!$DB->fieldExists($table, 'itemtype')) {
            $DB->doQuery(
                "ALTER TABLE `$table` ADD `itemtype` VARCHAR(100) NOT NULL DEFAULT 'Computer' AFTER `id`"
            );
        }
        if (!$DB->fieldExists($table, 'items_id')) {
            $DB->doQuery(
                "ALTER TABLE `$table` ADD `items_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `itemtype`"
            );
        }

        if ($DB->fieldExists($table, 'computers_id')) {
            $DB->doQuery(
                "UPDATE `$table` SET `itemtype` = 'Computer', `items_id` = `computers_id`"
                . " WHERE (`items_id` = 0 OR `items_id` IS NULL) AND `computers_id` > 0"
            );
        }

        if (self::tableIndexExists($table, 'computers_id')) {
            $DB->doQuery("ALTER TABLE `$table` DROP INDEX `computers_id`");
        }
        if (!self::tableIndexExists($table, 'asset_uniq')) {
            $DB->doQuery(
                "ALTER TABLE `$table` ADD UNIQUE KEY `asset_uniq` (`itemtype`, `items_id`)"
            );
        }
    }

    private static function tableIndexExists(string $table, string $indexName): bool
    {
        global $DB;

        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)
            || !preg_match('/^[a-zA-Z0-9_]+$/', $indexName)) {
            return false;
        }

        $result = $DB->doQuery("SHOW INDEX FROM `$table` WHERE Key_name = '$indexName'");
        if ($result === false) {
            return false;
        }

        if ($result instanceof mysqli_result) {
            $exists = $result->num_rows > 0;
            $result->free();

            return $exists;
        }

        if (is_object($result) && method_exists($result, 'num_rows')) {
            return $result->num_rows() > 0;
        }

        return false;
    }

    public static function hasAssetFieldPostData(array $post): bool
    {
        foreach (self::ASSET_FIELD_POST_KEYS as $key) {
            if (array_key_exists($key, $post)) {
                return true;
            }
        }
        foreach (array_keys($post) as $key) {
            $key = (string) $key;
            if (str_starts_with($key, '_date_auchan_acquisition')) {
                return true;
            }
        }

        return false;
    }

    /** @deprecated Use hasAssetFieldPostData() */
    public static function hasAuchanPostData(array $post): bool
    {
        return self::hasAssetFieldPostData($post);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public static function normalizePost(array $post): array
    {
        foreach ($post as $key => $value) {
            if (!is_string($key) || !str_starts_with($key, '_date_')) {
                continue;
            }
            $name = substr($key, strlen('_date_'));
            if ($name !== '' && str_starts_with($name, 'auchan_')
                && (!isset($post[$name]) || trim((string) $post[$name]) === '')) {
                $post[$name] = $value;
            }
        }

        if (isset($post['_dates']) && is_array($post['_dates'])) {
            $nested = trim((string) ($post['_dates']['auchan_acquisition_date'] ?? ''));
            if ($nested !== '' && (!isset($post['auchan_acquisition_date']) || trim((string) $post['auchan_acquisition_date']) === '')) {
                $post['auchan_acquisition_date'] = $nested;
            }
        }

        return $post;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function extractAcquisitionDateFromPost(array $post): string
    {
        $post = self::normalizePost($post);
        foreach (['auchan_acquisition_date', '_date_auchan_acquisition_date'] as $key) {
            $value = trim((string) ($post[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $existing
     */
    public static function resolveWarrantyExpiryForSave(
        string $acquisitionDate,
        int $warrantyMonths,
        array $existing
    ): ?string {
        $expiry = PluginAuchanequipmentFormui::computeWarrantyExpiry(
            $acquisitionDate !== '' ? $acquisitionDate : null,
            $warrantyMonths
        );
        if ($expiry !== null) {
            return $expiry;
        }

        if ($existing === []) {
            return null;
        }

        $dbDate   = (string) ($existing['acquisition_date'] ?? '');
        $dbMonths = (int) ($existing['warranty_months'] ?? 0);
        $dateForCompute = $acquisitionDate !== '' ? $acquisitionDate : $dbDate;
        $monthsForCompute = $warrantyMonths > 0 ? $warrantyMonths : $dbMonths;

        if ($dateForCompute !== '' && $monthsForCompute > 0) {
            $expiry = PluginAuchanequipmentFormui::computeWarrantyExpiry(
                $dateForCompute,
                $monthsForCompute
            );
            if ($expiry !== null) {
                return $expiry;
            }
        }

        $stored = (string) ($existing['warranty_expiry_date'] ?? '');

        return $stored !== '' ? $stored : null;
    }

    /**
     * @param array<string, mixed> $existing
     * @return array{0: string, 1: int}
     */
    public static function mergeFieldValuesFromExisting(
        string $acquisitionDate,
        int $warrantyMonths,
        array $existing
    ): array {
        if ($existing === []) {
            return [$acquisitionDate, $warrantyMonths];
        }
        if ($acquisitionDate === '') {
            $acquisitionDate = (string) ($existing['acquisition_date'] ?? '');
        }
        if ($warrantyMonths <= 0) {
            $warrantyMonths = (int) ($existing['warranty_months'] ?? 0);
        }

        return [$acquisitionDate, $warrantyMonths];
    }

    public static function formatWarrantyExpiryForDisplay(
        string $acquisitionDate,
        int $warrantyMonths
    ): string
    {
        if ($acquisitionDate === '' || $warrantyMonths <= 0) {
            return '';
        }
        $computed = PluginAuchanequipmentFormui::computeWarrantyExpiry(
            $acquisitionDate,
            $warrantyMonths
        );
        if ($computed === null || $computed === '') {
            return '';
        }

        return Html::convDate($computed);
    }

    public static function getPositionIdFromPost(array $post): int
    {
        return (int) ($post[PluginAuchanequipmentFormui::POSITION_FIELD_NAME] ?? 0);
    }

    public static function deleteForItem(CommonDBTM $item): void
    {
        global $DB;

        $itemsId = (int) $item->getID();
        $itemtype = $item::getType();
        if ($itemsId <= 0 || !self::isSupportedItemtype($itemtype) || !$DB->tableExists(self::getTable())) {
            return;
        }

        $resolvedType = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolvedType !== null) {
            $itemtype = $resolvedType;
        }

        $DB->delete(self::getTable(), [
            'itemtype' => $itemtype,
            'items_id' => $itemsId,
        ]);
    }

    /** @deprecated Use deleteForItem() */
    public static function deleteForComputer(Computer $item): void
    {
        self::deleteForItem($item);
    }

    public static function getForAsset(string $itemtype, int $itemsId): array
    {
        global $DB;

        self::ensureSchema();

        if ($itemsId <= 0 || !self::isSupportedItemtype($itemtype) || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $resolvedType = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolvedType !== null) {
            $itemtype = $resolvedType;
        }

        $iter = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [
                'itemtype' => $itemtype,
                'items_id' => $itemsId,
            ],
            'LIMIT' => 1,
        ]);
        foreach ($iter as $row) {
            return $row;
        }

        return [];
    }

    public static function getForComputer(int $computersId): array
    {
        return self::getForAsset('Computer', $computersId);
    }

    public static function saveForAsset(string $itemtype, int $itemsId, array $post): bool
    {
        global $DB;

        self::ensureSchema();

        if ($itemsId <= 0 || !self::isSupportedItemtype($itemtype) || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $resolvedType = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolvedType !== null) {
            $itemtype = $resolvedType;
        }

        $post = self::normalizePost($post);
        $existing = self::getForAsset($itemtype, $itemsId);

        $acquisitionRaw = self::extractAcquisitionDateFromPost($post);
        $acquisitionDate = PluginAuchanequipmentFormui::normalizeDateToYmd($acquisitionRaw)
            ?? ($acquisitionRaw !== '' ? $acquisitionRaw : '');

        $acquisitionPrice = null;
        if (array_key_exists('auchan_acquisition_price', $post)
            && PluginAuchanequipmentTicketintervention::isNumericFieldFilled($post['auchan_acquisition_price'])) {
            $acquisitionPrice = (float) $post['auchan_acquisition_price'];
        } elseif ($existing !== []) {
            $acquisitionPrice = (float) ($existing['acquisition_price'] ?? 0);
        } else {
            $acquisitionPrice = 0.0;
        }

        $warrantyMonths = null;
        if (array_key_exists('auchan_warranty_months', $post)
            && PluginAuchanequipmentTicketintervention::isNumericFieldFilled($post['auchan_warranty_months'])) {
            $warrantyMonths = (int) $post['auchan_warranty_months'];
        } elseif ($existing !== []) {
            $warrantyMonths = (int) ($existing['warranty_months'] ?? 0);
        } else {
            $warrantyMonths = 0;
        }

        if ($acquisitionDate === '' && $existing !== []) {
            $acquisitionDate = (string) ($existing['acquisition_date'] ?? '');
        }

        $positionId = self::getPositionIdFromPost($post);
        if ($positionId <= 0 && $existing !== []) {
            $positionId = (int) ($existing['position_id'] ?? 0);
        }

        $explicitExpiry = trim((string) ($post['auchan_warranty_expiry_date'] ?? ''));
        if ($existing === []
            && $acquisitionDate === ''
            && $positionId <= 0
            && $explicitExpiry === ''
            && !array_key_exists('auchan_acquisition_price', $post)
            && !array_key_exists('auchan_warranty_months', $post)
            && !array_key_exists(PluginAuchanequipmentFormui::POSITION_FIELD_NAME, $post)
            && !array_key_exists('auchan_warranty_expiry_date', $post)) {
            return true;
        }

        $warrantyExpiry = self::resolveWarrantyExpiryForSave(
            $acquisitionDate,
            $warrantyMonths,
            $existing
        );
        $explicitExpiry = PluginAuchanequipmentFormui::normalizeDateToYmd(
            trim((string) ($post['auchan_warranty_expiry_date'] ?? ''))
        );

        $data = [
            'itemtype'          => $itemtype,
            'items_id'          => $itemsId,
            'acquisition_date'  => $acquisitionDate !== '' ? $acquisitionDate : null,
            'acquisition_price' => $acquisitionPrice,
            'warranty_months'   => $warrantyMonths,
            'position_id'       => $positionId,
        ];
        if ($itemtype === 'Computer' && $DB->fieldExists(self::getTable(), 'computers_id')) {
            $data['computers_id'] = $itemsId;
        }
        if ($explicitExpiry !== null && $explicitExpiry !== '') {
            $data['warranty_expiry_date'] = $explicitExpiry;
        } elseif ($warrantyExpiry !== null) {
            $data['warranty_expiry_date'] = $warrantyExpiry;
        }

        $obj = new self();
        if ($existing !== []) {
            $data['id'] = (int) $existing['id'];

            return (bool) $obj->update($data);
        }

        return (bool) $obj->add($data);
    }

    public static function saveForComputer(int $computersId, array $post): bool
    {
        return self::saveForAsset('Computer', $computersId, $post);
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function validatePost(array $post)
    {
        $errors = [];

        if (self::extractAcquisitionDateFromPost($post) === '') {
            $errors[] = __('Acquisition date is mandatory.', 'auchanequipment');
        }
        if (!PluginAuchanequipmentTicketintervention::isNumericFieldFilled($post['auchan_acquisition_price'] ?? '')) {
            $errors[] = __('Acquisition price is mandatory.', 'auchanequipment');
        }
        if (!PluginAuchanequipmentTicketintervention::isNumericFieldFilled($post['auchan_warranty_months'] ?? '')) {
            $errors[] = __('Warranty period is mandatory.', 'auchanequipment');
        }
        if (!array_key_exists(PluginAuchanequipmentFormui::POSITION_FIELD_NAME, $post)
            || trim((string) ($post[PluginAuchanequipmentFormui::POSITION_FIELD_NAME] ?? '')) === '') {
            $errors[] = __('Position is mandatory.', 'auchanequipment');
        }

        if ($errors !== []) {
            foreach ($errors as $msg) {
                Session::addMessageAfterRedirect($msg, false, ERROR);
            }

            return false;
        }

        return $post;
    }

    public static function showOnAssetForm(CommonDBTM $item, bool $canedit): void
    {
        $itemtype = $item::getType();
        $itemsId  = (int) $item->getID();
        $row      = $itemsId > 0 ? self::getForAsset($itemtype, $itemsId) : [];

        $positionId = (int) ($row['position_id'] ?? 0);
        $acquisitionDate = (string) ($row['acquisition_date'] ?? '');
        $acquisitionPrice = PluginAuchanequipmentTicketintervention::formatNumericForFormDisplay(
            $row,
            'acquisition_price'
        );
        $warrantyMonths = PluginAuchanequipmentTicketintervention::formatNumericForFormDisplay(
            $row,
            'warranty_months'
        );
        $warrantyExpiryDisplay = self::formatWarrantyExpiryForDisplay(
            $acquisitionDate,
            (int) $warrantyMonths
        );

        $expiryId = 'auchan_warranty_expiry_display';

        PluginAuchanequipmentFormui::openFieldsContainer('auchan-computer-fields');

        ob_start();
        Html::showDateField('auchan_acquisition_date', [
            'value'      => $acquisitionDate,
            'maybeempty' => false,
            'canedit'    => $canedit,
        ]);
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Acquisition date', 'auchanequipment'),
            (string) ob_get_clean(),
            ['mandatory' => true, 'field_id' => 'auchan_acquisition_date']
        );

        $priceId = PluginAuchanequipmentFormui::fieldDomId('auchan_acquisition_price');
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Acquisition price', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_acquisition_price',
                $acquisitionPrice,
                $canedit,
                ['id' => $priceId]
            ),
            ['mandatory' => true, 'field_id' => $priceId]
        );

        $monthsId = PluginAuchanequipmentFormui::fieldDomId('auchan_warranty_months');
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Warranty period (months)', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_warranty_months',
                $warrantyMonths,
                $canedit,
                ['id' => $monthsId]
            ),
            ['mandatory' => true, 'field_id' => $monthsId]
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Warranty expiry date', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderComputedDisplayInput(
                'warranty_expiry',
                $warrantyExpiryDisplay,
                ['id' => $expiryId]
            ),
            ['field_id' => $expiryId]
        );

        $positionDropdown = PluginAuchanequipmentFormui::renderPositionDropdown($positionId, $canedit);
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Position', 'auchanequipment'),
            $positionDropdown['html'],
            ['mandatory' => true, 'field_id' => $positionDropdown['field_id']]
        );

        PluginAuchanequipmentFormui::closeFieldsContainer();

        // Ensure Service card tab sits directly under Main (GLPI appends plugin tabs at the end).
        echo Html::scriptBlock(<<<'JS'
(function () {
    function move() {
        if (typeof window.moveAuchanServiceCardTabToTop === 'function') {
            window.moveAuchanServiceCardTabToTop();
            return;
        }
        if (typeof window.scheduleAuchanServiceCardTabMove === 'function') {
            window.scheduleAuchanServiceCardTabMove();
        }
    }
    move();
    setTimeout(move, 0);
    setTimeout(move, 100);
    setTimeout(move, 400);
})();
JS
        );
    }

    /** @deprecated Use showOnAssetForm() */
    public static function showOnComputerForm(Computer $computer, bool $canedit): void
    {
        self::showOnAssetForm($computer, $canedit);
    }
}
