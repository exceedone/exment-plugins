<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\Providers;
use Illuminate\Support\Facades\DB;

/**
 * The screens of the plugin (PluginPage hands each route here). The top screen is the list of
 * the accounts; the friends, broadcasts and logs can be narrowed to one account (?account=).
 *
 * Who: the screens are for system administrators and the three role groups of the setup; the
 * accounts and their secrets and the setup for SNS admins; sending for SNS admins and senders.
 * The tables themselves (tags, templates, scenarios and steps, broadcasts) are edited on Exment's
 * own data screens, linked from here.
 */
class Pages
{
    /** @return mixed a response when the screen may not be shown, else null */
    protected function guard(bool $admin = false, bool $needsSetup = true)
    {
        if (!Sns::coreReady()) {
            return $this->denied(Lang::t('setup.needs_74'), 404);
        }
        if (!Feature::on(Feature::APP)) {
            return $this->denied(Lang::t('denied.off'), 404);
        }
        if ($admin ? !Sns::isAdmin() : !Sns::canUse()) {
            return $this->denied(Lang::t('denied.role'), 403);
        }
        if ($needsSetup && !Sns::isInstalled()) {
            return redirect(Sns::url('setup'));
        }
        if ($needsSetup) {
            Schema::ensureCurrent();
        }

        return null;
    }

    protected function denied(string $message, int $status)
    {
        return response(view(Sns::view('denied'), ['message' => $message])->render(), $status);
    }

    /** @param array<string, mixed> $data */
    protected function page(string $view, array $data, string $tab)
    {
        return view(Sns::view($view), $data + [
            'tab' => $tab,
            'flash' => session()->get('sns_flash'),
            'flashError' => session()->get('sns_flash_error'),
            'isAdmin' => Sns::isAdmin(),
            'canSend' => Sns::canSend(),
            'sendOn' => Feature::on(Feature::SEND),
            'webhookOn' => Feature::on(Feature::WEBHOOK),
            'featureUrl' => Feature::manageUrl(),
        ]);
    }

    protected function back(string $path, ?string $ok, ?string $error = null)
    {
        if ($ok !== null) {
            session()->flash('sns_flash', $ok);
        }
        if ($error !== null) {
            session()->flash('sns_flash_error', $error);
        }

        return redirect(Sns::url($path));
    }

    protected function ctx(): Context
    {
        return Sns::context();
    }

    /** @return array<int, string> id => name */
    protected function names(string $table, int $limit = 500): array
    {
        $t = Sns::table($table);
        if (!isset($t)) {
            return [];
        }
        $out = [];
        foreach ($t->getValueModel()->query()->orderBy('id')->limit($limit)->get() as $m) {
            $v = EncryptedText::of($m);
            $out[intval($m->id)] = strval($v['name'] ?? $v['subject'] ?? ('#' . $m->id));
        }

        return $out;
    }

    /** A reason (a word of the plugin, or the SNS's message) for a person. */
    public static function reason(?string $error): string
    {
        $error = strval($error);
        if ($error === '') {
            return '';
        }
        $key = 'reason.' . preg_replace('/[^a-z_]/', '', strtok($error, ':') ?: '');
        $word = Lang::has($key) ? Lang::t($key) : null;

        return $word !== null && $word !== $key ? $word : $error;
    }

    // ---- home: the accounts ---------------------------------------------

    /**
     * The top screen: the accounts (provider, name, state, friends, sent this month, the last
     * event received), each linked to its screen, and the SNS coming soon.
     */
    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $rows = [];
        foreach (Accounts::listing($ctx) as $row) {
            $account = $row['account'];
            $rows[] = $row + [
                'secrets' => Accounts::status(intval($account['id'])),
                'webhook' => $account['webhook_key'] !== '' ? Sns::webhookUrl(strval($account['provider']), $account['webhook_key']) : null,
            ];
        }

        return $this->page('index', [
            'rows' => $rows,
            'totals' => Accounts::totals($rows),
            'providers' => Providers::listing(),
            'createUrl' => Sns::dataUrl(Sns::T_ACCOUNT, null, 'create'),
        ], 'home');
    }

    // ---- the dashboard -----------------------------------------------------

    /** The numbers of all the accounts together, then of each (?account=: one account only). */
    public function dashboard()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $only = intval(request()->get('account'));
        $accounts = [];
        foreach ($ctx->store->accounts() as $account) {
            if ($only > 0 && intval($account['id']) !== $only) {
                continue;
            }
            $accounts[] = ['account' => $account, 'stats' => Stats::account($ctx, $account, 30), 'secrets' => Accounts::status(intval($account['id']))];
        }

        return $this->page('dashboard', [
            'accounts' => $accounts,
            'total' => $only > 0 ? null : Stats::total(array_column($accounts, 'stats')),
            'only' => $only,
            'names' => $this->names(Sns::T_ACCOUNT),
        ], 'dashboard');
    }

    // ---- setup -----------------------------------------------------------

    public function setup()
    {
        if ($r = $this->guard(true, false)) {
            return $r;
        }

        return $this->page('setup', [
            'installed' => Sns::isInstalled(),
            'state' => Sns::state(),
            'needsUpgrade' => Schema::needsUpgrade(),
            'steps' => (array) session()->get('sns_steps', []),
        ], 'setup');
    }

    public function postSetup()
    {
        if ($r = $this->guard(true, false)) {
            return $r;
        }
        $result = Schema::install();
        session()->flash('sns_steps', $result['steps']);

        return $this->back('setup', $result['ok'] ? $result['message'] : null, $result['ok'] ? null : $result['message']);
    }

    // ---- one account -------------------------------------------------------

    public function account($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $account = $ctx->store->account(intval($id));
        if (!isset($account)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $provider = $ctx->provider(strval($account['provider']));

        return $this->page('account', [
            'account' => $account,
            'provider' => $provider,
            'secrets' => Accounts::status(intval($account['id'])),
            'webhook' => $account['webhook_key'] !== '' && $provider->available() ? Sns::webhookUrl($provider->key(), $account['webhook_key']) : null,
            'editUrl' => Sns::dataUrl(Sns::T_ACCOUNT, intval($account['id']), 'edit'),
            'test' => session()->get('sns_test'),
        ], 'home');
    }

    public function postAccountSecrets($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $ctx = $this->ctx();
        $account = $ctx->store->account(intval($id));
        if (!isset($account)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $user = \Exment::user();
        $fields = $ctx->provider(strval($account['provider']))->secretFields();
        $result = Accounts::save($ctx, intval($account['id']), request()->only($fields), isset($user) ? intval($user->getUserId()) : null);
        if ($result['ok']) {
            \Log::info('ExmentSns: the secrets of account ' . intval($account['id']) . ' were changed by user ' . (isset($user) ? intval($user->getUserId()) : 0));

            return $this->back('account/' . intval($account['id']), Lang::t('account.saved'));
        }

        return $this->back('account/' . intval($account['id']), null, implode(' ', array_map(function ($k) {
            return Lang::t($k);
        }, $result['errors'])));
    }

    public function postAccountTest($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $account = $this->ctx()->store->account(intval($id));
        if (!isset($account)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $result = Accounts::test($this->ctx(), intval($account['id']));
        session()->flash('sns_test', $result);

        return $this->back('account/' . intval($account['id']), $result['ok'] ? Lang::t('account.test_ok', ['bot' => $result['bot']]) : null, $result['ok'] ? null : Lang::t('account.test_failed', ['reason' => static::reason($result['error'])]));
    }

    public function postAccountKey($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $store = $this->ctx()->store;
        $account = $store->account(intval($id));
        if (!isset($account) || !$store instanceof DbStore) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $store->updateAccount(intval($account['id']), ['webhook_key' => Schema::newKey()]);

        return $this->back('account/' . intval($account['id']), Lang::t('account.key_changed'));
    }

    // ---- friends -----------------------------------------------------------

    public function friends()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $table = Sns::table(Sns::T_FRIEND);
        $store = $this->ctx()->store;
        $request = request();
        $accountId = intval($request->get('account'));
        $tagId = intval($request->get('tag'));
        $state = strval($request->get('state', ''));
        $q = trim(strval($request->get('q', '')));
        $query = $table->getValueModel()->query();
        $key = function (string $c) use ($table) {
            $col = \Exceedone\Exment\Model\CustomColumn::getEloquent($c, $table);

            return isset($col) ? $col->getQueryKey() : 'value->' . $c;
        };
        if ($accountId > 0) {
            $query->where($key('account'), strval($accountId));
        }
        if (in_array($state, ['friend', 'blocked'], true)) {
            $query->where($key('state'), $state);
        }
        if ($q !== '') {
            $query->where($key('display_name'), 'like', '%' . addcslashes($q, '%_\\') . '%');
        }
        $page = max(1, intval($request->get('page', 1)));
        $rows = [];
        $more = false;
        // the tag is looked at here (a list of tags in each friend): pages of 50 friends that have it
        $offset = ($page - 1) * 50;
        $seen = 0;
        foreach ($query->orderByDesc('id')->limit(2000)->get() as $m) {
            $friend = $store instanceof DbStore ? $store->toFriend($m) : [];
            if ($tagId > 0 && !in_array($tagId, $friend['tags'] ?? [], true)) {
                continue;
            }
            if ($seen++ < $offset) {
                continue;
            }
            if (count($rows) >= 50) {
                $more = true;
                break;
            }
            $rows[] = EncryptedText::masked($table, $friend);
        }

        return $this->page('friends', [
            'rows' => $rows,
            'more' => $more,
            'page' => $page,
            'tags' => $this->names(Sns::T_TAG),
            'accounts' => $this->names(Sns::T_ACCOUNT),
            'filter' => ['account' => $accountId, 'tag' => $tagId, 'state' => $state, 'q' => $q],
        ], 'friends');
    }

    public function friend($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $store = $this->ctx()->store;
        $friend = $store->friend(intval($id));
        if (!isset($friend)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $messages = DB::table('sns_messages')->where('friend_id', $friend['id'])->orderByDesc('id')->limit(30)->get()->map(function ($r) use ($store) {
            return $store instanceof DbStore ? $store->messageRow($r) : (array) $r;
        })->all();
        $scenarios = $this->names(Sns::T_SCENARIO);

        return $this->page('friend', [
            'friend' => EncryptedText::masked(Sns::table(Sns::T_FRIEND), $friend),
            'account' => $store->account(intval($friend['account_id'])),
            'tags' => $this->names(Sns::T_TAG),
            'templates' => $this->names(Sns::T_TEMPLATE),
            'enrollments' => $store->enrollments(intval($friend['id'])),
            'scenarios' => $scenarios,
            'messages' => $messages,
            'editUrl' => Sns::dataUrl(Sns::T_FRIEND, intval($friend['id']), 'edit'),
        ], 'friends');
    }

    public function postFriendSend($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (!Sns::canSend()) {
            return $this->denied(Lang::t('denied.role'), 403);
        }
        if (!Feature::on(Feature::SEND)) {
            return $this->denied(Lang::t('denied.send_off'), 404);
        }
        $ctx = $this->ctx();
        $friend = $ctx->store->friend(intval($id));
        if (!isset($friend)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $template = intval(request()->get('template'));
        $text = trim(strval(request()->get('text', '')));
        if ($template > 0) {
            $built = Templates::build($ctx->store, intval($friend['account_id']), [$template], $friend);
            $messages = $built['messages'];
        } else {
            $messages = $text !== '' ? [['type' => 'text', 'text' => mb_substr($text, 0, 5000)]] : [];
        }
        if (count($messages) === 0) {
            return $this->back('friend/' . $friend['id'], null, Lang::t('reason.no_message'));
        }
        $result = Sender::push($ctx, $friend, $messages, 'manual');

        return $this->back('friend/' . $friend['id'], $result['ok'] ? Lang::t('friend.sent') : null, $result['ok'] ? null : Lang::t('friend.not_sent', ['reason' => static::reason($result['error'])]));
    }

    public function postFriendOptOut($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $friend = $ctx->store->friend(intval($id));
        if (!isset($friend)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $friend['opted_out'] = !empty(request()->get('opted_out'));
        $friend = $ctx->store->saveFriend($friend);
        if ($friend['opted_out']) {
            Steps::stopFriend($ctx, $friend);
        }

        return $this->back('friend/' . $friend['id'], Lang::t($friend['opted_out'] ? 'friend.opted_out_on' : 'friend.opted_out_off'));
    }

    // ---- broadcasts ----------------------------------------------------

    public function broadcasts()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $table = Sns::table(Sns::T_BROADCAST);
        $store = $this->ctx()->store;
        $rows = [];
        foreach ($table->getValueModel()->query()->orderByDesc('id')->limit(100)->get() as $m) {
            $rows[] = EncryptedText::masked($table, $store instanceof DbStore ? $store->toBroadcast($m) : []);
        }

        return $this->page('broadcasts', [
            'rows' => $rows,
            'accounts' => $this->names(Sns::T_ACCOUNT),
            'createUrl' => Sns::dataUrl(Sns::T_BROADCAST, null, 'create'),
        ], 'broadcasts');
    }

    public function broadcast($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $b = $ctx->store->broadcast(intval($id));
        if (!isset($b)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $who = Broadcasts::recipients($ctx, $b);
        $account = $ctx->store->account(intval($b['account_id']));
        $status = isset($account) ? Accounts::status(intval($account['id'])) : null;
        $room = isset($status) && ($status['secret_set'] || $status['token_set'])
            ? Quota::room($ctx, intval($b['account_id']), max(1, count($who['friends'])))
            : null;

        return $this->page('broadcast', [
            'b' => EncryptedText::masked(Sns::table(Sns::T_BROADCAST), $b),
            'account' => $account,
            'count' => count($who['friends']),
            'optedOut' => $who['opted_out'],
            'usesBroadcast' => Broadcasts::usesBroadcastApi($b, $who['opted_out']),
            'room' => $room,
            'refusal' => Broadcasts::refusal($b),
            'tags' => $this->names(Sns::T_TAG),
            'templates' => $this->names(Sns::T_TEMPLATE),
            'editUrl' => Sns::dataUrl(Sns::T_BROADCAST, intval($b['id']), 'edit'),
            'messages' => $ctx->store->messagesOf('broadcast', intval($b['id'])),
        ], 'broadcasts');
    }

    public function postBroadcastTest($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (!Feature::on(Feature::SEND)) {
            return $this->denied(Lang::t('denied.send_off'), 404);
        }
        $ctx = $this->ctx();
        $b = $ctx->store->broadcast(intval($id));
        if (!isset($b)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $user = \Exment::user();
        $result = Broadcasts::test($ctx, $b, isset($user) && isset($user->base_user) ? strval($user->base_user->getLabel()) : '');

        return $this->back('broadcast/' . $b['id'], $result['ok'] ? Lang::t('broadcast.tested', ['count' => $result['count']]) : null, $result['ok'] ? null : Lang::t('broadcast.not_tested', ['reason' => static::reason($result['error'])]));
    }

    public function postBroadcastSend($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (!Sns::canSend()) {
            return $this->denied(Lang::t('denied.role'), 403);
        }
        if (!Feature::on(Feature::SEND)) {
            return $this->denied(Lang::t('denied.send_off'), 404);
        }
        $ctx = $this->ctx();
        $b = $ctx->store->broadcast(intval($id));
        if (!isset($b)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        // the number the sender saw on the screen: someone else's change meanwhile is not sent blind
        if (intval(request()->get('confirm_count')) !== count(Broadcasts::recipients($ctx, $b)['friends'])) {
            return $this->back('broadcast/' . $b['id'], null, Lang::t('broadcast.count_changed'));
        }
        $result = Broadcasts::send($ctx, $b, time() + 25);
        $user = \Exment::user();
        \Log::info('ExmentSns: broadcast ' . intval($b['id']) . ' ' . ($result['scheduled'] ? 'scheduled' : 'sent') . ' to ' . intval($result['recipients']) . ' friends by user ' . (isset($user) ? intval($user->getUserId()) : 0) . ($result['ok'] ? '' : ' (refused: ' . strval($result['error']) . ')'));
        if (!$result['ok']) {
            return $this->back('broadcast/' . $b['id'], null, Lang::t('broadcast.not_sent', ['reason' => static::reason($result['error'])]));
        }

        return $this->back('broadcast/' . $b['id'], Lang::t($result['scheduled'] ? 'broadcast.scheduled' : 'broadcast.sending', ['count' => $result['recipients']]));
    }

    public function postBroadcastCancel($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (!Sns::canSend()) {
            return $this->denied(Lang::t('denied.role'), 403);
        }
        $ctx = $this->ctx();
        $b = $ctx->store->broadcast(intval($id));
        if (!isset($b)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $error = Broadcasts::cancel($ctx, $b);
        if ($error === null) {
            $user = \Exment::user();
            \Log::info('ExmentSns: broadcast ' . intval($b['id']) . ' canceled by user ' . (isset($user) ? intval($user->getUserId()) : 0));
        }

        return $this->back('broadcast/' . $b['id'], $error === null ? Lang::t('broadcast.canceled') : null, $error === null ? null : Lang::t('broadcast.not_canceled', ['reason' => static::reason($error)]));
    }

    // ---- logs --------------------------------------------------------------

    public function logs()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $request = request();
        $store = $this->ctx()->store;
        $query = DB::table('sns_messages');
        $accountId = intval($request->get('account'));
        $state = strval($request->get('state', ''));
        $direction = strval($request->get('direction', ''));
        if ($accountId > 0) {
            $query->where('account_id', $accountId);
        }
        if (in_array($state, ['queued', 'retry', 'sending', 'sent', 'failed', 'canceled', 'received'], true)) {
            $query->where('state', $state);
        }
        if (in_array($direction, ['in', 'out'], true)) {
            $query->where('direction', $direction);
        }
        $page = max(1, intval($request->get('page', 1)));
        $rows = $query->orderByDesc('id')->offset(($page - 1) * 50)->limit(51)->get()->map(function ($r) use ($store) {
            return $store instanceof DbStore ? $store->messageRow($r) : (array) $r;
        })->all();
        $events = DB::table('sns_webhook_events')->select('state', DB::raw('count(*) as n'))->groupBy('state')->pluck('n', 'state')->all();
        $failedEvents = DB::table('sns_webhook_events')->where('state', 'failed')->orderByDesc('id')->limit(10)->get(['id', 'type', 'error', 'created_at'])->map(function ($r) {
            return (array) $r;
        })->all();

        return $this->page('logs', [
            'rows' => array_slice($rows, 0, 50),
            'more' => count($rows) > 50,
            'page' => $page,
            'accounts' => $this->names(Sns::T_ACCOUNT),
            'events' => $events,
            'failedEvents' => $failedEvents,
            'filter' => ['account' => $accountId, 'state' => $state, 'direction' => $direction],
        ], 'logs');
    }
}
