<?php

/**
 * Email managers when a self-service form ticket is created for their ITIL category.
 */
class PluginAuchanequipmentCategorymanagernotify
{
    public static function deferNotifyForTicket(int $ticketId): void
    {
        if ($ticketId <= 0) {
            return;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return;
        }

        self::notifyForTicket($ticket);
    }

    public static function notifyForTicket(Ticket $ticket): void
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return;
        }

        $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        if ($catId <= 0) {
            return;
        }

        $managerId = PluginAuchanequipmentCategorymanager::getManagerUserIdForCategory($catId);
        if ($managerId <= 0) {
            return;
        }

        if (self::wasAlreadySent($ticketId, $managerId)) {
            return;
        }

        $user = new User();
        if (!$user->getFromDB($managerId)) {
            return;
        }

        $email = trim((string) $user->getDefaultEmail());
        if ($email === '') {
            $email = trim((string) ($user->fields['email'] ?? ''));
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: manager user #%d has no valid email (ticket #%d).',
                    $managerId,
                    $ticketId
                )
            );
            return;
        }

        $computer = self::resolveAssetForTicket($ticket);
        $mail     = self::buildMailContent($ticket, $computer);

        if (!self::sendMail($email, $mail['subject'], $mail['body'], $user, $mail['body_html'] ?? null)) {
            return;
        }

        self::markSent($ticketId, $managerId);
    }

    private static function resolveAssetForTicket(Ticket $ticket): ?CommonDBTM
    {
        $ticketId = (int) $ticket->getID();
        $candidates = [];

        $linked = PluginAuchanequipmentTickethook::getLinkedAssetForTicket($ticketId);
        if ($linked !== null) {
            $candidates[] = $linked;
        }

        $assetsId = (int) ($_POST[PluginAuchanequipmentTickethook::ASSET_ID_FIELD_NAME]
            ?? $_POST[PluginAuchanequipmentTickethook::COMPUTER_ID_FIELD_NAME] ?? 0);
        $itemtype = trim((string) ($_POST[PluginAuchanequipmentTickethook::ASSET_ITEMTYPE_FIELD_NAME] ?? ''));
        if ($assetsId > 0 && $itemtype !== '') {
            $candidates[] = ['itemtype' => $itemtype, 'items_id' => $assetsId];
        } elseif ($assetsId > 0 && is_array($ticket->input ?? null)) {
            $assetsId = (int) ($ticket->input[PluginAuchanequipmentTickethook::ASSET_ID_FIELD_NAME]
                ?? $ticket->input[PluginAuchanequipmentTickethook::COMPUTER_ID_FIELD_NAME] ?? 0);
            $itemtype = trim((string) ($ticket->input[PluginAuchanequipmentTickethook::ASSET_ITEMTYPE_FIELD_NAME] ?? ''));
            if ($assetsId > 0 && $itemtype !== '') {
                $candidates[] = ['itemtype' => $itemtype, 'items_id' => $assetsId];
            }
        }

        $sn = PluginAuchanequipmentTickethook::getSerialFromPost();
        if ($sn !== '') {
            $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
            $found = PluginAuchanequipmentComputersn::findAssetBySerial($sn, $entityId);
            if ($found !== null) {
                $candidates[] = [
                    'itemtype' => $found::getType(),
                    'items_id' => (int) $found->getID(),
                ];
            }
        }

        foreach ($candidates as $candidate) {
            $asset = PluginAuchanequipmentTickethook::loadAsset(
                (string) ($candidate['itemtype'] ?? ''),
                (int) ($candidate['items_id'] ?? 0)
            );
            if ($asset !== null) {
                return $asset;
            }
        }

        return null;
    }

    /** @deprecated Use resolveAssetForTicket() */
    private static function resolveComputerForTicket(Ticket $ticket): ?Computer
    {
        $asset = self::resolveAssetForTicket($ticket);

        return $asset instanceof Computer ? $asset : null;
    }

    private static function ensureMailTemplateLoaded(): void
    {
        if (class_exists('PluginAuchanequipmentManagermailtemplate', false)) {
            return;
        }

        $path = __DIR__ . '/managermailtemplate.class.php';
        if (is_readable($path)) {
            require_once $path;
        }
    }

    /**
     * @return array{subject: string, body: string, body_html: string}
     */
    private static function buildMailContent(Ticket $ticket, ?CommonDBTM $asset): array
    {
        self::ensureMailTemplateLoaded();

        $ticketId = (int) $ticket->getID();

        $equipmentType = '';
        $serial        = '';
        $location      = '';

        if ($asset !== null) {
            $payload = PluginAuchanequipmentComputersn::buildAutofillPayload($asset);
            $equipmentType = (string) ($payload['asset_type'] ?? $payload['type'] ?? '');
            if ($equipmentType === '') {
                $equipmentType = (string) ($payload['model'] ?? '');
            }
            $serial   = (string) ($payload['serial'] ?? '');
            $location = (string) ($payload['location'] ?? '');
            if ($location !== '' && ($payload['position'] ?? '') !== '') {
                $location .= ' - ' . (string) $payload['position'];
            }
        }

        if ($serial === '') {
            $serial = PluginAuchanequipmentTickethook::getSerialFromPost();
        }

        $description = trim(strip_tags((string) ($ticket->fields['content'] ?? '')));
        $created     = (string) ($ticket->fields['date'] ?? $ticket->fields['date_creation'] ?? '');
        if ($created !== '') {
            $created = Html::convDateTime($created);
        }

        $ticketUrl = $ticketId > 0
            ? PluginAuchanequipmentUrlhelper::itemFormUrl(Ticket::class, $ticketId)
            : '';

        return PluginAuchanequipmentManagermailtemplate::build([
            'ticket_id'      => $ticketId,
            'equipment_type' => $equipmentType,
            'serial'         => $serial,
            'location'       => $location,
            'description'    => $description,
            'created'        => $created,
            'ticket_url'     => $ticketUrl,
        ]);
    }

    private static function sendMail(string $to, string $subject, string $body, ?User $recipient = null, ?string $htmlBody = null): bool
    {
        if (!PluginAuchanequipmentMailhelper::isSmtpConfigured()) {
            return PluginAuchanequipmentMailhelper::logMailStub($to, $subject, $body);
        }

        $toName = null;
        if ($recipient !== null) {
            $toName = trim((string) $recipient->getFriendlyName());
        }

        $result = PluginAuchanequipmentMailhelper::sendPlainMail($to, $subject, $body, $toName, $htmlBody);
        if ($result['success']) {
            return true;
        }

        $error = trim((string) ($result['error'] ?? ''));
        if ($error !== '') {
            Toolbox::logInFile('php-errors', 'auchanequipment: mail send failed: ' . $error);
        }
        $debug = trim((string) ($result['debug'] ?? ''));
        if ($debug !== '') {
            Toolbox::logInFile('mail-error', 'auchanequipment manager mail debug: ' . $debug);
        }

        if (!PluginAuchanequipmentMailhelper::isSmtpHostConfigured()) {
            return PluginAuchanequipmentMailhelper::logMailStub($to, $subject, $body);
        }

        return false;
    }

    private static function wasAlreadySent(int $ticketId, int $usersId): bool
    {
        global $DB;

        $table = 'glpi_plugin_auchanequipment_managernotifications';
        if (!$DB->tableExists($table)) {
            return false;
        }

        foreach ($DB->request([
            'COUNT' => 'cnt',
            'FROM'  => $table,
            'WHERE' => [
                'tickets_id' => $ticketId,
                'users_id'   => $usersId,
            ],
        ]) as $row) {
            return ((int) ($row['cnt'] ?? 0)) > 0;
        }

        return false;
    }

    private static function markSent(int $ticketId, int $usersId): void
    {
        global $DB;

        $table = 'glpi_plugin_auchanequipment_managernotifications';
        if (!$DB->tableExists($table)) {
            return;
        }

        $DB->insert($table, [
            'tickets_id' => $ticketId,
            'users_id'   => $usersId,
        ]);
    }
}
