<?php

use Glpi\Application\View\TemplateRenderer;

/**
 * Equipment service card - tickets, cumulative repair cost, threshold alert.
 */
class PluginAuchanequipmentServicecard extends CommonDBTM
{
    public static $rightname = 'computer';

    public static function getTypeName($nb = 0): string
    {
        return _n('Service card', 'Service cards', $nb, 'auchanequipment');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Computer || $item->getID() <= 0) {
            return '';
        }

        if (!$item->can($item->getID(), READ)) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(1), 0, null, 'ti ti-file-type-pdf');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Computer) {
            return false;
        }

        self::showTab($item);

        return true;
    }

    public static function showTab(Computer $computer): void
    {
        $computersId = (int) $computer->getID();
        if ($computersId <= 0) {
            return;
        }

        $card = self::buildForComputer($computersId);
        if ($card === null) {
            echo '<div class="alert alert-danger mb-0">'
                . htmlescape(__('Computer not found.', 'auchanequipment'))
                . '</div>';
            return;
        }

        $exportBase = Plugin::getWebDir('auchanequipment') . '/front/servicecard.export.php';
        $exportUrl  = $exportBase . '?computers_id=' . $computersId;
        $computerUrl = Computer::getFormURLWithID($computersId);
        $documents  = PluginAuchanequipmentServicecarddocument::getServiceCardDocumentsForComputer($computersId);
        $downloadUrl = '';
        if ($documents !== [] && !empty($documents[0]['download_url'])) {
            $downloadUrl = (string) $documents[0]['download_url'];
        }

        echo Html::css(Plugin::getWebDir('auchanequipment') . '/css/servicecard.css');

        TemplateRenderer::getInstance()->display('@auchanequipment/servicecard.tab.html.twig', [
            'card'          => $card,
            'export_url'    => $exportUrl,
            'download_url'  => $downloadUrl,
            'computer_url'  => $computerUrl,
            'documents'     => $documents,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function buildForComputer(int $computersId): ?array
    {
        $computer = new Computer();
        if (!$computer->getFromDB($computersId)) {
            return null;
        }

        $extra = PluginAuchanequipmentComputerfield::getForComputer($computersId);
        $tickets = self::getTicketsForComputer($computersId);
        $totalCost = self::sumTicketCosts($tickets);
        $acquisitionPrice = (float) ($extra['acquisition_price'] ?? 0);
        $ratio = $acquisitionPrice > 0
            ? round(($totalCost / $acquisitionPrice) * 100, 2)
            : 0.0;
        $threshold = PluginAuchanequipmentPluginconfig::getRepairThresholdPercent();
        $overThreshold = $acquisitionPrice > 0 && $ratio >= $threshold;
        $mtbfSeconds = self::computeMtbfSeconds($tickets);
        $mttrSeconds = self::computeMttrSeconds($tickets);

        $locationId = (int) ($computer->fields['locations_id'] ?? 0);
        $modelId = (int) ($computer->fields['computermodels_id'] ?? 0);
        $typeId = (int) ($computer->fields['computertypes_id'] ?? 0);
        $manufacturerId = (int) ($computer->fields['manufacturers_id'] ?? 0);
        $stateId = (int) ($computer->fields['states_id'] ?? 0);

        $locationLabel = '';
        if ($locationId > 0) {
            $location = new Location();
            if ($location->getFromDB($locationId)) {
                $locationLabel = trim((string) ($location->fields['completename'] ?? $location->fields['name'] ?? ''));
            }
            if ($locationLabel === '') {
                $locationLabel = (string) Dropdown::getDropdownName('glpi_locations', $locationId);
            }
        }

        return [
            'computer' => [
                'id'                 => $computersId,
                'name'               => (string) ($computer->fields['name'] ?? ''),
                'serial'             => (string) ($computer->fields['serial'] ?? ''),
                'type'               => $typeId > 0
                    ? (string) Dropdown::getDropdownName('glpi_computertypes', $typeId)
                    : '',
                'model'              => $modelId > 0
                    ? (string) Dropdown::getDropdownName('glpi_computermodels', $modelId)
                    : '',
                'manufacturer'       => $manufacturerId > 0
                    ? (string) Dropdown::getDropdownName('glpi_manufacturers', $manufacturerId)
                    : '',
                'location'           => $locationLabel,
                'state'              => $stateId > 0
                    ? (string) Dropdown::getDropdownName('glpi_states', $stateId)
                    : '',
                'acquisition_date'   => (string) ($extra['acquisition_date'] ?? ''),
                'acquisition_price'  => $acquisitionPrice,
                'warranty_expiry'    => (string) ($extra['warranty_expiry_date'] ?? ''),
                'comment'            => trim(strip_tags((string) ($computer->fields['comment'] ?? ''))),
            ],
            'tickets'          => $tickets,
            'total_cost'       => $totalCost,
            'ratio_percent'    => $ratio,
            'threshold'        => $threshold,
            'over_threshold'   => $overThreshold,
            'ticket_count'     => count($tickets),
            'mtbf_seconds'     => $mtbfSeconds,
            'mttr_seconds'     => $mttrSeconds,
            'mtbf_label'       => self::formatDuration($mtbfSeconds),
            'mttr_label'       => self::formatDuration($mttrSeconds),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getTicketsForComputer(int $computersId): array
    {
        global $DB;

        if ($computersId <= 0 || !$DB->tableExists('glpi_items_tickets')) {
            return [];
        }

        $interventionTable = PluginAuchanequipmentTicketintervention::getTable();
        $hasInterventions = $DB->tableExists($interventionTable);

        $select = [
            'glpi_tickets.id',
            'glpi_tickets.name',
            'glpi_tickets.status',
            'glpi_tickets.date',
            'glpi_tickets.solvedate',
            'glpi_tickets.closedate',
            'glpi_tickets.itilcategories_id',
        ];

        if ($hasInterventions) {
            $select[] = $interventionTable . '.total_cost';
            $select[] = $interventionTable . '.solution_type';
            $select[] = $interventionTable . '.covered_by_warranty';
        }

        $criteria = [
            'SELECT' => $select,
            'FROM'   => 'glpi_items_tickets',
            'INNER JOIN' => [
                'glpi_tickets' => [
                    'ON' => [
                        'glpi_items_tickets' => 'tickets_id',
                        'glpi_tickets'       => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_items_tickets.itemtype'   => Computer::getType(),
                'glpi_items_tickets.items_id'   => $computersId,
            ],
            'ORDER' => ['glpi_tickets.date DESC'],
        ];

        if ($hasInterventions) {
            $criteria['LEFT JOIN'] = [
                $interventionTable => [
                    'ON' => [
                        'glpi_tickets'       => 'id',
                        $interventionTable => 'tickets_id',
                    ],
                ],
            ];
        }

        $statuses = Ticket::getAllStatusArray(false);
        $rows = [];

        foreach ($DB->request($criteria) as $row) {
            $ticketId = (int) ($row['id'] ?? 0);
            if ($ticketId <= 0) {
                continue;
            }

            $status = (int) ($row['status'] ?? 0);
            $catId = (int) ($row['itilcategories_id'] ?? 0);

            $rows[] = [
                'id'                  => $ticketId,
                'name'                => (string) ($row['name'] ?? ''),
                'status'              => $status,
                'status_label'        => (string) ($statuses[$status] ?? ''),
                'date'                => (string) ($row['date'] ?? ''),
                'solvedate'           => (string) ($row['solvedate'] ?? ''),
                'closedate'           => (string) ($row['closedate'] ?? ''),
                'category'            => $catId > 0
                    ? (string) Dropdown::getDropdownName('glpi_itilcategories', $catId)
                    : '',
                'total_cost'          => (float) ($row['total_cost'] ?? 0),
                'solution_type'       => (string) ($row['solution_type'] ?? ''),
                'covered_by_warranty' => (int) ($row['covered_by_warranty'] ?? 0),
                'url'                 => PluginAuchanequipmentUrlhelper::itemFormUrl(Ticket::class, $ticketId),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $tickets
     */
    public static function sumTicketCosts(array $tickets): float
    {
        $total = 0.0;
        foreach ($tickets as $ticket) {
            $total += (float) ($ticket['total_cost'] ?? 0);
        }

        return round($total, 2);
    }

    /**
     * Average time between consecutive ticket creation dates.
     *
     * @param array<int, array<string, mixed>> $tickets
     */
    public static function computeMtbfSeconds(array $tickets): ?int
    {
        $dates = [];
        foreach ($tickets as $ticket) {
            $timestamp = self::parseTicketDatetime((string) ($ticket['date'] ?? ''));
            if ($timestamp !== null) {
                $dates[] = $timestamp;
            }
        }

        if (count($dates) < 2) {
            return null;
        }

        sort($dates);

        $gaps = [];
        for ($i = 1, $count = count($dates); $i < $count; $i++) {
            $gaps[] = $dates[$i] - $dates[$i - 1];
        }

        if ($gaps === []) {
            return null;
        }

        return (int) round(array_sum($gaps) / count($gaps));
    }

    /**
     * Average time from ticket creation to solve (or close).
     *
     * @param array<int, array<string, mixed>> $tickets
     */
    public static function computeMttrSeconds(array $tickets): ?int
    {
        $durations = [];
        foreach ($tickets as $ticket) {
            $start = self::parseTicketDatetime((string) ($ticket['date'] ?? ''));
            if ($start === null) {
                continue;
            }

            $endValue = trim((string) ($ticket['solvedate'] ?? ''));
            if ($endValue === '') {
                $endValue = trim((string) ($ticket['closedate'] ?? ''));
            }

            $end = self::parseTicketDatetime($endValue);
            if ($end === null || $end < $start) {
                continue;
            }

            $durations[] = $end - $start;
        }

        if ($durations === []) {
            return null;
        }

        return (int) round(array_sum($durations) / count($durations));
    }

    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null || $seconds < 0) {
            return '-';
        }

        if ($seconds === 0) {
            return '0 ' . __('min', 'auchanequipment');
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $parts = [];
        if ($days > 0) {
            $parts[] = $days . ' ' . _n('day', 'days', $days, 'auchanequipment');
        }
        if ($hours > 0) {
            $parts[] = $hours . ' ' . _n('hour', 'hours', $hours, 'auchanequipment');
        }
        if ($minutes > 0 && $days === 0) {
            $parts[] = $minutes . ' ' . _n('minute', 'minutes', $minutes, 'auchanequipment');
        }

        if ($parts === []) {
            return '< 1 ' . __('min', 'auchanequipment');
        }

        return implode(' ', $parts);
    }

    private static function parseTicketDatetime(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return (new DateTime($value))->getTimestamp();
        } catch (Exception) {
            return null;
        }
    }

    public static function formatMoney(float $amount): string
    {
        return number_format($amount, 2, '.', ',') . ' RON';
    }
}
