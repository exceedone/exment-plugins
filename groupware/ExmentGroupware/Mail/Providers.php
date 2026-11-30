<?php

namespace App\Plugins\ExmentGroupware\Mail;

use App\Plugins\ExmentGroupware\GwText;

if (!class_exists('App\\Plugins\\ExmentGroupware\\GwText', false)) {
    require_once __DIR__ . '/../GwText.php';
}

/**
 * The mail services a user can pick when adding an account.
 *
 * Exment does not run a mail server: it is a mail program, like Outlook,
 * that connects to the server the company already uses, over IMAP (read)
 * and SMTP (send). So the same mailbox can stay open in Outlook or on the
 * phone at the same time.
 *
 * - host_hint: the host is the customer's own (Xserver "sv1234.xserver.jp",
 *   KAGOYA "m123.kagoya.net"), so it is asked for, with this as the example.
 * - append_sent: save a copy into the Sent folder by IMAP after sending.
 *   Gmail and Microsoft 365 do this themselves for mail sent by SMTP; on
 *   Xserver and KAGOYA, without it, the mail would be missing from Sent.
 */
class Providers
{
    const XSERVER = 'xserver';
    const KAGOYA = 'kagoya';
    const MICROSOFT = 'microsoft365';
    const GMAIL = 'gmail';
    const OTHER = 'other';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            static::XSERVER => [
                'label' => GwText::get('mail_err.pv_xserver'),
                'short' => 'Xserver',
                'auth' => ['password'],
                'imap_host' => '',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => '',
                'smtp_port' => 465,
                'smtp_security' => 'ssl',
                'smtp_same_host' => true,
                'host_hint' => 'sv1234.xserver.jp',
                'host_help' => GwText::get('mail_err.pv_xserver_host'),
                'username_help' => GwText::get('mail_err.pv_full_address'),
                'username_is_email' => true,
                'append_sent' => true,
            ],
            static::KAGOYA => [
                'label' => GwText::get('mail_err.pv_kagoya'),
                'short' => 'KAGOYA',
                'auth' => ['password'],
                'imap_host' => '',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => 'smtp.kagoya.net',
                'smtp_port' => 465,
                'smtp_security' => 'ssl',
                'smtp_same_host' => false,
                'host_hint' => 'm123.kagoya.net',
                'host_help' => GwText::get('mail_err.pv_kagoya_host'),
                'username_help' => GwText::get('mail_err.pv_kagoya_user'),
                'username_is_email' => false,
                'append_sent' => true,
            ],
            static::MICROSOFT => [
                'label' => GwText::get('mail_err.pv_m365'),
                'short' => 'Microsoft 365',
                'auth' => ['oauth'],
                'imap_host' => 'outlook.office365.com',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => 'smtp.office365.com',
                'smtp_port' => 587,
                'smtp_security' => 'tls',
                'smtp_same_host' => false,
                'host_hint' => '',
                'host_help' => '',
                'username_help' => GwText::get('mail_err.pv_ms_user'),
                'username_is_email' => true,
                'append_sent' => false,
            ],
            static::GMAIL => [
                'label' => GwText::get('mail_err.pv_google'),
                'short' => 'Gmail',
                'auth' => ['oauth', 'password'],
                'imap_host' => 'imap.gmail.com',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => 'smtp.gmail.com',
                'smtp_port' => 465,
                'smtp_security' => 'ssl',
                'smtp_same_host' => false,
                'host_hint' => '',
                'host_help' => '',
                'username_help' => GwText::get('mail_err.pv_gmail_user'),
                'username_is_email' => true,
                'append_sent' => false,
            ],
            static::OTHER => [
                'label' => GwText::get('mail_err.pv_other'),
                'short' => 'IMAP',
                'auth' => ['password'],
                'imap_host' => '',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => '',
                'smtp_port' => 465,
                'smtp_security' => 'ssl',
                'smtp_same_host' => false,
                'host_hint' => 'mail.example.co.jp',
                'host_help' => GwText::get('mail_err.pv_other_host'),
                'username_help' => GwText::get('mail_err.pv_other_user'),
                'username_is_email' => false,
                'append_sent' => true,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        $all = static::all();

        return $all[$key] ?? $all[static::OTHER];
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, static::all());
    }
}
