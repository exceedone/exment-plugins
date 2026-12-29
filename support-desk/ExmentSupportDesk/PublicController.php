<?php

namespace App\Plugins\ExmentSupportDesk;

use App\Plugins\ExmentSupportDesk\Alerts\Adapters;
use App\Plugins\ExmentSupportDesk\Alerts\Rules;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\File as ExmentFile;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * The customer's side, without login. See PublicRoutes for what keeps it
 * safe; the rules every method follows:
 *
 *  - a page shows one ticket (the token's) or one address's list, never more;
 *  - internal notes, other customers and agents' addresses never appear;
 *  - an unknown, expired and revoked token all get the same "not found";
 *  - every action is rate limited per IP and written to the access log.
 */
class PublicController extends Controller
{
    /** Whether resolve() moved from the link's ticket to the one it was merged into. */
    protected bool $followedMerge = false;

    protected function guard(): void
    {
        if (!Its::isInstalled() || !Its::portalOn()) {
            abort(404);
        }
    }

    /**
     * What was typed wrong is told on the form itself. Exment shows every exception, this one too, as its
     * error page to a browser that is logged in to the admin pages, so it is answered here.
     * The form is named and not "back": the last page of the session may be one of another tab.
     *
     * @param string $method
     * @param array<mixed> $parameters
     * @return mixed
     */
    public function callAction($method, $parameters)
    {
        try {
            return parent::callAction($method, $parameters);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $request = request();
            if ($request->expectsJson()) {
                throw $e;
            }
            $item = $request->input('item');
            $forms = [
                'postApply' => PublicRoutes::url('apply'),
                'postRequest' => PublicRoutes::url('request') . (is_scalar($item) ? '?item=' . urlencode(strval($item)) : ''),
                'postReply' => PublicRoutes::url('t', strval($request->route('token'))),
            ];

            return redirect($forms[$method] ?? url()->previous())->withErrors($e->errors())->withInput($request->except(['_token', 'files']));
        }
    }

    protected function page(string $view, array $data = [], int $status = 200)
    {
        return response()->view(Its::view('public.' . $view), array_merge([
            'title' => Its::setting('portal_title', 'サポートデスク'),
        ], $data), $status)->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'DENY')
            ->header('Cache-Control', 'no-store');
    }

    protected function notFound()
    {
        return $this->page('message', [
            'heading' => Lang::t('p_publiccontroller.page_not_found'),
            'text' => Lang::t('p_publiccontroller.the_link_has_expired_was'),
            'showMine' => true,
        ], 404);
    }

    protected function tooMany()
    {
        return $this->page('message', ['heading' => Lang::t('p_publiccontroller.please_wait'), 'text' => Lang::t('p_publiccontroller.too_many_actions_in_a')], 429);
    }

    // ---- home / request -------------------------------------------------

    public function home()
    {
        $this->guard();

        return $this->page('home', [
            'message' => Its::setting('portal_message', ''),
            'popular' => Knowledge::popular(6),
        ]);
    }

    /** Whether the logged-in user asks from their own address. */
    protected function isOwnAddress(string $email): bool
    {
        $user = \Exment::user();

        return isset($user) && Its::normalizeEmail(strval(optional($user->base_user)->getValue('email'))) === Its::normalizeEmail($email);
    }

    public function requestForm(Request $request)
    {
        $this->guard();
        // questions have one page; only an item of the request catalog keeps its own form
        if (!$request->has('item') && Portal\PortalController::open()) {
            $query = http_build_query(array_filter($request->only(['name', 'email', 'company']), 'is_scalar'));

            return redirect(PublicRoutes::url('inquiry') . ($query === '' ? '' : '?' . $query));
        }
        // the request catalog (Catalog): the menu, or the form of one item; an item
        // not there (or the catalog not used) is not found, as the post says
        $item = $request->has('item') ? Catalog::item($request->get('item')) : null;
        if ($request->has('item') && !isset($item)) {
            return $this->notFound();
        }

        return $this->page('request', [
            'catalog' => Catalog::publicItems(),
            'item' => isset($item) ? ['id' => intval($item->id), 'name' => strval(array_get(EncryptedText::of($item), 'name')), 'description' => strval(array_get(EncryptedText::of($item), 'description')),
                'approval' => boolval(array_get($item->value, 'needs_approval', '0')), 'fields' => Catalog::fields($item)] : null,
            'categories' => Tickets::options(Its::T_CATEGORY, 'name', function ($row) {
                return boolval(array_get($row->value, 'public', '1'));
            }),
            'descriptions' => Tickets::options(Its::T_CATEGORY, 'description'),
            'old' => [
                'name' => strval($request->get('name', '')),
                'email' => strval($request->get('email', '')),
                'company' => strval($request->get('company', '')),
            ],
        ]);
    }

    public function postRequest(Request $request)
    {
        $this->guard();
        if (!Tokens::allow('request', 5)) {
            return $this->tooMany();
        }
        // A field people do not see; bots fill it in.
        if (trim(strval($request->get('website', ''))) !== '') {
            return $this->page('message', ['heading' => Lang::t('p_publiccontroller.received'), 'text' => Lang::t('p_publiccontroller.thank_you')]);
        }

        // an item of the request catalog: its own fields instead of the subject and the text
        $item = $request->has('item') ? Catalog::item($request->get('item')) : null;
        if ($request->has('item') && !isset($item)) {
            return $this->notFound();
        }
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:200',
            'company' => 'nullable|string|max:200',
            'category' => 'nullable|integer',
            'subject' => isset($item) ? 'nullable|string|max:200' : 'required|string|max:200',
            'body' => isset($item) ? 'nullable|string|max:20000' : 'required|string|max:20000',
            'urgent' => 'nullable|in:1',
            'files.*' => 'file|max:10240',
        ], [], [
            'name' => Lang::t('p_publiccontroller.name'), 'email' => Lang::t('p_publiccontroller.mail_address'), 'subject' => Lang::t('p_publiccontroller.subject'), 'body' => Lang::t('p_publiccontroller.content'), 'files.*' => Lang::t('p_publiccontroller.attachments'),
        ]);

        $own = $this->isOwnAddress($data['email']);
        if (!$own) {
            SenderGuard::check($data['email']);
        }
        $files = VirusScan::customerUploads($request->file('files', []), 5);

        $catalogValues = [];
        if (isset($item)) {
            $answers = (array) $request->input('cf', []);
            $errors = \App\Plugins\ExmentSupportDesk\Alerts\CatalogSpec::validate(Catalog::fields($item), $answers);
            if (!empty($errors)) {
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }
            $catalogValues = Catalog::ticketValues($item, $answers, strval($data['body'] ?? ''));
            $data['subject'] = $catalogValues['subject'];
            $data['body'] = $catalogValues['description'];
        }

        $categories = Tickets::options(Its::T_CATEGORY);
        $body = trim($data['body']) . (!empty($data['company']) ? "\n\n（会社名: " . $data['company'] . '）' : '');
        // Anyone can type any address here. Until its owner opens the link
        // mailed to it, the ticket says so, and no contact is made from it
        // (a contact of a customer may write into that customer's tickets).
        // ...except a logged-in user of the portal asking from their own address ($own)
        $values = [
            'tags' => $own ? null : Tickets::TAG_UNVERIFIED,
            'subject' => $data['subject'],
            'description' => $body,
            'channel' => 'form',
            'requester_name' => $data['name'],
            'requester_email' => $data['email'],
            'category' => isset($categories[strval($data['category'] ?? '')]) ? $data['category'] : null,
            'priority' => !empty($data['urgent']) ? 'high' : Inbox::guessPriority($data['subject'] . "\n" . $data['body']),
        ];
        if (!empty($catalogValues)) {
            $values = array_merge($values, array_diff_key($catalogValues, ['subject' => 1, 'description' => 1]), [
                'tags' => implode(', ', array_filter([$values['tags'], $catalogValues['tags']])),
                'priority' => !empty($data['urgent']) ? 'high' : $catalogValues['priority'],
                'category' => $catalogValues['category'] ?? $values['category'],
            ]);
        }
        $ticket = Tickets::create($values, ['body' => $body], $files, $own);
        Catalog::askApproval($ticket);

        // The link goes only to the address, never on this page: else anyone
        // could ask in somebody else's name and read the agents' answers.
        $mailed = Inbox::acknowledge($ticket);

        return $this->page('message', [
            'heading' => Lang::t('p_publiccontroller.received'),
            'text' => Lang::t('p_publiccontroller.your_ticket_number_is') . array_get($ticket->value, 'ticket_no') . Lang::t('p_publiccontroller.x_2') . ($mailed
                ? Lang::t('p_publiccontroller.we_sent_a_confirmation_mail') . $data['email'] . Lang::t('p_publiccontroller.you_can_see_the_progress')
                : Lang::t('p_publiccontroller.we_could_not_send_the') . $data['email'] . Lang::t('p_publiccontroller.x')),
            'warnPassword' => Its::looksLikePassword($data['body']),
        ]);
    }

    // ---- the approval of a request (Catalog) -----------------------------

    /**
     * The page the approver opens from the mail. Here, not among the plugin's pages: an
     * approver is often no agent of the Support Desk (a manager), and the plugin's pages ask for its
     * role group. The Exment login is asked for still, and only the approver (or a system
     * administrator) may decide.
     *
     * @return mixed
     */
    protected function approvalTicket(Request $request, $id)
    {
        if (!Catalog::enabled()) {
            return $this->notFound();
        }
        if (\Exment::user() === null) {
            session()->put('url.intended', $request->fullUrl());

            return redirect(admin_url('auth/login'));
        }
        $ticket = Tickets::find($id);
        if (!isset($ticket) || empty(array_get($ticket->value, 'catalog')) || !Catalog::mayDecide($ticket)) {
            return $this->page('message', [
                'heading' => Lang::t('p_publiccontroller.you_cannot_approve_this_request'),
                'text' => Lang::t('p_publiccontroller.only_the_approvers_set_in'),
            ], 403);
        }

        return $ticket;
    }

    public function approvalPage(Request $request, $id)
    {
        $this->guard();
        $ticket = $this->approvalTicket($request, $id);
        if (!$ticket instanceof CustomValue) {
            return $ticket;
        }

        return $this->page('approval', ['ticket' => $ticket, 'states' => Lang::labels('words.approval_state', Catalog::APPROVAL_STATES)]);
    }

    public function postApproval(Request $request, $id)
    {
        $this->guard();
        if (!Tokens::allow('approval', 20)) {
            return $this->tooMany();
        }
        $ticket = $this->approvalTicket($request, $id);
        if (!$ticket instanceof CustomValue) {
            return $ticket;
        }
        $decision = strval($request->get('decision'));
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return redirect(Its::publicUrl('approval', strval($ticket->id)));
        }
        $approve = $decision === 'approve';
        if (!Catalog::decide($ticket, $approve, strval($request->get('comment', '')))) {
            return $this->page('message', ['heading' => Lang::t('p_publiccontroller.this_request_is_no_longer'), 'text' => Lang::t('p_publiccontroller.someone_else_decided_first_or')]);
        }

        return $this->page('message', [
            'heading' => $approve ? Lang::t('p_publiccontroller.approved') : Lang::t('p_publiccontroller.rejected'),
            'text' => $approve ? Lang::t('p_publiccontroller.an_agent_will_start_working') : Lang::t('p_publiccontroller.the_requester_was_told_by'),
        ]);
    }

    // ---- FAQ --------------------------------------------------------------

    public function faq(Request $request)
    {
        $this->guard();
        $q = trim(strval($request->get('q', '')));

        return $this->page('faq', [
            'q' => $q,
            'results' => $q !== '' ? Knowledge::search($q, true, 20) : [],
            'popular' => $q === '' ? Knowledge::popular(20) : [],
        ]);
    }

    public function faqSearch(Request $request)
    {
        $this->guard();
        if (!Tokens::allow('faq', 60)) {
            return response()->json(['items' => []], 429);
        }
        $items = array_map(function ($r) {
            return ['title' => $r['title'], 'snippet' => $r['snippet'], 'url' => Its::publicUrl('faq', strval($r['id']))];
        }, Knowledge::search(mb_substr(strval($request->get('q', '')), 0, 200), true, 5));

        return response()->json(['items' => $items]);
    }

    public function faqShow($id)
    {
        $this->guard();
        $row = Knowledge::find($id, true);
        if (!isset($row)) {
            return $this->notFound();
        }
        $key = 'sd_faq_seen_' . $row->id;
        if (!session()->has($key)) {
            session()->put($key, 1);
            Knowledge::bump($row, 'views');
        }

        return $this->page('faq_show', ['row' => $row, 'voted' => session()->get('sd_faq_vote_' . $row->id)]);
    }

    public function faqVote(Request $request, $id)
    {
        $this->guard();
        $row = Knowledge::find($id, true);
        if (!isset($row) || !Tokens::allow('vote', 20)) {
            return $this->notFound();
        }
        $key = 'sd_faq_vote_' . $row->id;
        if (!session()->has($key)) {
            $helpful = $request->get('helpful') === '1';
            session()->put($key, $helpful ? 'yes' : 'no');
            Knowledge::bump($row, $helpful ? 'helpful' : 'not_helpful');
        }

        return redirect(Its::publicUrl('faq', strval($row->id)));
    }

    // ---- my requests ------------------------------------------------------

    public function mineForm()
    {
        $this->guard();

        return $this->page('mine_form');
    }

    /**
     * Mail the list link to the address. The page says the same thing
     * whether the address is known or not, so nobody can use this form to
     * find out who our customers are.
     */
    public function postMine(Request $request)
    {
        $this->guard();
        if (!Tokens::allow('mine', 3)) {
            return $this->tooMany();
        }
        $email = Its::normalizeEmail(strval($request->get('email', '')));
        if (Its::isEmail($email)) {
            $ticket = Tickets::query()->where(Its::key(Its::T_TICKET, 'requester_email'), $email)->where(Its::key(Its::T_TICKET, 'customer_visible'), '1')->orderByDesc('id')->first();
            if (isset($ticket)) {
                $link = Its::publicUrl('mine', Tokens::forMine($email));
                $text = "ご依頼の一覧は、次のリンクから確認できます（" . Tokens::MINE_DAYS . " 日間有効・ログインは不要です）。\n\n{$link}\n\nこのメールに心当たりがないときは、何もしないでください。";
                try {
                    \Illuminate\Support\Facades\Mail::raw($text, function ($m) use ($email) {
                        $from = Mailer::fromAddress();
                        if (Its::isEmail($from)) {
                            $m->from($from, strval(Its::setting('support_name', '')) ?: null);
                        }
                        $m->to($email)->subject('【' . Its::setting('portal_title', 'サポートデスク') . '】ご依頼の一覧のリンク');
                    });
                } catch (\Throwable $e) {
                    \Log::warning('ExmentSupportDesk mine mail failed: ' . $e->getMessage());
                }
            }
            Tokens::log(null, null, 'mine_request');
        }

        return $this->page('message', [
            'heading' => Lang::t('p_publiccontroller.please_check_your_mail'),
            'text' => Lang::t('p_publiccontroller.if_there_are_requests_for'),
        ]);
    }

    public function mineList($token)
    {
        $this->guard();
        if (!Tokens::allow('open', 30)) {
            return $this->tooMany();
        }
        $row = Tokens::find(strval($token), Tokens::KIND_MINE);
        if (!isset($row) || empty($row->email)) {
            return $this->notFound();
        }
        Tokens::touch($row, 'mine_open');
        // the way back from a ticket of the list, in this browser (mineUrl)
        session()->put('sd_mine_link', encrypt(strval($token)));
        $tickets = Tickets::query()->where(Its::key(Its::T_TICKET, 'requester_email'), $row->email)->where(Its::key(Its::T_TICKET, 'customer_visible'), '1')
            ->orderByDesc('id')->limit(100)->get();
        $links = [];
        foreach ($tickets as $t) {
            $links[$t->id] = Tokens::linkFor(intval($t->id), $row->email);
        }

        return $this->page('mine_list', ['email' => $row->email, 'tickets' => $tickets, 'links' => $links]);
    }

    /** The list this browser opened, for a ticket of the same address; null when there is none (or it is over). */
    protected function mineUrl(object $row): ?string
    {
        $link = session()->get('sd_mine_link');
        if (!is_string($link)) {
            return null;
        }
        try {
            $token = strval(decrypt($link));
        } catch (\Throwable $e) {
            return null;
        }
        $mine = Tokens::find($token, Tokens::KIND_MINE);

        return isset($mine) && !empty($mine->email) && Its::normalizeEmail($mine->email) === Its::normalizeEmail($row->email ?? '') ? Its::publicUrl('mine', $token) : null;
    }

    // ---- one ticket ------------------------------------------------------

    /**
     * @return array{0: ?object, 1: ?CustomValue}
     */
    protected function resolve($token): array
    {
        $row = Tokens::find(strval($token), Tokens::KIND_TICKET);
        if (!isset($row)) {
            return [null, null];
        }
        $ticket = Tickets::find($row->ticket_id);
        if (!isset($ticket) || !boolval(array_get($ticket->value, 'customer_visible', '1'))) {
            return [null, null];
        }
        // A merged ticket shows the one it went into - only when the customer
        // could see the survivor anyway: shown to customers and asked by the
        // same address. The address on the link was never verified (the public
        // form takes any address), so following a merge always asks for the
        // one-time code sent to it (see otpPassed). Otherwise the link stays on
        // the merged ticket. A chain A -> B -> C is followed too.
        $this->followedMerge = false;
        $email = Its::normalizeEmail(strval($row->email ?: array_get($ticket->value, 'requester_email')));
        for ($hop = 0; $hop < 5; $hop++) {
            $into = array_get($ticket->value, 'merged_into');
            if (empty($into) || ($target = Tickets::find($into)) === null) {
                break;
            }
            if ($email === '' || !boolval(array_get($target->value, 'customer_visible', '1'))
                || Its::normalizeEmail(strval(array_get($target->value, 'requester_email'))) !== $email) {
                break;
            }
            $ticket = $target;
            $this->followedMerge = true;
        }

        return [$row, $ticket];
    }

    /**
     * Someone acted through a link mailed to the requester's address (or
     * entered the code sent to it): that address is theirs.
     */
    protected function addressShown(object $row, CustomValue $ticket): void
    {
        $email = Its::normalizeEmail(strval($row->email ?? ''));
        if ($email !== '' && $email === Its::normalizeEmail(strval(array_get($ticket->value, 'requester_email')))) {
            Tickets::markAddressVerified($ticket);
        }
    }

    protected function otpPassed(object $row, CustomValue $ticket): bool
    {
        if (!$this->followedMerge && !boolval(array_get($ticket->value, 'require_otp', '0'))) {
            return true;
        }
        $until = intval(session()->get('sd_otp_ok_' . $row->id, 0));

        return $until > time();
    }

    public function ticket(Request $request, $token)
    {
        $this->guard();
        if (!Tokens::allow('open', 30)) {
            return $this->tooMany();
        }
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row)) {
            Tokens::log(null, null, 'bad_token');

            return $this->notFound();
        }
        if (!$this->otpPassed($row, $ticket)) {
            return $this->page('otp', ['mineUrl' => $this->mineUrl($row), 'token' => $token, 'email' => $this->maskEmail(strval($row->email ?: array_get($ticket->value, 'requester_email'))), 'sent' => session()->get('sd_otp_sent_' . $row->id)]);
        }

        // The rating links in the mail only pre-select the stars; saving is a
        // POST. Mail scanners (Outlook Safe Links and the like) open every
        // link in a mail, and a GET that saved would rate on their behalf.
        $rate = intval($request->get('rate', 0));
        $rated = $rate >= 1 && $rate <= 5 ? $rate : null;
        Tokens::touch($row, 'open');

        return $this->page('ticket', [
            'mineUrl' => $this->mineUrl($row),
            'token' => $token,
            'ticket' => $ticket,
            'messages' => Tickets::messages($ticket, true),
            'files' => Tickets::files($ticket, true),
            'labels' => Tickets::labels([$ticket]),
            'rated' => $rated,
            'flash' => session()->get('sd_flash'),
        ]);
    }

    /** 「通話をお願いする」: a line to the agents; they send the link from the ticket. */
    public function postCallRequest(Request $request, $token)
    {
        $this->guard();
        if (!GuestCall::enabled()) {
            return $this->notFound();
        }
        if (!Tokens::allow('call_request', 3)) {
            return $this->tooMany();
        }
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row) || !$this->otpPassed($row, $ticket)) {
            return $this->notFound();
        }
        // only a ticket still going: a call is not asked for (nor a closed ticket opened) by a POST
        if (!in_array(strval(array_get($ticket->value, 'status')), Its::ACTIVE_STATUSES, true)) {
            return $this->notFound();
        }
        $when = trim(mb_substr(strval($request->input('when', '')), 0, 200));
        $email = strval($row->email ?: array_get($ticket->value, 'requester_email'));
        Tickets::customerWrote($ticket, '📞 通話をお願いしたいです。' . ($when !== '' ? "\n都合のよい時間：" . $when : ''), 'portal', $email, strval(array_get($ticket->value, 'requester_name')));
        Tokens::touch($row, 'call_request');
        session()->flash('sd_flash', Lang::t('p_publiccontroller.your_call_request_was_sent'));

        return redirect(Its::publicUrl('t', strval($token)));
    }

    public function postReply(Request $request, $token)
    {
        $this->guard();
        if (!Tokens::allow('reply', 10)) {
            return $this->tooMany();
        }
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row) || !$this->otpPassed($row, $ticket)) {
            return $this->notFound();
        }
        $data = $request->validate(['body' => 'required|string|max:20000', 'files.*' => 'file|max:10240'], [], ['body' => Lang::t('p_publiccontroller.content'), 'files.*' => Lang::t('p_publiccontroller.attachments')]);
        $files = VirusScan::customerUploads($request->file('files', []), 5);
        $this->addressShown($row, $ticket);
        $email = strval($row->email ?: array_get($ticket->value, 'requester_email'));
        $after = Tickets::customerWrote($ticket, trim($data['body']), 'portal', $email, strval(array_get($ticket->value, 'requester_name')), null, $files);
        Tokens::touch($row, 'reply');

        if (intval($after->id) !== intval($ticket->id)) {
            // The old ticket was long closed: send them to the new one.
            return redirect(Tokens::linkFor(intval($after->id), $email));
        }
        session()->flash('sd_flash', Lang::t('p_publiccontroller.sent_an_agent_will_reply') . (Its::looksLikePassword($data['body']) ? Lang::t('p_publiccontroller.this_seemed_to_include_a') : ''));

        return redirect(Its::publicUrl('t', strval($token)));
    }

    public function postSolved($token)
    {
        $this->guard();
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row) || !$this->otpPassed($row, $ticket) || !Tokens::allow('reply', 10)) {
            return $this->notFound();
        }
        if (in_array(array_get($ticket->value, 'status'), Its::ACTIVE_STATUSES, true)) {
            Tickets::addMessage($ticket, ['kind' => 'system', 'body' => 'お客様が「解決した」を押しました。', 'via' => 'portal']);
            $ticket->setValue(['status' => 'resolved']);
            $ticket->save();
            Tokens::touch($row, 'solved');
            $this->addressShown($row, $ticket);
        }
        session()->flash('sd_flash', Lang::t('p_publiccontroller.thank_you_it_is_marked'));

        return redirect(Its::publicUrl('t', strval($token)));
    }

    public function postRate(Request $request, $token)
    {
        $this->guard();
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row) || !$this->otpPassed($row, $ticket) || !Tokens::allow('reply', 10)) {
            return $this->notFound();
        }
        $rate = intval($request->get('rate', 0));
        $values = [];
        if ($rate >= 1 && $rate <= 5) {
            $values['csat'] = $rate;
        }
        $comment = trim(mb_substr(strval($request->get('comment', '')), 0, 2000));
        if ($comment !== '') {
            $values['csat_comment'] = $comment;
        }
        if (!empty($values)) {
            $ticket->setValue($values);
            $ticket->save();
            Tokens::touch($row, 'rate');
            $this->addressShown($row, $ticket);
        }
        session()->flash('sd_flash', Lang::t('p_publiccontroller.thank_you_for_your_feedback'));

        return redirect(Its::publicUrl('t', strval($token)));
    }

    public function postOtpSend($token)
    {
        $this->guard();
        if (!Tokens::allow('otp_send', 3)) {
            return $this->tooMany();
        }
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row)) {
            return $this->notFound();
        }
        // A few codes an hour for one link, whatever the IP: a mailbox is not
        // flooded, and new codes do not give new tries (see Tokens::otpLocked).
        if (Tokens::otpLocked($row)) {
            return $this->page('message', ['heading' => Lang::t('p_publiccontroller.the_code_of_this_link'), 'text' => Lang::t('p_publiccontroller.wrong_codes_were_entered_several_2')], 429);
        }
        $email = strval($row->email ?: array_get($ticket->value, 'requester_email'));
        $code = Its::isEmail($email) ? Tokens::withLinkLock($row, function () use ($row) {
            return Tokens::canSendOtp($row) ? Tokens::newOtp($row) : null;
        }) : '';
        if ($code === null) {
            return $this->tooMany();
        }
        if ($code !== '') {
            try {
                \Illuminate\Support\Facades\Mail::raw("確認のコード: {$code}\n\n" . Tokens::OTP_MINUTES . " 分以内に画面に入れてください。\nこのメールに心当たりがないときは、何もしないでください。", function ($m) use ($email, $ticket) {
                    $from = Mailer::fromAddress();
                    if (Its::isEmail($from)) {
                        $m->from($from, strval(Its::setting('support_name', '')) ?: null);
                    }
                    $m->to($email)->subject('[' . array_get($ticket->value, 'ticket_no') . '] 確認のコード');
                });
            } catch (\Throwable $e) {
                \Log::warning('ExmentSupportDesk otp mail failed: ' . $e->getMessage());
            }
            Tokens::log($row->id, $row->ticket_id, 'otp_send');
        }
        session()->put('sd_otp_sent_' . $row->id, true);

        return redirect(Its::publicUrl('t', strval($token)));
    }

    public function postOtp(Request $request, $token)
    {
        $this->guard();
        if (!Tokens::allow('otp', 10)) {
            return $this->tooMany();
        }
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row)) {
            return $this->notFound();
        }
        if (Tokens::checkOtp($row, strval($request->get('code', '')))) {
            // Good for this browser for 12 hours.
            session()->put('sd_otp_ok_' . $row->id, time() + 12 * 3600);
            Tokens::log($row->id, $row->ticket_id, 'otp_ok');
            $this->addressShown($row, $ticket);
        } else {
            Tokens::log($row->id, $row->ticket_id, 'otp_ng');
            session()->flash('sd_otp_error', Tokens::otpLocked($row)
                ? Lang::t('p_publiccontroller.wrong_codes_were_entered_several')
                : Lang::t('p_publiccontroller.the_code_is_wrong_or'));
        }

        return redirect(Its::publicUrl('t', strval($token)));
    }

    /** An attachment of the ticket, only through its own link. */
    public function file($token, $uuid)
    {
        $this->guard();
        [$row, $ticket] = $this->resolve($token);
        if (!isset($row) || !$this->otpPassed($row, $ticket)) {
            return $this->notFound();
        }
        $match = null;
        foreach (Tickets::files($ticket, true) as $f) {
            if (hash_equals($f->uuid, strval($uuid))) {
                $match = $f;
            }
        }
        $file = isset($match) ? ExmentFile::getData($match->uuid) : null;
        if (!isset($file)) {
            return $this->notFound();
        }
        $disk = Storage::disk(config('admin.upload.disk'));
        $path = $file->path;
        if (!$disk->exists($path)) {
            return $this->notFound();
        }
        Tokens::touch($row, 'file');

        return response($disk->get($path), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($match->name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    protected function maskEmail(string $email): string
    {
        if (!Its::isEmail($email)) {
            return Lang::t('p_publiccontroller.registered_mail_address');
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 2) . str_repeat('*', max(1, mb_strlen($local) - 2)) . '@' . $domain;
    }

    // ---- machine intake --------------------------------------------------

    protected function keyOk(Request $request): bool
    {
        $key = strval(Its::setting('intake_key', ''));
        $given = strval($request->header('X-SD-Key', $request->get('key', '')));

        return $key !== '' && $given !== '' && hash_equals($key, $given);
    }

    /**
     * POST /support/intake/alert  (JSON)
     *
     * With a sender's key: the body is read as that sender's tool
     * sends it (Zabbix, Mackerel, Alertmanager, Azure Monitor or the generic
     * fields), the sender may require a signature and its addresses, and a
     * recovery may resolve the ticket. With the old shared key, as before:
     * {"title": "...", "source": "web01.example.co.jp", "severity": "error",
     *  "detail": "...", "fingerprint": "optional", "customer": "code"}
     */
    public function intakeAlert(Request $request)
    {
        if (!Feature::on(Feature::PORTAL)) {
            abort(404);
        }
        if (!Its::isInstalled()) {
            return response()->json(['error' => 'not_installed'], 503);
        }
        // Guessing keys is slowed before any key is looked at.
        if (Tokens::blocked('intake_ng', 30)) {
            return response()->json(['error' => 'too_many_requests'], 429);
        }

        $source = IntakeSources::byKey(IntakeSources::keyOf($request));
        if (isset($source)) {
            if (!boolval($source->enabled)) {
                return response()->json(['error' => 'source_disabled'], 403);
            }
            if (!Rules::ipAllowed(strval($source->allowed_ips ?? ''), strval($request->ip()))) {
                Tokens::allow('intake_ng', 30);

                return response()->json(['error' => 'address_not_allowed'], 403);
            }
            if (boolval($source->require_signature) && !Rules::verify(
                IntakeSources::secretOf($source),
                strval($request->header('X-SD-Timestamp', '')),
                $request->getContent(),
                strval($request->header('X-SD-Signature', '')),
                time()
            )) {
                Tokens::allow('intake_ng', 30);

                return response()->json(['error' => 'bad_signature'], 401);
            }
            $options = IntakeSources::options($source);
            $limitKey = 'intake_s' . intval($source->id);
        } elseif (Its::setting('alert_shared_key', '1') === '1' && $this->keyOk($request)) {
            $options = IntakeSources::legacy();
            $limitKey = 'intake';
        } else {
            Tokens::allow('intake_ng', 30);

            return response()->json(['error' => 'unauthorized'], 401);
        }

        if (!Tokens::allow($limitKey, 120)) {
            return response()->json(['error' => 'too_many_requests'], 429);
        }
        if (strlen($request->getContent()) > 1024 * 1024) {
            return response()->json(['error' => 'too_large'], 413);
        }
        $data = $request->json()->all() ?: $request->all();
        if (!is_array($data)) {
            $data = [];
        }

        if ($options['legacy']) {
            if (empty($data['title']) && empty($data['message'])) {
                return response()->json(['error' => 'title is required'], 422);
            }

            return response()->json(Inbox::receiveAlert($data));
        }

        $events = Adapters::read($options['kind'], $data);
        IntakeSources::touch($source);
        if (empty($events)) {
            // a tool's test message, or a body that is not an alert: taken, nothing made
            return response()->json(['results' => [], 'message' => 'no alert in the body']);
        }
        $results = array_map(function ($event) use ($options) {
            return Inbox::receiveAlertEvent($event, $options);
        }, $events);

        return response()->json(count($results) === 1 ? $results[0] : ['results' => $results]);
    }

    /**
     * POST /support/intake/mail  (the raw RFC 822 message as the body)
     * For a Postfix pipe, or an inbound-mail service that can POST raw MIME.
     */
    public function intakeMail(Request $request)
    {
        if (!Feature::on(Feature::PORTAL)) {
            abort(404);
        }
        if (!Its::isInstalled()) {
            return response()->json(['error' => 'not_installed'], 503);
        }
        if (!$this->keyOk($request)) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        $raw = $request->getContent();
        if ($raw === '' || strlen($raw) > 30 * 1024 * 1024) {
            return response()->json(['error' => 'empty or too large'], 422);
        }

        return response()->json(['result' => Inbox::receiveRaw($raw)]);
    }
}
