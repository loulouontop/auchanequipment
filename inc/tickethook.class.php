<?php



/**

 * Ticket form: serial number check (monitored ITIL categories) + link Computer on create.

 */

class PluginAuchanequipmentTickethook

{

    public const SN_FIELD_NAME          = 'auchan_sn';

    public const COMPUTER_ID_FIELD_NAME = 'auchan_computers_id';



    private const SESSION_VALIDATED_COMPUTER = 'plugin_auchanequipment_validated_computer_id';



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



        $linkedComputerId = self::getLinkedComputerIdForTicket($ticketId);

        $existingSn = (string) ($_REQUEST[self::SN_FIELD_NAME] ?? '');

        if ($existingSn === '' && $linkedComputerId > 0) {

            $computer = new Computer();

            if ($computer->getFromDB($linkedComputerId)) {

                $existingSn = (string) ($computer->fields['serial'] ?? '');

            }

        }

        $existingComputerId = (int) ($_REQUEST[self::COMPUTER_ID_FIELD_NAME] ?? $linkedComputerId);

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

            echo '<input type="text" class="form-control" id="auchan_sn" name="' . self::SN_FIELD_NAME . '" '

                . 'autocomplete="off" value="' . htmlescape($existingSn) . '">';

            echo '<input type="hidden" name="' . self::COMPUTER_ID_FIELD_NAME . '" id="auchan_computers_id" value="'

                . (int) $existingComputerId . '">';

        } else {

            echo '<input type="text" class="form-control" id="auchan_sn" '

                . 'autocomplete="off" value="' . htmlescape($existingSn) . '" readonly disabled>';

        }



        echo '</div></div>';



        echo Html::scriptBlock(

            'window.AUCHAN_TICKET_SN = ' . json_encode([

                'monitoredIds' => $monitoredIds,

                'readOnly'     => !$caneditSn,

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



        $computersId = (int) ($post[self::COMPUTER_ID_FIELD_NAME] ?? 0);

        $entityId = (int) ($post['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));



        if ($computersId <= 0) {

            $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);

            if ($computer === null) {

                Session::addMessageAfterRedirect(

                    PluginAuchanequipmentComputersn::getNotFoundMessage(),

                    false,

                    ERROR

                );

                $ticket->input = false;



                return false;

            }

            $computersId = (int) $computer->getID();

        } else {

            $computer = new Computer();

            if (!$computer->getFromDB($computersId)) {

                $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);

            }

            if ($computer === null) {

                Session::addMessageAfterRedirect(

                    PluginAuchanequipmentComputersn::getNotFoundMessage(),

                    false,

                    ERROR

                );

                $ticket->input = false;



                return false;

            }

            $computersId = (int) $computer->getID();

        }



        $_SESSION[self::SESSION_VALIDATED_COMPUTER] = $computersId;

        PluginAuchanequipmentComputerstatus::stashComputerIdForTicket($computersId);

        return $input;

    }



    public static function postTicketAdd(Ticket $ticket): void

    {

        $ticketId = (int) $ticket->getID();

        if ($ticketId <= 0) {

            return;

        }



        $computersId = (int) ($_POST[self::COMPUTER_ID_FIELD_NAME] ?? ($ticket->input[self::COMPUTER_ID_FIELD_NAME] ?? 0));

        if ($computersId <= 0) {

            $computersId = (int) ($_SESSION[self::SESSION_VALIDATED_COMPUTER] ?? 0);

        }

        unset($_SESSION[self::SESSION_VALIDATED_COMPUTER]);



        if ($computersId <= 0) {

            $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);

            if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {

                return;

            }

            $sn = self::getSerialFromRequest(array_merge($_POST, is_array($ticket->input ?? null) ? $ticket->input : []));

            if ($sn !== '') {

                $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));

                $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);

                if ($computer !== null) {

                    $computersId = (int) $computer->getID();

                }

            }

        }



        if ($computersId <= 0) {

            return;

        }



        self::linkComputerToTicket($ticketId, $computersId);



        $computer = new Computer();

        if ($computer->getFromDB($computersId)) {

            self::addComputerFollowup($ticket, $computer);

        }



        PluginAuchanequipmentComputerstatus::deferStatusUpdate($ticketId, $computersId);

    }



    public static function getLinkedComputerIdForTicket(int $ticketId): int

    {

        global $DB;



        if ($ticketId <= 0 || !$DB->tableExists(Item_Ticket::getTable())) {

            return 0;

        }



        foreach ($DB->request([

            'SELECT' => ['items_id'],

            'FROM'   => Item_Ticket::getTable(),

            'WHERE'  => [

                'tickets_id' => $ticketId,

                'itemtype'   => Computer::getType(),

            ],

            'LIMIT'  => 1,

        ]) as $row) {

            return (int) ($row['items_id'] ?? 0);

        }



        return 0;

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



    private static function linkComputerToTicket(int $ticketId, int $computersId): void
    {
        if ($ticketId <= 0 || $computersId <= 0) {
            return;
        }

        $itemTicket = new Item_Ticket();
        if ($itemTicket->getFromDBByCrit([
            'tickets_id' => $ticketId,
            'itemtype'   => Computer::getType(),
            'items_id'   => $computersId,
        ])) {
            return;
        }

        $input = [
            'tickets_id' => $ticketId,
            'itemtype'   => Computer::getType(),
            'items_id'   => $computersId,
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
                    'auchanequipment: could not link computer #%d to ticket #%d (no Item_Ticket right).',
                    $computersId,
                    $ticketId
                )
            );

            return;
        }

        $DB->insert(Item_Ticket::getTable(), $input);

        $ticket = new Ticket();
        if ($ticket->getFromDB($ticketId)) {
            PluginAuchanequipmentComputerstatus::applyForLinkedAsset($ticket, Computer::getType(), $computersId);
        }
    }



    private static function addComputerFollowup(Ticket $ticket, Computer $computer): void

    {

        $ticketId = (int) $ticket->getID();

        if ($ticketId <= 0) {

            return;

        }



        $payload = PluginAuchanequipmentComputersn::buildAutofillPayload($computer);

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


