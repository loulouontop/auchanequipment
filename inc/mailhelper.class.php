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

        return (int) ($CFG_GLPI['smtp_mode'] ?? 0) > 0;
    }

    /**
     * True when GLPI outbound mail is fully configured for SMTP/OAuth (not PHP mail() only).
     */
    public static function isSmtpHostConfigured(): bool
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

    /**
     * Send an email using GLPI 11 mail transport (Symfony Mailer).
     *
     * @return array{success: bool, error: ?string, debug: ?string}
     */
    public static function sendPlainMail(
        string $to,
        string $subject,
        string $body,
        ?string $toName = null,
        ?string $htmlBody = null
    ): array {
        if (!class_exists('GLPIMailer')) {
            return [
                'success' => false,
                'error'   => 'GLPIMailer class is not available.',
                'debug'   => null,
            ];
        }

        $sender = Config::getEmailSender();
        $fromEmail = trim((string) ($sender['email'] ?? ''));
        $fromName  = trim((string) ($sender['name'] ?? ''));

        if ($fromEmail === '' || !GLPIMailer::validateAddress($fromEmail)) {
            global $CFG_GLPI;
            $fromEmail = trim((string) ($CFG_GLPI['admin_email'] ?? ''));
            $fromName  = trim((string) ($CFG_GLPI['admin_email_name'] ?? ''));
        }

        if ($fromEmail === '' || !GLPIMailer::validateAddress($fromEmail)) {
            return [
                'success' => false,
                'error'   => 'No valid sender email is configured in GLPI.',
                'debug'   => null,
            ];
        }

        if (!GLPIMailer::validateAddress($to)) {
            return [
                'success' => false,
                'error'   => sprintf('Invalid recipient email address: %s', $to),
                'debug'   => null,
            ];
        }

        try {
            $mmail = new GLPIMailer();
            $mail  = $mmail->getEmail();

            $mail->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            $mail->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'OOF, DR, NDR, RN, NRN');
            $mail->from(new \Symfony\Component\Mime\Address($fromEmail, $fromName !== '' ? $fromName : $fromEmail));
            $mail->to(new \Symfony\Component\Mime\Address($to, $toName !== '' && $toName !== null ? $toName : $to));
            $mail->subject($subject);
            $mail->text($body);
            if ($htmlBody !== null && trim($htmlBody) !== '') {
                $mail->html($htmlBody);
            }

            $success = $mmail->send();

            return [
                'success' => $success,
                'error'   => $success ? null : $mmail->getError(),
                'debug'   => $mmail->getDebug(),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'error'   => $e->getMessage(),
                'debug'   => null,
            ];
        }
    }
}
