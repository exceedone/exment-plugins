<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\EncryptedText;
use App\Plugins\ExmentSupportDesk\Feature;
use App\Plugins\ExmentSupportDesk\Inbox;
use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\Lang;
use App\Plugins\ExmentSupportDesk\PublicController;
use App\Plugins\ExmentSupportDesk\PublicRoutes;
use App\Plugins\ExmentSupportDesk\SenderGuard;
use App\Plugins\ExmentSupportDesk\Tickets;
use App\Plugins\ExmentSupportDesk\Tokens;
use App\Plugins\ExmentSupportDesk\VirusScan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The public pages of the products: a question, a quote, a trial key, and the download of
 * what was made. No login (see PublicRoutes for what protects them).
 */
class PortalController extends PublicController
{
    /** a question that is about no product */
    const OTHER = 'other';

    public static function open(): bool
    {
        return Its::isInstalled() && Its::portalOn() && Feature::on(Feature::SALES_PORTAL) && Store::ready();
    }

    /** The page for a question: this one when it is used, else the form of requests. */
    public static function askPath(): string
    {
        return static::open() ? 'inquiry' : 'request';
    }

    /** @return array<int|string, string> what a question can be about: the products, and anything else */
    protected function subjects(): array
    {
        return array_column(Store::products('for_inquiry'), 'name', 'code') + [static::OTHER => Lang::t('portal.other_product')];
    }

    protected function door(): void
    {
        if (!static::open()) {
            abort(404);
        }
    }

    protected function url(string $path): string
    {
        return PublicRoutes::url($path);
    }

    protected function message(string $heading, string $text, int $status = 200)
    {
        return $this->page('message', ['heading' => Lang::t($heading), 'text' => Lang::t($text)], $status);
    }

    /** @return array<string, string> the rules of who asks */
    protected function personRules(bool $company = false): array
    {
        return ['company' => ($company ? 'required' : 'nullable') . '|string|max:200', 'department' => 'nullable|string|max:100', 'person' => 'required|string|max:100',
            'email' => 'required|email|max:200', 'tel' => 'nullable|string|max:30', 'zip' => 'nullable|string|max:10', 'address' => 'nullable|string|max:300'];
    }

    /** @return array<string, string> the names of the fields in the messages */
    protected function names(): array
    {
        $out = [];
        foreach (['company', 'department', 'person', 'email', 'tel', 'zip', 'address', 'product', 'subject', 'body', 'note'] as $key) {
            $out[$key] = Lang::t('portal.' . $key);
        }

        return $out;
    }

    protected function isBot(Request $request): bool
    {
        return trim(strval($request->input('website', ''))) !== '';
    }

    protected function person(array $data): array
    {
        $out = array_intersect_key($data, array_flip(['company', 'department', 'person', 'email', 'tel', 'zip', 'address']));
        $out['email'] = Its::normalizeEmail($out['email']);

        return array_filter($out, function ($v) {
            return $v !== null && $v !== '';
        });
    }

    // ---- the page of the requests: a question, a quote and trial keys, one or more at once ----

    public function inquiry(Request $request)
    {
        return $this->apply($request, 'inquiry');
    }

    public function quote(Request $request)
    {
        return $this->apply($request, 'quote');
    }

    public function trial(Request $request)
    {
        return $this->apply($request, 'trial');
    }

    public function apply(Request $request, string $tab = 'inquiry')
    {
        $this->door();

        return $this->page('apply', ['tab' => $tab, 'products' => $this->subjects(), 'chosen' => strval($request->query('product', '')),
            'choices' => ProductSpec::choices(Store::products('for_quote')), 'trials' => $this->trialsByProduct(), 'until' => Trials::expiry(),
            'prefill' => array_map(function ($v) {
                return is_scalar($v) ? strval($v) : '';
            }, ['person' => $request->query('name'), 'email' => $request->query('email'), 'company' => $request->query('company')])]);
    }

    /** What the form asks for: a tab counts when something is written in it. @return array<string, bool> */
    protected function wanted(Request $request): array
    {
        $filled = function ($value): bool {
            return is_scalar($value) && !in_array(trim(strval($value)), ['', '0'], true);
        };
        $any = function ($values) use ($filled): bool {
            return is_array($values) && array_filter($values, $filled) !== [];
        };

        return ['inquiry' => $filled($request->input('subject')) || $filled($request->input('body')) || !empty($request->file('files')),
            'quote' => $any($request->input('qty')) || $any($request->input('maint')) || $filled($request->input('note')), 'trial' => $any($request->input('trial'))];
    }

    public function postApply(Request $request)
    {
        $this->door();
        if (!Tokens::allow('request', 5)) {
            return $this->tooMany();
        }
        if ($this->isBot($request)) {
            return $this->message('p_publiccontroller.received', 'p_publiccontroller.thank_you');
        }

        // a list where a text belongs (or the reverse) is not from the page: it is dropped, so the page can show the rest again
        $texts = array_merge(array_keys($this->names()), ['tab']);
        $request->merge(array_map(function ($v) {
            return is_scalar($v) ? $v : null;
        }, $request->only($texts)) + array_map(function ($v) {
            return array_filter(is_array($v) ? $v : [], 'is_scalar');
        }, $request->only(['qty', 'maint', 'trial'])));

        // everything is checked before anything is written
        $want = $this->wanted($request);
        if (!in_array(true, $want, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['tab' => Lang::t('portal.nothing_chosen')]);
        }
        $products = $this->subjects();
        $rules = $this->personRules($want['quote'] || $want['trial']);
        if ($want['inquiry']) {
            $rules += ['product' => ['required', 'string', \Illuminate\Validation\Rule::in(array_map('strval', array_keys($products)))], 'subject' => 'required|string|max:200', 'body' => 'required|string|max:20000', 'files.*' => 'file|max:10240'];
        }
        if ($want['quote']) {
            $rules += ['note' => 'nullable|string|max:5000'];
        }
        $data = $request->validate($rules, [], $this->names() + ['files.*' => Lang::t('p_publiccontroller.attachments')]);
        // a logged-in user may ask from their own address, whatever it is; a document goes to a company only
        $own = $this->isOwnAddress($data['email']);
        if (!$own || $want['quote'] || $want['trial']) {
            SenderGuard::check($data['email']);
        }
        $choices = $want['quote'] ? ProductSpec::choices(Store::products('for_quote')) : [];
        $lines = ProductSpec::lines($choices, $request->input('qty'), $request->input('maint'));
        foreach (array_intersect_key((array) $request->input('maint'), $choices) as $key => $maint) {
            if (in_array(strval($maint), [ProductSpec::WITH_MAINTENANCE, ProductSpec::MAINTENANCE_ONLY], true)
                && ProductSpec::lines($choices, [$key => $request->input('qty')[$key] ?? ''], [$key => $maint]) === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['qty' => Lang::t('portal.maintenance_needs_quantity', ['name' => $choices[$key]['label']])]);
            }
        }
        if (!ProductSpec::priced($lines) && $lines && trim(strval($data['note'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['note' => Lang::t('portal.note_needed')]);
        }
        if ($want['quote'] && empty($lines)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['qty' => Lang::t('portal.choose_a_product')]);
        }
        $trials = $this->chosenTrials($request->input('trial'));
        if ($want['trial'] && empty($trials)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['trial' => Lang::t('portal.choose_a_trial')]);
        }
        $files = $want['inquiry'] ? VirusScan::customerUploads($request->file('files', []), 5) : [];

        // each ticket says what came with it
        $also = array_filter(['inquiry' => $want['inquiry'] ? '製品への問い合わせ' : '', 'quote' => $lines ? '見積依頼' : '',
            'trial' => $trials ? 'トライアルキー（' . implode('、', array_column($trials, 'label')) . '）' : '']);
        $notes = $texts = [];
        $password = $want['inquiry'] && Its::looksLikePassword($data['body']);
        if ($want['inquiry']) {
            [$no, $mailed] = $this->makeInquiry($data, $data['product'] === static::OTHER ? 'その他' : $products[$data['product']], array_diff_key($also, ['inquiry' => 1]), $files, $own);
            $notes[] = ['inquiry_received', $no];
            $texts[] = Lang::t($mailed ? 'portal.inquiry_mailed' : 'portal.inquiry_not_mailed', ['no' => $no, 'email' => $data['email']]);
            if ($password) {
                $notes[] = ['password_warning', ''];
            }
        }
        $quoteId = null;
        $auto = false;
        if ($lines) {
            [$quoteId, $auto] = $this->makeQuote($data, $lines, array_diff_key($also, ['quote' => 1]));
        }
        if ($trials || $auto) {
            // a document has the names of the customer in it: nobody gets one before the code of the mail
            return $this->askCode($data['email'], ['rows' => $this->applyTrials($data, $trials), 'quote' => $quoteId, 'notes' => $notes]);
        }
        if ($lines) {
            $texts[] = Lang::t('portal.quote_by_agent');
        }

        return $this->page('message', ['heading' => Lang::t('p_publiccontroller.received'), 'text' => implode("\n", $texts), 'warnPassword' => $password]);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $also what was asked for with it
     * @param array<int, array<string, mixed>> $files
     * @param bool $own whether a logged-in user asks from their own address
     * @return array{0: string, 1: bool} the number of the ticket, and whether its mail went
     */
    protected function makeInquiry(array $data, string $product, array $also, array $files = [], bool $own = false): array
    {
        $body = trim($data['body']) . "\n\n製品: " . $product . (!empty($data['company']) ? "\n会社名: " . $data['company'] : '') . (!empty($data['tel']) ? "\n電話番号: " . $data['tel'] : '')
            . ($also ? "\n同時の依頼: " . implode('、', $also) : '');
        $box = $data['product'] === static::OTHER ? Store::box('general') : null;
        $ticket = Tickets::create([
            'tags' => $own ? null : Tickets::TAG_UNVERIFIED,
            'subject' => $data['subject'], 'description' => $body, 'channel' => 'form', 'product' => $product,
            'requester_name' => $data['person'], 'requester_email' => $data['email'], 'category' => $box ?? Store::box('product'),
            'priority' => Inbox::guessPriority($data['subject'] . "\n" . $data['body']),
        ], ['body' => $body], $files, $own);

        return [strval(array_get($ticket->value, 'ticket_no')), Inbox::acknowledge($ticket)];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, string> $also what was asked for with it
     * @return array{0: int, 1: bool} the quote, and whether its PDF is ready
     */
    protected function makeQuote(array $data, array $lines, array $also): array
    {
        // the page never shows the discount: it is in the document, which needs the code sent to an address of that company
        $customer = Tickets::customerByDomain(Its::normalizeEmail($data['email']));
        $discount = isset($customer) ? ProductSpec::discountRate(array_get($customer->value, 'quote_discount')) : 0;
        $lines = ProductSpec::discounted($lines, $discount);
        $auto = ProductSpec::priced($lines) && Documents::lacks('quote') === [];
        $sum = ProductSpec::totals($lines);
        $values = $this->person($data) + ['status' => $auto ? 'quoted' : 'new', 'request_note' => $data['note'] ?? null, 'lines' => json_encode($lines, JSON_UNESCAPED_UNICODE)];
        if ($auto) {
            $values += ['subtotal' => $sum['subtotal'], 'tax' => $sum['tax'], 'total' => $sum['total'],
                'quote_date' => Carbon::today()->format('Y-m-d'), 'valid_until' => Carbon::today()->addDays(30)->format('Y-m-d')];
            if (Its::setting('seal_auto', '0') === '1' && Documents::hasSeal()) {
                // written on the quote, so an agent sees it and may take it off
                $values['seals'] = 'quote';
            }
        }
        $row = Store::withNumber(Its::T_QUOTE, 'quote_no', 'Q', function (string $no) use ($values) {
            return Store::create(Its::T_QUOTE, ['quote_no' => $no] + $values);
        });

        // masked in the ticket where the site keeps the company of a quote encrypted, unless the ticket does too
        $company = strval(EncryptedText::into($row, Its::table(Its::T_TICKET), 'description')['company'] ?? $data['company']);
        $body = implode("\n", array_map(function ($l) {
            return '・' . $l['name'] . '  ' . $l['quantity'] . ' ' . $l['unit'];
        }, $lines)) . "\n\n見積番号: " . array_get($row->value, 'quote_no') . "\n会社名: " . $company . ($discount ? "\n割引: " . $discount . '%' : '') . (!empty($data['note']) ? "\n\nご要望:\n" . $data['note'] : '')
            . ($auto ? "\n\n見積書は自動で作成しました。お客様がメールの確認コードを入力すると、ダウンロードできます。" : "\n\n単価が決まっていない製品があるため、見積の作成が必要です。")
            . ($also ? "\n\n同時の依頼: " . implode('、', $also) : '');
        $values = ['tags' => Tickets::TAG_UNVERIFIED, 'subject' => '見積依頼: ' . $company, 'description' => $body, 'channel' => 'form',
            'requester_name' => $data['person'], 'requester_email' => $data['email'], 'category' => Store::box('quote')];
        $ticket = $auto ? Tickets::createDone($values, ['body' => $body], false) : Tickets::create($values, ['body' => $body], [], false);
        Store::update($row, ['ticket' => $ticket->id]);
        if (!$auto) {
            Inbox::acknowledge($ticket);
        }

        return [intval($row->id), $auto];
    }

    /** @return array<int|string, array<string, array<string, mixed>>> product id => its editions for a trial */
    protected function trialsByProduct(): array
    {
        $out = [];
        foreach (ProductSpec::choices(Store::products('for_trial'), true) as $key => $c) {
            $out[$c['product_id']][$key] = $c;
        }

        return $out;
    }

    /** The trials chosen: one edition of a product at most. @return array<int, array<string, mixed>> */
    protected function chosenTrials($input): array
    {
        $out = [];
        foreach ($this->trialsByProduct() as $id => $editions) {
            $key = is_array($input) && is_string($input[$id] ?? null) ? $input[$id] : '';
            if (isset($editions[$key])) {
                $out[] = $editions[$key];
            }
        }

        return $out;
    }

    /**
     * Write the applications; they wait for the code (askCode).
     *
     * @param array<string, mixed> $data who asks
     * @param array<int, array<string, mixed>> $trials rows of ProductSpec::choices()
     * @return array<int, int> their ids
     */
    protected function applyTrials(array $data, array $trials): array
    {
        $email = Its::normalizeEmail($data['email']);
        $ids = [];
        foreach ($trials as $c) {
            // one row waits for the code of an address and a product, however often the form is sent
            $row = Store::query(Its::T_LICENSE)->where(Its::key(Its::T_LICENSE, 'email'), $email)->where(Its::key(Its::T_LICENSE, 'status'), 'unverified')->get()->first(function ($r) use ($c) {
                return strval(array_get($r->value, 'product')) === strval($c['product_id']);
            });
            $values = $this->person($data) + ['kind' => 'trial', 'status' => 'unverified', 'product' => $c['product_id'], 'edition' => $c['edition'], 'quantity' => 1];
            if (isset($row)) {
                Store::update($row, $values);
            } else {
                $row = Store::create(Its::T_LICENSE, $values);
            }
            $ids[] = intval($row->id);
        }

        return $ids;
    }

    /**
     * Mail a code to an address and go to the page that asks for it: the only way to a document.
     *
     * @param array<string, mixed> $extra what the code opens. rows: trial applications, quote: the id of a quote,
     *     docs: documents an agent sent ([document, table, id]), notes: what to say of the rest ([word, product])
     */
    protected function askCode(string $email, array $extra)
    {
        $email = Its::normalizeEmail($email);
        // the codes belong to a row of sd_tokens; the same one for the same address, so its limits hold
        $hash = Tokens::hash('trial:' . $email);
        $tokenId = DB::table('sd_tokens')->where('token_hash', $hash)->value('id')
            ?? DB::table('sd_tokens')->insertGetId(['kind' => 'trial', 'token_hash' => $hash, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);
        $first = $extra['docs'][0] ?? (!empty($extra['rows']) ? [Documents::LICENSE, Its::T_LICENSE, $extra['rows'][0]] : ['quote', Its::T_QUOTE, $extra['quote'] ?? 0]);
        $token = Links::issue(Links::VERIFY, $first[0], $first[1], intval($first[2]), intval($tokenId), $extra);
        if (!$this->sendCode(DB::table('sd_tokens')->where('id', $tokenId)->first())) {
            session()->flash('sd_otp_error', Lang::t('portal.code_not_sent'));
        }

        return redirect(Links::url(Links::VERIFY, $token));
    }

    protected function sendCode(object $tokenRow): bool
    {
        $code = Tokens::withLinkLock($tokenRow, function () use ($tokenRow) {
            return Tokens::canSendOtp($tokenRow) ? Tokens::newOtp($tokenRow) : null;
        });
        if ($code === null) {
            return false;
        }

        return PortalMail::send(strval($tokenRow->email), Lang::t('portal.mail_code_subject'), Lang::t('portal.mail_code_body', ['code' => $code, 'minutes' => Tokens::OTP_MINUTES]));
    }

    /** @return array{0: ?object, 1: ?object} the link and the row of its codes */
    protected function verifying($token): array
    {
        $link = Links::find(strval($token), Links::VERIFY);

        return [$link, isset($link) ? DB::table('sd_tokens')->where('id', $link->token_id)->first() : null];
    }

    public function verify($token)
    {
        $this->door();
        [$link, $codes] = $this->verifying($token);
        if (!isset($link, $codes)) {
            return $this->message('portal.link_over', 'portal.link_over_trial', 404);
        }

        $extra = Links::extra($link);
        $quote = !empty($extra['quote']) ? Store::find(Its::T_QUOTE, $extra['quote']) : null;

        return $this->page('trial_verify', ['notes' => $extra['notes'] ?? [], 'quoteState' => !isset($quote) ? '' : (array_get($quote->value, 'status') === 'new' ? 'quote_received' : 'quote_is_ready'), 'token' => $token, 'email' => $this->maskEmail(strval($codes->email)), 'minutes' => Tokens::OTP_MINUTES]);
    }

    public function postVerifySend($token)
    {
        $this->door();
        [$link, $codes] = $this->verifying($token);
        if (!isset($link, $codes)) {
            return $this->message('portal.link_over', 'portal.link_over_trial', 404);
        }
        if (!Tokens::allow('otp', 5)) {
            return $this->tooMany();
        }
        if (!$this->sendCode($codes)) {
            session()->flash('sd_otp_error', Lang::t('portal.code_not_sent'));
        }

        return redirect(Links::url(Links::VERIFY, strval($token)));
    }

    public function postVerify(Request $request, $token)
    {
        $this->door();
        [$link, $codes] = $this->verifying($token);
        if (!isset($link, $codes)) {
            return $this->message('portal.link_over', 'portal.link_over_trial', 404);
        }
        if (!Tokens::allow('otp', 10)) {
            return $this->tooMany();
        }
        if (!Tokens::checkOtp($codes, strval($request->input('code')))) {
            session()->flash('sd_otp_error', Lang::t('portal.wrong_code'));

            return redirect(Links::url(Links::VERIFY, strval($token)));
        }
        $extra = Links::extra($link);
        // the address the code went to must still be the one of the document
        $own = function (string $table, $id) use ($codes) {
            $row = Store::find($table, $id);

            return isset($row) && Its::normalizeEmail(array_get($row->value, 'email')) === strval($codes->email) ? $row : null;
        };
        $rows = array_filter(array_map(function ($id) use ($own) {
            return $own(Its::T_LICENSE, $id);
        }, $extra['rows'] ?? []));
        $docs = array_values(array_filter($extra['docs'] ?? [], function ($d) use ($own) {
            $row = $own($d[1], $d[2]);

            return isset($row) && Documents::drawable($row, $d[0]);
        }));
        $notes = $extra['notes'] ?? [];
        $quote = !empty($extra['quote']) ? $own(Its::T_QUOTE, $extra['quote']) : null;
        if (!$rows && !$docs && !isset($quote)) {
            return $this->notFound();
        }
        Links::delete($link);

        if (isset($quote)) {
            // the ticket tells the agents that the customer got here
            $ticket = Tickets::find(array_get($quote->value, 'ticket'));
            if (isset($ticket)) {
                Tickets::markAddressVerified($ticket);
            }
            if (array_get($quote->value, 'status') !== 'new' && Documents::drawable($quote, 'quote')) {
                $docs[] = ['quote', Its::T_QUOTE, intval($quote->id)];
            } else {
                $notes[] = ['quote_by_agent', ''];
            }
        }
        $result = '';
        foreach ($rows as $row) {
            $result = Trials::issue($row);
            if ($result === Trials::ISSUED) {
                $docs[] = [Documents::LICENSE, Its::T_LICENSE, intval($row->id)];
            } else {
                $product = Store::find(Its::T_PRODUCT, array_get($row->value, 'product'));
                $notes[] = [$result === Trials::REPEATED ? 'trial_once' : 'trial_by_agent', isset($product) ? strval(array_get($product->value, 'name')) : ''];
            }
        }
        if ($docs === [] && count($notes) > 1) {
            return $this->page('message', ['heading' => Lang::t('p_publiccontroller.received'), 'text' => implode("\n", array_map(function ($n) {
                return ($n[1] !== '' ? $n[1] . ': ' : '') . Lang::t('portal.' . $n[0]);
            }, $notes))]);
        }
        if ($docs === []) {
            return $result === Trials::REPEATED ? $this->message('portal.trial_once', 'portal.trial_once_text') : $this->message('p_publiccontroller.received', 'portal.trial_by_agent');
        }

        $download = Links::issue(Links::DOWNLOAD, $docs[0][0], $docs[0][1], intval($docs[0][2]), null, ['docs' => $docs, 'notes' => $notes]);
        // only the browser the code was entered in may use the link
        session()->put('sd_portal_downloads', array_slice(array_merge((array) session()->get('sd_portal_downloads', []), [Tokens::hash($download)]), -10));

        return redirect(Links::url(Links::DOWNLOAD, $download));
    }

    // ---- the documents ----------------------------------------------------

    /** A download link, for the browser its code was entered in. */
    protected function downloading($token): ?object
    {
        return in_array(Tokens::hash(strval($token)), (array) session()->get('sd_portal_downloads', []), true) ? Links::find(strval($token), Links::DOWNLOAD) : null;
    }

    public function download($token)
    {
        $this->door();
        $link = $this->downloading($token);
        if (!isset($link)) {
            return $this->message('portal.link_over', 'portal.link_over_text', 404);
        }

        $items = [];
        foreach ($this->docsOf($link) as $n => [$doc, $table, $id]) {
            $row = Store::find($table, $id);
            if (isset($row)) {
                $items[$n] = ['doc' => $doc, 'name' => $doc === Documents::LICENSE ? Documents::productName($row) : strval(array_get($row->value, 'quote_no'))];
            }
        }

        return $this->page('download', ['token' => $token, 'items' => $items, 'notes' => Links::extra($link)['notes'] ?? [], 'doc' => $link->doc, 'seconds' => max(1, (int) Carbon::now()->diffInSeconds(Carbon::parse($link->expires_at), true))]);
    }

    /** The documents behind a link. @return array<int, array{0: string, 1: string, 2: int}> */
    protected function docsOf(object $link): array
    {
        return Links::extra($link)['docs'] ?? [[strval($link->doc), strval($link->target_table), intval($link->target_id)]];
    }

    public function file($token, $uuid = null)
    {
        $this->door();
        $link = $this->downloading($token);
        [$doc, $table, $id] = (isset($link) ? $this->docsOf($link)[intval(request()->query('n', 0))] ?? null : null) ?? ['', '', 0];
        $row = $doc !== '' ? Store::find($table, $id) : null;
        if (!isset($row) || !Documents::drawable($row, $doc)) {
            return $this->message('portal.link_over', 'portal.link_over_text', 404);
        }
        if (!Tokens::allow('file', 20)) {
            return $this->tooMany();
        }

        return Documents::response($row, $doc);
    }

    /** The page mailed by an agent: its button mails a code to the address of the document. */
    public function claim($token)
    {
        $this->door();
        $link = Links::find(strval($token), Links::CLAIM);
        if (!isset($link)) {
            return $this->message('portal.link_over', 'portal.link_over_mail', 404);
        }

        $row = Store::find($link->target_table, $link->target_id);

        return $this->page('claim', ['token' => $token, 'doc' => $link->doc, 'email' => $this->maskEmail(strval(isset($row) ? array_get($row->value, 'email') : ''))]);
    }

    public function postClaim($token)
    {
        $this->door();
        $link = Links::find(strval($token), Links::CLAIM);
        $row = isset($link) ? Store::find($link->target_table, $link->target_id) : null;
        if (!isset($row) || !Its::isEmail($email = Its::normalizeEmail(array_get($row->value, 'email')))) {
            return $this->message('portal.link_over', 'portal.link_over_mail', 404);
        }
        if (!Tokens::allow('otp', 5)) {
            return $this->tooMany();
        }

        return $this->askCode($email, ['docs' => [[$link->doc, $link->target_table, intval($link->target_id)]]]);
    }
}
