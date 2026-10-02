<?php

class PluginAuchanequipmentTicketintervention extends CommonDBTM
{
    public static $rightname = 'ticket';

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_ticketinterventions';
    }

    public static function ensureSchema(): void
    {
        global $DB;

        $resolutionTable = PluginAuchanequipmentResolutiontype::getTable();
        if (!$DB->tableExists($resolutionTable)) {
            $DB->doQuery(
                "CREATE TABLE IF NOT EXISTS `$resolutionTable` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(255) NOT NULL DEFAULT '',
                    `comment` TEXT DEFAULT NULL,
                    `date_creation` TIMESTAMP NULL DEFAULT NULL,
                    `date_mod` TIMESTAMP NULL DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `name` (`name`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }

        $table = self::getTable();
        if (!$DB->tableExists($table)) {
            return;
        }

        if ($DB->fieldExists($table, 'solution_type')) {
            $DB->doQuery("ALTER TABLE `$table` MODIFY `solution_type` VARCHAR(255) DEFAULT NULL");
        }
        if (!$DB->fieldExists($table, 'resolution_type')) {
            $DB->doQuery(
                "ALTER TABLE `$table` ADD `resolution_type` VARCHAR(255) DEFAULT NULL AFTER `tickets_id`"
            );
        }
    }

    public static function deleteForTicket(Ticket $item): void
    {
        global $DB;

        $ticketsId = (int) $item->getID();
        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return;
        }

        $DB->delete(self::getTable(), ['tickets_id' => $ticketsId]);
    }

    public static function getForTicket(int $ticketsId): array
    {
        global $DB;

        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }
        $iter = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['tickets_id' => $ticketsId],
            'LIMIT' => 1,
        ]);
        foreach ($iter as $row) {
            return $row;
        }
        return [];
    }

    public static function computeHourlyRate(float $labourCost, float $hours): float
    {
        if ($hours <= 0) {
            return 0.0;
        }
        return round($labourCost / $hours, 2);
    }

    public static function computeTotal(array $data): float
    {
        $labourType = (string) ($data['labour_type'] ?? '');
        $total = 0.0;
        if ($labourType === 'internal') {
            $total += (float) ($data['labour_cost'] ?? 0);
        } elseif ($labourType === 'external') {
            $total += (float) ($data['partner_cost'] ?? 0);
            $total += (float) ($data['travel_cost'] ?? 0);
        }
        return round($total, 2);
    }

    public static function formatNumericDisplay($value): string
    {
        if ($value === null) {
            return '';
        }

        $stringValue = trim((string) $value);
        if ($stringValue === '') {
            return '';
        }

        return $stringValue;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function formatNumericForFormDisplay(array $row, string $field, bool $hideZero = false): string
    {
        if ($row === [] || !array_key_exists($field, $row)) {
            return '';
        }

        $value = (string) $row[$field];
        if (!self::isNumericFieldFilled($value)) {
            return '';
        }

        if ($hideZero && is_numeric($value) && (float) $value == 0.0) {
            return '';
        }

        if (!$hideZero && is_numeric($value) && (float) $value == 0.0) {
            $hasSavedContext = trim((string) ($row['acquisition_date'] ?? '')) !== ''
                || trim((string) ($row['solution_type'] ?? '')) !== ''
                || trim((string) ($row['labour_type'] ?? '')) !== '';
            $hasOtherNumeric = false;
            foreach (['acquisition_price', 'warranty_months', 'labour_cost', 'labour_hours', 'partner_cost', 'travel_cost', 'travel_distance_km'] as $otherField) {
                if ($otherField === $field) {
                    continue;
                }
                $otherValue = (string) ($row[$otherField] ?? '');
                if (self::isNumericFieldFilled($otherValue) && (float) $otherValue != 0.0) {
                    $hasOtherNumeric = true;
                    break;
                }
            }
            if (!$hasSavedContext && !$hasOtherNumeric) {
                return '';
            }
        }

        return self::formatNumericDisplay($value);
    }

    public static function formatInterventionNumericForFormDisplay(array $row, string $field): string
    {
        return self::formatNumericForFormDisplay($row, $field, true);
    }

    public static function isNumericFieldFilled($value): bool
    {
        if ($value === null) {
            return false;
        }

        return trim((string) $value) !== '';
    }

    /**
     * Align plugin intervention POST keys with GLPI native solution form fields.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public static function normalizeInterventionPost(array $post): array
    {
        $solutionField = PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME;
        if ((int) ($post[$solutionField] ?? 0) <= 0) {
            foreach (['solutiontypes_id', 'solutiontype_id'] as $altKey) {
                $altId = (int) ($post[$altKey] ?? 0);
                if ($altId > 0) {
                    $post[$solutionField] = $altId;
                    break;
                }
            }
        }

        return $post;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function hasMeaningfulInterventionData(array $post): bool
    {
        if ((int) ($post[PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME] ?? 0) > 0) {
            return true;
        }
        if ((int) ($post[PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME] ?? 0) > 0) {
            return true;
        }
        if ((int) ($post[PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME] ?? 0) > 0) {
            return true;
        }
        if ((int) ($post[PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME] ?? 0) > 0) {
            return true;
        }

        foreach ([
            'auchan_parts_supplier',
            'auchan_parts_product_code',
            'auchan_partner_name',
            'auchan_partner_invoice_no',
        ] as $key) {
            if (trim((string) ($post[$key] ?? '')) !== '') {
                return true;
            }
        }

        foreach ([
            'auchan_labour_cost',
            'auchan_labour_hours',
            'auchan_partner_cost',
            'auchan_travel_cost',
            'auchan_travel_distance_km',
        ] as $key) {
            if (self::isNumericFieldFilled($post[$key] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public static function mergeMeaningfulPostOverrides(array $base, array $post): array
    {
        $dropdownKeys = [
            PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME,
        ];
        $numericKeys = [
            'auchan_labour_cost',
            'auchan_labour_hours',
            'auchan_partner_cost',
            'auchan_travel_cost',
            'auchan_travel_distance_km',
        ];
        $stringKeys = [
            'auchan_parts_supplier',
            'auchan_parts_product_code',
            'auchan_partner_name',
            'auchan_partner_invoice_no',
        ];

        foreach ($post as $key => $value) {
            $key = (string) $key;
            if (in_array($key, $dropdownKeys, true)) {
                if ((int) $value > 0) {
                    $base[$key] = (int) $value;
                }
                continue;
            }
            if (in_array($key, $numericKeys, true)) {
                if (self::isNumericFieldFilled($value)) {
                    $base[$key] = trim((string) $value);
                }
                continue;
            }
            if (in_array($key, $stringKeys, true) && array_key_exists($key, $post)) {
                $base[$key] = trim((string) $value);
            }
        }

        return $base;
    }

    public static function saveForTicket(int $ticketsId, array $post): bool
    {
        global $DB;

        if ($ticketsId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $existing = self::getForTicket($ticketsId);
        $post = self::mergeMeaningfulPostOverrides(
            self::buildPostFromSavedIntervention($ticketsId),
            self::normalizeInterventionPost($post)
        );

        if ($existing === [] && !self::hasMeaningfulInterventionData($post)) {
            return false;
        }

        $resolutionId = (int) ($post[PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME] ?? 0);
        $solutionId = (int) ($post[PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME] ?? 0);
        $labourId = (int) ($post[PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME] ?? 0);
        $warrantyId = (int) ($post[PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME] ?? 0);

        $resolutionType = PluginAuchanequipmentFormui::resolveResolutionTypeNameFromId($resolutionId);
        if ($resolutionType === '' && $existing !== []) {
            $resolutionType = (string) ($existing['resolution_type'] ?? '');
        }

        $solutionType = PluginAuchanequipmentFormui::resolveSolutionTypeNameFromId($solutionId);
        if ($solutionType === '' && $existing !== []) {
            $solutionType = (string) ($existing['solution_type'] ?? '');
        }

        $labourType = PluginAuchanequipmentFormui::resolveCommentFromDropdownId(
            PluginAuchanequipmentLabourtype::class,
            $labourId
        );
        if ($labourType === '' && $existing !== []) {
            $labourType = (string) ($existing['labour_type'] ?? '');
        }

        $warrantyComment = PluginAuchanequipmentFormui::resolveCommentFromDropdownId(
            PluginAuchanequipmentWarrantyanswer::class,
            $warrantyId
        );
        if ($warrantyComment === '' && $existing !== []) {
            $warrantyComment = ((int) ($existing['covered_by_warranty'] ?? 0)) === 1 ? '1' : '0';
        }
        $coveredByWarranty = self::resolveCoveredByWarrantyForSave($post, $existing, $warrantyComment);

        $labourCost = self::resolveNumericForSave($post, $existing, 'auchan_labour_cost', 'labour_cost');
        $labourHours = self::resolveNumericForSave($post, $existing, 'auchan_labour_hours', 'labour_hours');
        $partnerCost = self::resolveNumericForSave($post, $existing, 'auchan_partner_cost', 'partner_cost');
        $travelCost = self::resolveNumericForSave($post, $existing, 'auchan_travel_cost', 'travel_cost');
        $travelDistance = self::resolveNumericForSave($post, $existing, 'auchan_travel_distance_km', 'travel_distance_km');

        $data = [
            'tickets_id'          => $ticketsId,
            'resolution_type'     => $resolutionType,
            'solution_type'       => $solutionType,
            'labour_type'         => $labourType,
            'parts_supplier'      => array_key_exists('auchan_parts_supplier', $post)
                ? trim((string) ($post['auchan_parts_supplier'] ?? ''))
                : (string) ($existing['parts_supplier'] ?? ''),
            'parts_product_code'  => array_key_exists('auchan_parts_product_code', $post)
                ? trim((string) ($post['auchan_parts_product_code'] ?? ''))
                : (string) ($existing['parts_product_code'] ?? ''),
            'labour_cost'         => $labourCost ?? 0.0,
            'labour_hours'        => $labourHours ?? 0.0,
            'labour_hourly_rate'  => self::computeHourlyRate($labourCost ?? 0.0, $labourHours ?? 0.0),
            'partner_cost'        => $partnerCost ?? 0.0,
            'partner_name'        => array_key_exists('auchan_partner_name', $post)
                ? trim((string) ($post['auchan_partner_name'] ?? ''))
                : (string) ($existing['partner_name'] ?? ''),
            'partner_invoice_no'  => array_key_exists('auchan_partner_invoice_no', $post)
                ? trim((string) ($post['auchan_partner_invoice_no'] ?? ''))
                : (string) ($existing['partner_invoice_no'] ?? ''),
            'travel_cost'         => $travelCost ?? 0.0,
            'travel_distance_km'  => $travelDistance ?? 0.0,
            'covered_by_warranty' => $coveredByWarranty,
        ];
        $data['total_cost'] = self::computeTotal($data);

        $obj = new self();
        if ($existing !== []) {
            $data['id'] = (int) $existing['id'];
            return (bool) $obj->update($data);
        }

        return (bool) $obj->add($data);
    }

    /**
     * Merge saved intervention values when the close action does not resubmit plugin fields.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public static function mergeSavedInterventionForValidation(int $ticketsId, array $post): array
    {
        if ($ticketsId <= 0) {
            return $post;
        }

        return self::mergeMeaningfulPostOverrides(
            self::buildPostFromSavedIntervention($ticketsId),
            $post
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildPostFromSavedIntervention(int $ticketsId): array
    {
        $row = self::getForTicket($ticketsId);
        if ($row === []) {
            return [];
        }

        $get = static fn(string $k): string => isset($row[$k]) ? (string) $row[$k] : '';

        $post = [];

        $resolutionId = PluginAuchanequipmentFormui::resolveResolutionTypeIdFromStored($get('resolution_type'));
        if ($resolutionId > 0) {
            $post[PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME] = $resolutionId;
        }

        $solutionId = PluginAuchanequipmentFormui::resolveSolutionTypeIdFromStored($get('solution_type'));
        if ($solutionId > 0) {
            $post[PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME] = $solutionId;
        }

        $labourId = PluginAuchanequipmentFormui::resolveDropdownIdByComment(
            PluginAuchanequipmentLabourtype::class,
            $get('labour_type')
        );
        if ($labourId > 0) {
            $post[PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME] = $labourId;
        }

        $warrantyId = PluginAuchanequipmentFormui::resolveDropdownIdByComment(
            PluginAuchanequipmentWarrantyanswer::class,
            isset($row['covered_by_warranty']) ? (string) (int) $row['covered_by_warranty'] : ''
        );
        if ($warrantyId > 0) {
            $post[PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME] = $warrantyId;
        }

        foreach ([
            'auchan_parts_supplier'     => 'parts_supplier',
            'auchan_parts_product_code' => 'parts_product_code',
            'auchan_labour_cost'        => 'labour_cost',
            'auchan_labour_hours'       => 'labour_hours',
            'auchan_partner_cost'       => 'partner_cost',
            'auchan_partner_name'       => 'partner_name',
            'auchan_partner_invoice_no' => 'partner_invoice_no',
            'auchan_travel_cost'        => 'travel_cost',
            'auchan_travel_distance_km' => 'travel_distance_km',
        ] as $postKey => $rowKey) {
            $value = $get($rowKey);
            if ($value === '') {
                continue;
            }
            if (in_array($rowKey, [
                'labour_cost',
                'labour_hours',
                'partner_cost',
                'travel_cost',
                'travel_distance_km',
            ], true)) {
                if (!self::isNumericFieldFilled($value)) {
                    continue;
                }
                if (is_numeric($value) && (float) $value == 0.0) {
                    continue;
                }
            }
            $post[$postKey] = $value;
        }

        return $post;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $existing
     */
    private static function resolveCoveredByWarrantyForSave(array $post, array $existing, string $warrantyComment): int
    {
        if ($warrantyComment === '1') {
            return 1;
        }
        if ($warrantyComment === '0') {
            return 0;
        }
        if (array_key_exists(PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME, $post)) {
            return 0;
        }

        return (int) ($existing['covered_by_warranty'] ?? 0);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $existing
     */
    private static function resolveNumericForSave(
        array $post,
        array $existing,
        string $postKey,
        string $rowKey
    ): ?float {
        if (array_key_exists($postKey, $post) && self::isNumericFieldFilled($post[$postKey])) {
            return (float) $post[$postKey];
        }
        if ($existing !== [] && self::isNumericFieldFilled($existing[$rowKey] ?? '')) {
            return (float) $existing[$rowKey];
        }

        return null;
    }

    /**
     * Soft save: intervention (solution/labour) rules when that data is present.
     * Resolution type is never required on a normal Save.
     *
     * @return array<string, mixed>|false
     */
    public static function validatePostForSave(array $post)
    {
        $post = self::normalizeInterventionPost($post);
        if (!self::hasMeaningfulSolutionLabourData($post)) {
            return $post;
        }

        return self::validateSolutionLabourRequiredFields($post);
    }

    /**
     * Solve / add solution for monitored categories: solution type + labour rules.
     *
     * @return array<string, mixed>|false
     */
    public static function validatePostForClosure(array $post)
    {
        $post = self::normalizeInterventionPost($post);

        return self::validateSolutionLabourRequiredFields($post);
    }

    /**
     * Resolution type mandatory only when solving or adding a solution (Incident tickets).
     *
     * @return array<string, mixed>|false
     */
    public static function validateResolutionTypeForClosure(array $post)
    {
        $post = self::normalizeInterventionPost($post);
        if ((int) ($post[PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME] ?? 0) <= 0) {
            Session::addMessageAfterRedirect(
                __('Resolution type is mandatory when adding a solution or closing the ticket.', 'auchanequipment'),
                false,
                ERROR
            );

            return false;
        }

        return $post;
    }

    /**
     * @param array<string, mixed> $post
     */
    public static function hasMeaningfulSolutionLabourData(array $post): bool
    {
        if ((int) ($post[PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME] ?? 0) > 0) {
            return true;
        }
        if ((int) ($post[PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME] ?? 0) > 0) {
            return true;
        }
        if ((int) ($post[PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME] ?? 0) > 0) {
            return true;
        }

        foreach ([
            'auchan_parts_supplier',
            'auchan_parts_product_code',
            'auchan_partner_name',
            'auchan_partner_invoice_no',
        ] as $key) {
            if (trim((string) ($post[$key] ?? '')) !== '') {
                return true;
            }
        }

        foreach ([
            'auchan_labour_cost',
            'auchan_labour_hours',
            'auchan_partner_cost',
            'auchan_travel_cost',
            'auchan_travel_distance_km',
        ] as $key) {
            if (self::isNumericFieldFilled($post[$key] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|false
     */
    private static function validateSolutionLabourRequiredFields(array $post)
    {
        $errors = [];

        if ((int) ($post[PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME] ?? 0) <= 0) {
            $errors[] = __('Solution type is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
        }

        $labourId = (int) ($post[PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME] ?? 0);
        if ($labourId <= 0) {
            $errors[] = __('Labour type is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
        } else {
            $labourType = PluginAuchanequipmentFormui::resolveCommentFromDropdownId(
                PluginAuchanequipmentLabourtype::class,
                $labourId
            );
            if ($labourType === 'internal') {
                if (!self::isNumericFieldFilled($post['auchan_labour_cost'] ?? '')) {
                    $errors[] = __('Internal labour cost is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
                }
                if (!self::isNumericFieldFilled($post['auchan_labour_hours'] ?? '')) {
                    $errors[] = __('Hours worked is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
                }
            } elseif ($labourType === 'external') {
                if (!self::isNumericFieldFilled($post['auchan_partner_cost'] ?? '')) {
                    $errors[] = __('External partner cost is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
                }
                if ((int) ($post[PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME] ?? 0) <= 0) {
                    $errors[] = __('Covered by warranty is mandatory when adding a solution or closing the ticket.', 'auchanequipment');
                }
            }
        }

        if ($errors !== []) {
            foreach ($errors as $msg) {
                Session::addMessageAfterRedirect($msg, false, ERROR);
            }

            return false;
        }

        return $post;
    }

    public static function hasAuchanPostData(array $post): bool
    {
        foreach (array_keys($post) as $key) {
            if (str_starts_with((string) $key, 'auchan_')) {
                return true;
            }
        }

        foreach ([
            PluginAuchanequipmentFormui::RESOLUTIONTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::SOLUTIONTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME,
            PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME,
        ] as $name) {
            if (array_key_exists($name, $post)) {
                return true;
            }
        }

        return false;
    }

    public static function showOnTicketForm(
        Ticket $ticket,
        bool $canedit,
        bool $showIntervention = true,
        bool $showResolution = true
    ): void {
        $row = self::getForTicket((int) $ticket->getID());
        $get = static fn(string $k, $default = '') => isset($row[$k]) ? (string) $row[$k] : (string) $default;
        $getNumeric = static fn(string $k): string => self::formatInterventionNumericForFormDisplay($row, $k);

        $labourType = $get('labour_type', '');
        $totalCost = (float) ($row['total_cost'] ?? 0);
        if ($totalCost <= 0 && $row !== []) {
            $totalCost = self::computeTotal($row);
        }

        $resolutionId = PluginAuchanequipmentFormui::resolveResolutionTypeIdFromStored($get('resolution_type'));
        $solutionId = PluginAuchanequipmentFormui::resolveSolutionTypeIdFromStored($get('solution_type'));
        $labourId = PluginAuchanequipmentFormui::resolveDropdownIdByComment(
            PluginAuchanequipmentLabourtype::class,
            $labourType
        );
        $warrantyId = PluginAuchanequipmentFormui::resolveDropdownIdByComment(
            PluginAuchanequipmentWarrantyanswer::class,
            isset($row['covered_by_warranty']) ? (string) (int) $row['covered_by_warranty'] : ''
        );

        $internalClass = 'auchan-labour-internal w-100';
        if ($labourType !== 'internal') {
            $internalClass .= ' d-none';
        }
        $externalClass = 'auchan-labour-external w-100';
        if ($labourType !== 'external') {
            $externalClass .= ' d-none';
        }

        echo '<div id="auchan-ticket-fields" class="w-100" data-auchan-form="ticket">';

        PluginAuchanequipmentFormui::openFieldsContainer('auchan_ticket_fields');

        $resolutionHidden = $showResolution ? '' : ' style="display:none;"';
        echo '<div id="auchan-ticket-resolution-scope" class="w-100"' . $resolutionHidden . '>';
        $resolution = PluginAuchanequipmentFormui::renderResolutionTypeDropdown($resolutionId, $canedit);
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Resolution type', 'auchanequipment'),
            $resolution['html'],
            ['mandatory' => true, 'field_id' => $resolution['field_id']]
        );
        echo '</div>'; // #auchan-ticket-resolution-scope

        $interventionHidden = $showIntervention ? '' : ' style="display:none;"';
        echo '<div id="auchan-ticket-intervention-scope" class="w-100"' . $interventionHidden . '>';

        $solution = PluginAuchanequipmentFormui::renderNativeSolutionTypeDropdown($solutionId, $canedit);
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Solution type', 'auchanequipment'),
            $solution['html'],
            ['mandatory' => true, 'field_id' => $solution['field_id']]
        );

        $labour = PluginAuchanequipmentFormui::renderManagedDropdown(
            PluginAuchanequipmentLabourtype::class,
            PluginAuchanequipmentFormui::LABOURTYPE_FIELD_NAME,
            $labourId,
            $canedit
        );
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Labour type', 'auchanequipment'),
            $labour['html'],
            ['mandatory' => true, 'field_id' => $labour['field_id']]
        );

        $labourMapJson = json_encode(PluginAuchanequipmentFormui::getLabourTypeCodeMap());
        echo Html::scriptBlock(
            'window.AUCHAN_LABOUR_CODES = ' . $labourMapJson . ';'
            . <<<'JS'

(function ($) {
    function applyAuchanLabourVisibility() {
        $('#auchan-ticket-fields').each(function () {
            const $scope = $(this);
            const id = $scope.find('select[name="auchan_labourtypes_id"]').val();
            const code = window.AUCHAN_LABOUR_CODES && window.AUCHAN_LABOUR_CODES[id] ? window.AUCHAN_LABOUR_CODES[id] : '';
            $scope.find('#auchan-labour-internal').toggleClass('d-none', code !== 'internal');
            $scope.find('#auchan-labour-external').toggleClass('d-none', code !== 'external');
        });
    }
    $(document).on(
        'change select2:select select2:clear select2:unselect',
        '#auchan-ticket-fields select[name="auchan_labourtypes_id"]',
        applyAuchanLabourVisibility
    );
    $(function () { applyAuchanLabourVisibility(); });
})(jQuery);
JS
        );

        echo '<div id="auchan-labour-internal" class="' . htmlescape($internalClass) . '">';

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Supplier', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderTextInput('auchan_parts_supplier', $get('parts_supplier'), $canedit)
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Product code', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderTextInput('auchan_parts_product_code', $get('parts_product_code'), $canedit)
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Internal labour cost', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_labour_cost',
                $getNumeric('labour_cost'),
                $canedit,
                ['id' => 'auchan_labour_cost']
            ),
            ['mandatory' => true, 'field_id' => 'auchan_labour_cost']
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Hours worked', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_labour_hours',
                $getNumeric('labour_hours'),
                $canedit,
                ['id' => 'auchan_labour_hours', 'step' => '0.25']
            ),
            ['mandatory' => true, 'field_id' => 'auchan_labour_hours']
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Hourly rate', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_labour_hourly_rate',
                $getNumeric('labour_hourly_rate'),
                false,
                ['id' => 'auchan_labour_hourly_rate', 'readonly' => true]
            )
        );

        echo '</div>';

        echo '<div id="auchan-labour-external" class="' . htmlescape($externalClass) . '">';

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('External partner cost', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_partner_cost',
                $getNumeric('partner_cost'),
                $canedit,
                ['id' => 'auchan_partner_cost']
            ),
            ['mandatory' => true, 'field_id' => 'auchan_partner_cost']
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Partner name', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderTextInput('auchan_partner_name', $get('partner_name'), $canedit)
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Invoice number', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderTextInput('auchan_partner_invoice_no', $get('partner_invoice_no'), $canedit)
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Travel cost', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_travel_cost',
                $getNumeric('travel_cost'),
                $canedit,
                ['id' => 'auchan_travel_cost']
            )
        );

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Distance (km)', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_travel_distance_km',
                $getNumeric('travel_distance_km'),
                $canedit,
                ['step' => '0.1']
            )
        );

        $warranty = PluginAuchanequipmentFormui::renderManagedDropdown(
            PluginAuchanequipmentWarrantyanswer::class,
            PluginAuchanequipmentFormui::WARRANTYANSWER_FIELD_NAME,
            $warrantyId,
            $canedit
        );
        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Covered by warranty', 'auchanequipment'),
            $warranty['html'],
            ['mandatory' => true, 'field_id' => $warranty['field_id']]
        );

        echo '</div>';

        PluginAuchanequipmentFormui::renderGlpiFieldRow(
            __('Total cost', 'auchanequipment'),
            PluginAuchanequipmentFormui::renderNumberInput(
                'auchan_total_cost',
                self::formatNumericDisplay($totalCost > 0 ? (string) $totalCost : ''),
                false,
                ['id' => 'auchan_total_cost', 'readonly' => true]
            )
        );

        echo '</div>'; // #auchan-ticket-intervention-scope

        PluginAuchanequipmentFormui::closeFieldsContainer();
        echo '</div>';
    }
}