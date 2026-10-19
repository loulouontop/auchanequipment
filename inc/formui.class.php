<?php

/**
 * Form UI helpers (GLPI Fields-style rows, dropdowns, dates).
 */

class PluginAuchanequipmentFormui
{
    public const POSITION_FIELD_NAME         = 'auchan_position_id';
    public const SOLUTIONTYPE_FIELD_NAME     = 'auchan_solutiontypes_id';
    public const RESOLUTIONTYPE_FIELD_NAME   = 'auchan_resolutiontypes_id';
    public const LABOURTYPE_FIELD_NAME       = 'auchan_labourtypes_id';
    public const WARRANTYANSWER_FIELD_NAME   = 'auchan_warrantyanswers_id';

    /** @return list<string> */
    public static function getSupportedAssetItemtypes(): array
    {
        return PluginAuchanequipmentComputerfield::getSupportedItemtypes();
    }

    public static function isSupportedAsset(CommonDBTM $item): bool
    {
        return PluginAuchanequipmentComputerfield::isSupportedItemtype($item::getType());
    }

    public static function shouldShowAssetForm(CommonDBTM $item): bool
    {
        if (!Session::getLoginUserID()) {
            return false;
        }
        if (Session::getCurrentInterface() !== 'central') {
            return false;
        }
        if (!self::isSupportedAsset($item)) {
            return false;
        }
        $class = $item::getType();
        if ($item->isNewItem()) {
            return $class::canCreate();
        }

        return $item->canViewItem();
    }

    /** @deprecated Use shouldShowAssetForm() */
    public static function shouldShowComputerForm(Computer $item): bool
    {
        return self::shouldShowAssetForm($item);
    }

    public static function canAccessTicketForm(Ticket $item): bool
    {
        if (!Session::getLoginUserID()) {
            return false;
        }
        if ($item->isNewItem()) {
            return Ticket::canCreate();
        }

        return $item->canViewItem();
    }

    public static function getTicketItilCategoryId(Ticket $item): int
    {
        $catId = (int) ($item->fields['itilcategories_id'] ?? 0);
        if ($catId > 0) {
            return $catId;
        }

        $input = $item->input ?? [];
        if (is_array($input) && isset($input['itilcategories_id'])) {
            return (int) $input['itilcategories_id'];
        }

        return (int) ($_POST['itilcategories_id'] ?? $_REQUEST['itilcategories_id'] ?? 0);
    }

    /**
     * GLPI ticket type: Incident (1) or Request/Demand (2).
     */
    public static function getTicketType(Ticket $item): int
    {
        $type = (int) ($item->fields['type'] ?? 0);
        if ($type > 0) {
            return $type;
        }

        $input = $item->input ?? [];
        if (is_array($input) && isset($input['type'])) {
            return (int) $input['type'];
        }

        return (int) ($_POST['type'] ?? $_REQUEST['type'] ?? 0);
    }

    public static function isIncidentTicket(Ticket $item): bool
    {
        return self::getTicketType($item) === (int) Ticket::INCIDENT_TYPE;
    }

    /**
     * Ticket intervention fields apply only to ITIL categories selected in plugin config (SN check list).
     */
    public static function shouldShowTicketForm(Ticket $item): bool
    {
        if (!self::canAccessTicketForm($item)) {
            return false;
        }
        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return false;
        }

        $catId = self::getTicketItilCategoryId($item);

        return $catId > 0 && PluginAuchanequipmentSncategory::isMonitored($catId);
    }

    /**
     * Serial number on create (editable) and on existing monitored tickets (read-only).
     */
    public static function shouldShowTicketSnBlock(Ticket $item): bool
    {
        if (!self::canAccessTicketForm($item)) {
            return false;
        }
        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return false;
        }

        if ($item->isNewItem() || (int) $item->getID() <= 0) {
            return Ticket::canCreate();
        }

        return self::shouldShowTicketForm($item);
    }

    /**
     * Plugin ticket block container (separator + fields): existing tickets, central UI.
     */
    public static function shouldShowTicketPluginBlock(Ticket $item): bool
    {
        if (Session::getCurrentInterface() !== 'central') {
            return false;
        }
        if ($item->isNewItem() || (int) $item->getID() <= 0) {
            return false;
        }

        return self::canAccessTicketForm($item);
    }

    /**
     * Resolution type: Incident tickets only (all categories).
     * Never on create, helpdesk, GLPI Forms, or Request tickets.
     */
    public static function shouldShowTicketResolutionBlock(Ticket $item): bool
    {
        if (!self::shouldShowTicketPluginBlock($item)) {
            return false;
        }

        return self::isIncidentTicket($item);
    }

    /**
     * Technician intervention block (solution type, labour, costs) — monitored categories only,
     * on existing tickets (not on create).
     */
    public static function shouldShowTicketTechnicianBlock(Ticket $item): bool
    {
        if (!self::shouldShowTicketPluginBlock($item)) {
            return false;
        }

        return self::shouldShowTicketForm($item);
    }

    /**
     * Resolution type mandatory rules apply only in the central technician UI.
     */
    public static function shouldEnforceResolutionTypeRules(): bool
    {
        return (bool) Session::getLoginUserID()
            && Session::getCurrentInterface() === 'central';
    }

    public static function normalizeDateToYmd(string $date): ?string
    {
        $date = trim($date);
        if ($date === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $matches)) {
            return $matches[1] . '-' . $matches[2] . '-' . $matches[3];
        }

        $formats = ['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y'];
        if (class_exists('Toolbox') && method_exists('Toolbox', 'jsDateFormat')) {
            $glpiFormat = (string) Toolbox::jsDateFormat();
            if ($glpiFormat !== '') {
                array_unshift($formats, $glpiFormat);
            }
        } elseif (class_exists('Toolbox') && method_exists('Toolbox', 'getDateFormat')) {
            // GLPI requires the type argument ('js' returns parseable PHP date tokens).
            $glpiFormat = (string) Toolbox::getDateFormat('js');
            if ($glpiFormat !== '') {
                array_unshift($formats, $glpiFormat);
            }
        }

        foreach (array_unique($formats) as $format) {
            $dt = DateTime::createFromFormat($format, $date);
            if (!$dt instanceof DateTime) {
                continue;
            }
            $errors = DateTime::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                continue;
            }

            return $dt->format('Y-m-d');
        }

        try {
            return (new DateTime($date))->format('Y-m-d');
        } catch (Exception) {
            return null;
        }
    }

    public static function computeWarrantyExpiry(?string $acquisitionDate, int $warrantyMonths): ?string
    {
        if ($acquisitionDate === null || $acquisitionDate === '' || $warrantyMonths <= 0) {
            return null;
        }

        $normalized = self::normalizeDateToYmd($acquisitionDate);
        if ($normalized === null) {
            return null;
        }

        try {
            $dt = new DateTime($normalized);
            $dt->modify('+' . $warrantyMonths . ' months');

            return $dt->format('Y-m-d');
        } catch (Exception) {
            return null;
        }
    }

    public static function fieldDomId(string $name): string
    {
        return $name . '_' . mt_rand();
    }

    /**
     * Markup aligned with the GLPI Fields plugin.
     *
     * @param array<string, mixed> $options
     */
    public static function renderGlpiFieldRow(
        string $label,
        string $inputHtml,
        array $options = []
    ): void {
        $mandatory = (bool) ($options['mandatory'] ?? false);
        $fieldId   = (string) ($options['field_id'] ?? '');
        $rowClass  = trim((string) ($options['row_class'] ?? ''));

        echo '<div class="form-field row align-items-center col-12 glpi-full-width mb-2'
            . ($rowClass !== '' ? ' ' . htmlescape($rowClass) : '') . '">';
        echo '<label class="col-form-label col-xxl-5 text-xxl-end"';
        if ($fieldId !== '') {
            echo ' for="' . htmlescape($fieldId) . '"';
        }
        echo '>' . htmlescape($label);
        if ($mandatory) {
            echo ' <span class="required">*</span>';
        }
        echo '</label>';
        echo '<div class="col-xxl-7 field-container">' . $inputHtml . '</div>';
        echo '</div>';
    }

    public static function renderTextInput(
        string $name,
        string $value,
        bool $canedit,
        array $options = []
    ): string {
        $id = (string) ($options['id'] ?? self::fieldDomId($name));
        $attrs = [
            'type'  => 'text',
            'name'  => $name,
            'id'    => $id,
            'value' => $value,
            'class' => 'form-control',
        ];
        if (!empty($options['readonly'])) {
            $attrs['readonly'] = 'readonly';
        }
        if (!$canedit) {
            $attrs['disabled'] = 'disabled';
        }
        return '<input ' . self::attrsToString($attrs) . '>';
    }

    /**
     * Read-only computed value (no name - never submitted; same pattern as ticket total cost).
     */
    public static function renderComputedDisplayInput(
        string $computedKey,
        string $value,
        array $options = []
    ): string {
        $id = (string) ($options['id'] ?? 'auchan_' . $computedKey . '_display');
        $attrs = [
            'type'                 => 'text',
            'id'                   => $id,
            'value'                => $value,
            'class'                => 'form-control',
            'readonly'             => 'readonly',
            'disabled'             => 'disabled',
            'data-auchan-computed' => $computedKey,
            'tabindex'             => '-1',
        ];

        return '<input ' . self::attrsToString($attrs) . '>';
    }

    public static function renderNumberInput(
        string $name,
        string $value,
        bool $canedit,
        array $options = []
    ): string {
        $id = (string) ($options['id'] ?? self::fieldDomId($name));
        $attrs = [
            'type'  => 'number',
            'name'  => $name,
            'id'    => $id,
            'value' => $value,
            'class' => 'form-control',
            'min'   => (string) ($options['min'] ?? '0'),
            'step'  => (string) ($options['step'] ?? '0.01'),
        ];
        if (!empty($options['readonly'])) {
            $attrs['readonly'] = 'readonly';
        }
        if (!$canedit) {
            $attrs['disabled'] = 'disabled';
        }
        return '<input ' . self::attrsToString($attrs) . '>';
    }

    /**
     * Plugin position dropdown (GLPI dropdown with add / comment buttons).
     *
     * @return array{html: string, field_id: string}
     */
    public static function renderPositionDropdown(int $positionId, bool $canedit): array
    {
        global $DB;

        if (!$DB->tableExists(PluginAuchanequipmentPosition::getTable())) {
            return [
                'html'     => '<p class="text-warning mb-0">'
                    . __('Position list is not installed. Disable and enable the plugin.', 'auchanequipment')
                    . '</p>',
                'field_id' => '',
            ];
        }

        $rand = mt_rand();
        $params = [
            'name'                => self::POSITION_FIELD_NAME,
            'value'               => $positionId,
            'display'             => false,
            'comments'            => true,
            'width'               => '100%',
            'rand'                => $rand,
            'display_emptychoice' => true,
        ];
        if (!$canedit) {
            $params['readonly'] = true;
        }

        $html = (string) Dropdown::show(PluginAuchanequipmentPosition::class, $params);

        return [
            'html'     => $html,
            'field_id' => 'dropdown_' . self::POSITION_FIELD_NAME . $rand,
        ];
    }

    /**
     * GLPI managed dropdown (select2 + info link + add button).
     *
     * @return array{html: string, field_id: string}
     */
    public static function renderManagedDropdown(
        string $itemtype,
        string $fieldName,
        int $valueId,
        bool $canedit
    ): array {
        global $DB;

        if (!$DB->tableExists($itemtype::getTable())) {
            return [
                'html'     => '<p class="text-warning mb-0">'
                    . __('Dropdown is not installed. Disable and enable the plugin.', 'auchanequipment')
                    . '</p>',
                'field_id' => '',
            ];
        }

        $rand = mt_rand();
        $params = [
            'name'                => $fieldName,
            'value'               => $valueId,
            'display'             => false,
            'comments'            => true,
            'width'               => '100%',
            'rand'                => $rand,
            'display_emptychoice' => true,
        ];
        if (!$canedit) {
            $params['readonly'] = true;
        }

        $html = (string) Dropdown::show($itemtype, $params);

        return [
            'html'     => $html,
            'field_id' => 'dropdown_' . $fieldName . $rand,
        ];
    }

    public static function resolveDropdownIdByComment(string $itemtype, string $comment): int
    {
        global $DB;

        if ($comment === '' || !$DB->tableExists($itemtype::getTable())) {
            return 0;
        }
        $iter = $DB->request([
            'FROM'  => $itemtype::getTable(),
            'WHERE' => ['comment' => $comment],
            'LIMIT' => 1,
        ]);
        foreach ($iter as $row) {
            return (int) $row['id'];
        }
        return 0;
    }

    public static function resolveCommentFromDropdownId(string $itemtype, int $id): string
    {
        global $DB;

        if ($id <= 0 || !$DB->tableExists($itemtype::getTable())) {
            return '';
        }
        $iter = $DB->request([
            'FROM'  => $itemtype::getTable(),
            'WHERE' => ['id' => $id],
            'LIMIT' => 1,
        ]);
        foreach ($iter as $row) {
            return trim((string) ($row['comment'] ?? ''));
        }
        return '';
    }

    public static function getNativeSolutionTypeClass(): string
    {
        return class_exists('SolutionType', false) ? 'SolutionType' : '';
    }

    public static function resolveSolutionTypeNameFromId(int $id): string
    {
        $class = self::getNativeSolutionTypeClass();
        if ($id <= 0 || $class === '') {
            return '';
        }

        $item = new $class();
        if (!$item->getFromDB($id)) {
            return '';
        }

        return trim((string) ($item->fields['name'] ?? ''));
    }

    public static function resolveSolutionTypeIdFromStored(string $stored): int
    {
        $stored = trim($stored);
        if ($stored === '') {
            return 0;
        }

        $nativeId = self::lookupNativeSolutionTypeId($stored);
        if ($nativeId > 0) {
            return $nativeId;
        }

        if (!class_exists('PluginAuchanequipmentSolutiontype', false)) {
            return 0;
        }

        $legacyId = self::resolveDropdownIdByComment(PluginAuchanequipmentSolutiontype::class, $stored);
        if ($legacyId <= 0) {
            return 0;
        }

        global $DB;
        if (!$DB->tableExists(PluginAuchanequipmentSolutiontype::getTable())) {
            return 0;
        }

        foreach ($DB->request([
            'FROM'  => PluginAuchanequipmentSolutiontype::getTable(),
            'WHERE' => ['id' => $legacyId],
            'LIMIT' => 1,
        ]) as $row) {
            $legacyName = trim((string) ($row['name'] ?? ''));
            if ($legacyName === '' || $legacyName === $stored) {
                return 0;
            }

            return self::lookupNativeSolutionTypeId($legacyName);
        }

        return 0;
    }

    private static function lookupNativeSolutionTypeId(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }

        $class = self::getNativeSolutionTypeClass();
        if ($class === '') {
            return 0;
        }

        global $DB;
        $table = $class::getTable();
        if (!$DB->tableExists($table)) {
            return 0;
        }

        foreach ($DB->request([
            'FROM'  => $table,
            'WHERE' => ['name' => $value],
            'LIMIT' => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        foreach ($DB->request([
            'FROM'  => $table,
            'WHERE' => ['comment' => $value],
            'LIMIT' => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        return 0;
    }

    /**
     * @return array{html: string, field_id: string}
     */
    public static function renderNativeSolutionTypeDropdown(int $valueId, bool $canedit): array
    {
        $class = self::getNativeSolutionTypeClass();
        if ($class === '') {
            return [
                'html'     => '<p class="text-warning mb-0">'
                    . __('GLPI solution types are not available.', 'auchanequipment')
                    . '</p>',
                'field_id' => '',
            ];
        }

        return self::renderManagedDropdown($class, self::SOLUTIONTYPE_FIELD_NAME, $valueId, $canedit);
    }

    /**
     * Plugin Resolution type dropdown (native GLPI Dropdown::show UI).
     *
     * @return array{html: string, field_id: string}
     */
    public static function renderResolutionTypeDropdown(int $valueId, bool $canedit): array
    {
        return self::renderManagedDropdown(
            PluginAuchanequipmentResolutiontype::class,
            self::RESOLUTIONTYPE_FIELD_NAME,
            $valueId,
            $canedit
        );
    }

    public static function resolveResolutionTypeNameFromId(int $id): string
    {
        global $DB;

        if ($id <= 0 || !$DB->tableExists(PluginAuchanequipmentResolutiontype::getTable())) {
            return '';
        }

        foreach ($DB->request([
            'FROM'  => PluginAuchanequipmentResolutiontype::getTable(),
            'WHERE' => ['id' => $id],
            'LIMIT' => 1,
        ]) as $row) {
            return trim((string) ($row['name'] ?? ''));
        }

        return '';
    }

    public static function resolveResolutionTypeIdFromStored(string $stored): int
    {
        global $DB;

        $stored = trim($stored);
        if ($stored === '' || !$DB->tableExists(PluginAuchanequipmentResolutiontype::getTable())) {
            return 0;
        }

        foreach ($DB->request([
            'FROM'  => PluginAuchanequipmentResolutiontype::getTable(),
            'WHERE' => ['name' => $stored],
            'LIMIT' => 1,
        ]) as $row) {
            return (int) $row['id'];
        }

        return 0;
    }

    /** @return array<int, string> id => labour code (internal|external) */
    public static function getLabourTypeCodeMap(): array
    {
        global $DB;

        $map = [];
        if (!$DB->tableExists(PluginAuchanequipmentLabourtype::getTable())) {
            return $map;
        }
        foreach ($DB->request(['FROM' => PluginAuchanequipmentLabourtype::getTable()]) as $row) {
            $map[(int) $row['id']] = trim((string) ($row['comment'] ?? ''));
        }
        return $map;
    }

    /**
     * @param array<string, string> $attrs
     */
    private static function attrsToString(array $attrs): string
    {
        $parts = [];
        foreach ($attrs as $key => $val) {
            if ($val === null || $val === '') {
                continue;
            }
            $parts[] = htmlescape((string) $key) . '="' . htmlescape((string) $val) . '"';
        }
        return implode(' ', $parts);
    }

    public static function openFieldsContainer(string $id): void
    {
        echo '<div id="' . htmlescape($id) . '" class="card-body d-flex flex-wrap">';
    }

    public static function closeFieldsContainer(): void
    {
        echo '</div>';
    }
}
