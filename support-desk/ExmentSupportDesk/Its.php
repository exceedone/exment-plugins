<?php

namespace App\Plugins\ExmentSupportDesk;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Illuminate\Support\Facades\Crypt;

/**
 * Everything the rest of the plugin needs to agree on: table names, the word
 * lists, the plugin row and the settings stored on it.
 *
 * Settings live on the plugin row (plugins.options.sd_settings) rather than
 * in a table of their own, so a backup of Exment carries them and an
 * uninstall takes them away. Secrets (the mail password, the intake key) are
 * encrypted with the application key before they are written.
 */
class Its
{
    const PLUGIN_NAME = 'ExmentSupportDesk';
    const PLUGIN_URI = 'exment_support_desk';

    const SETTINGS_KEY = 'sd_settings';
    const STATE_KEY = 'sd_state';

    // ---- tables ----------------------------------------------------------

    const T_TICKET = 'sd_ticket';
    const T_MESSAGE = 'sd_message';
    const T_CUSTOMER = 'sd_customer';
    const T_CONTACT = 'sd_contact';
    const T_CATEGORY = 'sd_category';
    const T_SLA = 'sd_sla';
    const T_KNOWLEDGE = 'sd_knowledge';
    const T_TEMPLATE = 'sd_template';
    const T_ASSET = 'sd_asset';
    const T_PROBLEM = 'sd_problem';
    const T_CATALOG = 'sd_catalog';
    // the public quote and trial pages, and the management pages (Portal\PortalTables)
    const T_PRODUCT = 'sd_product';
    const T_QUOTE = 'sd_quote';
    const T_LICENSE = 'sd_license';
    const T_MAINTENANCE = 'sd_maintenance';

    /** The states of a problem (Problems). */
    const PROBLEM_STATUSES = [
        'open' => '調査中',
        'known_error' => '原因がわかった',
        'resolved' => '解決',
        'closed' => '完了',
    ];

    /** Role groups made by the setup. */
    const ROLE_AGENT = 'sd_agent_group';
    const ROLE_CUSTOMER = 'sd_customer_group';

    // ---- word lists ------------------------------------------------------

    /** Ticket status. The order is the order of the work. */
    const STATUSES = [
        'new' => '新規',
        'open' => '対応中',
        'pending' => 'お客様の返事待ち',
        'on_hold' => '保留（社内）',
        'resolved' => '解決',
        'closed' => '完了',
    ];

    const STATUS_COLORS = [
        'new' => '#e74c3c',
        'open' => '#3c8dbc',
        'pending' => '#f39c12',
        'on_hold' => '#8e44ad',
        'resolved' => '#27ae60',
        'closed' => '#7f8c8d',
    ];

    /** Statuses in which the ticket is still somebody's work. */
    const ACTIVE_STATUSES = ['new', 'open', 'pending', 'on_hold'];

    /** Statuses in which the SLA clock does not run. */
    const PAUSED_STATUSES = ['pending'];

    const PRIORITIES = [
        'urgent' => '緊急',
        'high' => '高',
        'normal' => '中',
        'low' => '低',
    ];

    const PRIORITY_COLORS = [
        'urgent' => '#c0392b',
        'high' => '#e67e22',
        'normal' => '#3c8dbc',
        'low' => '#95a5a6',
    ];

    const CHANNELS = [
        'mail' => 'メール',
        'form' => '受付フォーム',
        'portal' => 'ポータル',
        'phone' => '電話',
        'monitor' => '監視・エラーログ',
        'staff' => '社内で登録',
        'chat' => 'Web サイトのチャット',
        'asset' => '資産の期限',
    ];

    const MESSAGE_KINDS = [
        'customer' => 'お客様から',
        'reply' => 'お客様への返信',
        'note' => '社内メモ',
        'system' => 'システム',
    ];

    const SLA_STATES = [
        'ok' => '期限内',
        'warning' => '期限が近い',
        'breached' => '超過',
        'met' => '達成',
        'none' => 'なし',
    ];

    const SLA_COLORS = [
        'ok' => '#27ae60',
        'warning' => '#f39c12',
        'breached' => '#c0392b',
        'met' => '#7f8c8d',
        'none' => '#bdc3c7',
    ];

    const MAIL_STATUSES = [
        'sent' => '送信済み',
        'failed' => '送信できなかった',
        'none' => '送らない',
    ];

    const ASSET_KINDS = [
        'pc' => 'PC',
        'server' => 'サーバー',
        'network' => 'ネットワーク機器',
        'printer' => 'プリンター・複合機',
        'mobile' => 'スマホ・タブレット',
        'software' => 'ソフトウェア・ライセンス',
        'cloud' => 'クラウド・ドメイン・証明書',
        'other' => 'その他',
    ];

    // ---- settings --------------------------------------------------------

    /** Defaults for every setting, so an untouched screen behaves as shown. */
    const DEFAULTS = [
        // Mail in (IMAP).
        'imap_enabled' => '0',
        'imap_host' => '',
        'imap_port' => '993',
        'imap_security' => 'ssl',
        'imap_user' => '',
        'imap_password' => '',
        'imap_folder' => 'INBOX',
        // Mail out: the address customers see and reply to.
        'support_address' => '',
        'support_name' => 'サポートデスク',
        'subject_prefix' => '',
        'signature' => "--\nサポートデスク",
        // Business hours for the SLA clock.
        'business_days' => '1,2,3,4,5',
        'business_start' => '09:00',
        'business_end' => '18:00',
        'holidays' => '',
        // Automation.
        'pending_remind_days' => '3',
        'pending_resolve_days' => '7',
        'resolved_close_days' => '7',
        'asset_notice_days' => '30',
        'auto_assign' => 'category',
        'csat_enabled' => '1',
        // The request catalog on the portal (Catalog): off at first.
        'catalog_enabled' => '0',
        // Problems: the tickets of one cause together (Problems): off at first.
        'problems_enabled' => '0',
        // The SLA escalation in steps (Escalation): off at first.
        'esc_enabled' => '0',
        'esc_warn_percent' => '75',
        'esc_manager_after' => '60',
        'esc_lead_users' => '',
        'esc_manager_users' => '',
        'esc_channels' => 'bell,mail',
        'esc_teams_url' => '',
        'esc_webhook_url' => '',
        'esc_lineworks_channel' => '',
        // what happens to the tickets, told to a chat: off at first
        'chat_enabled' => '0',
        'chat_events' => 'new,customer,stage',
        'chat_boxes' => '',
        'chat_teams_url' => '',
        'chat_slack_url' => '',
        'chat_webhook_url' => '',
        // calls with customers by a link: the STUN / TURN servers, empty until decided
        'call_ice' => '',
        // the draft of the reply by the AI (BYO AI of Exment 7.5, AiReply): the AI worker (its name
        // or id; empty: not used), and whether a ticket from a customer is asked automatically
        'ai_agent' => '',
        'ai_auto' => '0',
        // No-login sharing.
        'public_enabled' => '1',
        'link_days_after_close' => '30',
        'unknown_sender' => 'accept',
        // Requests only from the addresses of companies: free and disposable mail is refused (SenderGuard).
        'company_mail_only' => '0',
        // The virus scan of the files from outside (VirusScan): '' off, defender, clamd; and where clamd is.
        'av_engine' => '',
        'av_clamd' => 'tcp://127.0.0.1:3310',
        // Mail whose From is not shown to be the sender's (see Inbox::senderUnproven).
        'mail_auth' => 'require',
        'mail_authserv_id' => '',
        // Error-log intake: the old shared key (also the key of /support/intake/mail).
        'intake_key' => '',
        // Whether the shared key still takes alerts. Sites from before the
        // senders of alerts keep it; a new setup turns it off (Schema::install).
        'alert_shared_key' => '1',
        // The issuer on the PDFs when Exment has no document settings (Portal\Documents).
        'issuer_name' => '',
        'issuer_address' => '',
        'issuer_tel' => '',
        'issuer_url' => '',
        'issuer_registration' => '',
        'issuer_bank' => '',
        // Whether a quote made on the public page, which nobody has checked, has the seal of the issuer.
        'seal_auto' => '0',
        // Text shown on the public pages.
        'portal_title' => 'サポートデスク',
        'portal_message' => '弊社製品およびサービスのお問い合わせ等はこちらから依頼できます。担当者が必要な依頼は、担当より返事させていただきます。',
    ];

    /** Settings stored encrypted. */
    const SECRET_SETTINGS = ['imap_password', 'intake_key', 'esc_teams_url', 'esc_webhook_url', 'chat_teams_url', 'chat_slack_url', 'chat_webhook_url'];

    /** @var array<string, mixed>|null */
    protected static $settings;

    /** @var Plugin|null|false */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function forget(): void
    {
        static::$plugin = false;
        static::$settings = null;
        System::clearCache();
    }

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        if (isset(static::$settings)) {
            return static::$settings;
        }

        $plugin = static::plugin();
        $stored = isset($plugin) ? array_get((array) $plugin->options, static::SETTINGS_KEY, []) : [];
        $values = array_merge(static::DEFAULTS, is_array($stored) ? $stored : []);

        foreach (static::SECRET_SETTINGS as $key) {
            $values[$key] = static::decrypt(strval($values[$key] ?? ''));
        }

        return static::$settings = $values;
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function setting(string $key, $default = null)
    {
        $value = array_get(static::settings(), $key);

        return ($value === null || $value === '') && $default !== null ? $default : $value;
    }

    /**
     * @param array<string, mixed> $values only the keys to change
     */
    public static function saveSettings(array $values): void
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return;
        }

        $options = (array) $plugin->options;
        $stored = array_get($options, static::SETTINGS_KEY, []);
        $stored = is_array($stored) ? $stored : [];

        foreach ($values as $key => $value) {
            if (!array_key_exists($key, static::DEFAULTS)) {
                continue;
            }
            $value = is_array($value) ? implode(',', $value) : strval($value ?? '');
            if (in_array($key, static::SECRET_SETTINGS, true)) {
                $value = $value === '' ? '' : Crypt::encryptString($value);
            }
            $stored[$key] = $value;
        }

        $options[static::SETTINGS_KEY] = $stored;
        $plugin->options = $options;
        $plugin->save();
        static::forget();
    }

    /**
     * @return array<string, mixed>
     */
    public static function state(): array
    {
        $plugin = static::plugin();
        $state = isset($plugin) ? array_get((array) $plugin->options, static::STATE_KEY, []) : [];

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function patchState(array $values): void
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return;
        }
        $before = static::state();
        $after = array_merge($before, $values);
        if ($after == $before) {
            return;
        }
        $options = (array) $plugin->options;
        $options[static::STATE_KEY] = $after;
        $plugin->options = $options;
        // The state is the plugin's own notes (when the batch last ran, the last mail read ...),
        // written every few minutes. Written quietly and without moving the row's updated_at:
        // Exment takes the time a plugin's row was written for "the plugin was updated" - a site
        // that keeps its plugins elsewhere copies their files in again, and what is kept by that
        // time is dropped - and emptying Exment's cache (forget()) made the next request of
        // everybody start cold. The settings (saveSettings) are a change of the plugin and are
        // saved as before. The state is read from the row itself, never from Exment's cache.
        $stamps = $plugin->timestamps;
        $plugin->timestamps = false;
        try {
            if (method_exists($plugin, 'saveQuietly')) {
                $plugin->saveQuietly();
            } else {
                $plugin->save();
            }
        } finally {
            $plugin->timestamps = $stamps;
        }
        static::$plugin = false;
        static::$settings = null;
    }

    protected static function decrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            // Written before encryption, or under another app key.
            return '';
        }
    }

    // ---- tables ----------------------------------------------------------

    public static function table(string $name): ?CustomTable
    {
        return CustomTable::getEloquent($name);
    }

    /**
     * The SQL key of a column's single value in a where / order by on the rows of $table.
     *
     * Exment 8.0 may keep a table on its typed columns without the JSON copy of the
     * single-valued columns (physical only): `value-><column>` is empty there, and
     * Exment's ValueKey gives the typed column instead. Every other table, and an Exment
     * without ValueKey (7.3, 8.0 before it): the JSON path, as before.
     *
     * @param CustomTable|string $table the table or its name
     */
    public static function key($table, string $column): string
    {
        $name = $table instanceof CustomTable ? strval($table->table_name) : strval($table);
        $valueKey = '\\Exceedone\\Exment\\Services\\Storage\\ValueKey';
        if ($name !== '' && class_exists($valueKey)) {
            return $valueKey::of($name, $column);
        }

        return 'value->' . $column;
    }

    /**
     * The columns of a select that reads `value` of a row (['id', 'value']): on a table
     * without the JSON copy of the single-valued columns, Exment's `value` is made from the
     * typed columns, so they are selected too. Every other table: as given.
     *
     * @param CustomTable|string $table the table or its name
     * @param array<int, string> $columns
     * @return array<int, string>
     */
    public static function valueSelect($table, array $columns): array
    {
        $shadowless = '\\Exceedone\\Exment\\Services\\Storage\\ShadowlessQuery';
        if (!in_array('value', $columns, true) || !class_exists($shadowless)) {
            return $columns;
        }
        $custom = $table instanceof CustomTable ? $table : static::table(strval($table));

        return array_merge($columns, $shadowless::valueSelectColumns($custom));
    }

    /**
     * The value a row was loaded with (before the changes of this save). Exment 8.0's
     * loadedValue() completes it from the typed columns on a table without the JSON copy of
     * the single-valued columns; an Exment without it: the original `value`, as before.
     *
     * @return array<string, mixed>
     */
    public static function loadedValue(\Exceedone\Exment\Model\CustomValue $row): array
    {
        if (method_exists($row, 'loadedValue')) {
            return (array) ($row->loadedValue() ?? []);
        }
        $original = $row->getOriginal('value');

        return is_string($original) ? (array) json_decode($original, true) : (array) ($original ?? []);
    }

    /**
     * Whether the rows of $table keep no JSON copy of their single-valued columns (Exment
     * 8.0, physical only). False on every other Exment and table.
     *
     * @param CustomTable|string $table the table or its name
     */
    public static function physicalOnly($table): bool
    {
        $shadowless = '\\Exceedone\\Exment\\Services\\Storage\\ShadowlessQuery';
        if (!class_exists($shadowless)) {
            return false;
        }
        $custom = $table instanceof CustomTable ? $table : static::table(strval($table));

        return $shadowless::appliesTo($custom);
    }

    /**
     * A row that is written once: nothing when one with the same key is there already (two requests at the same
     * moment). Not insertOrIgnore(): the one of SQL Server throws.
     *
     * @param array<string, mixed> $values
     * @param string $unique the column with the unique index
     */
    public static function insertOnce(string $table, array $values, string $unique): void
    {
        $there = fn () => \DB::table($table)->where($unique, $values[$unique])->exists();
        if ($there()) {
            return;
        }
        try {
            \DB::table($table)->insert($values);
        } catch (\Illuminate\Database\QueryException $e) {
            if (!$there()) {
                throw $e;
            }
        }
    }

    public static function isInstalled(): bool
    {
        return boolval(array_get(static::state(), 'installed')) && static::table(static::T_TICKET) !== null;
    }

    // ---- urls ------------------------------------------------------------

    /** Agent screens (behind login). */
    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url('plugins/exment_support_desk/' . implode('/', $parts));
        }

        return $plugin->getFullUrl(...$parts);
    }

    /**
     * Whether the customer pages and their links are used: on in this
     * plugin's settings and in Exment's feature management (see Feature).
     */
    public static function portalOn(): bool
    {
        return static::setting('public_enabled', '1') === '1' && Feature::on(Feature::PORTAL);
    }

    /** Public screens (no login). See PublicRoutes. */
    public static function publicUrl(string ...$parts): string
    {
        return PublicRoutes::url(...$parts);
    }

    /** The blade namespace Exment gives this plugin's resources/views. */
    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /** Exment's own data screen for one of the plugin's tables. */
    public static function dataUrl(string $table, ...$parts): string
    {
        return admin_url(implode('/', array_merge(['data', $table], array_map('strval', $parts))));
    }

    // ---- small helpers ---------------------------------------------------

    public static function label(array $map, $key): string
    {
        $key = strval($key);
        foreach (static::WORD_LISTS as $name => $const) {
            if (constant(static::class . '::' . $const) === $map) {
                return strval(static::words($name)[$key] ?? $key);
            }
        }
        return strval($map[$key] ?? $key);
    }

    /** The word lists shown on the screens: name => constant. The constants stay Japanese: the setup writes them as the choices of the columns. */
    const WORD_LISTS = [
        'status' => 'STATUSES',
        'priority' => 'PRIORITIES',
        'channel' => 'CHANNELS',
        'message_kind' => 'MESSAGE_KINDS',
        'sla_state' => 'SLA_STATES',
        'mail_status' => 'MAIL_STATUSES',
        'asset_kind' => 'ASSET_KINDS',
        'problem_status' => 'PROBLEM_STATUSES',
    ];

    /**
     * A word list (key => label) in the user's language.
     *
     * @return array<string, string>
     */
    public static function words(string $name): array
    {
        $const = static::WORD_LISTS[$name] ?? null;
        if ($const === null) {
            return [];
        }
        return Lang::labels('words.' . $name, constant(static::class . '::' . $const));
    }

    /**
     * Lower-cased bare address out of "Name <a@b>".
     */
    public static function normalizeEmail(?string $value): string
    {
        $value = trim(strval($value));
        if (preg_match('/<([^>]+)>/', $value, $m)) {
            $value = $m[1];
        }

        return mb_strtolower(trim($value));
    }

    public static function isEmail(?string $value): bool
    {
        return filter_var(strval($value), FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Something in the text that looks like a password being handed over.
     * Passwords do not belong in a ticket: the screen
     * warns, it does not block, because the customer already sent it.
     */
    public static function looksLikePassword(?string $text): bool
    {
        return preg_match('/(パスワード|password|passwd|pwd|暗証番号)\s*[:：=は]\s*\S{4,}/iu', strval($text)) === 1;
    }
}
