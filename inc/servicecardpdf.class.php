<?php

/**
 * Service card PDF export - banner image + dynamic data (TCPDF).
 */
class PluginAuchanequipmentServicecardpdf
{
    private const MARGIN_L = 14;
    private const MARGIN_T = 12;
    private const BANNER_HEIGHT_MM = 28;
    private const CONTENT_START_Y = 42;

    public static function getBannerImagePath(): string
    {
        return dirname(__DIR__) . '/templates/servicecard-banner.jpeg';
    }

    public static function buildFilename(array $card): string
    {
        $serial = (string) ($card['computer']['serial'] ?? 'equipment');
        $serial = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $serial);

        return 'ServiceCard_' . $serial . '_' . date('Y-m-d') . '.pdf';
    }

    public static function sanitizeUploadBasename(string $filename): string
    {
        $basename = basename($filename);
        $basename = preg_replace('/[^a-zA-Z0-9_.-]+/', '_', $basename) ?? 'ServiceCard.pdf';
        if (!str_ends_with(strtolower($basename), '.pdf')) {
            $basename .= '.pdf';
        }

        return $basename;
    }

    /**
     * @return string Path to temporary PDF file in GLPI_TMP_DIR (basename = final document filename)
     */
    public static function buildToTempFile(string $itemtype, int $itemsId, string $basename): string
    {
        $card = PluginAuchanequipmentServicecard::buildForAsset($itemtype, $itemsId);
        if ($card === null) {
            throw new RuntimeException('Asset not found.');
        }

        $basename = self::sanitizeUploadBasename($basename);
        $out      = GLPI_TMP_DIR . DIRECTORY_SEPARATOR . $basename;
        if (is_file($out)) {
            @unlink($out);
        }

        $pdf = self::buildPdf($card);
        $pdf->Output($out, 'F');

        if (!is_readable($out)) {
            throw new RuntimeException('PDF file was not created.');
        }

        PluginAuchanequipmentPluginlog::info(
            sprintf('Service card PDF built for asset %s #%d: %s', $itemtype, $itemsId, basename($out))
        );

        return $out;
    }

    /** @deprecated Use buildToTempFile($itemtype, $itemsId, $basename) */
    public static function buildToTempFileForComputer(int $computersId, string $basename): string
    {
        return self::buildToTempFile('Computer', $computersId, $basename);
    }

    /**
     * @param array<string, mixed> $card
     */
    public static function buildPdf(array $card): TCPDF
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Auchan Equipment GLPI');
        $pdf->SetAuthor('Auchan Romania');
        $pdf->SetTitle(
            __('Service card', 'auchanequipment') . ' - ' . (string) ($card['computer']['serial'] ?? '')
        );
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::MARGIN_L, self::MARGIN_T, self::MARGIN_L);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->AddPage();

        self::drawTemplateBanner($pdf);

        $generatedAt = Html::convDateTime($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));

        $y = self::CONTENT_START_Y;
        $pdf->SetXY(self::MARGIN_L, $y - 8);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(68, 68, 68);
        $pdf->Cell(0, 5, $generatedAt, 0, 1, 'R');
        $pdf->SetTextColor(0, 0, 0);

        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->SetXY(self::MARGIN_L, $y);
        $pdf->Cell(0, 10, __('Service card', 'auchanequipment'), 0, 1, 'C');
        $y = $pdf->GetY() + 4;

        $y = self::sectionTitle($pdf, $y, __('Equipment', 'auchanequipment'));
        $y = self::drawEquipment($pdf, $y, $card);

        $y = self::sectionTitle($pdf, $y, __('Repair cost summary', 'auchanequipment'));
        $y = self::drawSummary($pdf, $y, $card);

        $y = self::sectionTitle($pdf, $y, __('Associated tickets', 'auchanequipment'));
        self::drawTickets($pdf, $y, $card);

        return $pdf;
    }

    private static function drawTemplateBanner(TCPDF $pdf): void
    {
        $banner = self::getBannerImagePath();
        if (!is_readable($banner)) {
            PluginAuchanequipmentPluginlog::warning('Service card banner image not found: ' . $banner);
            return;
        }

        try {
            $pageW = $pdf->getPageWidth();
            $pdf->Image($banner, 0, 0, $pageW, self::BANNER_HEIGHT_MM, '', '', '', false, 300);
        } catch (Throwable $e) {
            PluginAuchanequipmentPluginlog::exception($e, 'Banner render');
        }
    }

    private static function sectionTitle(TCPDF $pdf, float $y, string $title): float
    {
        if ($y > 250) {
            $pdf->AddPage();
            self::drawTemplateBanner($pdf);
            $y = self::CONTENT_START_Y;
        }

        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->SetXY(self::MARGIN_L, $y);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');

        return $pdf->GetY() + 2;
    }

    /**
     * @param array<string, mixed> $card
     */
    private static function drawEquipment(TCPDF $pdf, float $y, array $card): float
    {
        $eq = $card['computer'];
        $computerUrl = PluginAuchanequipmentUrlhelper::itemFormUrl(
            Computer::class,
            (int) ($eq['id'] ?? 0)
        );

        $rows = [
            [__('Serial number', 'auchanequipment'), (string) ($eq['serial'] ?? ''), $computerUrl],
            [__('Name', 'auchanequipment'), (string) ($eq['name'] ?? ''), ''],
            [__('Type', 'auchanequipment'), (string) ($eq['type'] ?? ''), ''],
            [__('Model', 'auchanequipment'), (string) ($eq['model'] ?? ''), ''],
            [__('Manufacturer', 'auchanequipment'), (string) ($eq['manufacturer'] ?? ''), ''],
            [__('Location', 'auchanequipment'), trim((string) ($eq['location'] ?? '')), ''],
            [__('Status', 'auchanequipment'), (string) ($eq['state'] ?? ''), ''],
            [__('Acquisition date', 'auchanequipment'), (string) ($eq['acquisition_date'] ?? ''), ''],
            [__('Acquisition price', 'auchanequipment'), PluginAuchanequipmentServicecard::formatMoney((float) ($eq['acquisition_price'] ?? 0)), ''],
            [__('Warranty expiry', 'auchanequipment'), (string) ($eq['warranty_expiry'] ?? ''), ''],
            [__('Comment', 'auchanequipment'), (string) ($eq['comment'] ?? ''), ''],
        ];

        return self::drawLabelValueRows($pdf, $y, $rows);
    }

    /**
     * @param array<string, mixed> $card
     */
    private static function drawSummary(TCPDF $pdf, float $y, array $card): float
    {
        $summary = PluginAuchanequipmentServicecard::formatMoney((float) ($card['total_cost'] ?? 0))
            . ' (' . (float) ($card['ratio_percent'] ?? 0) . '% '
            . __('of acquisition price', 'auchanequipment') . ', '
            . __('threshold', 'auchanequipment') . ': ' . (float) ($card['threshold'] ?? 0) . '%)';

        $over = !empty($card['over_threshold']);
        if ($over) {
            $pdf->SetTextColor(192, 0, 0);
        } else {
            $pdf->SetTextColor(30, 126, 52);
        }

        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY(self::MARGIN_L, $y);
        $pdf->MultiCell(0, 5, $summary, 0, 'L');
        $y = $pdf->GetY() + 2;
        $pdf->SetTextColor(0, 0, 0);

        if ($over) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->SetTextColor(192, 0, 0);
            $pdf->SetX(self::MARGIN_L);
            $pdf->MultiCell(
                0,
                5,
                __('Repair costs exceed the configured replacement threshold. Consider replacing this equipment.', 'auchanequipment'),
                0,
                'L'
            );
            $y = $pdf->GetY() + 2;
            $pdf->SetTextColor(0, 0, 0);
        }

        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetX(self::MARGIN_L);
        $pdf->MultiCell(
            0,
            5,
            __('Tickets linked to this computer', 'auchanequipment') . ': ' . (int) ($card['ticket_count'] ?? 0),
            0,
            'L'
        );
        $y = $pdf->GetY() + 1;

        $metricRows = [
            [__('MTBF (Mean Time Between Failures)', 'auchanequipment'), (string) ($card['mtbf_label'] ?? '-')],
            [__('MTTR (Mean Time To Repair)', 'auchanequipment'), (string) ($card['mttr_label'] ?? '-')],
        ];
        foreach ($metricRows as $metricRow) {
            $pdf->SetX(self::MARGIN_L);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(70, 5, $metricRow[0] . ':', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(0, 5, $metricRow[1], 0, 1, 'L');
            $y = $pdf->GetY();
        }

        return $y + 2;
    }

    /**
     * @param array<string, mixed> $card
     */
    private static function drawTickets(TCPDF $pdf, float $y, array $card): void
    {
        $tickets = $card['tickets'] ?? [];
        if ($tickets === []) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->SetXY(self::MARGIN_L, $y);
            $pdf->Cell(0, 6, __('No tickets linked to this equipment.', 'auchanequipment'), 0, 1, 'L');

            return;
        }

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetXY(self::MARGIN_L, $y);
        $pdf->Cell(12, 6, __('ID', 'auchanequipment'), 1, 0, 'C');
        $pdf->Cell(48, 6, __('Title', 'auchanequipment'), 1, 0, 'L');
        $pdf->Cell(28, 6, __('Category', 'auchanequipment'), 1, 0, 'L');
        $pdf->Cell(22, 6, __('Opened', 'auchanequipment'), 1, 0, 'C');
        $pdf->Cell(22, 6, __('Solved', 'auchanequipment'), 1, 0, 'C');
        $pdf->Cell(18, 6, __('Cost', 'auchanequipment'), 1, 0, 'R');
        $pdf->Cell(0, 6, __('Warranty', 'auchanequipment'), 1, 1, 'C');
        $y = $pdf->GetY();

        $pdf->SetFont('helvetica', '', 8);
        foreach ($tickets as $ticket) {
            if ($y > 265) {
                $pdf->AddPage();
                self::drawTemplateBanner($pdf);
                $y = self::CONTENT_START_Y;
            }

            $ticketId = (int) ($ticket['id'] ?? 0);
            $url      = (string) ($ticket['url'] ?? '');
            $pdf->SetXY(self::MARGIN_L, $y);

            if ($ticketId > 0 && $url !== '') {
                $pdf->SetTextColor(5, 99, 193);
                $pdf->Cell(12, 6, (string) $ticketId, 1, 0, 'C', false, $url);
                $pdf->SetTextColor(0, 0, 0);
            } else {
                $pdf->Cell(12, 6, (string) $ticketId, 1, 0, 'C');
            }

            $title = mb_substr((string) ($ticket['name'] ?? ''), 0, 32);
            $pdf->Cell(48, 6, $title, 1, 0, 'L');
            $pdf->Cell(28, 6, mb_substr((string) ($ticket['category'] ?? ''), 0, 18), 1, 0, 'L');
            $pdf->Cell(22, 6, substr((string) ($ticket['date'] ?? ''), 0, 10), 1, 0, 'C');
            $solved = substr((string) ($ticket['solvedate'] ?? ''), 0, 10);
            $pdf->Cell(22, 6, $solved !== '' ? $solved : '-', 1, 0, 'C');
            $pdf->Cell(18, 6, number_format((float) ($ticket['total_cost'] ?? 0), 2, '.', ','), 1, 0, 'R');
            $pdf->Cell(0, 6, !empty($ticket['covered_by_warranty']) ? __('Yes', 'auchanequipment') : __('No', 'auchanequipment'), 1, 1, 'C');
            $y = $pdf->GetY();
        }

        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetXY(self::MARGIN_L, $y);
        $pdf->Cell(132, 6, __('Total repair cost', 'auchanequipment'), 1, 0, 'R');
        $pdf->Cell(18, 6, number_format((float) ($card['total_cost'] ?? 0), 2, '.', ','), 1, 1, 'R');
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: string}> $rows label, value, optional link
     */
    private static function drawLabelValueRows(TCPDF $pdf, float $y, array $rows): float
    {
        $pdf->SetFont('helvetica', '', 9);
        foreach ($rows as $row) {
            $label = (string) ($row[0] ?? '');
            $value = (string) ($row[1] ?? '');
            $link  = (string) ($row[2] ?? '');
            if ($value === '') {
                continue;
            }
            if ($y > 265) {
                $pdf->AddPage();
                self::drawTemplateBanner($pdf);
                $y = self::CONTENT_START_Y;
            }

            $pdf->SetXY(self::MARGIN_L, $y);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->Cell(48, 5, $label . ':', 0, 0, 'L');
            $pdf->SetFont('helvetica', '', 9);
            if ($link !== '') {
                $pdf->SetTextColor(5, 99, 193);
                $pdf->Cell(0, 5, $value, 0, 1, 'L', false, $link);
                $pdf->SetTextColor(0, 0, 0);
            } else {
                $pdf->MultiCell(0, 5, $value, 0, 'L');
            }
            $y = $pdf->GetY() + 1;
        }

        return $y + 2;
    }
}
