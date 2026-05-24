<?php

/**
 * Phase 3: update Computer state when a self-service form ticket links a device.
 */
class PluginAuchanequipmentComputerstatus
{
    public const STATE_UNDER_REPAIR = 'Under Repair';
    public const STATE_IN_SERVICE   = 'In Service';

    public const SESSION_FORM_SUBMIT   = 'plugin_auchanequipment_report_form_submit';
    public const SESSION_COMPUTER_IDS  = 'plugin_auchanequipment_form_computer_ids';
    public const SESSION_ANSWERSET_ID  = 'plugin_auchanequipment_form_answerset_id';

    /** @var array<string, int> */
    private static array $stateIdCache = [];

    /** @var array<int, array<int, true>> ticketId => [ computersId => true ] */
    private static array $deferredUpdates = [];

    private static bool $shutdownRegistered = false;

    public static function markReportFormSubmitActive(): void
    {
        $_SESSION[self::SESSION_FORM_SUBMIT] = PluginAuchanequipmentFormconfig::getReportFormId();
        self::captureComputerIdsFromPost();
    }

    /**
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

        $_SESSION[self::SESSION_ANSWERSET_ID] = $answerSetId;
        self::markReportFormSubmitActive();
        self::captureComputerIdsFromAnswerSet($item);
        PluginAuchanequipmentFormanswerhook::postAnswerSetAdd($item);
        self::registerShutdownProcessor();
    }

    public static function deferStatusUpdate(int $ticketId, int $computersId = 0): void
    {
        if ($ticketId <= 0) {
            return;
        }

        if (!isset(self::$deferredUpdates[$ticketId])) {
            self::$deferredUpdates[$ticketId] = [];
        }
        if ($computersId > 0) {
            self::$deferredUpdates[$ticketId][$computersId] = true;
        }

        self::registerShutdownProcessor();
    }

    public static function applyForReportFormTicket(Ticket $ticket): void
    {
        self::deferStatusUpdate((int) $ticket->getID());
    }

    public static function applyForLinkedComputer(Ticket $ticket, int $computersId): void
    {
        self::deferStatusUpdate((int) $ticket->getID(), $computersId);
    }

    public static function isReportFormTicket(int $ticketId): bool
    {
        return self::getReportFormIdForTicket($ticketId) === PluginAuchanequipmentFormconfig::getReportFormId();
    }

    public static function getReportFormIdForTicket(int $ticketId): int
    {
        global $DB;

        if ($ticketId <= 0) {
            return 0;
        }

        if (class_exists(\Glpi\Form\Destination\AnswersSet_FormDestinationItem::class)) {
            $link = new \Glpi\Form\Destination\AnswersSet_FormDestinationItem();
            $links = $link->find([
                'itemtype' => Ticket::getType(),
                'items_id' => $ticketId,
            ]);
            foreach ($links as $row) {
                $formId = self::getFormIdForAnswerSet((int) ($row['forms_answerssets_id'] ?? 0));
                if ($formId > 0) {
                    return $formId;
                }
            }
        }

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
        ]) as $row) {
            $formId = self::getFormIdForAnswerSet((int) ($row['forms_answerssets_id'] ?? 0));
            if ($formId > 0) {
                return $formId;
            }
        }

        return 0;
    }

    private static function getFormIdForAnswerSet(int $answerSetId): int
    {
        global $DB;

        if ($answerSetId <= 0) {
            return 0;
        }

        if (class_exists(\Glpi\Form\AnswersSet::class)) {
            $answerSet = new \Glpi\Form\AnswersSet();
            if ($answerSet->getFromDB($answerSetId)) {
                return (int) ($answerSet->fields['forms_forms_id'] ?? 0);
            }
        }

        $asTable = 'glpi_forms_answerssets';
        if (!$DB->tableExists($asTable)) {
            return 0;
        }

        foreach ($DB->request([
            'FROM'  => $asTable,
            'WHERE' => ['id' => $answerSetId],
            'LIMIT' => 1,
        ]) as $row) {
            return (int) ($row['forms_forms_id'] ?? 0);
        }

        return 0;
    }

    private static function shouldProcessTicket(int $ticketId, int $activeFormId = 0): bool
    {
        if ($ticketId <= 0) {
            return false;
        }

        if (!PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return false;
        }

        $expectedFormId = PluginAuchanequipmentFormconfig::getReportFormId();
        if (self::getReportFormIdForTicket($ticketId) === $expectedFormId) {
            return true;
        }

        if ($activeFormId > 0 && $activeFormId === $expectedFormId) {
            return true;
        }

        return PluginAuchanequipmentFormanswerhook::isFormSubmissionContext();
    }

    private static function registerShutdownProcessor(): void
    {
        if (self::$shutdownRegistered) {
            return;
        }
        self::$shutdownRegistered = true;
        register_shutdown_function([self::class, 'processDeferredUpdates']);
    }

    public static function processDeferredUpdates(): void
    {
        $activeFormId = (int) ($_SESSION[self::SESSION_FORM_SUBMIT] ?? 0);
        $stashedComputerIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($_SESSION[self::SESSION_COMPUTER_IDS] ?? [])
        ))));
        $answerSetId = (int) ($_SESSION[self::SESSION_ANSWERSET_ID] ?? 0);

        unset(
            $_SESSION[self::SESSION_FORM_SUBMIT],
            $_SESSION[self::SESSION_COMPUTER_IDS],
            $_SESSION[self::SESSION_ANSWERSET_ID]
        );

        if ($answerSetId > 0) {
            foreach (self::collectTicketIdsFromAnswerSet($answerSetId) as $ticketId) {
                if (!isset(self::$deferredUpdates[$ticketId])) {
                    self::$deferredUpdates[$ticketId] = [];
                }
            }
        }

        if (self::$deferredUpdates === [] && $stashedComputerIds === []) {
            return;
        }

        $queue = self::$deferredUpdates;
        self::$deferredUpdates = [];

        foreach ($queue as $ticketId => $computerMap) {
            $ticketId = (int) $ticketId;
            if ($ticketId <= 0 || !self::shouldProcessTicket($ticketId, $activeFormId)) {
                continue;
            }

            $ticket = new Ticket();
            if (!$ticket->getFromDB($ticketId)) {
                continue;
            }

            foreach ($stashedComputerIds as $computersId) {
                if ($computersId > 0) {
                    $computerMap[$computersId] = true;
                }
            }

            $computerIds = array_keys($computerMap);
            $computerIds = array_merge($computerIds, self::getLinkedComputerIds($ticketId));
            if ($answerSetId > 0) {
                $computerIds = array_merge($computerIds, self::getComputerIdsFromAnswerSet($answerSetId));
            }

            foreach (array_values(array_unique(array_filter(array_map('intval', $computerIds)))) as $computersId) {
                if ($computersId > 0) {
                    self::applyStatusForTicketCategory($ticket, $computersId);
                }
            }
        }
    }

    /** @return int[] */
    private static function collectTicketIdsFromAnswerSet(int $answerSetId): array
    {
        $ticketIds = [];
        if ($answerSetId <= 0) {
            return $ticketIds;
        }

        if (class_exists(\Glpi\Form\Destination\AnswersSet_FormDestinationItem::class)) {
            $link = new \Glpi\Form\Destination\AnswersSet_FormDestinationItem();
            foreach ($link->find(['forms_answerssets_id' => $answerSetId]) as $row) {
                if (($row['itemtype'] ?? '') === Ticket::getType()) {
                    $ticketIds[] = (int) ($row['items_id'] ?? 0);
                }
            }
        }

        global $DB;
        $destTable = 'glpi_forms_destinations_answerssets_formdestinationitems';
        if ($DB->tableExists($destTable)) {
            foreach ($DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => $destTable,
                'WHERE'  => [
                    'forms_answerssets_id' => $answerSetId,
                    'itemtype'             => Ticket::getType(),
                ],
            ]) as $row) {
                $ticketIds[] = (int) ($row['items_id'] ?? 0);
            }
        }

        return array_values(array_unique(array_filter($ticketIds)));
    }

    /**
     * @param CommonDBTM $item AnswersSet
     */
    private static function captureComputerIdsFromAnswerSet(CommonDBTM $item): void
    {
        $ids = [];

        if (class_exists(\Glpi\Form\AnswersSet::class) && $item instanceof \Glpi\Form\AnswersSet) {
            foreach ($item->getAnswers() as $answer) {
                $ids = array_merge($ids, self::extractComputerIdsFromAnswer($answer));
            }
        } elseif (!empty($item->fields['answers'])) {
            $ids = array_merge($ids, self::getComputerIdsFromAnswersJson($item->fields['answers']));
        }

        self::stashComputerIds($ids);
    }

    private static function captureComputerIdsFromPost(): void
    {
        $assetQid = PluginAuchanequipmentFormconfig::getAssetQuestionId();
        $ids      = [];

        if ($assetQid > 0) {
            $key = 'answers_' . $assetQid;
            foreach (array_merge($_POST, $_REQUEST) as $postKey => $value) {
                if ((string) $postKey === $key) {
                    $ids = array_merge($ids, self::extractComputerIdsFromValue($value));
                }
            }
        }

        self::stashComputerIds($ids);
    }

    /** @param int[] $ids */
    private static function stashComputerIds(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $ids = array_values(array_filter($ids, [self::class, 'isExistingComputerId']));

        if ($ids === []) {
            return;
        }

        $existing = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($_SESSION[self::SESSION_COMPUTER_IDS] ?? [])
        ))));

        $_SESSION[self::SESSION_COMPUTER_IDS] = array_values(array_unique(array_merge($existing, $ids)));
    }

    private static function isExistingComputerId(int $computersId): bool
    {
        if ($computersId <= 0) {
            return false;
        }
        $computer = new Computer();
        return $computer->getFromDB($computersId);
    }

    /**
     * @param mixed $answer Glpi\Form\Answer
     * @return int[]
     */
    private static function extractComputerIdsFromAnswer(mixed $answer): array
    {
        if (!is_object($answer) || !method_exists($answer, 'getRawAnswer')) {
            return [];
        }

        $assetQid = PluginAuchanequipmentFormconfig::getAssetQuestionId();
        $raw      = $answer->getRawAnswer();
        $qid      = method_exists($answer, 'getQuestionId') ? (int) $answer->getQuestionId() : 0;

        if ($assetQid > 0 && $qid === $assetQid) {
            $id = self::extractComputerIdsFromValue($raw);
            return array_values(array_filter($id, [self::class, 'isExistingComputerId']));
        }

        return self::extractComputerIdsFromValue($raw);
    }

    private static function applyStatusForTicketCategory(Ticket $ticket, int $computersId): void
    {
        $catId = self::resolveTicketCategoryId($ticket);
        $targetStateName = PluginAuchanequipmentSncategory::isMonitored($catId)
            ? self::STATE_UNDER_REPAIR
            : self::STATE_IN_SERVICE;

        $stateId = self::resolveStateId($targetStateName);
        if ($stateId <= 0) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: GLPI state "%s" not found (ticket #%d, computer #%d).',
                    $targetStateName,
                    (int) $ticket->getID(),
                    $computersId
                )
            );
            return;
        }

        $computer = new Computer();
        if (!$computer->getFromDB($computersId)) {
            return;
        }

        if ((int) ($computer->fields['states_id'] ?? 0) === $stateId) {
            return;
        }

        $updated = $computer->update([
            'id'        => $computersId,
            'states_id' => $stateId,
        ]);

        if (!$updated) {
            Toolbox::logInFile(
                'php-errors',
                sprintf(
                    'auchanequipment: could not set computer #%d to state "%s" (id %d).',
                    $computersId,
                    $targetStateName,
                    $stateId
                )
            );
        }
    }

    private static function resolveTicketCategoryId(Ticket $ticket): int
    {
        $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
        if ($catId > 0) {
            return $catId;
        }

        $answerSetId = self::getAnswerSetIdForTicket((int) $ticket->getID());
        if ($answerSetId <= 0) {
            return 0;
        }

        return self::extractCategoryIdFromAnswerSet($answerSetId);
    }

    private static function extractCategoryIdFromAnswerSet(int $answerSetId): int
    {
        global $DB;

        $asTable = 'glpi_forms_answerssets';
        if ($answerSetId <= 0 || !$DB->tableExists($asTable)) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['answers'],
            'FROM'   => $asTable,
            'WHERE'  => ['id' => $answerSetId],
            'LIMIT'  => 1,
        ]) as $row) {
            $answers = $row['answers'] ?? '';
            if (is_string($answers) && $answers !== '') {
                $decoded = json_decode($answers, true);
                if (is_array($decoded)) {
                    return PluginAuchanequipmentFormanswerhook::extractCategoryId($decoded);
                }
            }
        }

        return 0;
    }

    private static function getAnswerSetIdForTicket(int $ticketId): int
    {
        global $DB;

        if ($ticketId <= 0) {
            return 0;
        }

        if (class_exists(\Glpi\Form\Destination\AnswersSet_FormDestinationItem::class)) {
            $link = new \Glpi\Form\Destination\AnswersSet_FormDestinationItem();
            $links = $link->find([
                'itemtype' => Ticket::getType(),
                'items_id' => $ticketId,
            ], ['LIMIT' => 1]);
            foreach ($links as $row) {
                return (int) ($row['forms_answerssets_id'] ?? 0);
            }
        }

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
        if ($answerSetId <= 0) {
            return [];
        }

        if (class_exists(\Glpi\Form\AnswersSet::class)) {
            $answerSet = new \Glpi\Form\AnswersSet();
            if ($answerSet->getFromDB($answerSetId)) {
                $ids = [];
                foreach ($answerSet->getAnswers() as $answer) {
                    $ids = array_merge($ids, self::extractComputerIdsFromAnswer($answer));
                }
                return array_values(array_unique(array_filter($ids)));
            }
        }

        global $DB;
        $asTable = 'glpi_forms_answerssets';
        if (!$DB->tableExists($asTable)) {
            return [];
        }

        foreach ($DB->request([
            'SELECT' => ['answers'],
            'FROM'   => $asTable,
            'WHERE'  => ['id' => $answerSetId],
            'LIMIT'  => 1,
        ]) as $row) {
            return self::getComputerIdsFromAnswersJson($row['answers'] ?? '');
        }

        return [];
    }

    /**
     * @param mixed $answersField
     * @return int[]
     */
    private static function getComputerIdsFromAnswersJson(mixed $answersField): array
    {
        if (!is_string($answersField) || $answersField === '') {
            return [];
        }

        $decoded = json_decode($answersField, true);
        if (!is_array($decoded)) {
            return [];
        }

        $ids    = [];
        $assetQ = PluginAuchanequipmentFormconfig::getAssetQuestionId();

        foreach ($decoded as $key => $entry) {
            if ($assetQ > 0 && ((int) $key === $assetQ || (string) $key === (string) $assetQ)) {
                $ids = array_merge($ids, self::extractComputerIdsFromValue($entry));
                continue;
            }

            if (!is_array($entry)) {
                continue;
            }

            $qid = (int) ($entry['question_id'] ?? 0);
            $raw = $entry['raw_answer'] ?? $entry['answer'] ?? $entry;

            if ($assetQ > 0 && $qid === $assetQ) {
                $ids = array_merge($ids, self::extractComputerIdsFromValue($raw));
            } else {
                $ids = array_merge($ids, self::extractComputerIdsFromValue($raw));
            }
        }

        return array_values(array_unique(array_filter($ids, [self::class, 'isExistingComputerId'])));
    }

    /** @return int[] */
    private static function extractComputerIdsFromValue(mixed $value): array
    {
        if (is_numeric($value)) {
            $id = (int) $value;
            return $id > 0 ? [$id] : [];
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return self::extractComputerIdsFromValue($decoded);
            }
            return [];
        }

        if (!is_array($value)) {
            return [];
        }

        $itemtype = (string) ($value['itemtype'] ?? '');
        if ($itemtype === Computer::getType() || $itemtype === 'Computer') {
            $id = (int) ($value['items_id'] ?? $value['id'] ?? 0);
            if ($id > 0) {
                return [$id];
            }
        }

        if (isset($value['items_id']) && is_numeric($value['items_id']) && $itemtype === '') {
            $id = (int) $value['items_id'];
            if ($id > 0 && self::isExistingComputerId($id)) {
                return [$id];
            }
        }

        $ids = [];
        foreach ($value as $child) {
            if (is_array($child) || is_string($child) || is_numeric($child)) {
                $ids = array_merge($ids, self::extractComputerIdsFromValue($child));
            }
        }

        return $ids;
    }

    private static function resolveStateId(string $stateName): int
    {
        $key = mb_strtolower(trim($stateName));
        if ($key === '') {
            return 0;
        }
        if (isset(self::$stateIdCache[$key])) {
            return self::$stateIdCache[$key];
        }

        global $DB;
        if (!$DB->tableExists('glpi_states')) {
            return 0;
        }

        foreach ($DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => 'glpi_states',
        ]) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '' && mb_strtolower($name) === $key) {
                self::$stateIdCache[$key] = (int) $row['id'];
                return self::$stateIdCache[$key];
            }
        }

        self::$stateIdCache[$key] = 0;
        return 0;
    }

    /** @return int[] */
    private static function getLinkedComputerIds(int $ticketId): array
    {
        global $DB;

        $ids = [];
        if ($ticketId <= 0 || !$DB->tableExists(Item_Ticket::getTable())) {
            return $ids;
        }

        foreach ($DB->request([
            'SELECT' => ['items_id'],
            'FROM'   => Item_Ticket::getTable(),
            'WHERE'  => [
                'tickets_id' => $ticketId,
                'itemtype'   => Computer::getType(),
            ],
        ]) as $row) {
            $id = (int) ($row['items_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
