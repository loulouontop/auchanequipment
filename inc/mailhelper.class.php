<?php

/**
 * GLPI outbound mail checks and log stub when SMTP is not configured.
 */
class PluginAuchanequipmentMailhelper
{
    public const LOG_STUB_FILENAME = 'plugin_auchanequipment_manager_mail';

    /**
     * True when GLPI can send mail via SMTP (host or OAuth), not PHP mail() only.
     */
    public static function isSmtpConfigured(): bool
    {
        global $CFG_GLPI;

        $mode = (int) ($CFG_GLPI['smtp_mode'] ?? 0);

        if ($mode === 0) {
            return false;
        }

        if (defined('MAIL_MAIL') && $mode === MAIL_MAIL) {
            return false;
        }

        if (defined('MAIL_SMTPOAUTH') && $mode === MAIL_SMTPOAUTH) {
            $provider = trim((string) ($CFG_GLPI['smtp_oauth_provider'] ?? ''));
            $clientId = trim((string) ($CFG_GLPI['smtp_oauth_client_id'] ?? ''));

            return $provider !== '' && $clientId !== '';
        }

        return trim((string) ($CFG_GLPI['smtp_host'] ?? '')) !== '';
    }

    /**
     * Human-readable path to the mail stub log (for config UI).
     */
    public static function getLogStubPath(): string
    {
        $dir = defined('GLPI_LOG_DIR') ? GLPI_LOG_DIR : '';

        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . self::LOG_STUB_FILENAME . '.log';
    }

    /**
     * Write the message to the plugin mail stub log instead of sending via SMTP.
     */
    public static function logMailStub(
        string $to,
        string $subject,
        string $body,
        array $context = []
    ): bool {
        $lines = [
            str_repeat('=', 72),
            'Notificare manager (SMTP neconfigurat - jurnal stub)',
            'Data: ' . date('Y-m-d H:i:s'),
            'Către: ' . $to,
            'Subiect: ' . $subject,
        ];

        foreach ($context as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $lines[] = $key . ': ' . $value;
        }

        $lines[] = str_repeat('-', 72);
        $lines[] = $body;
        $lines[] = str_repeat('=', 72) . "\n";

        Toolbox::logInFile(self::LOG_STUB_FILENAME, implode("\n", $lines));

        return true;
    }
}
