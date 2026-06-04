<?php

/**
 * Update Computer state when a monitored-category ticket links a device.
 */
class PluginAuchanequipmentComputerstatus
{
    public const STATE_UNDER_REPAIR = 'Under Repair';
    public const STATE_IN_SERVICE   = 'In Service';

    public const SESSION_COMPUTER_IDS = 'plugin_auchanequipment_form_computer_ids';

    /** @var array<string, int> */
    private static array $stateIdCache = [];

    /** @var array<int, array<int, true>> ticketId => [ computersId => true ] */
    private static array $deferredUpdates = [];

    private static bool $shutdownRegistered = false;

    public static function stashComputerIdForTicket(int $computersId): void
    {
        if ($computersId > 0) {
            self::stashComputerIds([$computersId]);
        }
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

    public static function applyForLinkedComputer(Ticket $ticket, int $computersId): void
    {
        self::deferStatusUpdate((int) $ticket->getID(), $computersId);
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
        $stashedComputerIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($_SESSION[self::SESSION_COMPUTER_IDS] ?? [])
        ))));
        unset($_SESSION[self::SESSION_COMPUTER_IDS]);

        if (self::$deferredUpdates === [] && $stashedComputerIds === []) {
            return;
        }

        $queue = self::$deferredUpdates;
        self::$deferredUpdates = [];

        foreach ($queue as $ticketId => $computerMap) {
            $ticketId = (int) $ticketId;
            if ($ticketId <= 0 || !self::shouldProcessTicket($ticketId)) {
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

            foreach (array_values(array_unique(array_filter(array_map('intval', $computerIds)))) as $computersId) {
                if ($computersId > 0) {
                    self::applyStatusForTicketCategory($ticket, $computersId);
                }
            }
        }
    }

    private static function shouldProcessTicket(int $ticketId): bool
    {
        if ($ticketId <= 0 || !PluginAuchanequipmentSncategory::isSnCheckEnabled()) {
            return false;
        }

        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            return false;
        }

        return PluginAuchanequipmentSncategory::shouldValidateForCategory(
            (int) ($ticket->fields['itilcategories_id'] ?? 0)
        );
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

    private static function applyStatusForTicketCategory(Ticket $ticket, int $computersId): void
    {
        $catId = (int) ($ticket->fields['itilcategories_id'] ?? 0);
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
