<?php

class PluginAuchanequipmentFormhook
{
    /** @var array<string, mixed>|null */
    private static ?array $parsedJsonInput = null;
    private static bool $ticketFormRendered = false;

    public static function preItemForm(array $params): void
    {
        $item = $params['item'] ?? null;
        if ($item instanceof Ticket) {
            PluginAuchanequipmentTickethook::showSerialNumberBlock($item);
        }
    }

    public static function postItemForm(array $params): void
    {
        $item = $params['item'] ?? null;
        if ($item === null) {
            return;
        }

        if (PluginAuchanequipmentFormui::shouldShowAssetForm($item)) {
            $canedit = $item->canEdit($item->fields['id'] ?? -1);
            PluginAuchanequipmentComputerfield::showOnAssetForm($item, $canedit);

            return;
        }

        if (!$item instanceof Ticket) {
            return;
        }

        if (self::$ticketFormRendered) {
            return;
        }

        if (!PluginAuchanequipmentFormui::shouldShowTicketPluginBlock($item)) {
            return;
        }

        $showResolution = PluginAuchanequipmentFormui::shouldShowTicketResolutionBlock($item);
        $showIntervention = PluginAuchanequipmentFormui::shouldShowTicketTechnicianBlock($item);
        if (!$showResolution && !$showIntervention) {
            return;
        }

        self::$ticketFormRendered = true;

        $canedit = $item->canEdit($item->fields['id'] ?? -1);
        $monitoredIds = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();
        $incidentType = (int) Ticket::INCIDENT_TYPE;

        echo '<div id="auchan-ticket-scope" class="w-100" data-auchan-monitored-categories="1">';
        PluginAuchanequipmentTickethook::renderTechnicianSeparator();
        PluginAuchanequipmentTicketintervention::showOnTicketForm(
            $item,
            $canedit,
            $showIntervention,
            $showResolution
        );
        echo '</div>';

        echo Html::scriptBlock(
            'window.AUCHAN_TICKET_FORM = ' . json_encode([
                'monitoredIds' => $monitoredIds,
                'incidentType' => $incidentType,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        );
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preTicketAdd(Ticket $ticket)
    {
        return PluginAuchanequipmentTickethook::preTicketAdd($ticket);
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preAssetAdd(CommonDBTM $item)
    {
        if (!PluginAuchanequipmentFormui::isSupportedAsset($item)) {
            return $item->input ?? [];
        }

        $input = is_array($item->input ?? null) ? $item->input : [];
        $result = self::validateAssetInput($input, $item);
        if ($result === false) {
            $item->input = false;

            return false;
        }

        return $input;
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preAssetUpdate(CommonDBTM $item)
    {
        if (!PluginAuchanequipmentFormui::isSupportedAsset($item)) {
            return $item->input ?? [];
        }

        $input = is_array($item->input ?? null) ? $item->input : [];
        $post  = self::collectRequestData($item);

        $result = self::validateAssetInput($input, $item);
        if ($result === false) {
            $item->input = false;

            return false;
        }

        self::tryPersistAssetFields($item, $post);

        return $input;
    }

    public static function postAssetAdd(CommonDBTM $item): void
    {
        if (!PluginAuchanequipmentFormui::isSupportedAsset($item)) {
            return;
        }
        self::persistAsset($item);
    }

    public static function postAssetUpdate(CommonDBTM $item): void
    {
        if (!PluginAuchanequipmentFormui::isSupportedAsset($item)) {
            return;
        }
        self::persistAsset($item);
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preTicketUpdate(Ticket $ticket)
    {
        $input = is_array($ticket->input ?? null) ? $ticket->input : [];
        $postData = array_merge($_POST, $_REQUEST, $input);

        // Forms / helpdesk: never enforce resolution type (or intervention) mandatory rules.
        if (!PluginAuchanequipmentFormui::shouldEnforceResolutionTypeRules()) {
            return $input;
        }

        if ($input === []) {
            self::tryPersistTicketIntervention($ticket, $postData);

            return $input;
        }
        if (!self::isClosingStatus($input, $ticket)) {
            if (!self::validateMonitoredTicketInterventionForSave($ticket, $postData)) {
                $ticket->input = false;

                return false;
            }
            self::tryPersistTicketIntervention($ticket, $postData);

            return $input;
        }

        if (!self::validateResolutionTypeForClosure($ticket, $postData)) {
            $ticket->input = false;

            return false;
        }
        if (!self::validateMonitoredTicketIntervention($ticket, $postData)) {
            $ticket->input = false;

            return false;
        }

        self::tryPersistTicketIntervention($ticket, $postData);

        return $input;
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preItilSolutionAdd(ITILSolution $solution)
    {
        $input = is_array($solution->input ?? null) ? $solution->input : [];
        if (($input['itemtype'] ?? '') !== Ticket::getType()) {
            return $input;
        }

        // Forms / helpdesk: do not block adding a solution on missing resolution type.
        if (!PluginAuchanequipmentFormui::shouldEnforceResolutionTypeRules()) {
            return $input;
        }

        $ticketId = (int) ($input['items_id'] ?? 0);
        if ($ticketId <= 0) {
            return $input;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return $input;
        }

        $requestData = self::collectInterventionRequestData($solution);
        if (!self::validateResolutionTypeForClosure($ticket, $requestData)) {
            $solution->input = false;

            return false;
        }
        if (!self::validateMonitoredTicketIntervention($ticket, $requestData)) {
            $solution->input = false;

            return false;
        }

        self::tryPersistTicketIntervention($ticket, $requestData);

        return $input;
    }

    public static function postTicketAdd(Ticket $ticket): void
    {
        PluginAuchanequipmentTickethook::postTicketAdd($ticket);
        PluginAuchanequipmentCategorymanagernotify::deferNotifyForTicket((int) $ticket->getID());
    }

    public static function postItemTicketAdd(Item_Ticket $itemTicket): void
    {
        $itemtype = (string) ($itemTicket->fields['itemtype'] ?? '');
        if (!PluginAuchanequipmentComputerfield::isSupportedItemtype($itemtype)) {
            return;
        }

        $ticketId = (int) ($itemTicket->fields['tickets_id'] ?? 0);
        $itemsId = (int) ($itemTicket->fields['items_id'] ?? 0);
        if ($ticketId <= 0 || $itemsId <= 0) {
            return;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return;
        }

        PluginAuchanequipmentComputerstatus::applyForLinkedAsset($ticket, $itemtype, $itemsId);
    }

    public static function postTicketUpdate(Ticket $ticket): void
    {
        self::tryPersistTicketIntervention($ticket, self::collectRequestData($ticket));

        if (!self::hasJustClosed($ticket)) {
            return;
        }

        $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return;
        }

        PluginAuchanequipmentComputerstatus::applyInServiceForClosedTicket((int) $ticket->getID());
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private static function validateAssetInput(array $input, CommonDBTM $item)
    {
        if (!Session::getLoginUserID() || Session::getCurrentInterface() !== 'central') {
            return $input;
        }
        if (!PluginAuchanequipmentFormui::shouldShowAssetForm($item)) {
            return $input;
        }

        $request = array_merge($_POST, $_REQUEST, $input);
        if (!PluginAuchanequipmentComputerfield::hasAssetFieldPostData($input)
            && !PluginAuchanequipmentComputerfield::hasAssetFieldPostData($request)) {
            return $input;
        }
        $post = $request;
        $result = PluginAuchanequipmentComputerfield::validatePost($post);
        if ($result === false) {
            return false;
        }

        return $input;
    }

    private static function persistAsset(CommonDBTM $item): void
    {
        self::tryPersistAssetFields($item, self::collectRequestData($item));
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function tryPersistAssetFields(CommonDBTM $item, array $post): void
    {
        $id = (int) $item->getID();
        if ($id <= 0 || !PluginAuchanequipmentFormui::isSupportedAsset($item)) {
            return;
        }

        $post = PluginAuchanequipmentComputerfield::normalizePost($post);
        if (!PluginAuchanequipmentComputerfield::hasAssetFieldPostData($post)) {
            return;
        }

        $itemtype = $item::getType();
        if (PluginAuchanequipmentComputerfield::saveForAsset($itemtype, $id, $post)) {
            PluginAuchanequipmentPluginlog::info(
                sprintf('Asset custom fields saved for %s #%d.', $itemtype, $id)
            );
        } else {
            PluginAuchanequipmentPluginlog::error(
                sprintf('Asset custom fields save failed for %s #%d.', $itemtype, $id)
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
        if (!PluginAuchanequipmentTicketintervention::hasMeaningfulInterventionData($post)) {
            return;
        }

        // Resolution type is saved for all categories; labour/costs only when posted.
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
     * Soft save for monitored categories: labour is optional (category/edit save must pass).
     * If labour type is already chosen, related fields are still checked for consistency.
     *
     * @param array<string, mixed> $extraPost
     */
    private static function validateMonitoredTicketInterventionForSave(Ticket $ticket, array $extraPost = []): bool
    {
        $catId = self::resolveTicketCategoryId($ticket, $extraPost);
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return true;
        }

        $postData = self::collectInterventionRequestData(null, $extraPost);

        $post = PluginAuchanequipmentTicketintervention::mergeSavedInterventionForValidation(
            (int) $ticket->getID(),
            $postData
        );

        return PluginAuchanequipmentTicketintervention::validatePostForSave($post) !== false;
    }

    /**
     * Solve / add solution: solution/labour mandatory only for monitored categories.
     *
     * @param array<string, mixed> $extraPost
     */
    private static function validateMonitoredTicketIntervention(Ticket $ticket, array $extraPost = []): bool
    {
        $catId = self::resolveTicketCategoryId($ticket, $extraPost);
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return true;
        }

        $postData = self::collectInterventionRequestData(null, $extraPost);

        $post = PluginAuchanequipmentTicketintervention::mergeSavedInterventionForValidation(
            (int) $ticket->getID(),
            $postData
        );

        return PluginAuchanequipmentTicketintervention::validatePostForClosure($post) !== false;
    }

    /**
     * Resolution type mandatory on solve / add solution for Incident tickets only (central).
     *
     * @param array<string, mixed> $extraPost
     */
    private static function validateResolutionTypeForClosure(Ticket $ticket, array $extraPost = []): bool
    {
        if (!self::isIncidentTicketForValidation($ticket, $extraPost)) {
            return true;
        }

        $postData = self::collectInterventionRequestData(null, $extraPost);

        $post = PluginAuchanequipmentTicketintervention::mergeSavedInterventionForValidation(
            (int) $ticket->getID(),
            $postData
        );

        return PluginAuchanequipmentTicketintervention::validateResolutionTypeForClosure($post) !== false;
    }

    /**
     * @param array<string, mixed> $extraPost
     */
    private static function isIncidentTicketForValidation(Ticket $ticket, array $extraPost = []): bool
    {
        $type = (int) (
            $extraPost['type']
            ?? $ticket->input['type']
            ?? $ticket->fields['type']
            ?? 0
        );

        return $type === (int) Ticket::INCIDENT_TYPE;
    }

    /**
     * @param array<string, mixed> $extraPost
     */
    private static function resolveTicketCategoryId(Ticket $ticket, array $extraPost = []): int
    {
        return (int) (
            $extraPost['itilcategories_id']
            ?? $ticket->input['itilcategories_id']
            ?? $ticket->fields['itilcategories_id']
            ?? 0
        );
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

    private static function hasJustClosed(Ticket $ticket): bool
    {
        $currentStatus = (int) ($ticket->fields['status'] ?? 0);
        if (!in_array($currentStatus, [CommonITILObject::SOLVED, CommonITILObject::CLOSED], true)) {
            return false;
        }

        $oldStatus = (int) ($ticket->oldvalues['status'] ?? -1);
        if ($oldStatus >= 0 && !in_array($oldStatus, [CommonITILObject::SOLVED, CommonITILObject::CLOSED], true)) {
            return true;
        }

        $input = is_array($ticket->input ?? null) ? $ticket->input : [];

        return self::isClosingStatus($input, $ticket);
    }

    private static function collectRequestData(CommonDBTM $item): array
    {
        return self::collectInterventionRequestData($item);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function collectInterventionRequestData(?CommonDBTM $item = null, array $extra = []): array
    {
        $merged = array_merge($_POST, $_REQUEST, $extra, self::getParsedJsonInput());

        if ($item !== null && is_array($item->input ?? null)) {
            $merged = array_merge($merged, $item->input);
        }

        return PluginAuchanequipmentTicketintervention::normalizeInterventionPost($merged);
    }

    /**
     * @return array<string, mixed>
     */
    private static function getParsedJsonInput(): array
    {
        if (self::$parsedJsonInput !== null) {
            return self::$parsedJsonInput;
        }

        self::$parsedJsonInput = [];
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return self::$parsedJsonInput;
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return self::$parsedJsonInput;
        }

        self::$parsedJsonInput = $json;
        if (isset($json['input']) && is_array($json['input'])) {
            self::$parsedJsonInput = array_merge($json, $json['input']);
        }

        return self::$parsedJsonInput;
    }
}
