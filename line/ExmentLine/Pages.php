<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Support\Facades\DB;

/**
 * The screens of the plugin (PluginPage hands each route here).
 *
 * Who: the screens are for system administrators and the three role groups of the setup; the
 * channels and their secrets and the setup for LINE admins; sending for LINE admins and senders.
 * The tables themselves (tags, templates, scenarios and steps, broadcasts) are edited on Exment's
 * own data screens, linked from here.
 */
class Pages
{
    /** @return mixed a response when the screen may not be shown, else null */
    protected function guard(bool $admin = false, bool $needsSetup = true)
    {
        if (!Line::coreReady()) {
            return $this->denied(Lang::t('setup.needs_74'), 404);
        }
        if (!Feature::on(Feature::APP)) {
            return $this->denied(Lang::t('denied.off'), 404);
        }
        if ($admin ? !Line::isAdmin() : !Line::canUse()) {
            return $this->denied(Lang::t('denied.role'), 403);
        }
        if ($needsSetup && !Line::isInstalled()) {
            return redirect(Line::url('setup'));
        }
        if ($needsSetup) {
            Schema::ensureCurrent();
        }

        return null;
    }

    protected function denied(string $message, int $status)
    {
        return response(view(Line::view('denied'), ['message' => $message])->render(), $status);
    }

    /** @param array<string, mixed> $data */
    protected function page(string $view, array $data, string $tab)
    {
        return view(Line::view($view), $data + [
            'tab' => $tab,
            'flash' => session()->get('line_flash'),
            'flashError' => session()->get('line_flash_error'),
            'isAdmin' => Line::isAdmin(),
            'canSend' => Line::canSend(),
            'sendOn' => Feature::on(Feature::SEND),
            'webhookOn' => Feature::on(Feature::WEBHOOK),
            'featureUrl' => Feature::manageUrl(),
        ]);
    }

    protected function back(string $path, ?string $ok, ?string $error = null)
    {
        if ($ok !== null) {
            session()->flash('line_flash', $ok);
        }
        if ($error !== null) {
            session()->flash('line_flash_error', $error);
        }

        return redirect(Line::url($path));
    }

    protected function ctx(): Context
    {
        return Line::context();
    }

    /** @return array<int, string> id => name */
    protected function names(string $table, int $limit = 500): array
    {
        $t = Line::table($table);
        if (!isset($t)) {
            return [];
        }
        $out = [];
        foreach ($t->getValueModel()->query()->orderBy('id')->limit($limit)->get() as $m) {
            $v = (array) $m->value;
            $out[intval($m->id)] = strval($v['name'] ?? $v['subject'] ?? ('#' . $m->id));
        }

        return $out;
    }

    /** A reason (a word of the plugin, or LINE's message) for a person. */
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

    // ---- home (dashboard) ----------------------------------------------

    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $ctx = $this->ctx();
        $channels = [];
        foreach ($ctx->store->channels() as $channel) {
            $channels[] = ['channel' => $channel, 'stats' => Stats::channel($ctx, $channel, 30), 'secrets' => Channels::status(intval($channel['id']))];
        }

        return $this->page('index', ['channels' => $channels], 'home');
    }

    // ---- setup -----------------------------------------------------------

    public function setup()
    {
        if ($r = $this->guard(true, false)) {
            return $r;
        }

        return $this->page('setup', [
            'installed' => Line::isInstalled(),
            'state' => Line::state(),
            'needsUpgrade' => Schema::needsUpgrade(),
            'steps' => (array) session()->get('line_steps', []),
        ], 'setup');
    }

    public function postSetup()
    {
        if ($r = $this->guard(true, false)) {
            return $r;
        }
        $result = Schema::install();
        session()->flash('line_steps', $result['steps']);

        return $this->back('setup', $result['ok'] ? $result['message'] : null, $result['ok'] ? null : $result['message']);
    }

    // ---- channels ----------------------------------------------------------

    public function channels()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $rows = [];
        foreach ($this->ctx()->store->channels() as $channel) {
            $rows[] = ['channel' => $channel, 'secrets' => Channels::status(intval($channel['id'])), 'webhook' => $channel['webhook_key'] !== '' ? Line::webhookUrl($channel['webhook_key']) : null];
        }

        return $this->page('channels', ['rows' => $rows, 'createUrl' => Line::dataUrl(Line::T_CHANNEL, null, 'create')], 'channels');
    }

    public function channel($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $channel = $this->ctx()->store->channel(intval($id));
        if (!isset($channel)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }

        return $this->page('channel', [
            'channel' => $channel,
            'secrets' => Channels::status(intval($channel['id'])),
            'webhook' => $channel['webhook_key'] !== '' ? Line::webhookUrl($channel['webhook_key']) : null,
            'editUrl' => Line::dataUrl(Line::T_CHANNEL, intval($channel['id']), 'edit'),
            'test' => session()->get('line_test'),
        ], 'channels');
    }

    public function postChannelSecrets($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $channel = $this->ctx()->store->channel(intval($id));
        if (!isset($channel)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $user = \Exment::user();
        $result = Channels::save(intval($channel['id']), request()->only([Channels::F_CHANNEL_ID, Channels::F_SECRET, Channels::F_TOKEN, Channels::F_MODE, Channels::F_CLEAR_TOKEN]), isset($user) ? intval($user->getUserId()) : null);
        if ($result['ok']) {
            \Log::info('ExmentLine: the secrets of channel ' . intval($channel['id']) . ' were changed by user ' . (isset($user) ? intval($user->getUserId()) : 0));

            return $this->back('channel/' . intval($channel['id']), Lang::t('channel.saved'));
        }

        return $this->back('channel/' . intval($channel['id']), null, implode(' ', array_map(function ($k) {
            return Lang::t($k);
        }, $result['errors'])));
    }

    public function postChannelTest($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $channel = $this->ctx()->store->channel(intval($id));
        if (!isset($channel)) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $result = Channels::test($this->ctx(), intval($channel['id']));
        session()->flash('line_test', $result);

        return $this->back('channel/' . intval($channel['id']), $result['ok'] ? Lang::t('channel.test_ok', ['bot' => $result['bot']]) : null, $result['ok'] ? null : Lang::t('channel.test_failed', ['reason' => static::reason($result['error'])]));
    }

    public function postChannelKey($id)
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $store = $this->ctx()->store;
        $channel = $store->channel(intval($id));
        if (!isset($channel) || !$store instanceof DbStore) {
            return $this->denied(Lang::t('denied.not_found'), 404);
        }
        $store->updateChannel(intval($channel['id']), ['webhook_key' => Schema::newKey()]);

        return $this->back('channel/' . intval($channel['id']), Lang::t('channel.key_changed'));
    }

    // ---- friends -----------------------------------------------------------

    public function friends()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $table = Line::table(Line::T_FRIEND);
        $store = $this->ctx()->store;
        $request = request();
        $channelId = intval($request->get('channel'));
        $tagId = intval($request->get('tag'));
        $state = strval($request->get('state', ''));
        $q = trim(strval($request->get('q', '')));
        $query = $table->getValueModel()->query();
        $key = function (string $c) use ($table) {
            $col = \Exceedone\Exment\Model\CustomColumn::getEloquent($c, $table);

            return isset($col) ? $col->getQueryKey() : 'value->' . $c;
        };
        if ($channelId > 0) {
            $query->where($key('channel'), strval($channelId));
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
            $rows[] = $friend;
        }

        return $this->page('friends', [
            'rows' => $rows,
            'more' => $more,
            'page' => $page,
            'tags' => $this->names(Line::T_TAG),
            'channels' => $this->names(Line::T_CHANNEL),
            'filter' => ['channel' => $channelId, 'tag' => $tagId, 'state' => $state, 'q' => $q],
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
        $messages = DB::table('lin_messages')->where('friend_id', $friend['id'])->orderByDesc('id')->limit(30)->get()->map(function ($r) use ($store) {
            return $store instanceof DbStore ? $store->messageRow($r) : (array) $r;
        })->all();
        $scenarios = $this->names(Line::T_SCENARIO);

        return $this->page('friend', [
            'friend' => $friend,
            'channel' => $store->channel(intval($friend['channel_id'])),
            'tags' => $this->names(Line::T_TAG),
            'templates' => $this->names(Line::T_TEMPLATE),
            'enrollments' => $store->enrollments(intval($friend['id'])),
            'scenarios' => $scenarios,
            'messages' => $messages,
            'editUrl' => Line::dataUrl(Line::T_FRIEND, intval($friend['id']), 'edit'),
        ], 'friends');
    }

    public function postFriendSend($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (!Line::canSend()) {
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
            $built = Templates::build($ctx->store, intval($friend['channel_id']), [$template], $friend);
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
        $table = Line::table(Line::T_BROADCAST);
        $store = $this->ctx()->store;
        $rows = [];
        foreach ($table->getValueModel()->query()->orderByDesc('id')->limit(100)->get() as $m) {
            $rows[] = $store instanceof DbStore ? $store->toBroadcast($m) : [];
        }

        return $this->page('broadcasts', [
            'rows' => $rows,
            'channels' => $this->names(Line::T_CHANNEL),
            'createUrl' => Line::dataUrl(Line::T_BROADCAST, null, 'create'),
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
        $channel = $ctx->store->channel(intval($b['channel_id']));
        $status = isset($channel) ? Channels::status(intval($channel['id'])) : null;
        $room = isset($status) && ($status['secret_set'] || $status['token_set'])
            ? Quota::room($ctx, intval($b['channel_id']), max(1, count($who['friends'])))
            : null;

        return $this->page('broadcast', [
            'b' => $b,
            'channel' => $channel,
            'count' => count($who['friends']),
            'optedOut' => $who['opted_out'],
            'usesBroadcast' => Broadcasts::usesBroadcastApi($b, $who['opted_out']),
            'room' => $room,
            'refusal' => Broadcasts::refusal($b),
            'tags' => $this->names(Line::T_TAG),
            'templates' => $this->names(Line::T_TEMPLATE),
            'editUrl' => Line::dataUrl(Line::T_BROADCAST, intval($b['id']), 'edit'),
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
        if (!Line::canSend()) {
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
        \Log::info('ExmentLine: broadcast ' . intval($b['id']) . ' ' . ($result['scheduled'] ? 'scheduled' : 'sent') . ' to ' . intval($result['recipients']) . ' friends by user ' . (isset($user) ? intval($user->getUserId()) : 0) . ($result['ok'] ? '' : ' (refused: ' . strval($result['error']) . ')'));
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
        if (!Line::canSend()) {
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
            \Log::info('ExmentLine: broadcast ' . intval($b['id']) . ' canceled by user ' . (isset($user) ? intval($user->getUserId()) : 0));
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
        $query = DB::table('lin_messages');
        $channelId = intval($request->get('channel'));
        $state = strval($request->get('state', ''));
        $direction = strval($request->get('direction', ''));
        if ($channelId > 0) {
            $query->where('channel_id', $channelId);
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
        $events = DB::table('lin_webhook_events')->select('state', DB::raw('count(*) as n'))->groupBy('state')->pluck('n', 'state')->all();
        $failedEvents = DB::table('lin_webhook_events')->where('state', 'failed')->orderByDesc('id')->limit(10)->get(['id', 'type', 'error', 'created_at'])->map(function ($r) {
            return (array) $r;
        })->all();

        return $this->page('logs', [
            'rows' => array_slice($rows, 0, 50),
            'more' => count($rows) > 50,
            'page' => $page,
            'channels' => $this->names(Line::T_CHANNEL),
            'events' => $events,
            'failedEvents' => $failedEvents,
            'filter' => ['channel' => $channelId, 'state' => $state, 'direction' => $direction],
        ], 'logs');
    }
}
