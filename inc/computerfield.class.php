<?php

class PluginAuchanequipmentComputerfield extends CommonDBTM
{
    public static $rightname = 'computer';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_computerfields';
    }

    public static function hasAuchanPostData(array $post): bool
    {
        foreach (array_keys($post) as $key) {
            if (str_starts_with((string) $key, 'auchan_')) {
                return true;
            }
        }
        return false;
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
    ): string {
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

    public static function deleteForComputer(Computer $item): void
    {
        global $DB;

        $computersId = (int) $item->getID();
        if ($computersId <= 0 || !$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), ['computers_id' => $computersId]);
    }

    public static function getForComputer(int $computersId): array
    {
        global $DB;

        if ($computersId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }
        $iter = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['computers_id' => $computersId],
            'LIMIT' => 1,
        ]);
        foreach ($iter as $row) {
            return $row;
        }
        return [];
    }

    public static function saveForComputer(int $computersId, array $post): bool
    {
        global $DB;

        if ($computersId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $post = self::normalizePost($post);
        $existing = self::getForComputer($computersId);

        $acquisitionRaw = self::extractAcquisitionDateFromPost($post);
        $acquisitionDate = PluginAuchanequipmentFormui::normalizeDateToYmd($acquisitionRaw)
            ?? ($acquisitionRaw !== '' ? $acquisitionRaw : '');
        $acquisitionPrice = (float) ($post['auchan_acquisition_price'] ?? 0);
        $warrantyMonths = (int) ($post['auchan_warranty_months'] ?? 0);
        $positionId = self::getPositionIdFromPost($post);

        [$acquisitionDate, $warrantyMonths] = self::mergeFieldValuesFromExisting(
            $acquisitionDate,
            $warrantyMonths,
            $existing
        );

        $warrantyExpiry = self::resolveWarrantyExpiryForSave(
            $acquisitionDate,
            $warrantyMonths,
            $existing
        );
        $explicitExpiry = PluginAuchanequipmentFormui::normalizeDateToYmd(
            trim((string) ($post['auchan_warranty_expiry_date'] ?? ''))
        );

        $data = [
            'computers_id'      => $computersId,
            'acquisition_date'  => $acquisitionDate !== '' ? $acquisitionDate : null,
            'acquisition_price' => $acquisitionPrice,
            'warranty_months'   => $warrantyMonths,
            'position_id'       => $positionId,
        ];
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

    /**
     * @return array<string, mixed>|false
     */
    public static function validatePost(array $post)
    {
        $errors = [];

        if (self::extractAcquisitionDateFromPost($post) === '') {
            $errors[] = __('Acquisition date is mandatory.', 'auchanequipment');
        }
        if (trim((string) ($post['auchan_acquisition_price'] ?? '')) === '') {
            $errors[] = __('Acquisition price is mandatory.', 'auchanequipment');
        }
        if (trim((string) ($post['auchan_warranty_months'] ?? '')) === '') {
            $errors[] = __('Warranty period is mandatory.', 'auchanequipment');
        }
        if (self::getPositionIdFromPost($post) <= 0) {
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

    public static function showOnComputerForm(Computer $computer, bool $canedit): void
    {
        $row = self::getForComputer((int) $computer->getID());
        $positionId = (int) ($row['position_id'] ?? 0);

        $acquisitionDate = (string) ($row['acquisition_date'] ?? '');
        $acquisitionPrice = isset($row['acquisition_price']) ? (string) $row['acquisition_price'] : '';
        $warrantyMonths = isset($row['warranty_months']) ? (string) $row['warranty_months'] : '';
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
    }
}
