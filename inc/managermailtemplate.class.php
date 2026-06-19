<?php

/**
 * HTML + plain-text templates for manager equipment notifications (Auchan branding).
 */
class PluginAuchanequipmentManagermailtemplate
{
    private const COLOR_PRIMARY   = '#E30613';
    private const COLOR_PRIMARY_DK = '#B8050F';
    private const COLOR_BG_SOFT   = '#FFF5F5';
    private const COLOR_TEXT      = '#1A1A1A';
    private const COLOR_MUTED     = '#5C5C5C';
    private const COLOR_BORDER    = '#F3D6D6';

    /**
     * @param array{
     *   ticket_id: int,
     *   equipment_type: string,
     *   serial: string,
     *   location: string,
     *   description: string,
     *   created: string,
     *   ticket_url: string
     * } $data
     * @return array{subject: string, body: string, body_html: string}
     */
    public static function build(array $data): array
    {
        $ticketId      = (int) ($data['ticket_id'] ?? 0);
        $equipmentType = trim((string) ($data['equipment_type'] ?? ''));
        $serial        = trim((string) ($data['serial'] ?? ''));
        $location      = trim((string) ($data['location'] ?? ''));
        $description   = trim((string) ($data['description'] ?? ''));
        $created       = trim((string) ($data['created'] ?? ''));
        $ticketUrl     = trim((string) ($data['ticket_url'] ?? ''));

        $na = 'N/A';
        $display = static fn(string $value): string => $value !== '' ? $value : '-';

        $subject = sprintf(
            '[GLPI] Echipament în service - %s - %s',
            $equipmentType !== '' ? $equipmentType : $na,
            $serial !== '' ? $serial : $na
        );

        $body = "Bună ziua,\n\n"
            . "Un echipament din zona dumneavoastră de responsabilitate a fost raportat cu probleme:\n\n"
            . "Tichet #: " . $ticketId . "\n"
            . "Tip echipament: " . $display($equipmentType) . "\n"
            . "Număr de serie: " . $display($serial) . "\n"
            . "Locație: " . $display($location) . "\n"
            . "Descriere problemă: " . $display($description) . "\n"
            . "Data raportării: " . $display($created) . "\n"
            . "Accesați tichetul: " . ($ticketUrl !== '' ? $ticketUrl : '-') . "\n";

        $rows = [
            __('Ticket #', 'auchanequipment')           => (string) $ticketId,
            __('Equipment type', 'auchanequipment')      => $display($equipmentType),
            __('Serial number', 'auchanequipment')       => $display($serial),
            __('Location', 'auchanequipment')            => $display($location),
            __('Problem description', 'auchanequipment') => $display($description),
            __('Report date', 'auchanequipment')         => $display($created),
        ];

        $bodyHtml = self::renderHtml($rows, $ticketUrl);

        return [
            'subject'   => $subject,
            'body'      => $body,
            'body_html' => $bodyHtml,
        ];
    }

    /**
     * @param array<string, string> $rows
     */
    private static function renderHtml(array $rows, string $ticketUrl): string
    {
        $rowsHtml = '';
        $index    = 0;
        foreach ($rows as $label => $value) {
            $bg = ($index % 2 === 0) ? '#FFFFFF' : self::COLOR_BG_SOFT;
            $rowsHtml .= '<tr>'
                . '<td style="padding:12px 16px;background:' . $bg . ';border-bottom:1px solid ' . self::COLOR_BORDER . ';'
                . 'font-size:13px;color:' . self::COLOR_MUTED . ';width:38%;vertical-align:top;">'
                . self::escape($label)
                . '</td>'
                . '<td style="padding:12px 16px;background:' . $bg . ';border-bottom:1px solid ' . self::COLOR_BORDER . ';'
                . 'font-size:14px;color:' . self::COLOR_TEXT . ';font-weight:600;vertical-align:top;">'
                . self::escapeMultiline($value)
                . '</td>'
                . '</tr>';
            $index++;
        }

        $ctaHtml = '';
        if ($ticketUrl !== '') {
            $ctaHtml = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:28px 0 8px;">'
                . '<tr><td style="border-radius:6px;background:' . self::COLOR_PRIMARY . ';">'
                . '<a href="' . self::escape($ticketUrl) . '" target="_blank" rel="noopener noreferrer"'
                . ' style="display:inline-block;padding:14px 28px;font-size:15px;font-weight:700;color:#FFFFFF;'
                . 'text-decoration:none;border-radius:6px;background:' . self::COLOR_PRIMARY . ';">'
                . self::escape(__('Open ticket', 'auchanequipment'))
                . '</a></td></tr></table>'
                . '<p style="margin:8px 0 0;font-size:12px;color:' . self::COLOR_MUTED . ';word-break:break-all;">'
                . self::escape($ticketUrl)
                . '</p>';
        }

        return '<!DOCTYPE html>'
            . '<html lang="ro"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
            . '<title>' . self::escape(__('Equipment in service', 'auchanequipment')) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#F0F0F0;font-family:Arial,Helvetica,sans-serif;color:'
            . self::COLOR_TEXT . ';">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#F0F0F0;padding:24px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"'
            . ' style="max-width:620px;background:#FFFFFF;border-radius:10px;overflow:hidden;'
            . 'box-shadow:0 4px 18px rgba(0,0,0,0.08);">'
            . '<tr><td style="background:linear-gradient(135deg,' . self::COLOR_PRIMARY . ' 0%,' . self::COLOR_PRIMARY_DK . ' 100%);'
            . 'padding:28px 32px 24px;">'
            . '<div style="font-size:13px;letter-spacing:2px;font-weight:700;color:rgba(255,255,255,0.92);">AUCHAN</div>'
            . '<div style="margin-top:10px;font-size:24px;line-height:1.25;font-weight:700;color:#FFFFFF;">'
            . self::escape(__('Equipment reported with issues', 'auchanequipment'))
            . '</div>'
            . '<div style="margin-top:8px;display:inline-block;padding:6px 12px;border-radius:999px;'
            . 'background:rgba(255,255,255,0.18);font-size:12px;font-weight:700;color:#FFFFFF;letter-spacing:0.4px;">'
            . self::escape(__('In service notification', 'auchanequipment'))
            . '</div></td></tr>'
            . '<tr><td style="padding:32px 32px 24px;">'
            . '<p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:' . self::COLOR_TEXT . ';">'
            . self::escape(__('Hello,', 'auchanequipment'))
            . '</p>'
            . '<p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:' . self::COLOR_MUTED . ';">'
            . self::escape(
                __('An asset in your area of responsibility has been reported with problems:', 'auchanequipment')
            )
            . '</p>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"'
            . ' style="border:1px solid ' . self::COLOR_BORDER . ';border-radius:8px;overflow:hidden;">'
            . $rowsHtml
            . '</table>'
            . $ctaHtml
            . '</td></tr>'
            . '<tr><td style="padding:18px 32px 24px;background:' . self::COLOR_BG_SOFT . ';border-top:1px solid '
            . self::COLOR_BORDER . ';font-size:12px;line-height:1.5;color:' . self::COLOR_MUTED . ';">'
            . self::escape(__('Automatic notification from GLPI — Auchan Equipment Management.', 'auchanequipment'))
            . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function escapeMultiline(string $value): string
    {
        return nl2br(self::escape($value), false);
    }
}
