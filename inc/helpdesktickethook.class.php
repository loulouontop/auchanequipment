<?php

/**
 * Self-service (helpdesk) ticket form - serial number check (Phase 2).
 */
class PluginAuchanequipmentHelpdesktickethook
{
    private static bool $rendered = false;

    public static function postItemForm(Ticket $ticket, bool $canedit): void
    {
        if (self::$rendered) {
            return;
        }
        if (Session::getCurrentInterface() !== 'helpdesk') {
            return;
        }
        if ((int) $ticket->getID() > 0 || !$ticket->canCreate()) {
            return;
        }

        self::$rendered = true;

        $monitoredIds = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();
        $currentCat = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        $isMonitored = PluginAuchanequipmentSncategory::isMonitored($currentCat);

        $existingSn = (string) ($_REQUEST['auchan_sn'] ?? '');
        $existingComputerId = (int) ($_REQUEST['auchan_computers_id'] ?? 0);

        $checkUrl = Plugin::getWebDir('auchanequipment') . '/ajax/checkserial.php';

        $hidden = $isMonitored ? '' : 'style="display:none;"';

        echo '<div id="auchan_sn_block" class="form-field row align-items-center col-12 glpi-full-width mb-3" ' . $hidden . '>';
        echo '<label class="col-form-label col-xxl-5 text-xxl-end" for="auchan_sn">';
        echo htmlescape(__('Serial number', 'auchanequipment'));
        echo '</label>';
        echo '<div class="col-xxl-7 field-container">';
        echo '<div class="input-group">';
        echo '<input type="text" class="form-control" id="auchan_sn" name="auchan_sn" '
            . 'autocomplete="off" value="' . htmlescape($existingSn) . '" '
            . ($canedit ? '' : 'disabled') . '>';
        echo '<button type="button" class="btn btn-outline-secondary" id="auchan_check_sn" '
            . ($canedit ? '' : 'disabled') . '>';
        echo htmlescape(__('Check SN', 'auchanequipment'));
        echo '</button>';
        echo '</div>';
        echo '<input type="hidden" name="auchan_computers_id" id="auchan_computers_id" value="'
            . (int) $existingComputerId . '">';
        echo '<div id="auchan_sn_feedback" class="mt-2"></div>';
        echo '</div></div>';

        echo Html::scriptBlock(
            'window.AUCHAN_HELPDESK_SN = ' . json_encode([
                'monitoredIds' => $monitoredIds,
                'checkUrl'     => $checkUrl,
                'notFoundMsg'  => PluginAuchanequipmentComputersn::getNotFoundMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        );
    }

    public static function postTicketAdd(Ticket $ticket): void
    {
        $computersId = (int) ($_POST['auchan_computers_id'] ?? ($ticket->input['auchan_computers_id'] ?? 0));
        if ($computersId <= 0 || $ticket->getID() <= 0) {
            return;
        }

        $itemTicket = new Item_Ticket();
        if ($itemTicket->getFromDBByCrit([
            'tickets_id' => $ticket->getID(),
            'itemtype'   => 'Computer',
            'items_id'   => $computersId,
        ])) {
            return;
        }

        $itemTicket->add([
            'tickets_id' => $ticket->getID(),
            'itemtype'   => 'Computer',
            'items_id'   => $computersId,
        ]);
    }
}
