<?php

/**
 * Email managers when a self-service form ticket is created for their ITIL category.
 */
class PluginAuchanequipmentCategorymanagernotify
{
    /** @var array<int, true> */
    private static array $deferredTicketIds = [];

    private static bool $shutdownRegistered = false;

    public static function deferNotifyForTicket(int $ticketId): void
    {
        if ($ticketId <= 0) {
            return;
        }
        self::$deferredTicketIds[$ticketId] = true;
        self::registerShutdownProcessor();
    }

    private static function registerShutdownProcessor(): void
    {
        if (self::$shutdownRegistered) {
            return;
        }
        self::$shutdownRegistered = true;
        register_shutdown_function([self::class, 'processDeferredNotifications']);
    }

    public static function processDeferredNotifications(): void
    {
        if (self::$deferredTicketIds === []) {
            return;
        }

        $ids = array_keys(self::$deferredTicketIds);
        self::$deferredTicketIds = [];

        foreach ($ids as $ticketId) {
            $ticketId = (int) $ticketId;
            if ($ticketId <= 0) {
                continue;
            }
            $ticket = new Ticket();
            if (!$ticket->getFromDB($ticketId)) {
                continue;
            }
            self::notifyForTicket($ticket);
        }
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

        $computer = self::resolveComputerForTicket($ticket);
        $mail     = self::buildMailContent($ticket, $computer);

        if (!self::sendMail($email, $mail['subject'], $mail['body'])) {
            return;
        }

        self::markSent($ticketId, $managerId);
    }

    private static function resolveComputerForTicket(Ticket $ticket): ?Computer
    {
        $ticketId = (int) $ticket->getID();
        $ids      = [];

        global $DB;
        if ($DB->tableExists(Item_Ticket::getTable())) {
            foreach ($DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => Item_Ticket::getTable(),
                'WHERE'  => [
                    'tickets_id' => $ticketId,
                    'itemtype'   => Computer::getType(),
                ],
                'LIMIT'  => 1,
            ]) as $row) {
                $ids[] = (int) ($row['items_id'] ?? 0);
            }
        }

        $answerSetId = self::getAnswerSetIdForTicket($ticketId);
        if ($answerSetId > 0) {
            $ids = array_merge($ids, self::getComputerIdsFromAnswerSet($answerSetId));
        }

        $sn = PluginAuchanequipmentFormanswerhook::getSerialFromPost();
        if ($sn === '' && $answerSetId > 0) {
            $sn = self::getSerialFromAnswerSet($answerSetId);
        }
        if ($sn !== '') {
            $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
            $found    = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);
            if ($found !== null) {
                $ids[] = (int) $found->getID();
            }
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return null;
        }

        $computer = new Computer();
        if ($computer->getFromDB($ids[0])) {
            return $computer;
        }

        return null;
    }

    private static function getAnswerSetIdForTicket(int $ticketId): int
    {
        global $DB;
        $destTable = 'glpi_forms_destinations_answerssets_formdestinationitems';
        if (!$DB->tableExists($destTable)) {
            return 0;
        }
        foreach ($DB->request([
            'SELECT' => ['forms_answerssets_id'],
            'FROM'   => $destTable,
            'WHERE'  => [
                'itemtype' => Ticket::getType(),
                'items_id' => $ticketId,
            ],
            'LIMIT'  => 1,
        ]) as $row) {
            return (int) ($row['forms_answerssets_id'] ?? 0);
        }

        return 0;
    }

    /** @return int[] */
    private static function getComputerIdsFromAnswerSet(int $answerSetId): array
    {
        global $DB;

        $assetQ = PluginAuchanequipmentFormconfig::getAssetQuestionId();
        $ids    = [];

        if ($answerSetId <= 0) {
            return $ids;
        }

        if (class_exists(\Glpi\Form\AnswersSet::class)) {
            $as = new \Glpi\Form\AnswersSet();
            if ($as->getFromDB($answerSetId)) {
                foreach ($as->getAnswers() as $answer) {
                    if (!is_object($answer) || !method_exists($answer, 'getRawAnswer')) {
                        continue;
                    }
                    $qid = method_exists($answer, 'getQuestionId') ? (int) $answer->getQuestionId() : 0;
                    if ($assetQ > 0 && $qid !== $assetQ) {
                        continue;
                    }
                    $raw = $answer->getRawAnswer();
                    if (is_numeric($raw)) {
                        $id = (int) $raw;
                        if ($id > 0) {
                            $ids[] = $id;
                        }
                    }
                }
            }
        }

        $asTable = 'glpi_forms_answerssets';
        if ($ids === [] && $DB->tableExists($asTable)) {
            foreach ($DB->request([
                'SELECT' => ['answers'],
                'FROM'   => $asTable,
                'WHERE'  => ['id' => $answerSetId],
                'LIMIT'  => 1,
            ]) as $row) {
                $decoded = json_decode((string) ($row['answers'] ?? ''), true);
                if (!is_array($decoded)) {
                    break;
                }
                foreach ($decoded as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    if ($assetQ > 0 && (int) ($entry['question_id'] ?? 0) !== $assetQ) {
                        continue;
                    }
                    $raw = $entry['raw_answer'] ?? null;
                    if (is_numeric($raw)) {
                        $ids[] = (int) $raw;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    private static function getSerialFromAnswerSet(int $answerSetId): string
    {
        global $DB;

        $asTable = 'glpi_forms_answerssets';
        if ($answerSetId <= 0 || !$DB->tableExists($asTable)) {
            return '';
        }

        foreach ($DB->request([
            'SELECT' => ['answers'],
            'FROM'   => $asTable,
            'WHERE'  => ['id' => $answerSetId],
            'LIMIT'  => 1,
        ]) as $row) {
            return PluginAuchanequipmentFormanswerhook::extractSerialFromAnswersField(
                $row['answers'] ?? '',
                PluginAuchanequipmentFormconfig::getSnQuestionId()
            );
        }

        return '';
    }

    /**
     * @return array{subject: string, body: string}
     */
    private static function buildMailContent(Ticket $ticket, ?Computer $computer): array
    {
        $ticketId = (int) $ticket->getID();

        $equipmentType = '';
        $serial        = '';
        $location      = '';

        if ($computer !== null) {
            $payload = PluginAuchanequipmentComputersn::buildAutofillPayload($computer);
            $equipmentType = (string) ($payload['type'] ?? '');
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
            $serial = self::getSerialFromAnswerSet(self::getAnswerSetIdForTicket($ticketId));
        }

        $description = trim(strip_tags((string) ($ticket->fields['content'] ?? '')));
        $created     = (string) ($ticket->fields['date'] ?? $ticket->fields['date_creation'] ?? '');
        if ($created !== '') {
            $created = Html::convDateTime($created);
        }

        $ticketUrl = $ticketId > 0
            ? PluginAuchanequipmentUrlhelper::itemFormUrl(Ticket::class, $ticketId)
            : '';

        $na = 'N/A';

        $subject = sprintf(
            '[GLPI] Echipament în service - %s - %s',
            $equipmentType !== '' ? $equipmentType : $na,
            $serial !== '' ? $serial : $na
        );

        $body = "Bună ziua,\n\n"
            . "Un echipament din zona dumneavoastră de responsabilitate a fost raportat cu probleme:\n\n"
            . "Tichet #: " . $ticketId . "\n"
            . "Tip echipament: " . ($equipmentType !== '' ? $equipmentType : '-') . "\n"
            . "Număr de serie: " . ($serial !== '' ? $serial : '-') . "\n"
            . "Locație: " . ($location !== '' ? $location : '-') . "\n"
            . "Descriere problemă: " . ($description !== '' ? $description : '-') . "\n"
            . "Data raportării: " . ($created !== '' ? $created : '-') . "\n"
            . "Accesați tichetul: " . ($ticketUrl !== '' ? $ticketUrl : '-') . "\n";

        return [
            'subject' => $subject,
            'body'    => $body,
        ];
    }

    private static function sendMail(string $to, string $subject, string $body): bool
    {
        if (!PluginAuchanequipmentMailhelper::isSmtpConfigured()) {
            return PluginAuchanequipmentMailhelper::logMailStub($to, $subject, $body);
        }

        try {
            $mail = new GLPMailer();
            $mail->CharSet = 'UTF-8';
            $mail->isHTML(false);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->AddAddress($to);

            if (!$mail->Send()) {
                Toolbox::logInFile(
                    'php-errors',
                    'auchanequipment: mail send failed: ' . $mail->ErrorInfo
                );
                return false;
            }

            return true;
        } catch (Throwable $e) {
            Toolbox::logInFile(
                'php-errors',
                'auchanequipment: mail exception: ' . $e->getMessage()
            );
            return false;
        }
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
