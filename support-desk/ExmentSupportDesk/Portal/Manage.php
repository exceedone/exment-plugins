<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Desk;
use App\Plugins\ExmentSupportDesk\Feature;
use App\Plugins\ExmentSupportDesk\EncryptedText;
use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\Lang;
use App\Plugins\ExmentSupportDesk\Tickets;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** The management pages: the questions, the quotes, the keys and the maintenance contracts. */
class Manage extends Desk
{
    const TABS = ['inquiries', 'quotes', 'licenses', 'maintenance'];
    const PER = 50;
    /** a contract that ends in these days is marked */
    const SOON_DAYS = 60;

    protected function door()
    {
        if (!Feature::on(Feature::SALES_PORTAL)) {
            abort(404);
        }
        if ($r = $this->gate()) {
            return $r;
        }

        return Store::ready() ? null : redirect(Its::url('setup'));
    }

    protected function tabUrl(string $tab): string
    {
        return Its::url('manage') . '?tab=' . $tab;
    }

    // ---- the lists --------------------------------------------------------

    public function lists(Request $request)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $tab = in_array($request->query('tab'), static::TABS, true) ? $request->query('tab') : 'inquiries';
        $f = ['q' => mb_substr(trim(strval($request->query('q', ''))), 0, 100), 'state' => strval($request->query('state', '')), 'product' => strval($request->query('product', ''))];
        $products = Store::products();
        [$query, $states] = $this->{'query' . ucfirst($tab)}($f, $products);
        $rows = $query->paginate(static::PER)->appends(array_filter(['tab' => $tab] + $f, 'strlen'));

        return $this->view('manage.lists', [
            'tab' => $tab, 'tabs' => static::TABS, 'f' => $f, 'states' => $states, 'rows' => $rows,
            'products' => array_map(function ($p) {
                return strval($p['name'] ?? '');
            }, $products),
            'maintenanceProducts' => array_map(function ($p) {
                return strval($p['name'] ?? '');
            }, Store::products('for_maintenance')),
            'today' => Carbon::today(), 'soon' => Carbon::today()->addDays(static::SOON_DAYS),
            'editions' => array_map(function ($c) {
                return $c['label'];
            }, ProductSpec::choices($products)),
            'issuerReady' => Trials::issuerReady(),
            'ticketStatuses' => Its::words('status'),
        ]);
    }

    protected function like($query, string $table, string $q, array $columns): void
    {
        if ($q === '') {
            return;
        }
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $query->where(function ($w) use ($like, $table, $columns) {
            foreach ($columns as $column) {
                $w->orWhere(Its::key($table, $column), 'like', $like);
            }
        });
    }

    protected function queryInquiries(array $f, array $products): array
    {
        $boxes = [];
        foreach (Tickets::boxes() as $id => $box) {
            if (in_array($box['kind'] ?? '', ['product', 'general'], true)) {
                $boxes[] = strval($id);
            }
        }
        $query = Tickets::query()->where(function ($w) use ($boxes) {
            $w->whereNotNull(Its::key(Its::T_TICKET, 'product'))->orWhereIn(Its::key(Its::T_TICKET, 'category'), array_merge($boxes, array_map('intval', $boxes)));
        });
        if (isset($products[intval($f['product'])])) {
            $query->where(Its::key(Its::T_TICKET, 'product'), strval($products[intval($f['product'])]['name'] ?? ''));
        }
        $states = Its::words('status');
        if (isset($states[$f['state']])) {
            $query->where(Its::key(Its::T_TICKET, 'status'), $f['state']);
        }
        $this->like($query, Its::T_TICKET, $f['q'], ['ticket_no', 'subject', 'requester_name', 'requester_email']);

        return [$query->orderByDesc('id'), $states];
    }

    protected function queryQuotes(array $f, array $products): array
    {
        $query = Store::query(Its::T_QUOTE);
        $states = Lang::labels('manage.quote_status', PortalTables::QUOTE_STATUSES);
        if (isset($states[$f['state']])) {
            $query->where(Its::key(Its::T_QUOTE, 'status'), $f['state']);
        }
        if (isset($products[intval($f['product'])])) {
            $this->like($query, Its::T_QUOTE, strval($products[intval($f['product'])]['name'] ?? ''), ['lines']);
        }
        $this->like($query, Its::T_QUOTE, $f['q'], ['quote_no', 'company', 'person', 'email', 'invoice_no']);

        return [$query->orderByDesc('id'), $states];
    }

    protected function byProduct($query, string $table, string $product, array $products): void
    {
        if (isset($products[intval($product)])) {
            $query->whereIn(Its::key($table, 'product'), [$product, intval($product)]);
        }
    }

    protected function queryLicenses(array $f, array $products): array
    {
        $query = Store::query(Its::T_LICENSE);
        $states = Lang::labels('manage.license_status', PortalTables::LICENSE_STATUSES) + ['expired' => Lang::t('manage.expired')];
        $today = Carbon::today()->format('Y-m-d');
        if ($f['state'] === 'expired') {
            $query->where(Its::key(Its::T_LICENSE, 'status'), 'issued')->where(Its::key(Its::T_LICENSE, 'expires_on'), '<', $today);
        } elseif (isset($states[$f['state']])) {
            $query->where(Its::key(Its::T_LICENSE, 'status'), $f['state']);
        } else {
            // applications whose address was never proven are out of the way until asked for
            $query->where(Its::key(Its::T_LICENSE, 'status'), '<>', 'unverified');
        }
        $this->byProduct($query, Its::T_LICENSE, $f['product'], $products);
        $this->like($query, Its::T_LICENSE, $f['q'], ['license_no', 'license_key', 'company', 'person', 'email']);

        return [$query->orderByDesc('id'), $states];
    }

    protected function queryMaintenance(array $f, array $products): array
    {
        $query = Store::query(Its::T_MAINTENANCE);
        $endOn = Its::key(Its::T_MAINTENANCE, 'end_on');
        $end = $query->getQuery()->getGrammar()->wrap($endOn);
        $states = Lang::labels('manage.maintenance_state', ['active' => '期間中', 'soon' => 'まもなく終了', 'over' => '終了', 'unknown' => '期間が未登録']);
        $today = Carbon::today()->format('Y-m-d');
        $soon = Carbon::today()->addDays(static::SOON_DAYS)->format('Y-m-d');
        if ($f['state'] === 'active') {
            $query->where($endOn, '>=', $today);
        } elseif ($f['state'] === 'soon') {
            $query->where($endOn, '>=', $today)->where($endOn, '<=', $soon);
        } elseif ($f['state'] === 'over') {
            $query->where($endOn, '<', $today);
        } elseif ($f['state'] === 'unknown') {
            $query->where(function ($w) use ($endOn) {
                $w->whereNull($endOn)->orWhere($endOn, '');
            });
        }
        $this->byProduct($query, Its::T_MAINTENANCE, $f['product'], $products);
        $this->like($query, Its::T_MAINTENANCE, $f['q'], ['contract_no', 'customer_code', 'company', 'person', 'email', 'plan', 'tel']);

        return [$query->orderByRaw("case when $end is null or cast($end as char(10)) in ('null', '') then 1 else 0 end")
            ->orderBy($endOn)->orderByDesc('id'), $states];
    }

    // ---- one quote --------------------------------------------------------

    public function quote($id)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find(Its::T_QUOTE, $id);
        if (!isset($row)) {
            abort(404);
        }
        $lacks = [];
        foreach (array_keys(Documents::QUOTE_DOCS) as $doc) {
            $lacks[$doc] = array_map(function ($key) {
                return Lang::t('manage.issuer_' . $key);
            }, Documents::lacks($doc));
        }

        return $this->view('manage.quote', ['row' => $row, 'v' => EncryptedText::of($row), 'lines' => Store::lines($row), 'sum' => ProductSpec::totals(Store::lines($row)),
            'priced' => ProductSpec::priced(Store::lines($row)), 'lacks' => $lacks, 'docs' => array_keys(Documents::QUOTE_DOCS), 'seals' => Documents::seals($row), 'maySeal' => Documents::hasSeal() && Documents::maySeal($row),
            'statuses' => Lang::labels('manage.quote_status', PortalTables::QUOTE_STATUSES)]);
    }

    public function postQuoteSave(Request $request, $id)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find(Its::T_QUOTE, $id);
        if (!isset($row)) {
            abort(404);
        }
        $url = Its::url('manage/quote', strval($row->id));
        // what an issued invoice says is not changed afterwards
        if (strval(array_get($row->value, 'invoice_no')) !== '') {
            return $this->back($url, Lang::t('manage.invoiced_is_fixed'), true);
        }
        $lines = ProductSpec::agentLines($request->input('lines'));
        $sum = ProductSpec::totals($lines);
        $values = ['lines' => json_encode($lines, JSON_UNESCAPED_UNICODE), 'subtotal' => $sum['subtotal'], 'tax' => $sum['tax'], 'total' => $sum['total']];
        foreach (['company', 'department', 'person', 'email', 'tel', 'zip', 'address', 'doc_note'] as $key) {
            $values[$key] = mb_substr(trim(strval($request->input($key, ''))), 0, $key === 'doc_note' ? 2000 : 300) ?: null;
        }
        if ($request->input('status') === 'lost') {
            $values['status'] = 'lost';
        } elseif (array_get($row->value, 'status') === 'lost') {
            $values['status'] = $this->statusOf((array) $row->value);
        }
        // what is written now is not what the seal was put on, unless who writes may put it on
        if (Documents::seals($row) !== [] && !Documents::maySeal($row)) {
            $values['seals'] = null;
        }
        // an encrypted column is on the screen masked: sent back so, the value stays as it is
        Store::update($row, EncryptedText::changed($row, $values, (array) $request->all()));
        if (count($refused = EncryptedText::refused()) > 0) {
            return $this->back($url, Lang::t('p_desk.enter_whole', ['names' => implode(', ', $refused)]), true);
        }

        return $this->back($url, Lang::t('manage.saved'));
    }

    protected function statusOf(array $v): string
    {
        foreach (['invoice_no' => 'invoiced', 'delivery_no' => 'delivered', 'order_date' => 'ordered', 'quote_date' => 'quoted'] as $key => $status) {
            if (!empty($v[$key])) {
                return $status;
            }
        }

        return 'new';
    }

    /** Make a document: its number and its date. Made again, it keeps both. */
    public function postQuoteDoc(Request $request, $id)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find(Its::T_QUOTE, $id);
        $doc = strval($request->input('doc'));
        if (!isset($row, Documents::QUOTE_DOCS[$doc])) {
            abort(404);
        }
        $url = Its::url('manage/quote', strval($row->id));
        // the seal of a document that is made: on or off
        $seals = Documents::seals($row);
        if (in_array($request->input('seal'), ['0', '1'], true)) {
            if ($doc === 'order' || !Documents::drawable($row, $doc) || !Documents::maySeal($row)) {
                return $this->back($url, Lang::t('manage.may_not_seal'), true);
            }
            $on = $request->input('seal') === '1';
            Store::update($row, ['seals' => implode(',', $on ? array_unique(array_merge($seals, [$doc])) : array_diff($seals, [$doc])) ?: null]);

            return $this->back($url, Lang::t($on ? 'manage.sealed' : 'manage.unsealed'));
        }
        if (!ProductSpec::priced(Store::lines($row))) {
            return $this->back($url, Lang::t('manage.price_first'), true);
        }
        if (Documents::lacks($doc) !== []) {
            return $this->back($url, Lang::t('manage.issuer_lacks'), true);
        }
        [, $noColumn, $dateColumn] = Documents::QUOTE_DOCS[$doc];
        $date = strtotime(strval($request->input('date'))) ? Carbon::parse($request->input('date')) : Carbon::today();
        $values = [];
        // the order sheet is a form for the customer: its date is the day the order comes back (postQuoteOrdered)
        if ($doc !== 'order' && empty(array_get($row->value, $dateColumn))) {
            $values[$dateColumn] = $date->format('Y-m-d');
        }
        if ($doc === 'quote' && isset($values[$dateColumn])) {
            $values['valid_until'] = $date->copy()->addDays(30)->format('Y-m-d');
        }
        if ($doc === 'invoice' && isset($values[$dateColumn])) {
            // the end of the next month
            $values['due_date'] = $date->copy()->startOfMonth()->addMonth()->endOfMonth()->format('Y-m-d');
        }
        if ($doc !== 'order' && Documents::hasSeal() && Documents::maySeal($row)) {
            $values['seals'] = implode(',', array_unique(array_merge($seals, [$doc])));
        }
        $save = function (array $values) use ($row) {
            $values['status'] = $this->statusOf(array_merge((array) $row->value, $values));
            Store::update($row, $values);
        };
        if (empty(array_get($row->value, $noColumn))) {
            Store::withNumber(Its::T_QUOTE, $noColumn, ['quote' => 'Q', 'order' => 'O', 'delivery' => 'D', 'invoice' => 'I'][$doc], function (string $no) use ($save, $values, $noColumn) {
                $save([$noColumn => $no] + $values);
            });
        } else {
            $save($values);
        }

        return $this->back($url, Lang::t('manage.document_made'));
    }

    /** The order came: its day, and the state. */
    public function postQuoteOrdered(Request $request, $id)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find(Its::T_QUOTE, $id);
        if (!isset($row)) {
            abort(404);
        }
        if (empty(array_get($row->value, 'order_date'))) {
            $values = ['order_date' => Carbon::today()->format('Y-m-d')];
            Store::update($row, $values + ['status' => $this->statusOf(array_merge((array) $row->value, $values))]);
        }

        return $this->back(Its::url('manage/quote', strval($row->id)), Lang::t('manage.order_received'));
    }

    public function pdf(string $table, $id, string $doc)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find($table, $id);
        if (!isset($row) || !Documents::drawable($row, $doc)) {
            abort(404);
        }

        return Documents::response($row, $doc);
    }

    /** Mail the customer the page of a document (Links::CLAIM). */
    public function postSend(string $table, $id, string $doc)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find($table, $id);
        $url = $table === Its::T_QUOTE ? Its::url('manage/quote', strval($id)) : $this->tabUrl('licenses');
        if (!isset($row) || !Documents::drawable($row, $doc)) {
            return $this->back($url, Lang::t('manage.make_first'), true);
        }
        $email = strval(array_get($row->value, 'email'));
        $token = Links::issue(Links::CLAIM, $doc, $table, intval($row->id));
        $name = $doc === Documents::LICENSE ? 'ライセンス証書' : Documents::QUOTE_DOCS[$doc][0];
        $issuer = Documents::issuer()['name'];
        $text = trim(strval(array_get($row->value, 'company')) . "\n" . strval(array_get($row->value, 'person')) . " 様\n\nお世話になっております。" . ($issuer !== '' ? $issuer . 'です。' : '')
            . "\n{$name}をお送りします。次のページからダウンロードしてください（24 時間有効です）。\n確認のため、このメールアドレスにお送りする 6 桁の確認コードの入力が必要です。\n\n" . Links::url(Links::CLAIM, $token) . "\n\n" . strval(Its::setting('signature', '')));
        $sent = PortalMail::send($email, $name . 'のご案内', $text);

        return $this->back($url, Lang::t($sent ? 'manage.sent' : 'manage.not_sent', ['email' => strval(EncryptedText::of($row)['email'] ?? '')]), !$sent);
    }

    /** Try again to issue the key of an application that waits. */
    public function postLicenseIssue($id)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $row = Store::find(Its::T_LICENSE, $id);
        if (!isset($row) || array_get($row->value, 'status') !== 'waiting') {
            abort(404);
        }
        $done = Trials::retry($row);

        return $this->back($this->tabUrl('licenses'), Lang::t($done ? 'manage.key_issued' : 'manage.key_not_issued'), !$done);
    }

    // ---- the contracts of a CSV -------------------------------------------

    public function postImport(Request $request)
    {
        if ($r = $this->door()) {
            return $r;
        }
        $url = $this->tabUrl('maintenance');
        $products = Store::products('for_maintenance');
        $product = intval($request->input('product'));
        $file = $request->file('csv');
        if (!isset($products[$product]) || !$file || !$file->isValid() || $file->getSize() > 5 * 1024 * 1024) {
            return $this->back($url, Lang::t('manage.import_choose'), true);
        }
        try {
            $read = MaintenanceCsv::read(strval(file_get_contents($file->getRealPath())));
        } catch (\InvalidArgumentException $e) {
            return $this->back($url, Lang::t('manage.import_' . $e->getMessage()), true);
        }
        [$made, $changed] = \DB::transaction(function () use ($read, $product) {
            $made = $changed = 0;
            foreach ($read['contracts'] as $c) {
                $row = Store::query(Its::T_MAINTENANCE)->where(Its::key(Its::T_MAINTENANCE, 'contract_no'), $c['contract_no'])->whereIn(Its::key(Its::T_MAINTENANCE, 'product'), [$product, strval($product)])->first();
                $values = array_filter($c, function ($v) {
                    return $v !== null && $v !== '';
                });
                if (!isset($row)) {
                    Store::create(Its::T_MAINTENANCE, $values + ['product' => $product, 'source' => 'csv']);
                    $made++;
                    continue;
                }
                $before = (array) $row->value;
                // an older CSV does not put back an older billing
                if (!empty($before['last_billed_on']) && ($values['last_billed_on'] ?? '') < substr(strval($before['last_billed_on']), 0, 10)) {
                    unset($values['last_billed_on'], $values['amount']);
                }
                // the name a person corrected stays
                if (!empty($before['company'])) {
                    unset($values['company']);
                }
                $new = array_filter($values, function ($v, $k) use ($before) {
                    return strval($before[$k] ?? '') !== strval($v);
                }, ARRAY_FILTER_USE_BOTH);
                if (!empty($new)) {
                    Store::update($row, $new);
                    $changed++;
                }
            }

            return [$made, $changed];
        });

        return $this->back($url, Lang::t('manage.imported', ['rows' => $read['rows'], 'made' => $made, 'changed' => $changed])
            . (in_array('end_on', $read['columns'], true) ? '' : ' ' . Lang::t('manage.import_no_term')));
    }
}
