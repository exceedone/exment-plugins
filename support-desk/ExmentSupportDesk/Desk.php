<?php

namespace App\Plugins\ExmentSupportDesk;

use Carbon\Carbon;
use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The agents' screens (behind Exment's login).
 *
 * Who is an agent: someone who may edit every ticket ("edit all" on the
 * ticket table) - by default the
 * members of the "サポートデスク 担当者" role group the setup made, and system
 * administrators. Anybody else who opens the plugin (a customer in the
 * customer role group) is sent to their own list.
 */
class Desk
{
    /**
     * The key of the list the request asks for, or the default: a missing value (null), an array
     * or any key the list does not have is not used as an array offset (PHP 8.5 deprecates null).
     *
     * @param array<string, mixed> $list
     */
    protected static function pick(array $list, mixed $value, string $default): string
    {
        return (is_string($value) || is_int($value)) && array_key_exists((string) $value, $list) ? (string) $value : $default;
    }

    const PER_PAGE = 50;

    /** Queues down the left of the inbox, in order. */
    const QUEUES = [
        'todo' => '対応が必要',
        'mine' => '自分の担当',
        'unassigned' => '担当者なし',
        'replied' => 'お客様から返事',
        'sla' => 'SLA 注意・超過',
        'pending' => 'お客様の返事待ち',
        'on_hold' => '保留',
        'alerts' => '監視・エラー',
        'inquiries' => 'お問い合わせ',
        'quotes' => '見積依頼',
        'trials' => 'トライアルキー',
        'resolved' => '解決',
        'closed' => '完了',
        'all' => 'すべて',
    ];

    /**
     * The lists by what was asked: the kinds of their boxes (Queue::KINDS), whatever the status. A quote and
     * a trial key the public page answered by itself are resolved from the start, so 対応が必要 never has them.
     */
    const KIND_QUEUES = [
        'inquiries' => ['product', 'general'],
        'quotes' => ['quote'],
        'trials' => ['trial'],
    ];

    // ---- who --------------------------------------------------------------

    public static function isAdmin(): bool
    {
        $user = \Exment::user();

        return isset($user) && $user->isAdministrator();
    }

    public static function isAgent(): bool
    {
        if (static::isAdmin()) {
            return true;
        }
        $table = Its::table(Its::T_TICKET);

        // The desk shows and changes every ticket, so it needs "edit all" on
        // the ticket table (or the table's own admin), not "edit own records".
        return isset($table) && $table->hasPermission([Permission::CUSTOM_TABLE, Permission::CUSTOM_VALUE_EDIT_ALL]);
    }

    protected function view(string $name, array $data = [])
    {
        return view(Its::view($name), array_merge([
            'isAdmin' => static::isAdmin(),
            'flash' => session()->get('sd_flash'),
            'flashError' => session()->get('sd_flash_error'),
            'needsUpgrade' => Schema::needsUpgrade(),
            // mail comes in, but no sender can be proven (see MimeParser::authPassed)
            'mailAuthUnset' => Its::setting('mail_auth', 'require') === 'require' && trim(strval(Its::setting('mail_authserv_id', ''))) === ''
                && (Its::setting('imap_enabled', '0') === '1' || !empty(array_get(Its::state(), 'mail_unproven_on'))),
        ], $data));
    }

    /**
     * Where a form goes after it is sent. The desk posts with fetch() and
     * wants JSON; a plain form (or a browser without JavaScript) gets the
     * redirect with a flash message.
     */
    protected function back(string $url, string $message, bool $error = false)
    {
        $request = request();
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['ok' => !$error, 'message' => $message, 'redirect' => $url], $error ? 422 : 200);
        }
        session()->flash($error ? 'sd_flash_error' : 'sd_flash', $message);

        return redirect($url);
    }

    /**
     * @return \Symfony\Component\HttpFoundation\Response|null a response that ends the request
     */
    protected function gate(bool $adminOnly = false)
    {
        if (!Its::isInstalled()) {
            return redirect(Its::url('setup'));
        }
        if ($adminOnly ? !static::isAdmin() : !static::isAgent()) {
            return $adminOnly ? response($this->view('denied')->render(), 403) : redirect(Its::url('my'));
        }
        // Only for agents: someone who is merely logged in should not be able
        // to start the upgrade.
        Schema::ensureCurrent();

        return null;
    }

    // ---- inbox -------------------------------------------------------------

    /**
     * The desk: one screen, three panes (queues, tickets, the open ticket).
     * The page itself is a shell; lists and tickets come from apiList() and
     * apiTicket(), so moving between tickets never reloads the page.
     */
    public function index(Request $request, $openId = null)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $user = \Exment::user();

        return $this->view('desk', [
            'boot' => [
                'me' => ['id' => strval($user->getUserId()), 'name' => strval($user->user_name)],
                'open' => $openId !== null ? intval($openId) : null,
                'queue' => static::pick(static::QUEUES, $request->get('queue'), 'todo'),
                'queues' => Lang::labels('words.queue', static::QUEUES),
                'kindQueues' => array_keys(static::KIND_QUEUES),
                // a link of the report (?category= / ?customer=): the list opens filtered
                'filter' => [
                    'category' => ctype_digit(strval($request->get('category'))) ? strval($request->get('category')) : '',
                    'customer' => ctype_digit(strval($request->get('customer'))) ? strval($request->get('customer')) : '',
                ],
                'statuses' => Its::words('status'),
                'statusColors' => Its::STATUS_COLORS,
                'priorities' => Its::words('priority'),
                'priorityColors' => Its::PRIORITY_COLORS,
                'channels' => Its::words('channel'),
                'slaStates' => Its::words('sla_state'),
                'slaColors' => Its::SLA_COLORS,
                'agents' => (object) Tickets::agentOptions(),
                'categories' => (object) Tickets::options(Its::T_CATEGORY),
                // the 受付箱: kind, group and stages of each, and the groups
                'boxes' => (object) Tickets::boxes(),
                'groups' => Queue::groupNames(),
                'group' => static::pick(Queue::GROUPS, $request->get('group'), ''),
                'customers' => (object) Tickets::options(Its::T_CUSTOMER),
                'templates' => $this->templates(),
                'state' => [
                    'imap_on' => Its::setting('imap_enabled') === '1',
                    'imap_error' => array_get(Its::state(), 'imap_error'),
                    'imap_checked_at' => array_get(Its::state(), 'imap_checked_at'),
                    'batch_at' => array_get(Its::state(), 'batch_at'),
                ],
                'url' => [
                    'base' => Its::url(),
                    'list' => Its::url('api', 'list'),
                    'ticket' => Its::url('api', 'ticket', '__ID__'),
                    'reply' => Its::url('ticket', '__ID__', 'reply'),
                    'update' => Its::url('ticket', '__ID__', 'update'),
                    'share' => Its::url('ticket', '__ID__', 'share'),
                    'merge' => Its::url('ticket', '__ID__', 'merge'),
                    'lock' => Its::url('ticket', '__ID__', 'lock'),
                    'knowledge' => Its::url('ticket', '__ID__', 'to-knowledge'),
                    'problem_link' => Its::url('ticket', '__ID__', 'problem'),
                    'problem' => Its::url('problem', '__ID__'),
                    'pm_issue' => Its::url('ticket', '__ID__', 'pm-issue'),
                    'quote' => Its::url('ticket', '__ID__', 'quote'),
                    'call_link' => Its::url('ticket', '__ID__', 'call-link'),
                    'ai_reply' => Its::url('ticket', '__ID__', 'ai-reply'),
                    'call_signal' => Its::url('call', '__ID__', 'signal'),
                    'call_signals' => Its::url('call', '__ID__', 'signals'),
                    'call_end' => Its::url('call', '__ID__', 'end'),
                    'pm_projects' => Its::url('api', 'pm-projects'),
                    'ksearch' => Its::url('knowledge', 'search'),
                    'bulk' => Its::url('bulk'),
                    'edit' => Its::dataUrl(Its::T_TICKET, '__ID__', 'edit'),
                    'customer' => Its::dataUrl(Its::T_CUSTOMER, '__ID__'),
                    'asset' => Its::dataUrl(Its::T_ASSET, '__ID__'),
                    'public' => Its::publicUrl(),
                ],
            ],
        ]);
    }

    /**
     * One page of a queue, as JSON for the desk.
     */
    public function apiList(Request $request)
    {
        if (!Its::isInstalled() || !static::isAgent()) {
            return response()->json(['error' => 'forbidden'], 403);
        }
        // an agent is on the desk: the website chat says someone will answer
        GuestChat::markAgentSeen();
        $queue = static::pick(static::QUEUES, $request->get('queue'), 'todo');
        // IT support or the inquiries: the list and the counts
        $this->group = static::pick(Queue::GROUPS, $request->get('group'), '');
        $f = $this->filters($request);
        $query = $this->queueQuery($queue);
        $this->applyFilters($query, $f);
        // the numbers beside the lists; "all", "closed" and "resolved" have none
        $shown = array_values(array_diff(array_keys(static::QUEUES), ['all', 'closed', 'resolved']));
        $counts = $this->countsOf(array_values(array_unique(array_merge($shown, [$queue]))));
        // a list as it is has been counted already
        $filtered = array_filter(array_diff_key($f, ['sort' => 0, 'tag_mode' => 0]), fn ($v) => $v !== '' && $v !== []) !== [];
        $total = $filtered ? (clone $query)->count() : $counts[$queue];
        $counts = array_intersect_key($counts, array_flip($shown));
        $page = max(1, intval($request->get('page', 1)));
        $sort = in_array($f['sort'], ['due', 'new', 'old', 'updated', 'priority'], true) ? $f['sort'] : 'due';
        $this->applySort($query, $sort);
        $tickets = $query->skip(($page - 1) * static::PER_PAGE)->take(static::PER_PAGE)->get();
        $labels = Tickets::labels($tickets);

        // The newest message of each ticket, for the preview line.
        $last = [];
        if ($tickets->isNotEmpty()) {
            foreach (Its::table(Its::T_MESSAGE)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
                ->where('parent_type', Its::T_TICKET)->whereIn('parent_id', $tickets->pluck('id')->all())
                ->where(Its::key(Its::T_MESSAGE, 'kind'), '<>', 'system')->orderByDesc('id')->limit(1000)->get(Its::valueSelect(Its::T_MESSAGE, ['id', 'parent_id', 'value'])) as $m) {
                if (!isset($last[$m->parent_id])) {
                    $last[$m->parent_id] = $m;
                }
            }
        }

        return response()->json([
            'queue' => $queue,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, intval(ceil($total / static::PER_PAGE))),
            'counts' => $counts,
            'items' => $tickets->map(function ($t) use ($labels, $last) {
                return $this->listItem($t, $labels, $last[$t->id] ?? null);
            })->values()->all(),
        ]);
    }

    /**
     * @param array<string, array<string, string>> $labels
     * @return array<string, mixed>
     */
    protected function listItem(CustomValue $t, array $labels, ?CustomValue $last): array
    {
        $v = EncryptedText::of($t);
        $status = strval($v['status'] ?? 'new');
        $active = in_array($status, Its::ACTIVE_STATUSES, true);
        $due = empty($v['first_responded_at']) ? ($v['first_response_due'] ?? null) : ($v['resolve_due'] ?? null);
        $assignee = strval($v['assignee'] ?? '');
        $preview = $last ? strval(array_get(EncryptedText::of($last), 'body')) : strval($v['description'] ?? '');

        return [
            'id' => intval($t->id),
            'no' => strval($v['ticket_no'] ?? ''),
            'subject' => strval($v['subject'] ?? ''),
            'requester' => strval(($v['requester_name'] ?? '') ?: ($v['requester_email'] ?? '')),
            'customer' => $labels['customer'][strval($v['customer'] ?? '')] ?? '',
            'status' => $status,
            'priority' => strval($v['priority'] ?? 'normal'),
            'channel' => strval($v['channel'] ?? ''),
            'category' => $labels['category'][strval($v['category'] ?? '')] ?? '',
            'assignee' => $assignee,
            'assignee_name' => $labels['assignee'][$assignee] ?? '',
            'sla' => strval($v['sla_state'] ?? 'none'),
            'sla_kind' => empty($v['first_responded_at']) ? Lang::t('p_desk.reply') : Lang::t('p_desk.sla_resolve'),
            'sla_left' => $active && $due ? Sla::humanLeft($due) : '',
            'sla_due' => $active && $due ? Carbon::parse($due)->toIso8601String() : null,
            'waiting' => $active && !empty($v['last_customer_at']) && (empty($v['last_agent_at']) || $v['last_customer_at'] > $v['last_agent_at']),
            'tags' => array_values(array_filter(array_map('trim', explode(',', strval($v['tags'] ?? ''))))),
            'occurrences' => intval($v['occurrences'] ?? 0),
            'internal' => !boolval($v['customer_visible'] ?? '1'),
            'preview' => mb_substr(preg_replace('/\s+/u', ' ', $preview) ?? '', 0, 120),
            'last_kind' => $last ? strval(array_get($last->value, 'kind')) : 'customer',
            'updated' => Carbon::parse($t->updated_at)->toIso8601String(),
            'created' => Carbon::parse($t->created_at)->toIso8601String(),
        ];
    }

    /**
     * Everything the right-hand panes need for one ticket.
     */
    public function apiTicket(Request $request, $id)
    {
        if (!Its::isInstalled() || !static::isAgent()) {
            return response()->json(['error' => 'forbidden'], 403);
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $v = (array) $ticket->value;
        $customerId = $v['customer'] ?? null;
        $customer = !empty($customerId) ? Its::table(Its::T_CUSTOMER)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)->find($customerId) : null;
        $assetId = $v['asset'] ?? null;
        $asset = !empty($assetId) ? Its::table(Its::T_ASSET)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)->find($assetId) : null;
        $related = [];
        if (!empty($customerId)) {
            $related = Tickets::query()->where(Its::key(Its::T_TICKET, 'customer'), strval($customerId))->where('id', '<>', $ticket->id)->orderByDesc('id')->limit(6)->get();
        } elseif (!empty($v['requester_email'])) {
            $related = Tickets::query()->where(Its::key(Its::T_TICKET, 'requester_email'), $v['requester_email'])->where('id', '<>', $ticket->id)->orderByDesc('id')->limit(6)->get();
        }
        $messages = Tickets::messages($ticket);
        $first = $messages->first();
        $skip = ($first && array_get($first->value, 'kind') === 'customer' && trim(strval(array_get($first->value, 'body'))) === trim(strval($v['description'] ?? ''))) ? $first->id : null;

        // looked at with the values themselves, shown masked where a column is encrypted
        $plain = $v;
        $v = EncryptedText::of($ticket);
        $out = [
            'id' => intval($ticket->id),
            'no' => strval($v['ticket_no'] ?? ''),
            'subject' => strval($v['subject'] ?? ''),
            'description' => strval($v['description'] ?? ''),
            'description_files' => $skip ? strval(array_get(EncryptedText::of($first), 'attachments')) : '',
            'requester_name' => strval($v['requester_name'] ?? ''),
            'requester_email' => strval($v['requester_email'] ?? ''),
            'cc' => strval($v['cc'] ?? ''),
            'status' => strval($v['status'] ?? 'new'),
            'priority' => strval($v['priority'] ?? 'normal'),
            'channel' => strval($v['channel'] ?? ''),
            'category' => strval($v['category'] ?? ''),
            'stage' => strval($v['stage'] ?? ''),
            'progress' => intval($v['progress'] ?? 0),
            'stages' => array_merge(strval($v['stage'] ?? '') === Queue::AUTO_DONE ? [Queue::AUTO_DONE] : [], array_column(Tickets::boxOf($v['category'] ?? null)['stages'], 'name')),
            'customer' => strval($customerId ?? ''),
            'assignee' => strval($v['assignee'] ?? ''),
            'asset' => strval($assetId ?? ''),
            'tags' => strval($v['tags'] ?? ''),
            // the fields to write in that are encrypted: shown empty, with the masked value behind them
            'masked' => (object) array_filter(array_intersect_key($v, array_flip(array_intersect(['tags', 'cc', 'trial_key'], EncryptedText::names($ticket->custom_table)))), 'strlen'),
            // 「ExmentPM の課題にする」: the issue it became, or the projects to choose
            'pm_on' => PmLink::available(),
            'pm' => PmLink::available() ? PmLink::issueOf($ticket) : null,
            'pm_can' => PmLink::available() && PmLink::canCreate(),
            // the quote and the trial key: by the kind of the ticket's box
            'box_kind' => Tickets::boxOf($v['category'] ?? null)['kind'],
            'sales_on' => SalesLink::on(),
            // 「通話のリンクを送る」
            'call_on' => GuestCall::enabled(),
            'quotes_on' => SalesLink::quotesAvailable(),
            'quote' => SalesLink::quotesAvailable() ? SalesLink::quoteOf($ticket) : null,
            'quote_can' => SalesLink::quotesAvailable() && SalesLink::canCreateQuote(),
            'trial_key' => SalesLink::on() ? strval($v['trial_key'] ?? '') : '',
            'trial_until' => SalesLink::on() ? strval($v['trial_until'] ?? '') : '',
            // the draft of the reply by the AI (BYO AI)
            'ai_on' => AiReply::on(),
            // it goes into the reply: nothing rather than a masked text
            'ai_draft' => AiReply::on() && !in_array(AiReply::DRAFT, EncryptedText::names($ticket->custom_table), true) ? strval($v[AiReply::DRAFT] ?? '') : '',
            'ai_memo' => AiReply::on() ? strval($v[AiReply::MEMO] ?? '') : '',
            'ai_state' => AiReply::on() ? AiReply::state($ticket) : null,
            'ai_can' => AiReply::canAsk($ticket),
            'customer_visible' => boolval($v['customer_visible'] ?? '1'),
            'require_otp' => boolval($v['require_otp'] ?? '0'),
            'time_spent' => intval($v['time_spent'] ?? 0),
            'occurrences' => intval($v['occurrences'] ?? 0),
            'last_occurred_at' => strval($v['last_occurred_at'] ?? ''),
            'merged_into' => strval($v['merged_into'] ?? ''),
            // the problem of the ticket (Problems; null while they are not used)
            'problems_on' => Problems::enabled(),
            'problem' => Problems::enabled() && !empty($v['problem']) && ($p = Problems::find($v['problem'])) !== null
                ? ['id' => intval($p->id), 'no' => strval(array_get($p->value, 'problem_no')), 'title' => strval(array_get(EncryptedText::of($p), 'title')), 'status' => strval(array_get($p->value, 'status'))]
                : null,
            'csat' => intval($v['csat'] ?? 0),
            'csat_comment' => strval($v['csat_comment'] ?? ''),
            'created' => Carbon::parse($ticket->created_at)->toIso8601String(),
            'sla' => [
                'state' => strval($v['sla_state'] ?? 'none'),
                'first_due' => $v['first_response_due'] ?? null,
                'first_done' => $v['first_responded_at'] ?? null,
                'first_left' => empty($v['first_responded_at']) ? Sla::humanLeft($v['first_response_due'] ?? null) : '',
                'resolve_due' => $v['resolve_due'] ?? null,
                'resolve_done' => $v['resolved_at'] ?? null,
                'resolve_left' => empty($v['resolved_at']) && in_array($v['status'] ?? '', Its::ACTIVE_STATUSES, true) ? Sla::humanLeft($v['resolve_due'] ?? null) : '',
                'paused' => !empty($v['sla_paused_at']),
            ],
            'messages' => $messages->filter(function ($m) use ($skip) {
                return $m->id !== $skip;
            })->map(function ($m) {
                $mv = EncryptedText::of($m);

                return [
                    'id' => intval($m->id),
                    'kind' => strval($mv['kind'] ?? 'note'),
                    'author' => strval(($mv['author_name'] ?? '') ?: ($mv['author_email'] ?? '')),
                    'email' => strval($mv['author_email'] ?? ''),
                    'body' => strval($mv['body'] ?? ''),
                    'via' => strval($mv['via'] ?? ''),
                    'mail' => strval($mv['mail_status'] ?? 'none'),
                    'minutes' => intval($mv['time_spent'] ?? 0),
                    'files' => strval($mv['attachments'] ?? ''),
                    'at' => Carbon::parse($m->created_at)->toIso8601String(),
                ];
            })->values()->all(),
            'files' => array_map(function ($f) {
                return ['name' => $f->name, 'url' => admin_url('files/' . $f->uuid)];
            }, Tickets::files($ticket)),
            'customer_info' => $customer ? [
                'id' => intval($customer->id),
                'name' => strval(array_get(EncryptedText::of($customer), 'name')),
                'phone' => strval(array_get(EncryptedText::of($customer), 'phone')),
                'note' => strval(array_get(EncryptedText::of($customer), 'note')),
                'contract_hours' => strval(array_get($customer->value, 'contract_hours')),
                'month_minutes' => $this->minutesThisMonth(intval($customer->id)),
            ] : null,
            'asset_info' => $asset ? [
                'id' => intval($asset->id),
                'name' => strval(array_get(EncryptedText::of($asset), 'name')),
                'kind' => Its::label(Its::ASSET_KINDS, array_get($asset->value, 'kind')),
                'model' => strval(array_get(EncryptedText::of($asset), 'maker_model')),
                'os' => strval(array_get(EncryptedText::of($asset), 'os')),
                'warranty_end' => strval(array_get($asset->value, 'warranty_end')),
                'expires_on' => strval(array_get($asset->value, 'expires_on')),
            ] : null,
            'assets' => (object) (!empty($customerId) ? Tickets::options(Its::T_ASSET, 'name', function ($row) use ($customerId) {
                return strval(array_get($row->value, 'customer')) === strval($customerId);
            }) : []),
            'related' => collect($related)->map(function ($r) {
                return ['id' => intval($r->id), 'no' => strval(array_get($r->value, 'ticket_no')), 'subject' => strval(array_get(EncryptedText::of($r), 'subject')), 'status' => strval(array_get($r->value, 'status'))];
            })->values()->all(),
            'links' => count(array_filter(Tokens::listForTicket(intval($ticket->id)), function ($t) {
                return empty($t->revoked_at);
            })),
            'access' => array_map(function ($a) {
                return ['at' => Carbon::parse($a->created_at)->toIso8601String(), 'action' => $a->action, 'ip' => $a->ip];
            }, Tokens::accessLog(intval($ticket->id), 8)),
            'other_editor' => Locks::other(intval($ticket->id)),
            'suggest' => Knowledge::search(strval($plain['subject'] ?? ''), false, 4),
            'has_password' => Its::looksLikePassword($plain['description'] ?? '') || $messages->contains(function ($m) {
                return Its::looksLikePassword(array_get($m->value, 'body'));
            }),
            'new_link' => session()->pull('sd_new_link'),
        ];

        return response()->json($out);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        $list = function ($key, array $allowed) use ($request) {
            return array_values(array_intersect((array) $request->get($key, []), array_keys($allowed)));
        };

        return [
            'kw' => trim(mb_substr(strval($request->get('kw', '')), 0, 200)),
            'status' => $list('status', Its::STATUSES),
            'priority' => $list('priority', Its::PRIORITIES),
            'channel' => $list('channel', Its::CHANNELS),
            'category' => strval($request->get('category', '')),
            'customer' => strval($request->get('customer', '')),
            'assignee' => strval($request->get('assignee', '')),
            'tags' => trim(strval($request->get('tags', ''))),
            'tag_mode' => $request->get('tag_mode') === 'or' ? 'or' : 'and',
            'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', strval($request->get('from'))) ? strval($request->get('from')) : '',
            'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', strval($request->get('to'))) ? strval($request->get('to')) : '',
            'sort' => strval($request->get('sort', 'due')),
        ];
    }

    /**
     * @param array<int, string> $queues
     * @return array<string, int> queue => tickets
     */
    protected function countsOf(array $queues): array
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        $me = strval(optional(\Exment::user())->getUserId());
        if (!($db instanceof \Illuminate\Database\MySqlConnection && $db->isMaria())) {
            // MySQL finds the index of a value in the JSON by itself, and SQL Server passes over what the state leaves out:
            // there each list alone is quicker than one reading of all
            return QueueCounts::each($queues, $this->group, $me, fn (string $queue) => $this->queueQuery($queue)->count());
        }

        return QueueCounts::of($queues, $this->group, $me);
    }

    /** The group of boxes the list shows: '' for all. */
    protected $group = '';

    public function queueQuery(string $queue)
    {
        $q = Tickets::query();
        // a list by kind names its boxes itself: the group does not narrow it
        if ($this->group !== '' && !isset(static::KIND_QUEUES[$queue])) {
            $ids = [];
            foreach (Tickets::boxes() as $id => $box) {
                if ($box['group'] === $this->group) {
                    $ids[] = strval($id);
                }
            }
            $group = $this->group;
            $q->where(function ($w) use ($ids, $group) {
                $w->whereIn(Its::key(Its::T_TICKET, 'category'), $ids ?: ['-1']);
                if ($group === 'it') {
                    // a ticket of no box is IT inside
                    $w->orWhereNull(Its::key(Its::T_TICKET, 'category'))->orWhere(Its::key(Its::T_TICKET, 'category'), '');
                }
            });
        }
        $me = strval(optional(\Exment::user())->getUserId());
        switch ($queue) {
            case 'todo':
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), ['new', 'open']);
                break;
            case 'mine':
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), Its::ACTIVE_STATUSES)->where(Its::key(Its::T_TICKET, 'assignee'), $me);
                break;
            case 'unassigned':
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), Its::ACTIVE_STATUSES)->where(function ($w) {
                    $w->whereNull(Its::key(Its::T_TICKET, 'assignee'))->orWhere(Its::key(Its::T_TICKET, 'assignee'), '');
                });
                break;
            case 'replied':
                // The customer wrote after our last answer.
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), ['new', 'open'])->whereNotNull(Its::key(Its::T_TICKET, 'last_customer_at'))
                    ->where(function ($w) {
                        $w->whereNull(Its::key(Its::T_TICKET, 'last_agent_at'))->orWhereColumn(Its::key(Its::T_TICKET, 'last_customer_at'), '>', Its::key(Its::T_TICKET, 'last_agent_at'));
                    })->whereNotNull(Its::key(Its::T_TICKET, 'last_agent_at'));
                break;
            case 'sla':
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), Its::ACTIVE_STATUSES)->whereIn(Its::key(Its::T_TICKET, 'sla_state'), ['warning', 'breached']);
                break;
            case 'pending':
            case 'on_hold':
            case 'resolved':
            case 'closed':
                $q->where(Its::key(Its::T_TICKET, 'status'), $queue);
                break;
            case 'inquiries':
            case 'quotes':
            case 'trials':
                $ids = [];
                foreach (Tickets::boxes() as $id => $box) {
                    if (in_array($box['kind'], static::KIND_QUEUES[$queue], true)) {
                        $ids[] = strval($id);
                    }
                }
                $q->whereIn(Its::key(Its::T_TICKET, 'category'), $ids ?: ['-1'])->where(function ($w) {
                    // what was put away as spam is nobody's request
                    $w->whereNull(Its::key(Its::T_TICKET, 'tags'))->orWhere(Its::key(Its::T_TICKET, 'tags'), '<>', '迷惑メール');
                });
                break;
            case 'alerts':
                $q->whereIn(Its::key(Its::T_TICKET, 'status'), Its::ACTIVE_STATUSES)->where(Its::key(Its::T_TICKET, 'channel'), 'monitor');
                break;
        }
        $q->where(function ($w) {
            $w->whereNull(Its::key(Its::T_TICKET, 'merged_into'))->orWhere(Its::key(Its::T_TICKET, 'merged_into'), '');
        });

        return $q;
    }

    /**
     * Partial match on every word, across the ticket and its conversation;
     * tags with AND or OR. (Whole-word search and no AND/OR on tags are the
     * two search complaints that come up most in reviews of the big tools.)
     */
    protected function applyFilters($q, array $f): void
    {
        foreach (preg_split('/\s+/u', $f['kw']) as $word) {
            if ($word === '') {
                continue;
            }
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $messageTicketIds = Its::table(Its::T_MESSAGE)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
                ->where('parent_type', Its::T_TICKET)->where(Its::key(Its::T_MESSAGE, 'body'), 'like', $like)->limit(2000)->pluck('parent_id')->all();
            $q->where(function ($w) use ($like, $messageTicketIds) {
                foreach (['ticket_no', 'subject', 'description', 'requester_name', 'requester_email', 'tags'] as $col) {
                    $w->orWhere(Its::key(Its::T_TICKET, $col), 'like', $like);
                }
                if (!empty($messageTicketIds)) {
                    $w->orWhereIn('id', $messageTicketIds);
                }
            });
        }
        foreach (['status', 'priority', 'channel'] as $col) {
            if (!empty($f[$col])) {
                $q->whereIn(Its::key(Its::T_TICKET, $col), $f[$col]);
            }
        }
        foreach (['category', 'customer'] as $col) {
            if ($f[$col] !== '' && ctype_digit($f[$col])) {
                $q->where(Its::key(Its::T_TICKET, $col), $f[$col]);
            }
        }
        if ($f['assignee'] === 'none') {
            $q->where(function ($w) {
                $w->whereNull(Its::key(Its::T_TICKET, 'assignee'))->orWhere(Its::key(Its::T_TICKET, 'assignee'), '');
            });
        } elseif ($f['assignee'] !== '' && ctype_digit($f['assignee'])) {
            $q->where(Its::key(Its::T_TICKET, 'assignee'), $f['assignee']);
        }
        $tags = array_values(array_filter(array_map('trim', preg_split('/[,、\s]+/u', $f['tags']))));
        if (!empty($tags)) {
            $q->where(function ($w) use ($tags, $f) {
                foreach ($tags as $tag) {
                    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tag) . '%';
                    $f['tag_mode'] === 'or' ? $w->orWhere(Its::key(Its::T_TICKET, 'tags'), 'like', $like) : $w->where(Its::key(Its::T_TICKET, 'tags'), 'like', $like);
                }
            });
        }
        if ($f['from'] !== '') {
            $q->where('created_at', '>=', $f['from'] . ' 00:00:00');
        }
        if ($f['to'] !== '') {
            $q->where('created_at', '<=', $f['to'] . ' 23:59:59');
        }
    }

    protected function applySort($q, string $sort): void
    {
        switch ($sort) {
            case 'new':
                $q->orderByDesc('id');
                break;
            case 'old':
                $q->orderBy('id');
                break;
            case 'updated':
                $q->orderByDesc('updated_at');
                break;
            case 'priority':
                $q->orderByRaw("CASE " . $this->jsonText('priority') . " WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")->orderBy('id');
                break;
            default:
                // Soonest limit first; tickets without one after them.
                $q->orderByRaw('CASE WHEN ' . $this->jsonText('resolve_due') . ' IS NULL THEN 1 ELSE 0 END')
                    ->orderBy(Its::key(Its::T_TICKET, 'resolve_due'))->orderBy('id');
        }
    }

    /** A ticket's value as text, in this database's dialect (its typed column on a physical-only table). */
    protected function jsonText(string $column): string
    {
        $grammar = DB::connection()->getQueryGrammar();

        return $grammar->wrap(Its::key(Its::T_TICKET, $column));
    }

    // ---- one ticket --------------------------------------------------------

    /** A link to one ticket opens the desk with that ticket open. */
    public function ticket(Request $request, $id)
    {
        return $this->index($request, $id);
    }

    /**
     * @return array<int, array{id: int, name: string, body: string, status: string}>
     */
    protected function templates(): array
    {
        $table = Its::table(Its::T_TEMPLATE);
        if (!isset($table)) {
            return [];
        }

        return $table->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)->orderBy('id')->limit(200)->get()->map(function ($t) {
            // it goes into the reply: nothing rather than a masked text
            $body = in_array('body', EncryptedText::names($t->custom_table), true) ? '' : strval(array_get($t->value, 'body'));

            return ['id' => intval($t->id), 'name' => strval(array_get(EncryptedText::of($t), 'name')), 'body' => $body, 'status' => strval(array_get($t->value, 'set_status')), 'category' => strval(array_get($t->value, 'category') ?? '')];
        })->all();
    }

    protected function minutesThisMonth(int $customerId): int
    {
        $start = Carbon::now()->startOfMonth()->format('Y-m-d H:i:s');
        $ticketIds = Tickets::query()->where(Its::key(Its::T_TICKET, 'customer'), strval($customerId))->pluck('id')->all();
        if (empty($ticketIds)) {
            return 0;
        }

        return intval(Its::table(Its::T_MESSAGE)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
            ->where('parent_type', Its::T_TICKET)->whereIn('parent_id', $ticketIds)->where('created_at', '>=', $start)
            ->get(Its::valueSelect(Its::T_MESSAGE, ['value']))->sum(function ($m) {
                return intval(array_get($m->value, 'time_spent', 0));
            }));
    }

    public function postReply(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $body = trim(strval($request->get('body', '')));
        [$files, $refused] = VirusScan::uploads($request->file('files', []), 10);
        if (!empty($refused)) {
            // nothing is sent without the files the agent meant to send
            return $this->back(Its::url('ticket', strval($ticket->id)), implode(' ', VirusScan::words($refused)), true)->withInput($request->except('files'));
        }
        if ($body === '' && empty($files)) {
            return $this->back(Its::url('ticket', strval($ticket->id)), Lang::t('p_desk.please_write_the_body'), true);
        }
        // an encrypted CC is shown empty: left so, the reply goes to the one that is kept
        $cc = $request->has('cc') ? strval($request->get('cc')) : null;
        if ($cc !== null && in_array('cc', EncryptedText::names($ticket->custom_table), true) && (trim($cc) === '' || EncryptedText::holdsMask($cc, EncryptedText::of($ticket)['cc'] ?? null))) {
            $cc = null;
        }
        $result = Tickets::reply($ticket, [
            'body' => $body,
            'kind' => $request->get('kind') === 'note' ? 'note' : 'reply',
            'status' => strval($request->get('status', '')),
            'time_spent' => intval($request->get('time_spent', 0)),
            'cc' => $cc,
        ], $files);

        $message = $request->get('kind') === 'note' ? Lang::t('p_desk.internal_note_added')
            : ($result['mailed'] === true ? Lang::t('p_desk.sent_to_the_customer_by') : ($result['mailed'] === false ? Lang::t('p_desk.saved_but_the_mail_could') : Lang::t('p_desk.saved_the_customer_has_no')));

        if ($result['mailed'] === true && $result['left'] !== []) {
            $message .= ' ' . Lang::t('p_desk.files_not_in_mail', ['files' => implode(', ', $result['left'])]);
        }

        return $this->back(Its::url('ticket', strval($ticket->id)), $message, $result['mailed'] === false || $result['left'] !== []);
    }

    public function postPmIssue(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $result = PmLink::create($ticket, intval($request->get('project')));

        return $this->back(Its::url() . '?open=' . intval($ticket->id), $result['message'], !$result['ok']);
    }

    /**
     * Ask the AI worker for a draft of the reply (BYO AI).
     */
    public function postAiReply(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $result = AiReply::request($ticket, \Exment::user());

        return $this->back(Its::url() . '?open=' . intval($ticket->id), $result['message'], !$result['ok']);
    }

    // ---- calls with a customer by a link ----------------------------

    protected function callGate()
    {
        if ($r = $this->gate()) {
            return $r;
        }
        if (!GuestCall::enabled()) {
            abort(404);
        }

        return null;
    }

    /** Make a call of the ticket, send its link to the requester, and open the agent's side. */
    public function postCallLink(Request $request, $id)
    {
        if ($r = $this->callGate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $to = strval(array_get($ticket->value, 'requester_email'));
        if (!Its::isEmail($to)) {
            return $this->back(Its::url(), Lang::t('p_desk.the_customer_has_no_mail'), true);
        }
        $made = GuestCall::create($ticket, intval(\Exment::getUserId()));
        $body = "お客様\n\nサポートデスクから通話のご案内です。次のリンクをブラウザーで開いて「通話をはじめる」を押してください（" . GuestCall::MINUTES . " 分のあいだ、はじめに開いたブラウザーで使えます）。\n\n" . $made['link'];
        $sent = Mailer::send($ticket, [$to], Mailer::subjectFor($ticket), Mailer::customerBody($ticket, $body, null), []);
        Tickets::addMessage($ticket, ['kind' => 'system', 'body' => '通話のリンクを送りました（' . ($sent !== null ? 'メール送信済み' : 'メールを送れませんでした') . '）。', 'via' => 'staff']);

        return response()->json(['ok' => true, 'call' => $made['call'], 'mailed' => $sent !== null, 'ice' => GuestCall::iceServers(Its::setting('call_ice', '')), 'ice_outside' => GuestCall::outsideNote(Its::setting('call_ice', ''), ManualLink::url())]);
    }

    public function postCallSignal(Request $request, $id)
    {
        if ($r = $this->callGate()) {
            return $r;
        }
        $call = GuestCall::agentCall(intval($id));
        $json = strval($request->input('payload_json', ''));
        $payload = $json !== '' ? json_decode($json, true) : null;
        if ($json !== '' && !is_array($payload)) {
            return response()->json(['ok' => false, 'message' => Lang::t('p_desk.could_not_read_the_signal')], 422);
        }
        try {
            GuestCall::signal($call, 'agent', strval($request->input('type')), $payload);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function apiCallSignals(Request $request, $id)
    {
        if ($r = $this->callGate()) {
            return $r;
        }

        return response()->json(['ok' => true] + GuestCall::signals(GuestCall::agentCall(intval($id)), 'agent', intval($request->get('after', 0))));
    }

    public function postCallEnd(Request $request, $id)
    {
        if ($r = $this->callGate()) {
            return $r;
        }

        return response()->json(['ok' => true] + GuestCall::end(GuestCall::agentCall(intval($id)), 'agent', strval($request->input('notes', ''))));
    }

    public function postQuote(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $result = SalesLink::createQuote($ticket);

        return $this->back($result['url'] ?? (Its::url() . '?open=' . intval($ticket->id)), $result['message'], !$result['ok']);
    }

    public function apiPmProjects()
    {
        if (!Its::isInstalled() || !static::isAgent()) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        return response()->json(['projects' => PmLink::available() ? PmLink::projects() : []]);
    }

    public function postUpdate(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $values = [];
        foreach (['status' => Its::STATUSES, 'priority' => Its::PRIORITIES] as $col => $allowed) {
            if (isset($allowed[strval($request->get($col))])) {
                $values[$col] = strval($request->get($col));
            }
        }
        foreach (['assignee', 'category', 'customer', 'asset'] as $col) {
            if ($request->has($col)) {
                $v = strval($request->get($col));
                $values[$col] = ctype_digit($v) ? $v : null;
            }
        }
        // the trial key and its end, typed until the licences come
        if (SalesLink::on()) {
            if ($request->has('trial_key')) {
                $values['trial_key'] = SalesLink::cleanKey($request->get('trial_key'));
            }
            if ($request->has('trial_until')) {
                // empty clears it; a value that is not a date is refused, the saved one stays
                $until = trim(strval($request->get('trial_until')));
                if ($until !== '' && SalesLink::cleanDate($until) === null) {
                    return $this->back(Its::url() . '?open=' . intval($ticket->id), Lang::t('p_desk.enter_the_trial_end_as'), true);
                }
                $values['trial_until'] = $until === '' ? null : $until;
            }
        }
        // a stage of the ticket's box (its status follows, Tickets::applyStage)
        if ($request->has('stage')) {
            $box = Tickets::boxOf($values['category'] ?? array_get($ticket->value, 'category'));
            $stage = strval($request->get('stage'));
            if (Queue::statusOf($box['stages'], $stage) !== null) {
                $values['stage'] = $stage;
                unset($values['status']);
            }
        }
        foreach (['tags' => 200, 'cc' => 500, 'subject' => 250] as $col => $max) {
            if ($request->has($col)) {
                $values[$col] = mb_substr(trim(strval($request->get($col))), 0, $max);
            }
        }
        if (isset($values['subject']) && $values['subject'] === '') {
            unset($values['subject']);
        }
        foreach (['customer_visible', 'require_otp'] as $col) {
            if ($request->has($col)) {
                $values[$col] = $request->get($col) === '1' ? '1' : '0';
            }
        }
        if ($request->has('time_add') && intval($request->get('time_add')) > 0) {
            $values['time_spent'] = intval(array_get($ticket->value, 'time_spent', 0)) + intval($request->get('time_add'));
        }
        $ticket->setValue(EncryptedText::changed($ticket, $values, (array) $request->all()));
        $ticket->save();
        // a text with a masked value in it is not saved: the person enters it whole
        if (count($refused = EncryptedText::refused()) > 0) {
            return $this->back(Its::url('ticket', strval($ticket->id)), Lang::t('p_desk.enter_whole', ['names' => implode(', ', $refused)]), true);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return $this->back(Its::url('ticket', strval($ticket->id)), Lang::t('p_desk.saved'));
    }

    /** Make, revoke the customer's links. A new link is shown once. */
    public function postShare(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $url = Its::url('ticket', strval($ticket->id));
        if ($request->get('action') === 'revoke') {
            $n = Tokens::revokeTicket(intval($ticket->id));

            return $this->back($url, Lang::t('p_desk.links_revoked', ['n' => $n]));
        }
        if (!Its::portalOn()) {
            return $this->back($url, Lang::t('p_desk.the_customer_portal_is_not'), true);
        }
        $email = Its::normalizeEmail(strval(array_get($ticket->value, 'requester_email')));
        $link = Tokens::linkFor(intval($ticket->id), Its::isEmail($email) ? $email : null);
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['ok' => true, 'link' => $link, 'message' => Lang::t('p_desk.the_customer_link_copy_it')]);
        }
        session()->flash('sd_new_link', $link);

        return $this->back($url, Lang::t('p_desk.the_customer_link_copy_it'));
    }

    public function postToKnowledge(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        $table = Its::table(Its::T_KNOWLEDGE);
        if (!isset($ticket, $table)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        // The last answer to the customer is usually the solution.
        $answer = Tickets::messages($ticket)->filter(function ($m) {
            return array_get($m->value, 'kind') === 'reply';
        })->last();
        $body = "【困っていたこと】\n" . trim(strval(array_get(EncryptedText::of($ticket), 'description'))) . "\n\n【解決のしかた】\n"
            . trim(strval(isset($answer) ? array_get(EncryptedText::of($answer), 'body') : ''));
        $row = $table->getValueModel();
        $row->setValue([
            // an encrypted text goes masked into another table
            'title' => strval(array_get(EncryptedText::of($ticket), 'subject')),
            'body' => $body,
            'category' => array_get($ticket->value, 'category'),
            'keywords' => strval(array_get(EncryptedText::of($ticket), 'tags')),
            'public' => '0',
            'source_ticket' => $ticket->id,
        ]);
        $row->save();

        // Exment's own edit screen: rewrite, remove names, then publish.
        return $this->back(Its::dataUrl(Its::T_KNOWLEDGE, $row->id, 'edit'), Lang::t('p_desk.a_knowledge_draft_was_made_2'));
    }

    public function postMerge(Request $request, $id)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        $no = strtoupper(trim(strval($request->get('into', ''))));
        if (ctype_digit($no)) {
            $no = 'SUP-' . str_pad($no, 5, '0', STR_PAD_LEFT);
        }
        $into = $no !== '' ? Tickets::findByNo($no) : null;
        if (!isset($ticket, $into) || intval($into->id) === intval($ticket->id)) {
            return $this->back(Its::url('ticket', strval($id)), Lang::t('p_desk.the_ticket_number_to_merge'), true);
        }
        Tickets::merge($ticket, $into);

        return $this->back(Its::url('ticket', strval($into->id)), array_get($ticket->value, 'ticket_no') . Lang::t('p_desk.was_merged_into_this_ticket'));
    }

    // ---- the request catalog (Catalog) ------------------------------------

    public function postCatalogTemplates(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $n = Catalog::installTemplates();

        return $this->back(Its::dataUrl(Its::T_CATALOG), $n > 0
            ? Lang::t('p_desk.catalog_added', ['n' => $n])
            : Lang::t('p_desk.the_request_menu_templates_are'));
    }

    /**
     * The approval page of a request: for its approver (and the system administrators), who
     * need not be agents. Exment's login and the plugin's role group still apply.
     */
    /**
     * The approval page moved to /support/approval/{id} (PublicController): an approver need not
     * be in the plugin's role group. A link of the plugin's address goes there.
     */
    public function approval(Request $request, $id)
    {
        return redirect(Its::publicUrl('approval', strval(intval($id))));
    }

    public function postApproval(Request $request, $id)
    {
        return redirect(Its::publicUrl('approval', strval(intval($id))));
    }

    // ---- problems (Problems) ---------------------------------------------

    /** The gate of the problem pages: an agent, and problems used. */
    protected function problemGate()
    {
        if ($r = $this->gate()) {
            return $r;
        }
        if (!Problems::enabled()) {
            return $this->back(Its::url(), Lang::t('p_desk.problems_are_not_in_use'), true);
        }

        return null;
    }

    // ---- the 受付箱 and their website forms ------------------------

    public function boxes()
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $formsOn = WebForms::available() && Feature::on(Feature::WEB_FORM);
        $chatOn = GuestChat::enabled();
        $rows = $chatOn ? Its::table(Its::T_CATEGORY)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)->get()->keyBy('id') : collect();
        $boxes = [];
        foreach (Tickets::boxes() as $id => $box) {
            $box['tags'] = $formsOn ? WebForms::tagsOf(intval($id)) : null;
            // the chat window's tag (the key is made the first time)
            $box['chat'] = $chatOn && isset($rows[$id]) ? [
                'script' => '<script src="' . PublicRoutes::url('chat', GuestChat::keyOf($rows[$id]) . '.js') . '" async></script>',
                'sites' => GuestChat::frameAncestors(array_get($rows[$id]->value, 'chat_sites')),
            ] : null;
            $boxes[] = $box;
        }

        return $this->view('boxes', [
            'boxes' => $boxes,
            'groups' => Queue::groupNames(),
            'kinds' => Queue::kindNames(),
            'formsOn' => $formsOn,
            'serviceOn' => WebForms::available(),
        ]);
    }

    public function postBoxWebForm(Request $request, $id)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        if (!WebForms::available() || !Feature::on(Feature::WEB_FORM)) {
            abort(404);
        }
        $box = ctype_digit(strval($id)) ? Tickets::boxOf(strval($id)) : null;
        if (!isset($box) || empty($box['id'])) {
            return $this->back(Its::url('boxes'), Lang::t('p_desk.box_not_found'), true);
        }
        $result = WebForms::ensure($box);
        $message = $result['message'];
        if (!empty($result['dropped'])) {
            $message .= Lang::t('p_desk.fields_that_cannot_be_on') . implode(Lang::t('p_desk.x_4'), $result['dropped']) . Lang::t('p_desk.x_3');
        }

        return $this->back(Its::url('boxes'), $message, !$result['ok']);
    }

    public function problems(Request $request)
    {
        if ($r = $this->problemGate()) {
            return $r;
        }
        $all = $request->get('all') === '1';

        return $this->view('problems', ['rows' => Problems::listRows($all), 'all' => $all, 'statuses' => Its::words('problem_status')]);
    }

    public function problem(Request $request, $id)
    {
        if ($r = $this->problemGate()) {
            return $r;
        }
        $problem = Problems::find($id);
        if (!isset($problem)) {
            return $this->back(Its::url('problems'), Lang::t('p_desk.problem_not_found'), true);
        }

        return $this->view('problem', [
            'problem' => $problem,
            'tickets' => Problems::tickets($problem),
            'statuses' => Its::words('problem_status'),
            'ticketStatuses' => Its::words('status'),
        ]);
    }

    /** From the desk: link the ticket to a problem (by its number), make a new one, or unlink. */
    public function postTicketProblem(Request $request, $id)
    {
        if ($r = $this->problemGate()) {
            return $r;
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket)) {
            return $this->back(Its::url(), Lang::t('p_desk.ticket_not_found'), true);
        }
        $url = Its::url('ticket', strval($ticket->id));
        switch (strval($request->get('action'))) {
            case 'new':
                $problem = Problems::createFrom($ticket);

                return $this->back(Its::url('problem', strval($problem->id)), Lang::t('p_desk.problem') . array_get($problem->value, 'problem_no') . Lang::t('p_desk.was_made_and_this_ticket'));
            case 'unlink':
                Problems::unlink($ticket);

                return $this->back($url, Lang::t('p_desk.unlinked_from_the_problem'));
        }
        $problem = Problems::findByNo(strval($request->get('no', '')));
        if (!isset($problem)) {
            return $this->back($url, Lang::t('p_desk.problem_number_not_found'), true);
        }
        Problems::link($ticket, $problem);

        return $this->back($url, Lang::t('p_desk.problem') . array_get($problem->value, 'problem_no') . Lang::t('p_desk.linked'));
    }

    public function postProblem(Request $request, $id)
    {
        if ($r = $this->problemGate()) {
            return $r;
        }
        $problem = Problems::find($id);
        if (!isset($problem)) {
            return $this->back(Its::url('problems'), Lang::t('p_desk.problem_not_found'), true);
        }
        $url = Its::url('problem', strval($problem->id));
        switch (strval($request->get('action'))) {
            case 'resolve':
                $n = Problems::resolveAll($problem, strval($request->get('note', '')));

                return $this->back($url, Lang::t('p_desk.problem_resolved', ['n' => $n]));
            case 'knowledge':
                $row = Problems::toKnowledge($problem);

                return isset($row)
                    ? $this->back(Its::dataUrl(Its::T_KNOWLEDGE, $row->id, 'edit'), Lang::t('p_desk.a_knowledge_draft_was_made'))
                    : $this->back($url, Lang::t('p_desk.could_not_make_the_knowledge'), true);
            case 'unlink':
                $ticket = Tickets::find($request->get('ticket'));
                if (isset($ticket) && strval(array_get($ticket->value, 'problem')) === strval($problem->id)) {
                    Problems::unlink($ticket);
                }

                return $this->back($url, Lang::t('p_desk.unlinked'));
        }
        // the fields of the problem
        $values = [];
        foreach (['title' => 250, 'description' => 20000, 'root_cause' => 20000, 'workaround' => 20000, 'resolution' => 20000] as $col => $max) {
            if ($request->has($col)) {
                $values[$col] = mb_substr(strval($request->get($col)), 0, $max);
            }
        }
        if (isset(Its::PROBLEM_STATUSES[strval($request->get('status'))])) {
            $values['status'] = strval($request->get('status'));
        }
        if (isset($values['title']) && trim($values['title']) === '') {
            unset($values['title']);
        }
        $problem->setValue(EncryptedText::changed($problem, $values, (array) $request->all()));
        $problem->save();
        if (count($refused = EncryptedText::refused()) > 0) {
            return $this->back($url, Lang::t('p_desk.enter_whole', ['names' => implode(', ', $refused)]), true);
        }

        return $this->back($url, Lang::t('p_desk.saved'));
    }

    public function postLock(Request $request, $id)
    {
        if (!Its::isInstalled() || !static::isAgent()) {
            return response()->json(['ok' => false], 403);
        }
        if ($request->get('release') === '1') {
            Locks::release(intval($id));

            return response()->json(['ok' => true]);
        }

        return response()->json(array_merge(['ok' => true], Locks::hold(intval($id))));
    }

    public function postBulk(Request $request)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->get('ids', []))));
        $action = strval($request->get('action', ''));
        $value = strval($request->get('value', ''));
        $set = null;
        if ($action === 'status' && isset(Its::STATUSES[$value])) {
            $set = ['status' => $value];
        } elseif ($action === 'priority' && isset(Its::PRIORITIES[$value])) {
            $set = ['priority' => $value];
        } elseif ($action === 'assignee') {
            $set = ['assignee' => ctype_digit($value) ? $value : null];
        }
        if (empty($ids) || $set === null) {
            return $this->back(url()->previous(), Lang::t('p_desk.choose_the_tickets_and_what'), true);
        }
        $n = 0;
        foreach (Tickets::query()->whereIn('id', array_slice($ids, 0, 200))->get() as $t) {
            $t->setValue($set);
            $t->save();
            $n++;
        }

        return $this->back(url()->previous(), Lang::t('p_desk.bulk_changed', ['n' => $n]));
    }

    // ---- new ticket (phone, walk-in) ---------------------------------------

    public function newTicket(Request $request)
    {
        if ($r = $this->gate()) {
            return $r;
        }

        return $this->view('new', [
            'agents' => Tickets::agentOptions(),
            'categories' => Tickets::options(Its::T_CATEGORY),
            'customers' => Tickets::options(Its::T_CUSTOMER),
            'me' => strval(optional(\Exment::user())->getUserId()),
        ]);
    }

    public function postNewTicket(Request $request)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $data = $request->validate([
            'subject' => 'required|string|max:250',
            'description' => 'nullable|string|max:20000',
            'requester_name' => 'nullable|string|max:100',
            'requester_email' => 'nullable|email|max:200',
            'channel' => 'required|in:' . implode(',', array_keys(Its::CHANNELS)),
            'priority' => 'required|in:' . implode(',', array_keys(Its::PRIORITIES)),
            'category' => 'nullable|integer',
            'customer' => 'nullable|integer',
            'assignee' => 'nullable|integer',
            'notify' => 'nullable|in:1',
        ], [], ['subject' => Lang::t('p_desk.subject'), 'requester_email' => Lang::t('p_desk.mail_address')]);

        $ticket = Tickets::create(array_merge($data, ['status' => 'open']), [
            'body' => strval($data['description'] ?? ''),
            'kind' => $data['channel'] === 'phone' ? 'customer' : 'note',
            'author_name' => $data['requester_name'] ?? '',
            'author_email' => $data['requester_email'] ?? '',
            'via' => $data['channel'],
        ]);
        if (!empty($data['notify']) && !empty($data['requester_email'])) {
            Inbox::acknowledge($ticket);
        }

        return $this->back(Its::url('ticket', strval($ticket->id)), array_get($ticket->value, 'ticket_no') . Lang::t('p_desk.was_created'));
    }

    // ---- knowledge for the reply box ---------------------------------------

    public function knowledgeSearch(Request $request)
    {
        if (!Its::isInstalled() || !static::isAgent()) {
            return response()->json(['items' => []], 403);
        }
        $items = array_map(function ($r) {
            $row = Knowledge::find($r['id'], false);

            return [
                'id' => $r['id'], 'title' => $r['title'], 'snippet' => $r['snippet'], 'public' => $r['public'],
                'body' => isset($row) ? strval(array_get(EncryptedText::of($row), 'body')) : '',
                'url' => $r['public'] ? Its::publicUrl('faq', strval($r['id'])) : null,
                'edit' => Its::dataUrl(Its::T_KNOWLEDGE, $r['id'], 'edit'),
            ];
        }, Knowledge::search(mb_substr(strval($request->get('q', '')), 0, 200), false, 6));

        return response()->json(['items' => $items]);
    }

    // ---- the customer's own list (logged in) -------------------------------

    /**
     * For a customer who logs in (P3). Which tickets: those of the contact
     * rows linked to this user, those sent from this user's address, and -
     * for a customer administrator - all of the company's.
     */
    public function myTickets(Request $request)
    {
        if (!Its::isInstalled()) {
            return $this->view('denied');
        }
        $user = \Exment::user();
        $email = Its::normalizeEmail(strval(optional($user->base_user)->getValue('email')));
        $contacts = Its::table(Its::T_CONTACT)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
            ->where(function ($w) use ($user, $email) {
                $w->where(Its::key(Its::T_CONTACT, 'user'), strval($user->getUserId()));
                if ($email !== '') {
                    $w->orWhere(Its::key(Its::T_CONTACT, 'email'), $email);
                }
            })->get();

        $adminOf = [];
        $contactIds = [];
        foreach ($contacts as $c) {
            $contactIds[] = strval($c->id);
            if (boolval(array_get($c->value, 'is_customer_admin')) && !empty($cid = array_get($c->value, 'customer'))) {
                $adminOf[] = strval($cid);
            }
        }
        $q = Tickets::query()->where(Its::key(Its::T_TICKET, 'customer_visible'), '1')->where(function ($w) use ($email, $contactIds, $adminOf) {
            $w->whereRaw('1 = 0');
            if ($email !== '') {
                $w->orWhere(Its::key(Its::T_TICKET, 'requester_email'), $email);
            }
            if (!empty($contactIds)) {
                $w->orWhereIn(Its::key(Its::T_TICKET, 'contact'), $contactIds);
            }
            if (!empty($adminOf)) {
                $w->orWhereIn(Its::key(Its::T_TICKET, 'customer'), $adminOf);
            }
        });
        $tickets = $q->orderByDesc('id')->limit(200)->get();
        $links = [];
        foreach ($tickets as $t) {
            $links[$t->id] = Tokens::linkFor(intval($t->id), $email !== '' ? $email : null);
        }

        return $this->view('my', [
            'tickets' => $tickets,
            'links' => $links,
            'isCompanyAdmin' => !empty($adminOf),
            'requestUrl' => Its::publicUrl(Portal\PortalController::askPath()) . '?' . http_build_query(['name' => strval($user->user_name), 'email' => $email]),
            'isAgent' => static::isAgent(),
        ]);
    }

    // ---- report -------------------------------------------------------------

    public function dashboard(Request $request)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $month = preg_match('/^\d{4}-\d{2}$/', strval($request->get('month'))) ? strval($request->get('month')) : Carbon::now()->format('Y-m');

        $group = static::pick(Queue::GROUPS, $request->get('group'), '');

        return $this->view('dashboard', array_merge(Report::build($month, $group), ['month' => $month, 'group' => $group, 'groups' => Queue::groupNames(), 'kinds' => Queue::kindNames()]));
    }

    public function reportCsv(Request $request)
    {
        if ($r = $this->gate()) {
            return $r;
        }
        $month = preg_match('/^\d{4}-\d{2}$/', strval($request->get('month'))) ? strval($request->get('month')) : Carbon::now()->format('Y-m');
        $report = Report::build($month);
        $rows = [[Lang::t('p_desk.customer'), Lang::t('p_desk.tickets'), '解決', Lang::t('p_desk.work_time_hours'), Lang::t('p_desk.contract_hours'), Lang::t('p_desk.sla_met'), Lang::t('p_desk.satisfaction')]];
        foreach ($report['byCustomer'] as $c) {
            $rows[] = [$c['name'], $c['count'], $c['resolved'], round($c['minutes'] / 60, 1), $c['contract'] ?? '', $c['sla'] === null ? '' : $c['sla'] . '%', $c['csat'] ?? ''];
        }
        $csv = "\xEF\xBB\xBF" . implode("\r\n", array_map(function ($r) {
            return implode(',', array_map(function ($v) {
                return '"' . str_replace('"', '""', strval($v)) . '"';
            }, $r));
        }, $rows));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="support-desk-' . $month . '.csv"',
        ]);
    }

    // ---- settings / setup ---------------------------------------------------

    public function settings()
    {
        if ($r = $this->gate(true)) {
            return $r;
        }

        return $this->view('settings', [
            's' => Its::settings(),
            'callOutside' => GuestCall::outsideNoticeHtml(GuestCall::outsideSummary(Its::setting('call_ice', '')), 'its-warn'),
            'state' => Its::state(),
            'publicHome' => Its::publicUrl(),
            'intakeAlert' => Its::publicUrl('intake', 'alert'),
            'intakeMail' => Its::publicUrl('intake', 'mail'),
            'sources' => IntakeSources::all(),
            'sourcesReady' => IntakeSources::ready(),
            'sourceKinds' => Lang::labels('words.source_kind', \App\Plugins\ExmentSupportDesk\Alerts\Adapters::KINDS),
            'onResolvedOptions' => Lang::labels('words.on_resolved', \App\Plugins\ExmentSupportDesk\Alerts\Rules::ON_RESOLVED),
            'newSource' => session('sd_new_source'),
            'mailFrom' => Mailer::fromAddress(),
            'portalDoorShut' => !Feature::on(Feature::PORTAL),
            'featureUrl' => Feature::manageUrl(),
            'agentOptions' => Tickets::agentOptions(),
            'escChannels' => Lang::labels('words.esc_channel', Escalation::CHANNELS),
            'chatEvents' => Lang::labels('words.chat_event', ChatNotices::EVENTS),
            'chatBoxes' => Tickets::boxes(),
        ]);
    }

    public function postSettings(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $values = [];
        foreach (array_keys(Its::DEFAULTS) as $key) {
            if (in_array($key, ['intake_key', 'alert_shared_key'], true)) {
                continue; // their own buttons
            }
            if ($key === 'imap_password') {
                // Empty means "keep the one saved".
                if (strval($request->get($key, '')) !== '') {
                    $values[$key] = strval($request->get($key));
                }
                continue;
            }
            if ($request->has($key)) {
                $values[$key] = $request->get($key);
            } elseif (in_array($key, ['imap_enabled', 'csat_enabled', 'public_enabled', 'esc_enabled', 'problems_enabled', 'catalog_enabled', 'chat_enabled', 'seal_auto', 'company_mail_only'], true)) {
                $values[$key] = '0';
            } elseif (in_array($key, ['chat_events', 'chat_boxes'], true) && $request->has('chat_form')) {
                $values[$key] = '';
            } elseif ($key === 'ai_auto' && $request->has('ai_form')) {
                $values[$key] = '0';
            } elseif (in_array($key, ['esc_lead_users', 'esc_manager_users', 'esc_channels'], true) && $request->has('esc_form')) {
                // lists left empty on the page
                $values[$key] = '';
            }
        }
        foreach (['chat_events' => array_keys(ChatNotices::EVENTS), 'chat_boxes' => null] as $key => $allowed) {
            if (isset($values[$key]) && is_array($request->get($key))) {
                $list = array_map('strval', (array) $request->get($key));
                $values[$key] = implode(',', $allowed === null ? array_filter($list, 'ctype_digit') : array_intersect($list, $allowed));
            }
        }
        foreach (['esc_teams_url', 'esc_webhook_url', 'chat_teams_url', 'chat_slack_url', 'chat_webhook_url'] as $key) {
            // empty means "keep the one saved"; "-" removes it
            if (array_key_exists($key, $values) && strval($values[$key]) === '') {
                unset($values[$key]);
            } elseif (array_key_exists($key, $values) && strval($values[$key]) === '-') {
                $values[$key] = '';
            } elseif (array_key_exists($key, $values) && !preg_match('#^https://#i', strval($values[$key]))) {
                return $this->back(Its::url('settings'), Lang::t('p_desk.chat_destinations_teams_slack_webhook'), true);
            }
        }
        foreach (['esc_lead_users', 'esc_manager_users'] as $key) {
            if (isset($values[$key]) && is_array($request->get($key))) {
                $values[$key] = implode(',', array_map('intval', array_filter((array) $request->get($key), 'is_numeric')));
            }
        }
        if (isset($values['av_engine']) && !in_array($values['av_engine'], VirusScan::ENGINES, true)) {
            unset($values['av_engine']);
        }
        if (isset($values['av_clamd']) && !VirusScan::isAddress(strval($values['av_clamd']))) {
            return $this->back(Its::url('settings'), Lang::t('guard.clamd_address_wrong'), true);
        }
        if (isset($values['esc_warn_percent'])) {
            $values['esc_warn_percent'] = strval(max(1, min(99, intval($values['esc_warn_percent']))));
        }
        if (isset($values['esc_manager_after'])) {
            $values['esc_manager_after'] = strval(max(0, min(10080, intval($values['esc_manager_after']))));
        }
        if (isset($values['business_days']) && is_array($request->get('business_days'))) {
            $values['business_days'] = implode(',', array_map('intval', $request->get('business_days')));
        }
        Its::saveSettings($values);

        return $this->back(Its::url('settings'), Lang::t('p_desk.settings_saved'));
    }

    public function postChatTest(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $result = ChatNotices::test();
        if (empty($result)) {
            return $this->back(Its::url('settings'), Lang::t('p_desk.there_is_no_chat_destination'), true);
        }
        $names = ['teams' => 'Teams', 'slack' => 'Slack', 'webhook' => 'Webhook'];
        $parts = [];
        foreach ($result as $k => $ok) {
            $parts[] = $names[$k] . Lang::t('p_desk.x_2') . ($ok ? Lang::t('p_desk.delivered') : Lang::t('p_desk.not_delivered'));
        }

        return $this->back(Its::url('settings'), Lang::t('p_desk.test_notice') . implode(Lang::t('p_desk.x'), $parts), in_array(false, $result, true));
    }

    public function postMailTest(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $client = new Mail\ImapClient(15);
        try {
            $client->connect(strval(Its::setting('imap_host')), intval(Its::setting('imap_port', 993)), strval(Its::setting('imap_security', 'ssl')));
            $client->login(strval(Its::setting('imap_user')), strval(Its::setting('imap_password')));
            $box = $client->select(strval(Its::setting('imap_folder', 'INBOX')) ?: 'INBOX');
            $unseen = count($client->unseenUids(0));
            $client->logout();

            return $this->back(Its::url('settings'), Lang::t('p_desk.imap_ok', ['exists' => $box['exists'], 'unseen' => $unseen]));
        } catch (Mail\MailException $e) {
            return $this->back(Its::url('settings'), $e->getMessage(), true);
        } catch (\Throwable $e) {
            \Log::warning('ExmentSupportDesk mail test failed: ' . $e->getMessage());

            return $this->back(Its::url('settings'), Lang::t('p_desk.could_not_connect'), true);
        }
    }

    public function postFetchNow(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $result = Inbox::fetch();

        return $this->back(Its::url('settings'), $result['message'], !$result['ok']);
    }

    public function postIntakeKey(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        Its::saveSettings(['intake_key' => bin2hex(random_bytes(24))]);

        return $this->back(Its::url('settings'), Lang::t('p_desk.a_new_key_was_made_2'));
    }

    // ---- the senders of alerts --------------------------------

    public function postIntakeSource(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        if (!IntakeSources::ready()) {
            return $this->back(Its::url('settings'), Lang::t('p_desk.press_update_tables_in_the'), true);
        }
        $kind = strval($request->get('kind', 'generic'));
        if (!array_key_exists($kind, \App\Plugins\ExmentSupportDesk\Alerts\Adapters::KINDS)) {
            return $this->back(Its::url('settings'), Lang::t('p_desk.choose_a_monitoring_tool'), true);
        }
        $made = IntakeSources::create(strval($request->get('name', '')), $kind);
        // Shown once, on the next page only: the database keeps the hash.
        session()->flash('sd_new_source', ['id' => $made['id'], 'key' => $made['key'], 'secret' => $made['secret']]);

        return $this->back(Its::url('settings') . '#sd-sources', Lang::t('p_desk.the_sender_was_added_the'));
    }

    public function postIntakeSourceUpdate(Request $request, $id)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $source = IntakeSources::find(intval($id));
        if (!isset($source)) {
            return $this->back(Its::url('settings'), Lang::t('p_desk.sender_not_found'), true);
        }
        $action = strval($request->get('do', 'save'));
        if ($action === 'delete') {
            IntakeSources::delete(intval($source->id));

            return $this->back(Its::url('settings') . '#sd-sources', Lang::t('p_desk.sender') . $source->name . Lang::t('p_desk.was_deleted_its_key_no'));
        }
        if ($action === 'renew') {
            $made = IntakeSources::renew(intval($source->id));
            session()->flash('sd_new_source', ['id' => intval($source->id), 'key' => $made['key'], 'secret' => $made['secret']]);

            return $this->back(Its::url('settings') . '#sd-sources', Lang::t('p_desk.a_new_key_was_made'));
        }
        $ips = strval($request->get('allowed_ips', ''));
        if (!IntakeSources::validIpList($ips)) {
            return $this->back(Its::url('settings') . '#sd-sources', Lang::t('p_desk.write_the_sender_ip_addresses'), true);
        }
        IntakeSources::update(intval($source->id), [
            'name' => $request->get('name', $source->name),
            'enabled' => $request->get('enabled') === '1',
            'require_signature' => $request->get('require_signature') === '1',
            'link_asset' => $request->get('link_asset') === '1',
            'on_resolved' => $request->get('on_resolved', 'note'),
            'flap_minutes' => $request->get('flap_minutes', 0),
            'allowed_ips' => $ips,
        ]);

        return $this->back(Its::url('settings') . '#sd-sources', Lang::t('p_desk.sender') . $source->name . Lang::t('p_desk.was_saved'));
    }

    public function postAlertSharedKey(Request $request)
    {
        if ($r = $this->gate(true)) {
            return $r;
        }
        $on = $request->get('alert_shared_key') === '1';
        Its::saveSettings(['alert_shared_key' => $on ? '1' : '0']);

        return $this->back(Its::url('settings') . '#sd-sources', $on ? Lang::t('p_desk.alerts_are_accepted_with_the') : Lang::t('p_desk.alerts_are_not_accepted_with'));
    }

    public function setup()
    {
        if (!static::isAdmin()) {
            return $this->view('denied');
        }

        return $this->view('setup', ['installed' => Its::isInstalled(), 'state' => Its::state()]);
    }

    public function postSetup(Request $request)
    {
        if (!static::isAdmin()) {
            return $this->view('denied');
        }
        $result = Schema::install($request->get('seed', '1') === '1');
        session()->flash('sd_setup_steps', $result['steps'] ?? []);

        return $this->back($result['ok'] ? Its::url() : Its::url('setup'), $result['message'], !$result['ok']);
    }
}
