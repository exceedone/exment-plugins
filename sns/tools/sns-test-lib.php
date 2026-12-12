<?php
// What the tests of ExmentSns share (plain PHP, no Exment, no database, no network):
// - the plugin's classes that do not need Laravel
// - MemoryStore: the Store of the plugin in memory, with the same unique keys as the migration
//   (webhookEventId; friend+scenario+round; friend+step+round; the postback code) and the same
//   "taken by one caller only" rule for the claims
// - FakeLine: a fake LINE API (Transport): answers scripted per path, every request recorded;
//   nothing is ever sent to LINE
// - Env: a Context with the providers (LINE against FakeLine), a fixed clock, a log kept in memory
//   and the gate of sending

namespace SnsTest;

use App\Plugins\ExmentSns\Context;
use App\Plugins\ExmentSns\Providers\Line\LineApi;
use App\Plugins\ExmentSns\Providers\Providers;
use App\Plugins\ExmentSns\Store;
use App\Plugins\ExmentSns\TokenCache;
use App\Plugins\ExmentSns\Transport;

$base = dirname(__DIR__) . '/ExmentSns/';
foreach (['Lang', 'Transport', 'TokenCache', 'Store', 'Providers/Provider', 'Providers/ComingSoon', 'Providers/Providers', 'Providers/Line/Signature', 'Providers/Line/LineApi', 'Providers/Line/LineEvents', 'Providers/Line/LineProvider', 'Context', 'Schedule', 'Templates', 'Quota', 'Sender', 'Steps', 'Webhook', 'Events', 'Broadcasts', 'Accounts'] as $class) {
    require_once $base . $class . '.php';
}

class MemoryStore implements Store
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public $t = [
        'accounts' => [], 'secrets' => [], 'events' => [], 'friends' => [], 'templates' => [], 'scenarios' => [], 'steps' => [],
        'enrollments' => [], 'deliveries' => [], 'messages' => [], 'postbacks' => [], 'broadcasts' => [], 'quota' => [], 'stats' => [],
    ];

    /** @var int */
    protected $seq = 0;

    /** @var int */
    public $claims = 0;

    public function id(): int
    {
        return ++$this->seq;
    }

    // ---- setting up a test -------------------------------------------

    public function putAccount(array $c): array
    {
        $c += ['id' => $this->id(), 'provider' => 'line', 'name' => 'Test', 'basic_id' => '@test', 'status' => 'active', 'timezone' => 'Asia/Tokyo', 'quiet_from' => '', 'quiet_to' => '',
            'greeting_template' => null, 'optout_words' => ['配信停止', 'stop'], 'optin_words' => ['配信再開', 'start'], 'webhook_key' => 'k' . str_repeat('a', 23), 'verified_at' => null];
        $this->t['accounts'][$c['id']] = $c;

        return $c;
    }

    public function putSecrets(int $accountId, array $s): void
    {
        $this->t['secrets'][$accountId] = $s + ['client_id' => null, 'secret' => null, 'token' => null, 'token_mode' => 'stateless'];
    }

    public function putTemplate(array $t): array
    {
        $t += ['id' => $this->id(), 'name' => 'T', 'kind' => 'text', 'text' => 'Hello {name}', 'image_url' => '', 'preview_url' => '', 'title' => '', 'buttons' => '', 'alt_text' => ''];
        $this->t['templates'][$t['id']] = $t;

        return $t;
    }

    public function putScenario(array $s): array
    {
        $s += ['id' => $this->id(), 'name' => 'S', 'trigger' => 'follow', 'start_tag' => null, 'stop_tags' => [], 'allow_reentry' => false, 'status' => 'active'];
        $this->t['scenarios'][$s['id']] = $s;

        return $s;
    }

    public function putStep(array $s): array
    {
        $s += ['id' => $this->id(), 'name' => '', 'order' => 1, 'wait_kind' => 'minutes', 'wait_minutes' => 0, 'wait_days' => 0, 'at_time' => '',
            'require_tags' => [], 'exclude_tags' => [], 'templates' => [], 'add_tags' => [], 'remove_tags' => []];
        $this->t['steps'][$s['id']] = $s;

        return $s;
    }

    public function putFriend(array $f): array
    {
        $f += ['user_id' => 'U' . str_pad(dechex($this->seq + 1), 32, '0', STR_PAD_LEFT), 'display_name' => 'Taro', 'picture_url' => '', 'language' => 'ja', 'state' => 'friend',
            'state_ts' => 0, 'first_followed_at' => null, 'followed_at' => null, 'blocked_at' => null, 'tags' => [], 'opted_out' => false, 'is_tester' => false];

        return $this->saveFriend($f);
    }

    public function putBroadcast(array $b): array
    {
        $b += ['id' => $this->id(), 'subject' => 'B', 'target' => 'tags', 'tags' => [], 'exclude_tags' => [], 'templates' => [], 'send_at' => null, 'state' => 'draft',
            'recipients' => 0, 'sent_count' => 0, 'failed_count' => 0, 'used' => 0, 'request_id' => '', 'tested_at' => null, 'tested_by' => '', 'tested_hash' => '', 'error' => ''];
        $this->t['broadcasts'][$b['id']] = $b;

        return $b;
    }

    // ---- Store ---------------------------------------------------------

    public function account(int $id): ?array
    {
        return $this->t['accounts'][$id] ?? null;
    }

    public function accountByKey(string $key): ?array
    {
        foreach ($this->t['accounts'] as $c) {
            if ($c['webhook_key'] === $key) {
                return $c;
            }
        }

        return null;
    }

    public function accounts(): array
    {
        return array_values($this->t['accounts']);
    }

    public function secrets(int $accountId): array
    {
        return $this->t['secrets'][$accountId] ?? ['client_id' => null, 'secret' => null, 'token' => null, 'token_mode' => 'stateless'];
    }

    public function accountSummary(int $accountId, string $month): array
    {
        $friends = 0;
        foreach ($this->t['friends'] as $f) {
            if (intval($f['account_id']) === $accountId && ($f['state'] ?? '') === 'friend') {
                $friends++;
            }
        }
        $sent = 0;
        foreach ($this->t['stats'] as $key => $row) {
            [$id, $date] = explode('|', (string) $key, 2);
            if (intval($id) === $accountId && strpos($date, $month . '-') === 0) {
                $sent += intval($row['sent'] ?? 0);
            }
        }
        $last = null;
        foreach ($this->t['events'] as $e) {
            if (intval($e['account_id']) === $accountId && ($last === null || intval($e['created_at']) > $last)) {
                $last = intval($e['created_at']);
            }
        }

        return ['friends' => $friends, 'sent_month' => $sent, 'last_received' => $last];
    }

    public function addWebhookEvent(array $row): ?int
    {
        foreach ($this->t['events'] as $e) {
            if ($e['event_id'] === $row['event_id']) {
                return null;
            }
        }
        $row['id'] = $this->id();
        $row += ['claimed_at' => null, 'error' => null];
        $this->t['events'][$row['id']] = $row;

        return $row['id'];
    }

    public function claimWebhookEvents(int $now, int $olderThan, int $limit, ?array $ids = null): array
    {
        $out = [];
        foreach ($this->t['events'] as $id => $e) {
            if ($ids !== null && !in_array($id, $ids, true)) {
                continue;
            }
            $due = ($e['state'] === 'pending' && $e['created_at'] <= $olderThan) || ($e['state'] === 'processing' && $e['claimed_at'] < $now - 600);
            if ($due && count($out) < $limit) {
                $this->t['events'][$id]['state'] = 'processing';
                $this->t['events'][$id]['claimed_at'] = $now;
                $this->t['events'][$id]['attempts']++;
                $out[] = $this->t['events'][$id];
            }
        }

        return $out;
    }

    public function finishWebhookEvent(int $id, string $state, ?string $error, int $now): void
    {
        $this->t['events'][$id]['state'] = $state;
        $this->t['events'][$id]['error'] = $error;
    }

    public function friend(int $id): ?array
    {
        return $this->t['friends'][$id] ?? null;
    }

    public function friendByUser(int $accountId, string $userId): ?array
    {
        foreach ($this->t['friends'] as $f) {
            if ($f['account_id'] === $accountId && $f['user_id'] === $userId) {
                return $f;
            }
        }

        return null;
    }

    public function saveFriend(array $friend): array
    {
        if (empty($friend['id'])) {
            $friend['id'] = $this->id();
        }
        $friend['tags'] = array_values(array_unique(array_map('intval', (array) ($friend['tags'] ?? []))));
        $this->t['friends'][$friend['id']] = $friend;

        return $friend;
    }

    public function friendsAfter(int $accountId, int $afterId, int $limit): array
    {
        $out = [];
        ksort($this->t['friends']);
        foreach ($this->t['friends'] as $id => $f) {
            if ($id > $afterId && $f['account_id'] === $accountId && count($out) < $limit) {
                $out[] = $f;
            }
        }

        return $out;
    }

    public function template(int $id): ?array
    {
        return $this->t['templates'][$id] ?? null;
    }

    public function scenarios(int $accountId): array
    {
        return array_values(array_filter($this->t['scenarios'], function ($s) use ($accountId) {
            return $s['account_id'] === $accountId;
        }));
    }

    public function scenario(int $id): ?array
    {
        return $this->t['scenarios'][$id] ?? null;
    }

    public function steps(int $scenarioId): array
    {
        $steps = array_values(array_filter($this->t['steps'], function ($s) use ($scenarioId) {
            return $s['scenario_id'] === $scenarioId;
        }));
        usort($steps, function ($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        return $steps;
    }

    public function enrollments(int $friendId, ?int $scenarioId = null): array
    {
        return array_values(array_filter($this->t['enrollments'], function ($e) use ($friendId, $scenarioId) {
            return $e['friend_id'] === $friendId && ($scenarioId === null || $e['scenario_id'] === $scenarioId);
        }));
    }

    public function enrollment(int $id): ?array
    {
        return $this->t['enrollments'][$id] ?? null;
    }

    public function addEnrollment(array $row): ?int
    {
        foreach ($this->t['enrollments'] as $e) {
            if ($e['friend_id'] === $row['friend_id'] && $e['scenario_id'] === $row['scenario_id'] && $e['round'] === $row['round']) {
                return null;
            }
        }
        $row['id'] = $this->id();
        $this->t['enrollments'][$row['id']] = $row;

        return $row['id'];
    }

    public function updateEnrollment(int $id, array $fields): void
    {
        $this->t['enrollments'][$id] = $fields + $this->t['enrollments'][$id];
    }

    public function addDelivery(array $row): ?int
    {
        foreach ($this->t['deliveries'] as $d) {
            if ($d['friend_id'] === $row['friend_id'] && $d['step_id'] === $row['step_id'] && $d['round'] === $row['round']) {
                return null;
            }
        }
        $row['id'] = $this->id();
        $row += ['claimed_at' => null, 'message_id' => null, 'error' => null, 'sent_at' => null];
        $this->t['deliveries'][$row['id']] = $row;

        return $row['id'];
    }

    public function delivery(int $id): ?array
    {
        return $this->t['deliveries'][$id] ?? null;
    }

    public function claimDeliveries(int $now, int $limit): array
    {
        $out = [];
        foreach ($this->t['deliveries'] as $id => $d) {
            $due = ($d['state'] === 'scheduled' && $d['send_at'] <= $now) || ($d['state'] === 'sending' && $d['claimed_at'] < $now - 600);
            if ($due && count($out) < $limit) {
                $this->t['deliveries'][$id]['state'] = 'sending';
                $this->t['deliveries'][$id]['claimed_at'] = $now;
                $this->claims++;
                $out[] = $this->t['deliveries'][$id];
            }
        }

        return $out;
    }

    public function updateDelivery(int $id, array $fields): void
    {
        $this->t['deliveries'][$id] = $fields + $this->t['deliveries'][$id];
    }

    public function cancelDeliveries(int $friendId, ?int $enrollmentId = null): int
    {
        $n = 0;
        foreach ($this->t['deliveries'] as $id => $d) {
            if ($d['friend_id'] === $friendId && in_array($d['state'], ['scheduled', 'sending'], true) && ($enrollmentId === null || $d['enrollment_id'] === $enrollmentId)) {
                $this->t['deliveries'][$id]['state'] = 'canceled';
                $n++;
            }
        }

        return $n;
    }

    public function addMessage(array $row): int
    {
        $row['id'] = $this->id();
        $row += ['state' => 'queued', 'attempts' => 0, 'next_at' => null, 'http_status' => null, 'error' => null, 'retry_key' => null, 'request_id' => null, 'accepted_before' => false, 'sent_at' => null, 'payload' => null, 'friend_id' => null, 'source_id' => null];
        $this->t['messages'][$row['id']] = $row;

        return $row['id'];
    }

    public function updateMessage(int $id, array $fields): void
    {
        $this->t['messages'][$id] = $fields + $this->t['messages'][$id];
    }

    public function message(int $id): ?array
    {
        return $this->t['messages'][$id] ?? null;
    }

    public function messagesOf(string $source, int $sourceId): array
    {
        return array_values(array_filter($this->t['messages'], function ($m) use ($source, $sourceId) {
            return $m['source'] === $source && intval($m['source_id']) === $sourceId && $m['direction'] === 'out';
        }));
    }

    public function claimMessages(int $now, int $limit): array
    {
        $out = [];
        foreach ($this->t['messages'] as $id => $m) {
            $due = $m['direction'] === 'out' && in_array($m['state'], ['queued', 'retry'], true) && $m['next_at'] !== null && $m['next_at'] <= $now;
            if ($due && count($out) < $limit) {
                $this->t['messages'][$id]['state'] = 'sending';
                $out[] = $this->t['messages'][$id];
            }
        }

        return $out;
    }

    public function postback(string $code): ?array
    {
        return $this->t['postbacks'][$code] ?? null;
    }

    public function addPostback(array $row): void
    {
        if (!isset($this->t['postbacks'][$row['code']])) {
            $this->t['postbacks'][$row['code']] = $row + ['count' => 0];
        }
    }

    public function countPostback(string $code): void
    {
        $this->t['postbacks'][$code]['count']++;
    }

    public function broadcast(int $id): ?array
    {
        return $this->t['broadcasts'][$id] ?? null;
    }

    public function updateBroadcast(int $id, array $fields): void
    {
        $this->t['broadcasts'][$id] = $fields + $this->t['broadcasts'][$id];
    }

    public function dueBroadcasts(int $now): array
    {
        return array_values(array_filter($this->t['broadcasts'], function ($b) use ($now) {
            return $b['state'] === 'sending' || ($b['state'] === 'scheduled' && intval($b['send_at']) <= $now);
        }));
    }

    public function quota(int $accountId, string $month): ?array
    {
        return $this->t['quota'][$accountId . '|' . $month] ?? null;
    }

    public function saveQuota(int $accountId, string $month, array $fields): void
    {
        $this->t['quota'][$accountId . '|' . $month] = $fields + ($this->t['quota'][$accountId . '|' . $month] ?? []);
    }

    public function bump(int $accountId, string $date, string $field, int $by = 1): void
    {
        $key = $accountId . '|' . $date;
        $this->t['stats'][$key][$field] = ($this->t['stats'][$key][$field] ?? 0) + $by;
    }
}

class FakeLine implements Transport
{
    /** @var array<int, array{method: string, path: string, headers: array<string, string>, body: ?string}> */
    public $requests = [];

    /** @var array<string, array<int, array{status: int, headers?: array<string, string>, body?: mixed}>> answers per path, in order (the last one repeats) */
    public $script = [];

    /** @var int */
    public $tokens = 0;

    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (strpos($url, 'https://api.line.test/') !== 0) {
            throw new \RuntimeException('a test tried to call ' . $url);
        }
        $this->requests[] = ['method' => $method, 'path' => $path, 'headers' => $headers, 'body' => $body];
        $answers = $this->script[$path] ?? null;
        if ($answers === null) {
            $answers = [$this->defaultAnswer($path)];
        }
        $answer = count($answers) > 1 ? array_shift($this->script[$path]) : $answers[0];
        $out = $answer['body'] ?? [];

        return ['status' => $answer['status'], 'headers' => array_change_key_case($answer['headers'] ?? ['x-line-request-id' => 'req-' . count($this->requests)], CASE_LOWER), 'body' => is_string($out) ? $out : json_encode($out)];
    }

    protected function defaultAnswer(string $path): array
    {
        if ($path === '/oauth2/v3/token') {
            $this->tokens++;

            return ['status' => 200, 'body' => ['access_token' => 'STATELESS-TOKEN-' . $this->tokens . '-SECRETVALUE', 'expires_in' => 900, 'token_type' => 'Bearer']];
        }
        if ($path === '/v2/bot/message/quota') {
            return ['status' => 200, 'body' => ['type' => 'none']];
        }
        if ($path === '/v2/bot/message/quota/consumption') {
            return ['status' => 200, 'body' => ['totalUsage' => 0]];
        }
        if (strpos($path, '/v2/bot/profile/') === 0) {
            return ['status' => 200, 'body' => ['displayName' => 'Hanako', 'pictureUrl' => 'https://profile.line.test/p.png', 'language' => 'ja']];
        }
        if ($path === '/v2/bot/info') {
            return ['status' => 200, 'body' => ['displayName' => 'Test bot', 'basicId' => '@test']];
        }

        return ['status' => 200, 'body' => []];
    }

    /** @return array<int, array<string, mixed>> */
    public function sends(string $kind): array
    {
        return array_values(array_filter($this->requests, function ($r) use ($kind) {
            return $r['path'] === '/v2/bot/message/' . $kind;
        }));
    }
}

class ArrayCache implements TokenCache
{
    /** @var array<string, string> */
    public $values = [];

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function put(string $key, string $value, int $seconds): void
    {
        $this->values[$key] = $value;
    }

    public function forget(string $key): void
    {
        unset($this->values[$key]);
    }
}

class Env
{
    /** @var MemoryStore */
    public $store;
    /** @var FakeLine */
    public $line;
    /** @var Context */
    public $ctx;
    /** @var int */
    public $now;
    /** @var string|null */
    public $gate = null;
    /** @var string[] */
    public $log = [];
    /** @var array<string, mixed> */
    public $account;

    public function __construct(int $now = 1767225600)
    {
        // 2026-01-01 00:00 UTC (09:00 in Tokyo)
        $this->now = $now;
        $this->store = new MemoryStore();
        $this->line = new FakeLine();
        $this->ctx = new Context($this->store, Providers::make(new LineApi($this->line, 'https://api.line.test')), new ArrayCache(), function () {
            return $this->now;
        }, function () {
            return $this->gate;
        }, function (string $level, string $message) {
            $this->log[] = $level . ': ' . $message;
        });
        $this->account = $this->store->putAccount([]);
        $this->store->putSecrets($this->account['id'], ['client_id' => '1234567890', 'secret' => str_repeat('c0ffee', 5) . 'ab', 'token_mode' => 'stateless']);
    }
}

/** @var int */
$GLOBALS['sns_bad'] = 0;
/** @var int */
$GLOBALS['sns_ok'] = 0;

function check(string $name, bool $ok, $extra = null): void
{
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . var_export($extra, true)) . "\n";
    $GLOBALS[$ok ? 'sns_ok' : 'sns_bad']++;
}

function done(): void
{
    $bad = $GLOBALS['sns_bad'];
    echo "\n" . ($bad === 0 ? 'all passed (' . $GLOBALS['sns_ok'] . ')' : $bad . ' failed, ' . $GLOBALS['sns_ok'] . ' passed') . "\n";
    exit($bad === 0 ? 0 : 1);
}
