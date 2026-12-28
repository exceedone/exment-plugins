<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\Providers;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValueModelScope;
use Illuminate\Support\Facades\DB;

/**
 * The store of a site: Exment's custom tables (sns_account, sns_friend ...) for what people edit,
 * the plugin's tables (sns_webhook_events, sns_messages ...) for the rest. Times are converted
 * between UNIX seconds and the site's time zone.
 *
 * "Taking" rows (claim) is one UPDATE with a token of its own, then a read of the rows with that
 * token: two batches, or a batch and the answer of a webhook, never get the same row.
 */
class DbStore implements Store
{
    /** A row taken and not finished after this many seconds is taken again. */
    const STALE = 600;

    /** @var bool true while the plugin saves a friend itself (the event plugin then does nothing) */
    public static $saving = false;

    /**
     * @var bool true in the webhook (and the work after its answer): the rows of the custom tables
     * are read as the system, without Exment's filter of the login user.
     *
     * An SNS has no login. In a web request without a user, Exment's CustomValueModelScope lets a
     * query of a custom table that is not a system table find nothing ("1 = 0", 7.3 and later):
     * the account of the key was never found (404), so LINE sent its events again and nothing was
     * kept. The batch runs in the console, where the scope gives every row already.
     */
    public static $system = false;

    /** @var array<int, string> account id => provider, for the rows copied from the account */
    protected $providers = [];

    // ---- helpers -------------------------------------------------------

    protected function table(string $name): ?CustomTable
    {
        return Sns::table($name);
    }

    /**
     * A query of a custom table; as the system in the webhook ($system).
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function query(CustomTable $table)
    {
        $query = $table->getValueModel()->query();
        if (static::$system) {
            $query->withoutGlobalScope(CustomValueModelScope::class);
        }

        return $query;
    }

    /**
     * One row of a custom table by its id (null: none); as the system in the webhook ($system).
     *
     * @return \Exceedone\Exment\Model\CustomValue|null
     */
    protected function find(CustomTable $table, int $id)
    {
        if (!static::$system) {
            return $table->getValueModel($id);
        }

        return $this->query($table)->find($id);
    }

    protected function key(CustomTable $table, string $column): string
    {
        $col = CustomColumn::getEloquent($column, $table);

        return isset($col) ? $col->getQueryKey() : 'value->' . $column;
    }

    /** @return array<string, mixed> */
    protected function values($model): array
    {
        $value = $model->value;
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    public static function dt(?int $time): ?string
    {
        if ($time === null || $time <= 0) {
            return null;
        }

        return (new \DateTimeImmutable('@' . $time))->setTimezone(static::zone())->format('Y-m-d H:i:s');
    }

    public static function ts($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable(strval($value), static::zone()))->getTimestamp();
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected static function zone(): \DateTimeZone
    {
        return Schedule::zone(strval(config('app.timezone') ?: 'UTC'));
    }

    /** @return int[] */
    protected static function ids($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : explode(',', $value);
        }

        return array_values(array_filter(array_map('intval', (array) $value)));
    }

    /** @return string[] */
    protected static function lines($value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', strval($value)) ?: []), 'strlen'));
    }

    protected function token(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function plain($row): array
    {
        return (array) $row;
    }

    // ---- accounts ------------------------------------------------------

    public function account(int $id): ?array
    {
        $table = $this->table(Sns::T_ACCOUNT);
        $model = isset($table) ? $this->find($table, $id) : null;

        return isset($model) && $model->id ? $this->toAccount($model) : null;
    }

    public function accountByKey(string $key): ?array
    {
        $table = $this->table(Sns::T_ACCOUNT);
        if (!isset($table) || $key === '') {
            return null;
        }
        $model = $this->query($table)->where($this->key($table, 'webhook_key'), $key)->first();
        if (!isset($model)) {
            return null;
        }
        $account = $this->toAccount($model);

        return hash_equals(strval($account['webhook_key']), $key) ? $account : null;
    }

    public function accounts(): array
    {
        $table = $this->table(Sns::T_ACCOUNT);
        if (!isset($table)) {
            return [];
        }

        return $this->query($table)->orderBy('id')->limit(100)->get()->map(function ($m) {
            return $this->toAccount($m);
        })->all();
    }

    /** @return array<string, mixed> */
    protected function toAccount($model): array
    {
        $v = $this->values($model);

        // only shown (the screens, the dashboard): masked when encrypted
        $shown = EncryptedText::masked($this->table(Sns::T_ACCOUNT), $v);

        return [
            'id' => intval($model->id),
            'provider' => static::providerKey($v['provider'] ?? ''),
            'name' => strval($shown['name'] ?? ''),
            'basic_id' => strval($shown['basic_id'] ?? ''),
            'status' => strval($v['status'] ?? 'active') ?: 'active',
            'timezone' => strval($v['timezone'] ?? '') ?: 'Asia/Tokyo',
            'quiet_from' => strval($v['quiet_from'] ?? ''),
            'quiet_to' => strval($v['quiet_to'] ?? ''),
            'greeting_template' => intval($v['greeting_template'] ?? 0) ?: null,
            'optout_words' => static::lines($v['optout_words'] ?? ''),
            'optin_words' => static::lines($v['optin_words'] ?? ''),
            'webhook_key' => strval($v['webhook_key'] ?? ''),
            'verified_at' => static::ts($v['verified_at'] ?? null),
        ];
    }

    /** @param array<string, mixed> $values */
    public function updateAccount(int $id, array $values): void
    {
        $table = $this->table(Sns::T_ACCOUNT);
        $model = isset($table) ? $this->find($table, $id) : null;
        if (!isset($model) || !$model->id) {
            return;
        }
        $model->setValue($values);
        $model->save();
    }

    public function secrets(int $accountId): array
    {
        $row = DB::table('sns_account_secrets')->where('account_id', $accountId)->first();
        if (!isset($row)) {
            return ['client_id' => null, 'secret' => null, 'token' => null, 'token_mode' => 'stateless', 'secret_stored' => false];
        }

        return [
            'client_id' => is_null($row->client_id) ? null : strval($row->client_id),
            'secret' => Sns::decrypt($row->secret_enc),
            // kept, though maybe not readable (secret null): the keys of the site changed
            'secret_stored' => strval($row->secret_enc ?? '') !== '',
            'token' => Sns::decrypt($row->token_enc),
            'token_mode' => strval($row->token_mode) === 'long' ? 'long' : 'stateless',
        ];
    }

    // ---- webhook events ------------------------------------------------

    public function addWebhookEvent(array $row): ?int
    {
        $added = DB::table('sns_webhook_events')->insertOrIgnore([
            'event_id' => $row['event_id'],
            'provider' => strval($row['provider'] ?? '') ?: $this->providerOf(intval($row['account_id'])),
            'account_id' => $row['account_id'],
            'type' => $row['type'],
            'event_ts' => $row['event_ts'],
            'redelivery' => !empty($row['redelivery']),
            'state' => 'pending',
            'attempts' => 0,
            'body' => json_encode($row['body'], JSON_UNESCAPED_UNICODE),
            'created_at' => static::dt(intval($row['created_at'])),
        ]);
        if ($added < 1) {
            return null;
        }
        $id = DB::table('sns_webhook_events')->where('event_id', $row['event_id'])->value('id');

        return isset($id) ? intval($id) : null;
    }

    public function claimWebhookEvents(int $now, int $olderThan, int $limit, ?array $ids = null): array
    {
        $where = function ($q) use ($now, $olderThan) {
            $q->where(function ($q) use ($olderThan) {
                $q->where('state', 'pending')->where('created_at', '<=', static::dt($olderThan));
            })->orWhere(function ($q) use ($now) {
                $q->where('state', 'processing')->where('claimed_at', '<', static::dt($now - static::STALE));
            });
        };
        $query = DB::table('sns_webhook_events')->where($where);
        if ($ids !== null) {
            if (count($ids) === 0) {
                return [];
            }
            $query->whereIn('id', array_map('intval', $ids));
        }
        $candidates = $query->orderBy('id')->limit($limit)->pluck('id')->all();
        if (count($candidates) === 0) {
            return [];
        }
        $token = $this->token();
        DB::table('sns_webhook_events')->whereIn('id', $candidates)->where($where)->update([
            'state' => 'processing',
            'claim_token' => $token,
            'claimed_at' => static::dt($now),
            'attempts' => DB::raw('attempts + 1'),
        ]);

        return DB::table('sns_webhook_events')->where('claim_token', $token)->orderBy('id')->get()->map(function ($r) {
            $row = $this->plain($r);
            $row['body'] = json_decode(strval($row['body'] ?? ''), true);

            return $row;
        })->all();
    }

    public function finishWebhookEvent(int $id, string $state, ?string $error, int $now): void
    {
        DB::table('sns_webhook_events')->where('id', $id)->update([
            'state' => $state,
            'error' => $error,
            'claim_token' => null,
            'done_at' => $state === 'pending' ? null : static::dt($now),
        ]);
    }

    // ---- friends -------------------------------------------------------

    public function friend(int $id): ?array
    {
        $table = $this->table(Sns::T_FRIEND);
        $model = isset($table) ? $this->find($table, $id) : null;

        return isset($model) && $model->id ? $this->toFriend($model) : null;
    }

    public function friendByUser(int $accountId, string $userId): ?array
    {
        $table = $this->table(Sns::T_FRIEND);
        if (!isset($table)) {
            return null;
        }
        $models = $this->query($table)->where($this->key($table, 'user_id'), $userId)->limit(20)->get();
        foreach ($models as $model) {
            $friend = $this->toFriend($model);
            if ($friend['account_id'] === $accountId && $friend['user_id'] === $userId) {
                return $friend;
            }
        }

        return null;
    }

    public function saveFriend(array $friend): array
    {
        $table = $this->table(Sns::T_FRIEND);
        if (!isset($table)) {
            throw new \RuntimeException('sns_friend is missing: run the setup');
        }
        $model = !empty($friend['id']) ? $this->find($table, intval($friend['id'])) : $table->getValueModel();
        $model->setValue([
            'account' => intval($friend['account_id']),
            'provider' => $this->providerOf(intval($friend['account_id'])),
            'user_id' => strval($friend['user_id']),
            'display_name' => strval($friend['display_name'] ?? ''),
            'picture_url' => strval($friend['picture_url'] ?? '') ?: null,
            'language' => strval($friend['language'] ?? '') ?: null,
            'state' => strval($friend['state'] ?? 'friend'),
            'state_ts' => strval(intval($friend['state_ts'] ?? 0)),
            'first_followed_at' => static::dt($friend['first_followed_at'] ?? null),
            'followed_at' => static::dt($friend['followed_at'] ?? null),
            'blocked_at' => static::dt($friend['blocked_at'] ?? null),
            'tags' => array_map('strval', array_values(array_unique(array_map('intval', (array) ($friend['tags'] ?? []))))),
            'opted_out' => !empty($friend['opted_out']) ? '1' : '0',
            'is_tester' => !empty($friend['is_tester']) ? '1' : '0',
        ]);
        static::$saving = true;
        try {
            $model->save();
        } finally {
            static::$saving = false;
        }

        return $this->toFriend($model);
    }

    public function friendsAfter(int $accountId, int $afterId, int $limit): array
    {
        $table = $this->table(Sns::T_FRIEND);
        if (!isset($table)) {
            return [];
        }

        return $this->query($table)
            ->where($this->key($table, 'account'), strval($accountId))
            ->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get()
            ->map(function ($m) {
                return $this->toFriend($m);
            })->all();
    }

    /** @return array<string, mixed> */
    public function toFriend($model): array
    {
        $v = $this->values($model);

        return [
            'id' => intval($model->id),
            'account_id' => intval($v['account'] ?? 0),
            'provider' => static::providerKey($v['provider'] ?? ''),
            'user_id' => strval($v['user_id'] ?? ''),
            'display_name' => strval($v['display_name'] ?? ''),
            'picture_url' => strval($v['picture_url'] ?? ''),
            'language' => strval($v['language'] ?? ''),
            'state' => strval($v['state'] ?? 'friend') ?: 'friend',
            'state_ts' => intval($v['state_ts'] ?? 0),
            'first_followed_at' => static::ts($v['first_followed_at'] ?? null),
            'followed_at' => static::ts($v['followed_at'] ?? null),
            'blocked_at' => static::ts($v['blocked_at'] ?? null),
            'tags' => static::ids($v['tags'] ?? []),
            'opted_out' => boolval($v['opted_out'] ?? false),
            'is_tester' => boolval($v['is_tester'] ?? false),
        ];
    }

    // ---- templates, scenarios ------------------------------------------

    public function template(int $id): ?array
    {
        $table = $this->table(Sns::T_TEMPLATE);
        $model = isset($table) ? $this->find($table, $id) : null;
        if (!isset($model) || !$model->id) {
            return null;
        }
        $v = $this->values($model);

        return [
            'id' => intval($model->id),
            'name' => strval($v['name'] ?? ''),
            'kind' => strval($v['kind'] ?? 'text') ?: 'text',
            'text' => strval($v['text'] ?? ''),
            'image_url' => strval($v['image_url'] ?? ''),
            'preview_url' => strval($v['preview_url'] ?? ''),
            'title' => strval($v['title'] ?? ''),
            'buttons' => strval($v['buttons'] ?? ''),
            'alt_text' => strval($v['alt_text'] ?? ''),
        ];
    }

    public function scenarios(int $accountId): array
    {
        $table = $this->table(Sns::T_SCENARIO);
        if (!isset($table)) {
            return [];
        }

        return $this->query($table)->where($this->key($table, 'account'), strval($accountId))->orderBy('id')->limit(200)->get()
            ->map(function ($m) {
                return $this->toScenario($m);
            })->all();
    }

    public function scenario(int $id): ?array
    {
        $table = $this->table(Sns::T_SCENARIO);
        $model = isset($table) ? $this->find($table, $id) : null;

        return isset($model) && $model->id ? $this->toScenario($model) : null;
    }

    /** @return array<string, mixed> */
    protected function toScenario($model): array
    {
        $v = $this->values($model);

        return [
            'id' => intval($model->id),
            'account_id' => intval($v['account'] ?? 0),
            'name' => strval($v['name'] ?? ''),
            'trigger' => strval($v['trigger'] ?? 'manual'),
            'start_tag' => intval($v['start_tag'] ?? 0) ?: null,
            'stop_tags' => static::ids($v['stop_tags'] ?? []),
            'allow_reentry' => boolval($v['allow_reentry'] ?? false),
            'status' => strval($v['status'] ?? 'draft'),
        ];
    }

    public function steps(int $scenarioId): array
    {
        $table = $this->table(Sns::T_STEP);
        if (!isset($table)) {
            return [];
        }
        $steps = $this->query($table)->where('parent_id', $scenarioId)->where('parent_type', Sns::T_SCENARIO)->limit(100)->get()
            ->map(function ($m) use ($scenarioId) {
                $v = $this->values($m);

                return [
                    'id' => intval($m->id),
                    'scenario_id' => $scenarioId,
                    'order' => intval($v['step_order'] ?? 0),
                    'name' => strval($v['name'] ?? ''),
                    'wait_kind' => strval($v['wait_kind'] ?? 'minutes') ?: 'minutes',
                    'wait_minutes' => intval($v['wait_minutes'] ?? 0),
                    'wait_days' => intval($v['wait_days'] ?? 0),
                    'at_time' => strval($v['at_time'] ?? ''),
                    'require_tags' => static::ids($v['require_tags'] ?? []),
                    'exclude_tags' => static::ids($v['exclude_tags'] ?? []),
                    'templates' => static::ids($v['templates'] ?? []),
                    'add_tags' => static::ids($v['add_tags'] ?? []),
                    'remove_tags' => static::ids($v['remove_tags'] ?? []),
                ];
            })->all();
        usort($steps, function ($a, $b) {
            return [$a['order'], $a['id']] <=> [$b['order'], $b['id']];
        });

        return array_values(array_filter($steps, function ($s) {
            return $s['order'] > 0;
        }));
    }

    // ---- enrollments and deliveries ------------------------------------

    public function enrollments(int $friendId, ?int $scenarioId = null): array
    {
        $q = DB::table('sns_enrollments')->where('friend_id', $friendId);
        if ($scenarioId !== null) {
            $q->where('scenario_id', $scenarioId);
        }

        return $q->orderBy('id')->get()->map(function ($r) {
            return $this->enrollmentRow($r);
        })->all();
    }

    public function enrollment(int $id): ?array
    {
        $r = DB::table('sns_enrollments')->where('id', $id)->first();

        return isset($r) ? $this->enrollmentRow($r) : null;
    }

    /** @return array<string, mixed> */
    protected function enrollmentRow($r): array
    {
        $row = $this->plain($r);
        $row['started_at'] = static::ts($row['started_at'] ?? null);
        $row['updated_at'] = static::ts($row['updated_at'] ?? null);

        return $row;
    }

    public function addEnrollment(array $row): ?int
    {
        $added = DB::table('sns_enrollments')->insertOrIgnore([
            'friend_id' => $row['friend_id'],
            'scenario_id' => $row['scenario_id'],
            'account_id' => $row['account_id'],
            'round' => $row['round'],
            'state' => $row['state'] ?? 'active',
            'step_order' => intval($row['step_order'] ?? 0),
            'started_at' => static::dt(intval($row['started_at'])),
            'updated_at' => static::dt(intval($row['started_at'])),
        ]);
        if ($added < 1) {
            return null;
        }

        return intval(DB::table('sns_enrollments')->where('friend_id', $row['friend_id'])->where('scenario_id', $row['scenario_id'])->where('round', $row['round'])->value('id')) ?: null;
    }

    public function updateEnrollment(int $id, array $fields): void
    {
        if (array_key_exists('updated_at', $fields)) {
            $fields['updated_at'] = static::dt($fields['updated_at']);
        }
        DB::table('sns_enrollments')->where('id', $id)->update($fields);
    }

    public function addDelivery(array $row): ?int
    {
        $added = DB::table('sns_deliveries')->insertOrIgnore([
            'friend_id' => $row['friend_id'],
            'enrollment_id' => $row['enrollment_id'],
            'step_id' => $row['step_id'],
            'round' => $row['round'],
            'provider' => $this->providerOf(intval($row['account_id'])),
            'account_id' => $row['account_id'],
            'send_at' => static::dt(intval($row['send_at'])),
            'state' => $row['state'] ?? 'scheduled',
            'attempts' => 0,
            'retry_key' => $row['retry_key'],
        ]);
        if ($added < 1) {
            return null;
        }

        return intval(DB::table('sns_deliveries')->where('friend_id', $row['friend_id'])->where('step_id', $row['step_id'])->where('round', $row['round'])->value('id')) ?: null;
    }

    public function delivery(int $id): ?array
    {
        $r = DB::table('sns_deliveries')->where('id', $id)->first();

        return isset($r) ? $this->deliveryRow($r) : null;
    }

    /** @return array<string, mixed> */
    protected function deliveryRow($r): array
    {
        $row = $this->plain($r);
        foreach (['send_at', 'claimed_at', 'sent_at'] as $k) {
            $row[$k] = static::ts($row[$k] ?? null);
        }

        return $row;
    }

    public function claimDeliveries(int $now, int $limit): array
    {
        $where = function ($q) use ($now) {
            $q->where(function ($q) use ($now) {
                $q->where('state', 'scheduled')->where('send_at', '<=', static::dt($now));
            })->orWhere(function ($q) use ($now) {
                $q->where('state', 'sending')->where('claimed_at', '<', static::dt($now - static::STALE));
            });
        };
        $candidates = DB::table('sns_deliveries')->where($where)->orderBy('send_at')->orderBy('id')->limit($limit)->pluck('id')->all();
        if (count($candidates) === 0) {
            return [];
        }
        $token = $this->token();
        DB::table('sns_deliveries')->whereIn('id', $candidates)->where($where)->update([
            'state' => 'sending', 'claim_token' => $token, 'claimed_at' => static::dt($now),
        ]);

        return DB::table('sns_deliveries')->where('claim_token', $token)->orderBy('id')->get()->map(function ($r) {
            return $this->deliveryRow($r);
        })->all();
    }

    public function updateDelivery(int $id, array $fields): void
    {
        foreach (['send_at', 'sent_at', 'claimed_at'] as $k) {
            if (array_key_exists($k, $fields)) {
                $fields[$k] = static::dt($fields[$k]);
            }
        }
        if (isset($fields['state']) && $fields['state'] !== 'sending') {
            $fields['claim_token'] = null;
        }
        if (array_key_exists('error', $fields) && is_string($fields['error'])) {
            $fields['error'] = mb_substr($fields['error'], 0, 300);
        }
        DB::table('sns_deliveries')->where('id', $id)->update($fields);
    }

    public function cancelDeliveries(int $friendId, ?int $enrollmentId = null): int
    {
        $q = DB::table('sns_deliveries')->where('friend_id', $friendId)->whereIn('state', ['scheduled', 'sending']);
        if ($enrollmentId !== null) {
            $q->where('enrollment_id', $enrollmentId);
        }

        return $q->update(['state' => 'canceled', 'claim_token' => null]);
    }

    // ---- messages ------------------------------------------------------

    public function addMessage(array $row): int
    {
        $row += ['state' => 'queued', 'provider' => $this->providerOf(intval($row['account_id'] ?? 0))];

        return intval(DB::table('sns_messages')->insertGetId($this->messageFields($row)));
    }

    public function updateMessage(int $id, array $fields): void
    {
        DB::table('sns_messages')->where('id', $id)->update($this->messageFields($fields));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function messageFields(array $row): array
    {
        $allowed = ['provider', 'account_id', 'friend_id', 'direction', 'kind', 'source', 'source_id', 'summary', 'payload', 'recipients', 'state', 'attempts', 'next_at', 'http_status', 'error', 'retry_key', 'request_id', 'accepted_before', 'created_at', 'sent_at', 'claim_token', 'claimed_at'];
        $out = array_intersect_key($row, array_flip($allowed));
        foreach (['next_at', 'created_at', 'sent_at', 'claimed_at'] as $k) {
            if (array_key_exists($k, $out)) {
                $out[$k] = static::dt($out[$k]);
            }
        }
        if (array_key_exists('payload', $out)) {
            $out['payload'] = is_array($out['payload']) ? json_encode($out['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        }
        foreach (['summary' => 200, 'error' => 300] as $k => $max) {
            if (isset($out[$k])) {
                $out[$k] = mb_substr(strval($out[$k]), 0, $max);
            }
        }
        if (isset($out['state']) && $out['state'] !== 'sending') {
            $out['claim_token'] = null;
        }
        if (array_key_exists('accepted_before', $out)) {
            $out['accepted_before'] = !empty($out['accepted_before']);
        }

        return $out;
    }

    public function message(int $id): ?array
    {
        $r = DB::table('sns_messages')->where('id', $id)->first();

        return isset($r) ? $this->messageRow($r) : null;
    }

    /** @return array<string, mixed> */
    public function messageRow($r): array
    {
        $row = $this->plain($r);
        foreach (['next_at', 'created_at', 'sent_at', 'claimed_at'] as $k) {
            $row[$k] = static::ts($row[$k] ?? null);
        }
        $row['payload'] = isset($row['payload']) ? json_decode(strval($row['payload']), true) : null;

        return $row;
    }

    public function messagesOf(string $source, int $sourceId): array
    {
        return DB::table('sns_messages')->where('source', $source)->where('source_id', $sourceId)->where('direction', 'out')
            ->orderBy('id')->limit(1000)->get(['id', 'state', 'recipients', 'request_id', 'error'])->map(function ($r) {
                return $this->plain($r);
            })->all();
    }

    public function claimMessages(int $now, int $limit): array
    {
        $where = function ($q) use ($now) {
            $q->where(function ($q) use ($now) {
                $q->whereIn('state', ['queued', 'retry'])->where('next_at', '<=', static::dt($now));
            })->orWhere(function ($q) use ($now) {
                $q->where('state', 'sending')->where('claimed_at', '<', static::dt($now - static::STALE));
            });
        };
        $candidates = DB::table('sns_messages')->where('direction', 'out')->where($where)->orderBy('next_at')->orderBy('id')->limit($limit)->pluck('id')->all();
        if (count($candidates) === 0) {
            return [];
        }
        $token = $this->token();
        DB::table('sns_messages')->whereIn('id', $candidates)->where($where)->update([
            'state' => 'sending', 'claim_token' => $token, 'claimed_at' => static::dt($now),
        ]);

        return DB::table('sns_messages')->where('claim_token', $token)->orderBy('id')->get()->map(function ($r) {
            return $this->messageRow($r);
        })->all();
    }

    // ---- postbacks -----------------------------------------------------

    public function postback(string $code): ?array
    {
        $r = DB::table('sns_postbacks')->where('code', $code)->first();

        return isset($r) ? $this->plain($r) : null;
    }

    public function addPostback(array $row): void
    {
        $now = static::dt(time());
        DB::table('sns_postbacks')->insertOrIgnore([
            'code' => $row['code'],
            'account_id' => $row['account_id'],
            'template_id' => $row['template_id'] ?? null,
            'action' => $row['action'],
            'value' => $row['value'] ?? null,
            'label' => mb_substr(strval($row['label'] ?? ''), 0, 40),
            'count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function countPostback(string $code): void
    {
        DB::table('sns_postbacks')->where('code', $code)->update(['count' => DB::raw('count + 1'), 'updated_at' => static::dt(time())]);
    }

    // ---- broadcasts ----------------------------------------------------

    public function broadcast(int $id): ?array
    {
        $table = $this->table(Sns::T_BROADCAST);
        $model = isset($table) ? $this->find($table, $id) : null;

        return isset($model) && $model->id ? $this->toBroadcast($model) : null;
    }

    /** @return array<string, mixed> */
    public function toBroadcast($model): array
    {
        $v = $this->values($model);

        return [
            'id' => intval($model->id),
            'account_id' => intval($v['account'] ?? 0),
            'provider' => static::providerKey($v['provider'] ?? ''),
            'subject' => strval($v['subject'] ?? ''),
            'target' => strval($v['target'] ?? 'tags') ?: 'tags',
            'tags' => static::ids($v['tags'] ?? []),
            'exclude_tags' => static::ids($v['exclude_tags'] ?? []),
            'templates' => static::ids($v['templates'] ?? []),
            'send_at' => static::ts($v['send_at'] ?? null),
            'state' => strval($v['state'] ?? 'draft') ?: 'draft',
            'recipients' => intval($v['recipients'] ?? 0),
            'sent_count' => intval($v['sent_count'] ?? 0),
            'failed_count' => intval($v['failed_count'] ?? 0),
            'used' => intval($v['used'] ?? 0),
            'request_id' => strval($v['request_id'] ?? ''),
            'tested_at' => static::ts($v['tested_at'] ?? null),
            'tested_by' => strval($v['tested_by'] ?? ''),
            'tested_hash' => strval($v['tested_hash'] ?? ''),
            'error' => strval($v['error'] ?? ''),
        ];
    }

    public function updateBroadcast(int $id, array $fields): void
    {
        $table = $this->table(Sns::T_BROADCAST);
        $model = isset($table) ? $this->find($table, $id) : null;
        if (!isset($model) || !$model->id) {
            return;
        }
        foreach (['send_at', 'tested_at'] as $k) {
            if (array_key_exists($k, $fields)) {
                $fields[$k] = static::dt($fields[$k]);
            }
        }
        if (isset($fields['error'])) {
            $fields['error'] = mb_substr(strval($fields['error']), 0, 300);
        }
        $model->setValue($fields);
        $model->save();
    }

    public function dueBroadcasts(int $now): array
    {
        $table = $this->table(Sns::T_BROADCAST);
        if (!isset($table)) {
            return [];
        }

        return $this->query($table)->whereIn($this->key($table, 'state'), ['scheduled', 'sending'])->orderBy('id')->limit(50)->get()
            ->map(function ($m) {
                return $this->toBroadcast($m);
            })->filter(function ($b) use ($now) {
                return $b['state'] === 'sending' || ($b['send_at'] ?? PHP_INT_MAX) <= $now;
            })->values()->all();
    }

    // ---- quota and numbers ---------------------------------------------

    public function quota(int $accountId, string $month): ?array
    {
        $r = DB::table('sns_quota')->where('account_id', $accountId)->where('month', $month)->first();
        if (!isset($r)) {
            return null;
        }
        $row = $this->plain($r);
        $row['checked_at'] = static::ts($row['checked_at'] ?? null) ?? 0;

        return $row;
    }

    public function saveQuota(int $accountId, string $month, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(['limit_type', 'limit_value', 'used_provider', 'used_local', 'checked_at']));
        if (array_key_exists('checked_at', $fields)) {
            $fields['checked_at'] = static::dt(intval($fields['checked_at']));
        }
        DB::table('sns_quota')->updateOrInsert(['account_id' => $accountId, 'month' => $month], $fields + ['provider' => $this->providerOf($accountId)]);
    }

    public function bump(int $accountId, string $date, string $field, int $by = 1): void
    {
        if (!in_array($field, ['follows', 'unblocks', 'blocks', 'sent', 'failed', 'messages_in', 'postbacks'], true) || $by === 0) {
            return;
        }
        DB::table('sns_daily_stats')->insertOrIgnore(['account_id' => $accountId, 'provider' => $this->providerOf($accountId), 'date' => $date]);
        DB::table('sns_daily_stats')->where('account_id', $accountId)->where('date', $date)->update([$field => DB::raw($field . ' + ' . intval($by))]);
    }

    public function setFriends(int $accountId, string $date, int $count): void
    {
        DB::table('sns_daily_stats')->insertOrIgnore(['account_id' => $accountId, 'provider' => $this->providerOf($accountId), 'date' => $date]);
        DB::table('sns_daily_stats')->where('account_id', $accountId)->where('date', $date)->update(['friends' => $count]);
    }

    /** The friends of an account now (state friend). */
    public function countFriends(int $accountId, ?string $state = 'friend'): int
    {
        $table = $this->table(Sns::T_FRIEND);
        if (!isset($table)) {
            return 0;
        }
        $q = $this->query($table)->where($this->key($table, 'account'), strval($accountId));
        if ($state !== null) {
            $q->where($this->key($table, 'state'), $state);
        }

        return intval($q->count());
    }

    public function accountSummary(int $accountId, string $month): array
    {
        $sent = DB::table('sns_daily_stats')->where('account_id', $accountId)
            ->whereBetween('date', [$month . '-01', $month . '-31'])->sum('sent');
        $last = DB::table('sns_webhook_events')->where('account_id', $accountId)->max('created_at');

        return [
            'friends' => $this->countFriends($accountId),
            'sent_month' => intval($sent),
            'last_received' => static::ts($last),
        ];
    }

    // ---- the provider of an account --------------------------------------

    /**
     * The provider of an account, copied on the rows of the plugin's tables (sns_messages ...) so
     * that a list of one SNS needs no join. An account not found: the default.
     */
    public function providerOf(int $accountId): string
    {
        if (!array_key_exists($accountId, $this->providers)) {
            $account = $accountId > 0 ? $this->account($accountId) : null;
            $this->providers[$accountId] = isset($account) ? strval($account['provider']) : Providers::DEFAULT;
        }

        return $this->providers[$accountId];
    }

    /** A stored value of the column "provider" as a key (empty or unknown: the default). */
    public static function providerKey($value): string
    {
        $key = strval($value);

        return Providers::known($key) ? $key : Providers::DEFAULT;
    }
}
