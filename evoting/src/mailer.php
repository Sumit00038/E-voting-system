<?php
/**
 * Simple mail sender.
 * MAIL_DRIVER=log writes messages to storage/mail/mail.log (development default).
 * MAIL_DRIVER=mail uses PHP mail(). For real delivery configure SMTP at the server level (Phase 10).
 */
declare(strict_types=1);

function send_mail(string $to, string $subject, string $body): bool
{
    $from = (string) config('mail_from');
    $driver = (string) config('mail_driver');

    if ($driver === 'mail') {
        $headers = [
            'From: ' . $from,
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: PHP/' . PHP_VERSION,
        ];
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
        if (!$ok) {
            app_log('mail', 'mail() failed', ['to' => $to, 'subject' => $subject]);
        }
        return $ok;
    }

    // Default: log driver (development / testing).
    $dir = APP_ROOT . '/storage/mail';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $entry = sprintf(
        "==== %s ====\nTo: %s\nFrom: %s\nSubject: %s\n\n%s\n\n",
        date('c'),
        $to,
        $from,
        $subject,
        $body
    );
    return @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
}
