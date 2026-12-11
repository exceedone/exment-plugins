<?php

namespace App\Plugins\ExmentLine;

/**
 * Where the plugin reads and writes: the Exment tables people edit (channels, friends, tags,
 * templates, scenarios and their steps, broadcasts) and the plugin's own tables (lin_*).
 *
 * DbStore is the one of a site. The tests use a store in memory with the same rules (the unique
 * keys above all), so that the logic - the webhook, the steps, the sends - is checked without a
 * database and without LINE.
 *
 * Times are UNIX seconds (the store converts to the site's time zone for the database); the
 * order of LINE's events is in milliseconds (state_ts).
 *
 * The shapes (arrays):
 * - channel:   id, name, status (active|stopped), timezone, quiet_from, quiet_to ("21:00" or ""),
 *              greeting_template (?int), optout_words (string[]), optin_words (string[]), webhook_key
 * - secrets:   line_channel_id (?string), secret (?string), token (?string), token_mode (stateless|long)
 *              (and secret_stored: a secret is kept, though it may not be readable)
 * - friend:    id, channel_id, user_id, display_name, picture_url, language, state (friend|blocked),
 *              first_followed_at, followed_at, blocked_at, state_ts, tags (int[]), opted_out, is_tester
 * - template:  id, name, kind (text|image|buttons), text, image_url, preview_url, title, buttons, alt_text
 * - scenario:  id, channel_id, name, trigger (follow|tag|manual), start_tag, stop_tags (int[]),
 *              allow_reentry, status (draft|active|stopped)
 * - step:      id, scenario_id, order, wait_kind (minutes|days_at), wait_minutes, wait_days, at_time,
 *              require_tags, exclude_tags, templates, add_tags, remove_tags (int[])
 * - broadcast: id, channel_id, subject, target (all|tags), tags, exclude_tags, templates (int[]),
 *              send_at, state (draft|scheduled|sending|sent|failed|canceled), recipients, sent_count,
 *              failed_count, used, request_id, tested_at, tested_by, tested_hash
 * - enrollment, delivery, message: the columns of lin_enrollments, lin_deliveries, lin_messages
 */
interface Store
{
    // ---- channels ------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function channel(int $id): ?array;

    /** @return array<string, mixed>|null */
    public function channelByKey(string $key): ?array;

    /** @return array<int, array<string, mixed>> */
    public function channels(): array;

    /** @return array{line_channel_id: ?string, secret: ?string, token: ?string, token_mode: string} */
    public function secrets(int $channelId): array;

    // ---- webhook events ------------------------------------------------

    /**
     * @param array<string, mixed> $row event_id, channel_id, type, event_ts, redelivery, body
     * @return int|null the id; null when the webhookEventId is already there (unique key)
     */
    public function addWebhookEvent(array $row): ?int;

    /**
     * Takes events waiting since before $olderThan (or the ids given), and those taken more than ten
     * minutes ago and not finished: each is given to one caller only.
     *
     * @param int[]|null $ids
     * @return array<int, array<string, mixed>>
     */
    public function claimWebhookEvents(int $now, int $olderThan, int $limit, ?array $ids = null): array;

    public function finishWebhookEvent(int $id, string $state, ?string $error, int $now): void;

    // ---- friends -------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function friend(int $id): ?array;

    /** @return array<string, mixed>|null */
    public function friendByUser(int $channelId, string $userId): ?array;

    /**
     * Insert (no id) or update the friend; the friend as saved.
     *
     * @param array<string, mixed> $friend
     * @return array<string, mixed>
     */
    public function saveFriend(array $friend): array;

    /**
     * The friends of a channel after $afterId, by id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function friendsAfter(int $channelId, int $afterId, int $limit): array;

    // ---- templates, scenarios ------------------------------------------

    /** @return array<string, mixed>|null */
    public function template(int $id): ?array;

    /** @return array<int, array<string, mixed>> the scenarios of the channel (any status) */
    public function scenarios(int $channelId): array;

    /** @return array<string, mixed>|null */
    public function scenario(int $id): ?array;

    /** @return array<int, array<string, mixed>> the steps of the scenario by order */
    public function steps(int $scenarioId): array;

    // ---- enrollments and deliveries ------------------------------------

    /** @return array<int, array<string, mixed>> */
    public function enrollments(int $friendId, ?int $scenarioId = null): array;

    /** @return array<string, mixed>|null */
    public function enrollment(int $id): ?array;

    /**
     * @param array<string, mixed> $row friend_id, scenario_id, round, state, step_order, started_at
     * @return int|null null when (friend, scenario, round) is already there
     */
    public function addEnrollment(array $row): ?int;

    /** @param array<string, mixed> $fields */
    public function updateEnrollment(int $id, array $fields): void;

    /**
     * @param array<string, mixed> $row friend_id, enrollment_id, step_id, round, channel_id, send_at, retry_key
     * @return int|null null when (friend, step, round) is already there: a friend gets a step once
     */
    public function addDelivery(array $row): ?int;

    /** @return array<string, mixed>|null */
    public function delivery(int $id): ?array;

    /**
     * Takes the deliveries due at $now (state scheduled or retry), and those taken more than ten
     * minutes ago and not finished: each is given to one caller only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function claimDeliveries(int $now, int $limit): array;

    /** @param array<string, mixed> $fields */
    public function updateDelivery(int $id, array $fields): void;

    /** Cancels what is not sent yet (all the friend's, or one enrollment's). */
    public function cancelDeliveries(int $friendId, ?int $enrollmentId = null): int;

    // ---- messages (the log, and the sends waiting for a retry) --------

    /** @param array<string, mixed> $row */
    public function addMessage(array $row): int;

    /** @param array<string, mixed> $fields */
    public function updateMessage(int $id, array $fields): void;

    /** @return array<string, mixed>|null */
    public function message(int $id): ?array;

    /**
     * The sends of a source (e.g. the calls of a broadcast): id, state, recipients, request_id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function messagesOf(string $source, int $sourceId): array;

    /**
     * Takes the sends due for a retry at $now: each is given to one caller only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function claimMessages(int $now, int $limit): array;

    // ---- postbacks -----------------------------------------------------

    /** @return array<string, mixed>|null code, channel_id, action, value, template_id, count */
    public function postback(string $code): ?array;

    /** @param array<string, mixed> $row (kept as it is when the code is there) */
    public function addPostback(array $row): void;

    public function countPostback(string $code): void;

    // ---- broadcasts ----------------------------------------------------

    /** @return array<string, mixed>|null */
    public function broadcast(int $id): ?array;

    /** @param array<string, mixed> $fields */
    public function updateBroadcast(int $id, array $fields): void;

    /** @return array<int, array<string, mixed>> scheduled and due, or sending */
    public function dueBroadcasts(int $now): array;

    // ---- quota and numbers ---------------------------------------------

    /** @return array<string, mixed>|null limit_type, limit_value, used_line, used_local, checked_at */
    public function quota(int $channelId, string $month): ?array;

    /** @param array<string, mixed> $fields */
    public function saveQuota(int $channelId, string $month, array $fields): void;

    public function bump(int $channelId, string $date, string $field, int $by = 1): void;
}
