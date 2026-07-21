<?php



/**

 * Ticket form: serial number check (monitored ITIL categories) + link Computer on create.

 */

class PluginAuchanequipmentTickethook

{

    public const SN_FIELD_NAME              = 'auchan_sn';
    public const COMPUTER_ID_FIELD_NAME     = 'auchan_computers_id';
    public const ASSET_ID_FIELD_NAME        = 'auchan_assets_id';
    public const ASSET_ITEMTYPE_FIELD_NAME  = 'auchan_asset_itemtype';

    private const SESSION_VALIDATED_ASSET = 'plugin_auchanequipment_validated_asset';



    private static bool $snBlockRendered = false;



    public static function showSerialNumberBlock(Ticket $ticket): void

    {

        if (self::$snBlockRendered) {

            return;

        }

        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {

            return;

        }

        if (!PluginAuchanequipmentFormui::shouldShowTicketSnBlock($ticket)) {

            return;

        }



        self::$snBlockRendered = true;



        $monitoredIds = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();

        $currentCat   = PluginAuchanequipmentFormui::getTicketItilCategoryId($ticket);

        $isMonitored  = PluginAuchanequipmentSncategory::isMonitored($currentCat);

        $ticketId     = (int) $ticket->getID();

        $isNewTicket  = $ticketId <= 0;

        $caneditSn    = $isNewTicket && $ticket->canCreate();



        $linkedAsset = self::getLinkedAssetForTicket($ticketId);

        $existingSn = (string) ($_REQUEST[self::SN_FIELD_NAME] ?? '');

        if ($existingSn === '' && $linkedAsset !== null) {

            $asset = self::loadAsset((string) $linkedAsset['itemtype'], (int) $linkedAsset['items_id']);

            if ($asset !== null) {

                $existingSn = (string) ($asset->fields['serial'] ?? '');

            }

        }

        $existingAssetId = (int) ($_REQUEST[self::ASSET_ID_FIELD_NAME]

            ?? $_REQUEST[self::COMPUTER_ID_FIELD_NAME]

            ?? ($linkedAsset['items_id'] ?? 0));

        $existingItemtype = (string) ($_REQUEST[self::ASSET_ITEMTYPE_FIELD_NAME]

            ?? ($linkedAsset['itemtype'] ?? ''));

        $hidden             = $isMonitored ? '' : 'style="display:none;"';



        echo '<div id="auchan_sn_block" class="form-field row align-items-center col-12 glpi-full-width mb-3" ' . $hidden . '>';

        echo '<label class="col-form-label col-xxl-5 text-xxl-end" for="auchan_sn">';

        echo htmlescape(__('Serial number', 'auchanequipment'));

        if ($caneditSn) {

            echo ' <span class="required">*</span>';

        }

        echo '</label>';

        echo '<div class="col-xxl-7 field-container">';



        if ($caneditSn) {

            $checkLabel = __('Check', 'auchanequipment');

            echo '<div class="input-group auchan-sn-input-group">';

            echo '<input type="text" class="form-control" id="auchan_sn" name="' . self::SN_FIELD_NAME . '" '

                . 'autocomplete="off" value="' . htmlescape($existingSn) . '">';

            echo '<button type="button" class="btn btn-outline-secondary" id="auchan_sn_check_btn">'

                . htmlescape($checkLabel) . '</button>';

            echo '</div>';

            echo '<div id="auchan_sn_feedback" class="mt-2" style="display:none;"></div>';

            echo '<input type="hidden" name="' . self::ASSET_ID_FIELD_NAME . '" id="auchan_assets_id" value="'

                . (int) $existingAssetId . '">';

            echo '<input type="hidden" name="' . self::COMPUTER_ID_FIELD_NAME . '" id="auchan_computers_id" value="'

                . (int) $existingAssetId . '">';

            echo '<input type="hidden" name="' . self::ASSET_ITEMTYPE_FIELD_NAME . '" id="auchan_asset_itemtype" value="'

                . htmlescape($existingItemtype) . '">';

        } else {

            echo '<input type="text" class="form-control" id="auchan_sn" '

                . 'autocomplete="off" value="' . htmlescape($existingSn) . '" readonly disabled>';

        }



        echo '</div></div>';



        global $CFG_GLPI;

        $root = rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/');

        $pluginRoot = $root . '/plugins/auchanequipment';



        echo Html::scriptBlock(

            'window.AUCHAN_TICKET_SN = ' . json_encode([

                'monitoredIds' => $monitoredIds,

                'readOnly'     => !$caneditSn,

                'checkUrl'     => $pluginRoot . '/sncheck.php',

                'labels'       => [

                    'check'               => __('Check', 'auchanequipment'),

                    'mandatory'           => __('Serial number is mandatory for this category.', 'auchanequipment'),

                    'notFound'            => PluginAuchanequipmentComputersn::getNotFoundMessage(),

                    'equipmentIdentified' => __('Equipment identified', 'auchanequipment'),

                    'labelType'           => __('Type', 'auchanequipment'),

                    'labelName'           => __('Name', 'auchanequipment'),

                    'labelModel'          => __('Model', 'auchanequipment'),

                    'labelLocation'       => __('Location', 'auchanequipment'),

                ],

            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'

        );

    }



    public static function renderTechnicianSeparator(): void

    {

        echo '<div class="auchan-ticket-separator col-12 glpi-full-width my-3">';

        echo '<hr class="my-2">';

        echo '<p class="text-muted small text-center mb-0">--- '

            . htmlescape(__('Reserved for technician', 'auchanequipment'))

            . ' ---</p>';

        echo '<hr class="my-2">';

        echo '</div>';

    }



    /**

     * @return array<string, mixed>|false

     */

    public static function preTicketAdd(Ticket $ticket)

    {

        $input = is_array($ticket->input ?? null) ? $ticket->input : [];

        $post  = array_merge($_POST, $_REQUEST, $input);



        $catId = (int) ($post['itilcategories_id'] ?? 0);

        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {

            return $input;

        }



        $sn = self::getSerialFromRequest($post);

        if ($sn === '') {

            Session::addMessageAfterRedirect(

                __('Serial number is mandatory for this category.', 'auchanequipment'),

                false,

                ERROR

            );

            $ticket->input = false;



            return false;

        }

        // Keep SN fields on ticket input so Form destinations / post hooks can read them.
        $input[self::SN_FIELD_NAME] = $sn;
        if (!empty($post[self::ASSET_ID_FIELD_NAME])) {
            $input[self::ASSET_ID_FIELD_NAME] = (int) $post[self::ASSET_ID_FIELD_NAME];
        }
        if (!empty($post[self::COMPUTER_ID_FIELD_NAME])) {
            $input[self::COMPUTER_ID_FIELD_NAME] = (int) $post[self::COMPUTER_ID_FIELD_NAME];
        }
        if (!empty($post[self::ASSET_ITEMTYPE_FIELD_NAME])) {
            $input[self::ASSET_ITEMTYPE_FIELD_NAME] = (string) $post[self::ASSET_ITEMTYPE_FIELD_NAME];
        }

        $assetItemtype = trim((string) ($post[self::ASSET_ITEMTYPE_FIELD_NAME] ?? ''));

        $assetsId = (int) ($post[self::ASSET_ID_FIELD_NAME] ?? $post[self::COMPUTER_ID_FIELD_NAME] ?? 0);

        $entityId = (int) ($post['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));



        $asset = null;

        if ($assetsId > 0 && $assetItemtype !== '') {

            $asset = self::loadAsset($assetItemtype, $assetsId);

        }

        if ($asset === null) {

            $asset = PluginAuchanequipmentComputersn::findAssetBySerial($sn, $entityId);

        }



        if ($asset === null) {

            Session::addMessageAfterRedirect(

                PluginAuchanequipmentComputersn::getNotFoundMessage(),

                false,

                ERROR

            );

            $ticket->input = false;



            return false;

        }



        $assetItemtype = $asset::getType();

        $assetsId = (int) $asset->getID();

        $input[self::ASSET_ITEMTYPE_FIELD_NAME] = $assetItemtype;
        $input[self::ASSET_ID_FIELD_NAME] = $assetsId;
        $input[self::COMPUTER_ID_FIELD_NAME] = $assetsId;


        $_SESSION[self::SESSION_VALIDATED_ASSET] = [

            'itemtype' => $assetItemtype,

            'items_id' => $assetsId,

        ];

        PluginAuchanequipmentComputerstatus::stashAssetIdForTicket($assetItemtype, $assetsId);

        return $input;

    }



    public static function postTicketAdd(Ticket $ticket): void

    {

        $ticketId = (int) $ticket->getID();

        if ($ticketId <= 0) {

            return;

        }



        $assetItemtype = trim((string) ($_POST[self::ASSET_ITEMTYPE_FIELD_NAME]

            ?? ($ticket->input[self::ASSET_ITEMTYPE_FIELD_NAME] ?? '')));

        $assetsId = (int) ($_POST[self::ASSET_ID_FIELD_NAME]

            ?? $_POST[self::COMPUTER_ID_FIELD_NAME]

            ?? ($ticket->input[self::ASSET_ID_FIELD_NAME] ?? $ticket->input[self::COMPUTER_ID_FIELD_NAME] ?? 0));



        if ($assetsId <= 0 || $assetItemtype === '') {

            $validated = $_SESSION[self::SESSION_VALIDATED_ASSET] ?? null;

            if (is_array($validated)) {

                $assetItemtype = (string) ($validated['itemtype'] ?? '');

                $assetsId = (int) ($validated['items_id'] ?? 0);

            }

        }

        unset($_SESSION[self::SESSION_VALIDATED_ASSET]);



        if ($assetsId <= 0 || $assetItemtype === '') {

            $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);

            if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {

                return;

            }

            $sn = self::getSerialFromRequest(array_merge($_POST, is_array($ticket->input ?? null) ? $ticket->input : []));

            if ($sn !== '') {

                $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));

                $asset = PluginAuchanequipmentComputersn::findAssetBySerial($sn, $entityId);

                if ($asset !== null) {

                    $assetItemtype = $asset::getType();

                    $assetsId = (int) $asset->getID();

                }

            }

        }



        if ($assetsId <= 0 || $assetItemtype === '') {

            return;

        }



        self::linkAssetToTicket($ticketId, $assetItemtype, $assetsId);



        $asset = self::loadAsset($assetItemtype, $assetsId);

        if ($asset !== null) {

            self::addAssetFollowup($ticket, $asset);

        }



        PluginAuchanequipmentComputerstatus::deferStatusUpdate($ticketId, $assetsId, $assetItemtype);

    }



    /**
     * @return array{itemtype: string, items_id: int}|null
     */
    public static function getLinkedAssetForTicket(int $ticketId): ?array
    {
        global $DB;

        if ($ticketId <= 0 || !$DB->tableExists(Item_Ticket::getTable())) {
            return null;
        }

        foreach ($DB->request([
            'SELECT' => ['itemtype', 'items_id'],
            'FROM'   => Item_Ticket::getTable(),
            'WHERE'  => [
                'tickets_id' => $ticketId,
            ],
            'ORDER'  => ['id ASC'],
        ]) as $row) {
            $itemtype = (string) ($row['itemtype'] ?? '');
            $itemsId  = (int) ($row['items_id'] ?? 0);
            if ($itemsId <= 0 || !PluginAuchanequipmentAssetregistry::isSupportedItemtype($itemtype)) {
                continue;
            }

            $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
            if ($resolved === null) {
                continue;
            }

            return [
                'itemtype' => $resolved,
                'items_id' => $itemsId,
            ];
        }

        return null;
    }

    /** @deprecated Use getLinkedAssetForTicket() */
    public static function getLinkedComputerIdForTicket(int $ticketId): int
    {
        $linked = self::getLinkedAssetForTicket($ticketId);
        if ($linked === null) {
            return 0;
        }

        $class = (string) ($linked['itemtype'] ?? '');
        if ($class === Computer::getType() || self::shortClassName($class) === 'Computer') {
            return (int) ($linked['items_id'] ?? 0);
        }

        return 0;
    }

    public static function loadAsset(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if ($itemsId <= 0) {
            return null;
        }

        $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolved === null) {
            return null;
        }

        $def = PluginAuchanequipmentFarcsvconfig::getAssetDefinition($resolved);
        $class = (string) ($def['itemtype'] ?? $resolved);
        if ($class === '' || !class_exists($class)) {
            return null;
        }

        $asset = new $class();
        if (!$asset->getFromDB($itemsId)) {
            return null;
        }

        return $asset;
    }

    private static function shortClassName(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }



    /**

     * @param array<string, mixed> $request

     */

    public static function getSerialFromRequest(array $request): string

    {

        return trim((string) ($request[self::SN_FIELD_NAME] ?? ''));

    }



    public static function getSerialFromPost(): string

    {

        return self::getSerialFromRequest(array_merge($_POST, $_REQUEST));

    }



    private static function linkAssetToTicket(int $ticketId, string $itemtype, int $itemsId): void
    {
        if ($ticketId <= 0 || $itemsId <= 0 || !PluginAuchanequipmentAssetregistry::isSupportedItemtype($itemtype)) {
            return;
        }

        $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolved === null) {
            return;
        }

        $def = PluginAuchanequipmentFarcsvconfig::getAssetDefinition($resolved);
        $hookItemtype = (string) ($def['itemtype'] ?? $resolved);

        $itemTicket = new Item_Ticket();
        if ($itemTicket->getFromDBByCrit([
            'tickets_id' => $ticketId,
            'itemtype'   => $hookItemtype,
            'items_id'   => $itemsId,
        ])) {
            return;
        }

        $input = [
            'tickets_id' => $ticketId,
            'itemtype'   => $hookItemtype,
            'items_id'   => $itemsId,
        ];

        if ($itemTicket->can(-1, CREATE, $input)) {
            $added = $itemTicket->add($input, ['disable_notif' => true]);
            if ($added) {
                return;
            }
        }

        global $DB;
        if (!$DB->tableExists(Item_Ticket::getTable())) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: could not link asset %s #%d to ticket #%d (no Item_Ticket right).',
                    $hookItemtype,
                    $itemsId,
                    $ticketId
                )
            );

            return;
        }

        $DB->insert(Item_Ticket::getTable(), $input);

        $ticket = new Ticket();
        if ($ticket->getFromDB($ticketId)) {
            PluginAuchanequipmentComputerstatus::applyForLinkedAsset($ticket, $hookItemtype, $itemsId);
        }
    }

    /** @deprecated Use linkAssetToTicket() */
    private static function linkComputerToTicket(int $ticketId, int $computersId): void
    {
        self::linkAssetToTicket($ticketId, Computer::getType(), $computersId);
    }



    private static function addAssetFollowup(Ticket $ticket, CommonDBTM $asset): void

    {

        $ticketId = (int) $ticket->getID();

        if ($ticketId <= 0) {

            return;

        }



        $payload = PluginAuchanequipmentComputersn::buildAutofillPayload($asset);

        $content = PluginAuchanequipmentComputersn::formatAssetSummaryForTicket($payload);

        if ($content === '') {

            return;

        }



        $marker = PluginAuchanequipmentComputersn::getFollowupMarker();

        if (self::ticketAlreadyHasFollowupWithMarker($ticketId, $marker)) {

            return;

        }



        $followup = new ITILFollowup();
        $input = [
            'itemtype'   => Ticket::getType(),
            'items_id'   => $ticketId,
            'content'    => $content,
            'is_private' => 0,
            'users_id'   => Session::getLoginUserID() ?: 0,
        ];

        if (!$followup->can(-1, CREATE, $input)) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: skipped asset summary follow-up on ticket #%d (insufficient rights).',
                    $ticketId
                )
            );

            return;
        }

        if (!$followup->add($input, ['disable_notif' => true])) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: could not add asset summary follow-up on ticket #%d.',
                    $ticketId
                )
            );
        }
    }



    private static function ticketAlreadyHasFollowupWithMarker(int $ticketId, string $marker): bool

    {

        global $DB;



        if (!$DB->tableExists(ITILFollowup::getTable())) {

            return false;

        }



        foreach ($DB->request([

            'SELECT' => ['content'],

            'FROM'   => ITILFollowup::getTable(),

            'WHERE'  => [

                'itemtype' => Ticket::getType(),

                'items_id' => $ticketId,

            ],

            'LIMIT'  => 20,

        ]) as $row) {

            if (str_contains((string) ($row['content'] ?? ''), $marker)) {

                return true;

            }

        }



        return false;

    }

}


