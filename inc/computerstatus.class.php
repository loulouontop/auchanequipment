<?php



/**

 * Update asset state when a monitored-category ticket links a device or closes.

 */

class PluginAuchanequipmentComputerstatus

{

    public const STATE_ON_TICKET_OPEN  = 'In Service';

    public const STATE_ON_TICKET_CLOSE = 'In functiune';



    public const SESSION_COMPUTER_IDS = 'plugin_auchanequipment_form_computer_ids';



    /** @var array<string, int> */

    private static array $stateIdCache = [];



    /** @var array<int, true> */

    private static array $visibilitySyncedStateIds = [];



    /** @var array<int, array<string, array{itemtype: string, items_id: int}>> */

    private static array $deferredUpdates = [];



    private static bool $shutdownRegistered = false;



    public static function stashAssetIdForTicket(string $itemtype, int $itemsId): void
    {
        if ($itemsId > 0 && PluginAuchanequipmentAssetregistry::isSupportedItemtype($itemtype)) {
            self::stashAssetIds($itemtype, [$itemsId]);
        }
    }

    /** @deprecated Use stashAssetIdForTicket() */
    public static function stashComputerIdForTicket(int $computersId): void

    {

        if ($computersId > 0) {

            self::stashAssetIds(Computer::getType(), [$computersId]);

        }

    }



    public static function deferStatusUpdate(int $ticketId, int $itemsId = 0, string $itemtype = ''): void

    {

        if ($ticketId <= 0) {

            return;

        }



        if ($itemtype === '') {

            $itemtype = Computer::getType();

        }



        if (!isset(self::$deferredUpdates[$ticketId])) {

            self::$deferredUpdates[$ticketId] = [];

        }

        if ($itemsId > 0) {

            $key = self::assetKey($itemtype, $itemsId);

            self::$deferredUpdates[$ticketId][$key] = [

                'itemtype' => $itemtype,

                'items_id' => $itemsId,

            ];

        }



        self::registerShutdownProcessor();

    }



    public static function applyForLinkedComputer(Ticket $ticket, int $computersId): void

    {

        self::applyForLinkedAsset($ticket, Computer::getType(), $computersId);

    }



    public static function applyForLinkedAsset(Ticket $ticket, string $itemtype, int $itemsId): void

    {

        self::deferStatusUpdate((int) $ticket->getID(), $itemsId, $itemtype);

    }



    public static function applyInServiceForClosedTicket(int $ticketId): void

    {

        if ($ticketId <= 0 || !self::shouldProcessTicket($ticketId)) {

            return;

        }



        foreach (self::getLinkedAssets($ticketId) as $link) {

            self::setAssetState($link['itemtype'], $link['items_id'], self::STATE_ON_TICKET_CLOSE);

        }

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



        foreach ($queue as $ticketId => $assetMap) {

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

                    $key = self::assetKey(Computer::getType(), $computersId);

                    $assetMap[$key] = [

                        'itemtype' => Computer::getType(),

                        'items_id' => $computersId,

                    ];

                }

            }



            foreach (self::getLinkedAssets($ticketId) as $link) {

                $key = self::assetKey($link['itemtype'], $link['items_id']);

                $assetMap[$key] = $link;

            }



            foreach ($assetMap as $link) {

                $itemsId = (int) ($link['items_id'] ?? 0);

                $itemtype = (string) ($link['itemtype'] ?? '');

                if ($itemsId > 0 && $itemtype !== '') {

                    self::applyUnderRepair($ticket, $itemtype, $itemsId);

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

    private static function stashAssetIds(string $itemtype, array $ids): void

    {

        if ($itemtype === Computer::getType()) {

            $ids = array_values(array_filter($ids, [self::class, 'isExistingComputerId']));

        } else {

            $ids = array_values(array_filter(array_map('intval', $ids)));

        }

        $ids = array_values(array_unique(array_filter($ids)));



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



    private static function applyUnderRepair(Ticket $ticket, string $itemtype, int $itemsId): void

    {

        if (!PluginAuchanequipmentSncategory::isMonitored((int) ($ticket->fields['itilcategories_id'] ?? 0))) {

            return;

        }



        self::setAssetState($itemtype, $itemsId, self::STATE_ON_TICKET_OPEN);

    }



    private static function setAssetState(string $itemtype, int $itemsId, string $stateName): void

    {

        if (!PluginAuchanequipmentComputerfield::isSupportedItemtype($itemtype) || $itemsId <= 0) {

            return;

        }

        if (!class_exists($itemtype)) {

            return;

        }



        $stateId = self::ensureStateId($stateName);

        if ($stateId <= 0) {

            Toolbox::logInFile(

                'php-errors',

                sprintf(

                    'auchanequipment: could not resolve or create GLPI state "%s" (%s #%d).',

                    $stateName,

                    $itemtype,

                    $itemsId

                )

            );



            return;

        }



        /** @var CommonDBTM $item */

        $item = new $itemtype();

        if (!$item->getFromDB($itemsId)) {

            return;

        }

        if (!array_key_exists('states_id', $item->fields)) {

            return;

        }



        if ((int) ($item->fields['states_id'] ?? 0) === $stateId) {

            return;

        }



        $input = [

            'id'        => $itemsId,

            'states_id' => $stateId,

        ];



        $updated = false;

        if ($item->can($itemsId, UPDATE)) {

            $updated = (bool) $item->update($input, ['disable_notif' => true]);

        }



        if (!$updated) {

            global $DB;

            $table = $item::getTable();

            if ($DB->tableExists($table) && $DB->fieldExists($table, 'states_id')) {

                $updated = (bool) $DB->update($table, ['states_id' => $stateId], ['id' => $itemsId]);

            }

        }



        if (!$updated) {

            Toolbox::logInFile(

                'php-errors',

                sprintf(

                    'auchanequipment: could not set %s #%d to state "%s" (id %d).',

                    $itemtype,

                    $itemsId,

                    $stateName,

                    $stateId

                )

            );

        }

    }



    private static function ensureStateId(string $stateName): int

    {

        $stateId = self::resolveStateId($stateName);

        if ($stateId > 0) {

            self::ensureStateVisibility($stateId);

            return $stateId;

        }



        return self::createState($stateName);

    }



    /**

     * Ensure plugin-managed states are visible for all supported asset types.

     */

    public static function syncManagedStateVisibilities(): void

    {

        // Do not force on every call — request/session gating lives in setup.php.
        foreach ([self::STATE_ON_TICKET_OPEN, self::STATE_ON_TICKET_CLOSE] as $stateName) {

            $stateId = self::resolveStateId($stateName);

            if ($stateId > 0) {

                self::ensureStateVisibility($stateId, false);

            }

        }

    }



    private static function ensureStateVisibility(int $stateId, bool $force = false): void

    {

        if ($stateId <= 0) {

            return;

        }

        if (!$force && isset(self::$visibilitySyncedStateIds[$stateId])) {

            return;

        }

        self::$visibilitySyncedStateIds[$stateId] = true;



        foreach (self::collectVisibilityItemtypes() as $itemtype) {

            self::setStateVisibleForItemtype($stateId, $itemtype);

        }

    }



    /** @return list<string> */

    private static function collectVisibilityItemtypes(): array

    {

        $itemtypes = [];



        foreach (PluginAuchanequipmentAssetregistry::getAssetDefinitions() as $registryKey => $definition) {

            if (is_string($registryKey) && $registryKey !== '') {

                $itemtypes[$registryKey] = true;

            }

            $class = (string) ($definition['itemtype'] ?? '');

            if ($class !== '') {

                $itemtypes[$class] = true;

                if (class_exists($class)) {

                    try {

                        $itemtypes[$class::getType()] = true;

                    } catch (Throwable) {

                        // Ignore invalid custom asset classes during early bootstrap.

                    }

                }

            }

        }



        global $CFG_GLPI;

        foreach ($CFG_GLPI['state_types'] ?? [] as $itemtype) {

            if (is_string($itemtype) && $itemtype !== '') {

                $itemtypes[$itemtype] = true;

            }

        }



        if (class_exists(\Glpi\Asset\AssetDefinitionManager::class)) {

            try {

                $manager = \Glpi\Asset\AssetDefinitionManager::getInstance();

                if ($manager->getDefinitions() === []) {

                    $manager->bootDefinitions();

                }

                foreach ($manager->getDefinitions(true) as $definition) {

                    if (!$definition instanceof \Glpi\Asset\AssetDefinition) {

                        continue;

                    }

                    $itemtypes[$definition->getAssetClassName()] = true;

                    $instance = $definition->getCustomObjectClassInstance();

                    $itemtypes[$instance::getType()] = true;

                }

            } catch (Throwable) {

                // Custom assets may not be booted yet during early init.

            }

        }



        return array_keys($itemtypes);

    }



    private static function setStateVisibleForItemtype(int $stateId, string $visibleItemtype): void

    {

        $visibleItemtype = trim($visibleItemtype);

        if ($visibleItemtype === '') {

            return;

        }



        global $DB;



        $table = class_exists(DropdownVisibility::class)

            ? DropdownVisibility::getTable()

            : 'glpi_dropdownvisibilities';

        if (!$DB->tableExists($table)) {

            return;

        }



        $criteria = [

            'itemtype'         => State::class,

            'items_id'         => $stateId,

            'visible_itemtype' => $visibleItemtype,

        ];



        $existing = $DB->request([

            'SELECT' => ['id', 'is_visible'],

            'FROM'   => $table,

            'WHERE'  => $criteria,

            'LIMIT'  => 1,

        ])->current();



        if ($existing) {

            if ((int) ($existing['is_visible'] ?? 0) === 1) {

                return;

            }

            if (class_exists(DropdownVisibility::class)) {

                $visibility = new DropdownVisibility();

                $visibility->update([

                    'id'         => (int) $existing['id'],

                    'is_visible' => 1,

                ]);

                return;

            }

            $DB->update($table, ['is_visible' => 1], ['id' => (int) $existing['id']]);

            return;

        }



        $input = [

            'itemtype'         => State::class,

            'items_id'         => $stateId,

            'visible_itemtype' => $visibleItemtype,

            'is_visible'       => 1,

        ];



        if (class_exists(DropdownVisibility::class)) {

            $visibility = new DropdownVisibility();

            $visibility->add($input);

            return;

        }



        $DB->insert($table, $input);

    }



    private static function createState(string $stateName): int

    {

        $stateName = trim($stateName);

        if ($stateName === '') {

            return 0;

        }



        $key = mb_strtolower($stateName);

        unset(self::$stateIdCache[$key]);



        if (class_exists(State::class)) {

            $state = new State();

            $newId = (int) $state->add([

                'name'    => $stateName,

                'comment' => '',

            ]);

            if ($newId > 0) {

                self::$stateIdCache[$key] = $newId;

                self::ensureStateVisibility($newId, true);



                return $newId;

            }

        }



        global $DB;

        if (!$DB->tableExists('glpi_states')) {

            return 0;

        }



        $DB->insert('glpi_states', [

            'name'    => $stateName,

            'comment' => '',

        ]);

        $newId = (int) $DB->insertId();



        if ($newId > 0) {

            self::$stateIdCache[$key] = $newId;

            self::ensureStateVisibility($newId, true);



            return $newId;

        }



        return self::resolveStateId($stateName);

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



    /** @return list<array{itemtype: string, items_id: int}> */

    private static function getLinkedAssets(int $ticketId): array

    {

        global $DB;



        $links = [];

        if ($ticketId <= 0 || !$DB->tableExists(Item_Ticket::getTable())) {

            return $links;

        }



        foreach ($DB->request([

            'SELECT' => ['itemtype', 'items_id'],

            'FROM'   => Item_Ticket::getTable(),

            'WHERE'  => [

                'tickets_id' => $ticketId,

            ],

        ]) as $row) {

            $itemtype = (string) ($row['itemtype'] ?? '');

            $itemsId = (int) ($row['items_id'] ?? 0);

            if ($itemsId <= 0 || !PluginAuchanequipmentAssetregistry::isSupportedItemtype($itemtype)) {

                continue;

            }

            $links[] = [

                'itemtype' => $itemtype,

                'items_id' => $itemsId,

            ];

        }



        return $links;

    }



    private static function assetKey(string $itemtype, int $itemsId): string

    {

        return $itemtype . ':' . $itemsId;

    }

}


