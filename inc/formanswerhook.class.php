<?php

/**
 * GLPI native Forms (self-service): SN validation on ticket create + link Computer + followup.
 */
class PluginAuchanequipmentFormanswerhook
{
    private const SESSION_VALIDATED_COMPUTER = 'plugin_auchanequipment_validated_computer_id';

    /**
     * GLPI Forms may persist AnswersSet after Ticket creation; use it as a fallback
     * to attach the Computer and/or add the equipment follow-up based on SN.
     *
     * @param CommonDBTM $item AnswersSet instance
     */
    public static function postAnswerSetAdd(CommonDBTM $item): void
    {
        $answerSetId = (int) $item->getID();
        if ($answerSetId <= 0) {
            return;
        }

        $formId = (int) ($item->fields['forms_forms_id'] ?? 0);
        if ($formId !== PluginAuchanequipmentFormconfig::getReportFormId()) {
            return;
        }

        $ticketIds = self::getTicketIdsForAnswerSet($answerSetId);
        if ($ticketIds === []) {
            return;
        }

        $sn = self::extractSerialFromAnswersField(
            $item->fields['answers'] ?? '',
            PluginAuchanequipmentFormconfig::getSnQuestionId()
        );
        if ($sn === '') {
            return;
        }

        foreach ($ticketIds as $ticketId) {
            $ticket = new Ticket();
            if (!$ticket->getFromDB($ticketId)) {
                continue;
            }
            self::ensureComputerFollowupFromSerial($ticket, $sn);
        }
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function preTicketAdd(Ticket $ticket)
    {
        if (!self::isFormSubmissionContext()) {
            return $ticket->input ?? [];
        }

        $input = array_merge($_POST, $ticket->input ?? []);
        if (!self::isTargetFormSubmission($input)) {
            return $ticket->input ?? [];
        }

        PluginAuchanequipmentComputerstatus::markReportFormSubmitActive();

        return self::applyValidationToItem($ticket, $input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private static function applyValidationToItem(Ticket $ticket, array $input)
    {
        $result = self::validateFormSubmission($input);
        if ($result === false) {
            $ticket->input = false;
            return false;
        }
        if (is_array($result)) {
            $ticket->input = $result;
        }
        return $result;
    }

    public static function postTicketAdd(Ticket $ticket): void
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return;
        }

        if (self::isFormSubmissionContext()) {
            PluginAuchanequipmentComputerstatus::markReportFormSubmitActive();
        }

        $computersId = (int) ($_SESSION[self::SESSION_VALIDATED_COMPUTER] ?? 0);
        unset($_SESSION[self::SESSION_VALIDATED_COMPUTER]);

        if ($computersId > 0) {
            self::attachComputerToTicket($ticket, $computersId);
        } else {
            self::linkComputerFromFormAnswers($ticket);
        }

        PluginAuchanequipmentComputerstatus::applyForReportFormTicket($ticket);
    }

    /**
     * @return int[]
     */
    private static function getTicketIdsForAnswerSet(int $answerSetId): array
    {
        global $DB;

        $ids = [];
        if ($answerSetId <= 0) {
            return $ids;
        }

        $destTable = 'glpi_forms_destinations_answerssets_formdestinationitems';
        if (!$DB->tableExists($destTable)) {
            return $ids;
        }

        foreach ($DB->request([
            'SELECT' => ['items_id'],
            'FROM'   => $destTable,
            'WHERE'  => [
                'forms_answerssets_id' => $answerSetId,
                'itemtype'             => Ticket::getType(),
            ],
        ]) as $row) {
            $id = (int) ($row['items_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private static function ensureComputerFollowupFromSerial(Ticket $ticket, string $sn): void
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return;
        }

        $marker = PluginAuchanequipmentComputersn::getFollowupMarker();
        if (self::ticketAlreadyHasFollowupWithMarker($ticketId, $marker)) {
            return;
        }

        $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
        $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);
        if ($computer === null) {
            return;
        }

        if (!self::ticketAlreadyHasComputer($ticketId)) {
            self::linkComputerToTicket($ticketId, (int) $computer->getID());
        }

        self::addComputerFollowup($ticket, $computer);
    }

    private static function attachComputerToTicket(Ticket $ticket, int $computersId): void
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0 || $computersId <= 0) {
            return;
        }

        self::linkComputerToTicket($ticketId, $computersId);

        $computer = new Computer();
        if (!$computer->getFromDB($computersId)) {
            return;
        }

        self::addComputerFollowup($ticket, $computer);
        PluginAuchanequipmentComputerstatus::deferStatusUpdate($ticketId, $computersId);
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
        $followup->add([
            'itemtype'   => Ticket::getType(),
            'items_id'   => $ticketId,
            'content'    => $content,
            'is_private' => 0,
            'users_id'   => Session::getLoginUserID() ?: 0,
        ]);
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

    public static function linkComputerFromFormAnswers(Ticket $ticket): void
    {
        $ticketId = (int) $ticket->getID();
        if ($ticketId <= 0) {
            return;
        }

        if (self::ticketAlreadyHasComputer($ticketId)) {
            return;
        }

        $sn = self::resolveSerialForTicket($ticketId);
        if ($sn === '') {
            return;
        }

        $entityId = (int) ($ticket->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
        $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);
        if ($computer === null) {
            return;
        }

        self::attachComputerToTicket($ticket, (int) $computer->getID());
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public static function validateFormSubmission(array $input)
    {
        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return $input;
        }

        $sn = self::extractSerialFromRequest($input);
        if ($sn === '') {
            return $input;
        }

        $catId = self::resolveItilCategoryId($input);
        if (!PluginAuchanequipmentSncategory::shouldValidateForCategory($catId)) {
            return $input;
        }

        $entityId = (int) ($input['entities_id'] ?? $_SESSION['glpiactive_entity'] ?? 0);
        $computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);

        if ($computer === null) {
            Session::addMessageAfterRedirect(
                PluginAuchanequipmentComputersn::getNotFoundMessage(),
                false,
                ERROR
            );
            return false;
        }

        $_SESSION[self::SESSION_VALIDATED_COMPUTER] = (int) $computer->getID();

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function isTargetFormSubmission(array $input): bool
    {
        $formId = (int) (
            $input['forms_forms_id']
            ?? $_POST['forms_id']
            ?? $_REQUEST['forms_id']
            ?? 0
        );

        return $formId === PluginAuchanequipmentFormconfig::getReportFormId();
    }

    public static function isFormSubmissionContext(): bool
    {
        if (self::getSerialFromPost() !== '') {
            return true;
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        return str_contains($uri, '/Form/')
            || !empty($_POST['forms_id'])
            || !empty($_POST['forms_forms_id']);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function extractSerialFromRequest(array $input = []): string
    {
        $qid = PluginAuchanequipmentFormconfig::getSnQuestionId();

        $fromPost = self::getSerialFromPost();
        if ($fromPost !== '') {
            return $fromPost;
        }

        $answers = self::normalizeAnswersFromInput($input);
        if ($answers !== []) {
            $sn = self::extractAnswerValue($answers, $qid);
            if ($sn !== '') {
                return $sn;
            }
        }

        return self::extractSerialFromAnswersField($input['answers'] ?? null, $qid);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function resolveItilCategoryId(array $input): int
    {
        $catId = (int) ($input['itilcategories_id'] ?? 0);
        if ($catId > 0) {
            return $catId;
        }

        $answers = self::normalizeAnswersFromInput($input);
        if ($answers === []) {
            return 0;
        }

        return self::extractCategoryId($answers);
    }

    /**
     * @param mixed $answersField
     */
    public static function extractSerialFromAnswersField($answersField, int $questionId): string
    {
        if ($questionId <= 0) {
            return '';
        }

        if (is_array($answersField)) {
            if (array_key_exists($questionId, $answersField)
                || array_key_exists((string) $questionId, $answersField)) {
                $key = array_key_exists($questionId, $answersField) ? $questionId : (string) $questionId;
                return self::normalizeAnswerValue($answersField[$key]);
            }

            foreach ($answersField as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                if ((int) ($entry['question_id'] ?? 0) === $questionId) {
                    $sn = self::normalizeAnswerValue($entry['raw_answer'] ?? null);
                    if ($sn !== '') {
                        return $sn;
                    }
                }
            }

            return self::extractAnswerValue($answersField, $questionId);
        }

        if (is_string($answersField) && $answersField !== '') {
            $decoded = json_decode($answersField, true);
            if (is_array($decoded)) {
                return self::extractSerialFromAnswersField($decoded, $questionId);
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $input
     * @return array<mixed, mixed>
     */
    private static function normalizeAnswersFromInput(array $input): array
    {
        $answers = $input['answers'] ?? null;
        if (is_string($answers)) {
            $decoded = json_decode($answers, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if (is_array($answers)) {
            return $answers;
        }

        $fromPost = self::collectAnswersFromPost();
        if ($fromPost !== []) {
            return $fromPost;
        }

        return self::collectAnswersFromJsonBody();
    }

    /** @return array<mixed, mixed> */
    private static function collectAnswersFromPost(): array
    {
        $answers = [];
        foreach (array_merge($_POST, $_REQUEST) as $key => $value) {
            if (preg_match('/^answers_(\d+)$/', (string) $key, $m)) {
                $answers[$m[1]] = $value;
            }
        }
        return $answers;
    }

    /** @return array<mixed, mixed> */
    private static function collectAnswersFromJsonBody(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $cached = [];
        $raw    = file_get_contents('php://input');
        if (!is_string($raw) || $raw === '') {
            return $cached;
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return $cached;
        }

        if (isset($json['answers']) && is_array($json['answers'])) {
            $cached = $json['answers'];
            return $cached;
        }

        foreach ($json as $key => $value) {
            if (preg_match('/^answers_(\d+)$/', (string) $key, $m)) {
                $cached[$m[1]] = $value;
            }
        }

        return $cached;
    }

    /**
     * @param array<mixed, mixed> $answers
     */
    public static function extractCategoryId(array $answers): int
    {
        $qid = PluginAuchanequipmentFormconfig::getCategoryQuestionId();
        if ($qid > 0) {
            $id = self::extractNumericId(self::extractAnswerValue($answers, $qid));
            if ($id > 0) {
                return $id;
            }
        }

        foreach ($answers as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $raw = $entry['raw_answer'] ?? $entry['answer'] ?? null;
            $id  = self::extractNumericId($raw);
            if ($id > 0 && self::isItilCategoryId($id)) {
                return $id;
            }
        }

        return 0;
    }

    private static function isItilCategoryId(int $id): bool
    {
        global $DB;
        if ($id <= 0 || !$DB->tableExists('glpi_itilcategories')) {
            return false;
        }
        foreach ($DB->request([
            'COUNT' => 'cnt',
            'FROM'  => 'glpi_itilcategories',
            'WHERE' => ['id' => $id],
        ]) as $row) {
            return ((int) $row['cnt']) > 0;
        }
        return false;
    }

    /** @param mixed $value */
    private static function extractNumericId($value): int
    {
        if (is_numeric($value)) {
            return (int) $value;
        }
        if (!is_array($value)) {
            if (is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    return self::extractNumericId($decoded);
                }
            }
            return 0;
        }
        foreach (['items_id', 'itilcategories_id', 'id', 'value', 0] as $k) {
            if (array_key_exists($k, $value) && is_numeric($value[$k])) {
                return (int) $value[$k];
            }
        }
        return 0;
    }

    private static function ticketAlreadyHasComputer(int $ticketId): bool
    {
        global $DB;

        $iter = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => Item_Ticket::getTable(),
            'WHERE' => [
                'tickets_id' => $ticketId,
                'itemtype'   => 'Computer',
            ],
        ]);
        foreach ($iter as $row) {
            return ((int) $row['cnt']) > 0;
        }
        return false;
    }

    private static function linkComputerToTicket(int $ticketId, int $computersId): void
    {
        $itemTicket = new Item_Ticket();
        if ($itemTicket->getFromDBByCrit([
            'tickets_id' => $ticketId,
            'itemtype'   => 'Computer',
            'items_id'   => $computersId,
        ])) {
            return;
        }
        $itemTicket->add([
            'tickets_id' => $ticketId,
            'itemtype'   => 'Computer',
            'items_id'   => $computersId,
        ]);
    }

    private static function resolveSerialForTicket(int $ticketId): string
    {
        $sn = self::getSerialFromPost();
        if ($sn !== '') {
            return $sn;
        }

        return self::getSerialFromAnswerSet($ticketId);
    }

    public static function getSerialFromPost(): string
    {
        $qid = PluginAuchanequipmentFormconfig::getSnQuestionId();
        $key = 'answers_' . $qid;
        $sn  = trim((string) ($_POST[$key] ?? $_REQUEST[$key] ?? ''));
        if ($sn !== '') {
            return $sn;
        }

        foreach (array_merge($_POST, $_REQUEST) as $postKey => $value) {
            if ((string) $postKey === $key) {
                return trim((string) $value);
            }
        }

        $fromBody = self::collectAnswersFromJsonBody();
        if ($fromBody !== []) {
            return self::extractAnswerValue($fromBody, $qid);
        }

        return '';
    }

    private static function getSerialFromAnswerSet(int $ticketId): string
    {
        global $DB;

        $destTable = 'glpi_forms_destinations_answerssets_formdestinationitems';
        $asTable   = 'glpi_forms_answerssets';
        if (!$DB->tableExists($destTable) || !$DB->tableExists($asTable)) {
            return '';
        }

        $answerSetId = 0;
        foreach ($DB->request([
            'SELECT' => ['forms_answerssets_id'],
            'FROM'   => $destTable,
            'WHERE'  => [
                'itemtype' => 'Ticket',
                'items_id' => $ticketId,
            ],
            'LIMIT'  => 1,
        ]) as $row) {
            $answerSetId = (int) $row['forms_answerssets_id'];
        }
        if ($answerSetId <= 0) {
            return '';
        }

        foreach ($DB->request([
            'SELECT' => ['answers'],
            'FROM'   => $asTable,
            'WHERE'  => ['id' => $answerSetId],
            'LIMIT'  => 1,
        ]) as $row) {
            return self::extractSerialFromAnswersField(
                $row['answers'] ?? '',
                PluginAuchanequipmentFormconfig::getSnQuestionId()
            );
        }

        return '';
    }

    /**
     * @param array<mixed, mixed> $answers
     */
    public static function extractAnswerValue(array $answers, int $questionId): string
    {
        if ($questionId <= 0) {
            return '';
        }

        $candidates = [
            (string) $questionId,
            $questionId,
        ];

        foreach ($candidates as $key) {
            if (!array_key_exists($key, $answers)) {
                continue;
            }
            $normalized = self::normalizeAnswerValue($answers[$key]);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        foreach ($answers as $key => $value) {
            if ((string) $key === (string) $questionId) {
                $normalized = self::normalizeAnswerValue($value);
                if ($normalized !== '') {
                    return $normalized;
                }
            }
        }

        return self::extractSerialFromAnswersField($answers, $questionId);
    }

    /** @param mixed $value */
    public static function normalizeAnswerValue($value): string
    {
        if (is_scalar($value) || $value === null) {
            return trim((string) $value);
        }
        if (!is_array($value)) {
            return '';
        }
        foreach (['value', 'answer', 'raw', 'raw_answer', 'content', 'items_id', 'itilcategories_id', 0] as $k) {
            if (array_key_exists($k, $value)) {
                $s = trim((string) $value[$k]);
                if ($s !== '') {
                    return $s;
                }
            }
        }
        return '';
    }
}
