<?php

namespace App\Plugins\ExmentSns\Providers;

use App\Plugins\ExmentSns\Context;

/**
 * One SNS (a "provider"): what differs between LINE, Meta (Facebook / Instagram), X and Google.
 * The rest of the plugin - the accounts, friends and tags, the templates, the steps, the
 * broadcasts, the retries, the month's room, the log - is the same for all of them and talks to
 * the SNS only through this.
 *
 * - who it is: the key stored on each account ("line"), its name and icon, and whether it can be
 *   used yet (false: "coming soon", shown in the lists and nothing else)
 * - sending: to one person, to many (at most maxRecipients() a call), to every follower, and a
 *   reply to a message received; at most maxMessages() messages a send
 * - receiving: the signature of the raw body of the webhook, the events in it, what an event does
 * - the month's messages the SNS allows and counts (null: it does not say)
 * - the connection settings of an account (the form, its checks, the test)
 *
 * What a send gives back (a result):
 *   outcome  sent | accepted (the SNS had taken this request before: counts as sent) | retry
 *            (to be tried again later with the same retry key) | failed (not tried again) |
 *            no_token (no credential now: final is true when only a person can fix it)
 *   status   the HTTP status (0: no answer), request_id, error (never a secret), final
 *
 * A provider never puts a secret, a token, a header or a body in an error, a result or a log line.
 */
interface Provider
{
    /** The key stored on the account and the rows of the plugin's tables (line, meta, x, google). */
    public function key(): string;

    /** The name in the user's language. */
    public function label(): string;

    /** The icon (Font Awesome 4 class) of the lists. */
    public function icon(): string;

    /** False: "coming soon" - listed, no account can use it yet. */
    public function available(): bool;

    // ---- the limits of a send --------------------------------------------

    /** Messages in one send. */
    public function maxMessages(): int;

    /** Recipients of one call to many. */
    public function maxRecipients(): int;

    // ---- sending ---------------------------------------------------------

    /**
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, final?: bool}
     */
    public function push(Context $ctx, int $accountId, string $to, array $messages, string $retryKey): array;

    /**
     * @param string[] $to at most maxRecipients()
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, final?: bool}
     */
    public function multicast(Context $ctx, int $accountId, array $to, array $messages, string $retryKey): array;

    /**
     * Every follower of the account in one call.
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, final?: bool}
     */
    public function broadcast(Context $ctx, int $accountId, array $messages, string $retryKey): array;

    /**
     * A reply to an event received (LINE: free, the reply token works once): no retry.
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, final?: bool}
     */
    public function reply(Context $ctx, int $accountId, string $replyToken, array $messages): array;

    // ---- receiving (the webhook) --------------------------------------------

    /**
     * The signature of a request, from its headers (names in lower case).
     *
     * @param array<string, string|string[]|null> $headers
     */
    public function signatureOf(array $headers): ?string;

    /** Whether the signature is the one of the raw body with the account's secret. */
    public function verify(string $body, ?string $signature, ?string $secret): bool;

    /**
     * The events of a body whose signature was checked: each with event_id (unique at the SNS),
     * type, event_ts (milliseconds), redelivery and body (the event as sent). An empty list is a
     * check of the address (LINE's "Verify"); null: not the JSON of this SNS.
     *
     * @return array<int, array{event_id: string, type: string, event_ts: int, redelivery: bool, body: array<mixed>}>|null
     */
    public function parse(string $body): ?array;

    /**
     * What an event kept in sns_webhook_events does (after the answer, or in the batch).
     *
     * @param array<string, mixed> $account
     * @param array<string, mixed> $row
     */
    public function handleEvent(Context $ctx, array $account, array $row): void;

    // ---- the month's messages, the connection ----------------------------------

    /**
     * The SNS's numbers of the month now: limit_type none|limited, limit_value, used. Null when
     * they cannot be read (then nothing is sent: the room is not known).
     *
     * @return array{limit_type: string, limit_value: int, used: int}|null
     */
    public function quota(Context $ctx, int $accountId): ?array;

    /**
     * The connection test of the account's page: ok, the name of the account at the SNS, error.
     *
     * @return array{ok: bool, bot: ?string, error: ?string}
     */
    public function test(Context $ctx, int $accountId): array;

    /** A credential refused (401): the next call asks for a new one. */
    public function forgetToken(Context $ctx, int $accountId): void;

    // ---- the connection settings (the form of the account's page) -----------------

    /** @return string[] the names of the fields the form posts */
    public function secretFields(): array;

    /**
     * What a post of the form changes: the values to set (client_id, secret, token, token_mode;
     * absent: keep) and the errors (lang keys).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $now Accounts::status()
     * @return array{set: array<string, mixed>, errors: string[]}
     */
    public function planSecrets(array $input, array $now): array;

    /** The view of the form (null: none yet). */
    public function secretsView(): ?string;
}
