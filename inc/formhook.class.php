<?php

class PluginAuchanequipmentFormhook
{
    private static bool $ticketFormRendered = false;

    /**
     * Ticket intervention fields - rendered inside the ITIL properties form (fields_panel).
     */
    public static function postItemForm(array $params): void
    {
        $item = $params['item'] ?? null;
        if ($item === null) {
            return;
        }

        if ($item instanceof Computer) {
            if (!PluginAuchanequipmentFormui::shouldShowComputerForm($item)) {
                return;
            }
            $canedit = $item->canEdit($item->fields['id'] ?? -1);
            PluginAuchanequipmentComputerfield::showOnComputerForm($item, $canedit);

            return;
        }

        if (!$item instanceof Ticket) {
            return;
        }

        if (self::$ticketFormRendered) {
            return;
        }

        if (Session::getCurrentInterface() === 'helpdesk') {
            if ((int) $item->getID() === 0 && $item->canCreate()) {
                PluginAuchanequipmentHelpdesktickethook::postItemForm($item, true);
            }

            return;
        }

        if (!PluginAuchanequipmentFormui::canAccessTicketForm($item)) {
            return;
        }
        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return;
        }

        self::$ticketFormRendered = true;

        $canedit = $item->canEdit($item->fields['id'] ?? -1);
        $visible = PluginAuchanequipmentFormui::shouldShowTicketForm($item);
        $monitoredIds = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();

        echo '<div id="auchan-ticket-scope" class="w-100"'
            . ($visible ? '' : ' style="display:none;"')
            . ' data-auchan-monitored-categories="1">';
        PluginAuchanequipmentTicketintervention::showOnTicketForm($item, $canedit);
        echo '</div>';

        echo Html::scriptBlock(
            'window.AUCHAN_TICKET_FORM = ' . json_encode([
                'monitoredIds' => $monitoredIds,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        );
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preTicketAdd(Ticket $ticket)
    {
        return PluginAuchanequipmentFormanswerhook::preTicketAdd($ticket);
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preComputerAdd(Computer $computer)
    {
        $input  = $computer->input ?? [];
        $result = self::validateComputerInput($input);
        if ($result === false) {
            $computer->input = false;

            return false;
        }

        return $input;
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preComputerUpdate(Computer $computer)
    {
        $input = is_array($computer->input ?? null) ? $computer->input : [];

        $result = self::validateComputerInput($input);
        if ($result === false) {
            $computer->input = false;

            return false;
        }

        return $input;
    }

    public static function postComputerAdd(Computer $computer): void
    {
        self::persistComputer($computer);
    }

    public static function postComputerUpdate(Computer $computer): void
    {
        self::persistComputer($computer);
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preTicketUpdate(Ticket $ticket)
    {
        $input = is_array($ticket->input ?? null) ? $ticket->input : [];
        self::tryPersistTicketIntervention($ticket, array_merge($_POST, $_REQUEST, $input));

        if ($input === []) {
            return $input;
        }
        if (!self::isClosingStatus($input, $ticket)) {
            return $input;
        }
        $catId = (int) ($input['itilcategories_id'] ?? $ticket->fields['itilcategories_id'] ?? 0);
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return $input;
        }

        $post = PluginAuchanequipmentTicketintervention::mergeSavedInterventionForValidation(
            (int) $ticket->getID(),
            array_merge($_POST, $input)
        );
        $result = PluginAuchanequipmentTicketintervention::validatePostForClosure($post);
        if ($result === false) {
            $ticket->input = false;

            return false;
        }

        return $input;
    }

    public static function postTicketAdd(Ticket $ticket): void
    {
        if (Session::getCurrentInterface() === 'helpdesk') {
            PluginAuchanequipmentHelpdesktickethook::postTicketAdd($ticket);
        }
        if (PluginAuchanequipmentFormanswerhook::isFormSubmissionContext()) {
            PluginAuchanequipmentFormanswerhook::postTicketAdd($ticket);
        } else {
            PluginAuchanequipmentComputerstatus::deferStatusUpdate((int) $ticket->getID());
        }
        PluginAuchanequipmentCategorymanagernotify::deferNotifyForTicket((int) $ticket->getID());
        self::tryPersistTicketIntervention($ticket, self::collectRequestData($ticket));
    }

    public static function postItemTicketAdd(Item_Ticket $itemTicket): void
    {
        if (($itemTicket->fields['itemtype'] ?? '') !== Computer::getType()) {
            return;
        }

        $ticketId = (int) ($itemTicket->fields['tickets_id'] ?? 0);
        $computersId = (int) ($itemTicket->fields['items_id'] ?? 0);
        if ($ticketId <= 0 || $computersId <= 0) {
            return;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return;
        }

        PluginAuchanequipmentComputerstatus::applyForLinkedComputer($ticket, $computersId);
    }

    public static function postTicketUpdate(Ticket $ticket): void
    {
        self::tryPersistTicketIntervention($ticket, self::collectRequestData($ticket));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private static function validateComputerInput(array $input)
    {
        if (!Session::getLoginUserID() || Session::getCurrentInterface() !== 'central') {
            return $input;
        }
        $request = array_merge($_POST, $_REQUEST, $input);
        if (!PluginAuchanequipmentComputerfield::hasAuchanPostData($input)
            && !PluginAuchanequipmentComputerfield::hasAuchanPostData($request)) {
            return $input;
        }
        $post = $request;
        $result = PluginAuchanequipmentComputerfield::validatePost($post);
        if ($result === false) {
            return false;
        }

        return $input;
    }

    private static function persistComputer(Computer $computer): void
    {
        self::tryPersistComputerFields($computer, self::collectRequestData($computer));
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function tryPersistComputerFields(Computer $computer, array $post): void
    {
        $id = (int) $computer->getID();
        if ($id <= 0) {
            return;
        }

        $post = PluginAuchanequipmentComputerfield::normalizePost($post);
        if (!PluginAuchanequipmentComputerfield::hasAuchanPostData($post)) {
            return;
        }

        if (PluginAuchanequipmentComputerfield::saveForComputer($id, $post)) {
            PluginAuchanequipmentPluginlog::info(
                sprintf('Computer custom fields saved for computer #%d.', $id)
            );
        } else {
            PluginAuchanequipmentPluginlog::error(
                sprintf('Computer custom fields save failed for computer #%d.', $id)
            );
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function tryPersistTicketIntervention(Ticket $ticket, array $post): void
    {
        $id = (int) $ticket->getID();
        if ($id <= 0) {
            return;
        }

        if (!PluginAuchanequipmentTicketintervention::hasAuchanPostData($post)) {
            return;
        }

        $catId = (int) (
            $post['itilcategories_id']
            ?? $ticket->input['itilcategories_id']
            ?? $ticket->fields['itilcategories_id']
            ?? 0
        );
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return;
        }

        if (PluginAuchanequipmentTicketintervention::saveForTicket($id, $post)) {
            PluginAuchanequipmentPluginlog::info(
                sprintf('Ticket intervention saved for ticket #%d.', $id)
            );
        } else {
            PluginAuchanequipmentPluginlog::error(
                sprintf('Ticket intervention save failed for ticket #%d.', $id)
            );
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function isClosingStatus(array $input, Ticket $ticket): bool
    {
        if (array_key_exists('status', $input)) {
            $status = (int) $input['status'];

            return in_array($status, [CommonITILObject::SOLVED, CommonITILObject::CLOSED], true);
        }

        return !empty($input['closedate']) || !empty($input['solve_date']);
    }

    private static function collectRequestData(CommonDBTM $item): array
    {
        $merged = array_merge($_POST, $_REQUEST);
        if (is_array($item->input ?? null)) {
            $merged = array_merge($merged, $item->input);
        }

        return $merged;
    }
}
