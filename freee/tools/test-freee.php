<?php
// ExmentFreee: the API (FreeeApi) and the mapping (Mapper) with a fake freee at
// https://freee.invalid and https://accounts.freee.invalid. Nothing reaches the real freee: a call
// to any other address fails the test. Plain PHP (CI):
//   php freee/tools/test-freee.php
$dir = dirname(__DIR__) . '/ExmentFreee';
require $dir . '/FreeeException.php';
require $dir . '/FreeeApi.php';
require $dir . '/Mapper.php';

use App\Plugins\ExmentFreee\FreeeApi;
use App\Plugins\ExmentFreee\FreeeException;
use App\Plugins\ExmentFreee\Mapper;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

const API = 'https://freee.invalid';
const ACC = 'https://accounts.freee.invalid';
const SECRET = 'the-client-secret-XYZ';
const TOKEN = 'the-access-token-ABC';

$calls = [];
$fail429 = 0;
$send = function (string $method, string $url, array $headers, ?string $body) use (&$calls, &$fail429) {
    $calls[] = [$method, $url, $headers, $body];
    if (strpos($url, API . '/') !== 0 && strpos($url, ACC . '/') !== 0) {
        throw new \LogicException('the test called an address that is not the fake freee: ' . $url);
    }
    if ($url === ACC . '/public_api/token') {
        parse_str((string) $body, $form);
        if (($form['client_secret'] ?? '') !== SECRET) {
            return [401, [], json_encode(['error' => 'invalid_client'])];
        }
        if (($form['grant_type'] ?? '') === 'authorization_code' && ($form['code'] ?? '') === 'good') {
            return [200, [], json_encode(['access_token' => TOKEN, 'refresh_token' => 'refresh-1', 'expires_in' => 21600, 'company_id' => 12345])];
        }
        if (($form['grant_type'] ?? '') === 'refresh_token' && ($form['refresh_token'] ?? '') === 'refresh-1') {
            return [200, [], json_encode(['access_token' => 'new-token', 'refresh_token' => 'refresh-2', 'expires_in' => 21600])];
        }
        return [400, [], json_encode(['error' => 'invalid_grant'])];
    }
    if (($headers['Authorization'] ?? '') !== 'Bearer ' . TOKEN) {
        return [401, [], '{}'];
    }
    $parts = parse_url($url);
    parse_str($parts['query'] ?? '', $q);
    if ($parts['path'] === '/api/1/partners' && $method === 'GET') {
        if ($fail429 > 0) {
            $fail429--;
            return [429, ['x-ratelimit-reset' => '2'], ''];
        }
        $rows = [];
        for ($i = (int) $q['offset'] + 1; $i <= min(230, (int) $q['offset'] + (int) $q['limit']); $i++) {
            $rows[] = ['id' => $i, 'name' => 'P' . $i];
        }
        return [200, [], json_encode(['partners' => $rows])];
    }
    if ($method === 'POST' && $parts['path'] === '/api/1/deals') {
        return [201, [], json_encode(['deal' => ['id' => 777] + (array) json_decode((string) $body, true)])];
    }
    if ($method === 'PUT' && $parts['path'] === '/api/1/partners/5') {
        return [400, [], json_encode(['status_code' => 400, 'errors' => [['type' => 'validation', 'messages' => ['name は既に使われています']]]])];
    }
    return [404, [], '{}'];
};
$slept = [];
$api = new FreeeApi($send, API, ACC, function (int $s) use (&$slept) { $slept[] = $s; });

// ---- OAuth
parse_str((string) parse_url(FreeeApi::authorizeUrl('client-1', 'https://ex.example.com/sync/oauth/callback/freee', 'st', ACC), PHP_URL_QUERY), $q);
$check('authorize: code, the app, the callback, the state, the company chosen', $q === ['response_type' => 'code', 'client_id' => 'client-1',
    'redirect_uri' => 'https://ex.example.com/sync/oauth/callback/freee', 'state' => 'st', 'prompt' => 'select_company'], $q);
$check('authorize: the real freee by default', strpos(FreeeApi::authorizeUrl('c', 'r', 's'), 'https://accounts.secure.freee.co.jp/public_api/authorize?') === 0);
$t = $api->tokenFromCode('client-1', SECRET, 'good', 'cb', 1000);
$check('token from the code, with the company', $t === ['access_token' => TOKEN, 'refresh_token' => 'refresh-1', 'expires_at' => 1000 + 21600, 'company_id' => 12345], $t);
$check('the secret in the body of a POST, not in the address', end($calls)[0] === 'POST' && strpos(end($calls)[1], SECRET) === false && strpos((string) end($calls)[3], SECRET) !== false);
$t = $api->tokenFromRefresh('client-1', SECRET, 'refresh-1', 2000);
$check('refresh: a new refresh token (freee renews it)', $t['access_token'] === 'new-token' && $t['refresh_token'] === 'refresh-2', $t);
try {
    $api->tokenFromCode('client-1', 'wrong-QQQ', 'good', 'cb');
    $check('a wrong secret is refused', false);
} catch (FreeeException $e) {
    $check('a wrong secret: the code of the error, no secret in the message', $e->reason === 'token' && strpos($e->getMessage(), 'wrong-QQQ') === false, $e->getMessage());
}

// ---- lists: offset / limit, the token in the header only, 429
$calls = [];
$rows = $api->all(TOKEN, 'api/1/partners', 'partners', ['company_id' => 12345], 100);
$check('230 partners in 3 pages of 100', count($rows) === 230 && count($calls) === 3, count($rows));
$check('company_id, offset and limit on every page; the token in the header only', array_reduce($calls, fn ($ok, $c) => $ok && strpos($c[1], 'company_id=12345') !== false
    && strpos($c[1], 'limit=100') !== false && strpos($c[1], TOKEN) === false && $c[2]['Authorization'] === 'Bearer ' . TOKEN, true));
$fail429 = 2;
$slept = [];
$rows = $api->all(TOKEN, 'api/1/partners', 'partners', ['company_id' => 1], 500);
$check('429 twice: waited as freee said, then read', count($rows) === 230 && $slept === [2, 2], $slept);

// ---- writes: only partners, items, deals (create, update); never a payment or a deletion
$made = $api->post(TOKEN, 'api/1/deals', ['company_id' => 1, 'type' => 'income']);
$check('post a deal: the answer of freee', ($made['deal']['id'] ?? null) === 777);
$calls = [];
foreach ([['POST', 'api/1/deals/777/payments'], ['POST', 'api/1/walletables'], ['PUT', 'api/1/deals/777/payments/1'], ['POST', 'api/1/invoices'], ['DELETE', 'api/1/deals/777']] as [$m, $p]) {
    try {
        $m === 'POST' ? $api->post(TOKEN, $p, []) : ($m === 'PUT' ? $api->put(TOKEN, $p, []) : FreeeApi::checkWrite($m, $p));
        $check("refused: $m $p", false);
    } catch (FreeeException $e) {
        $check("refused: $m $p", $e->reason === 'forbidden');
    }
}
$check('nothing was sent for them', $calls === [], $calls);
try {
    $api->put(TOKEN, 'api/1/partners/5', ['name' => 'x']);
    $check('an error of freee is told', false);
} catch (FreeeException $e) {
    $check('an error of freee: its message, not what was sent', strpos($e->getMessage(), 'name は既に使われています') !== false && strpos($e->getMessage(), TOKEN) === false, $e->getMessage());
}

// ---- the mapping
$c = Mapper::customer(['id' => 1, 'name' => 'テスト商事', 'long_name' => 'テスト商事株式会社', 'default_title' => '御中', 'phone' => '03-0000-0000',
    'invoice_registration_number' => 'T1234567890123', 'address_attributes' => ['zipcode' => '100-0001', 'street_name1' => '千代田区1-1', 'street_name2' => 'ビル 2F']]);
$check('a partner as a customer', $c === ['customer_name' => 'テスト商事', 'document_name' => 'テスト商事株式会社', 'honorific' => 'onchu', 'postal_code' => '100-0001',
    'address' => '千代田区1-1 ビル 2F', 'tel' => '03-0000-0000', 'registration_number' => 'T1234567890123', 'customer_type' => 'customer'], $c);
$p = Mapper::toPartner(['customer_name' => '山田 太郎', 'honorific' => 'sama', 'registration_number' => '1234567890123', 'postal_code' => '150-0001', 'address' => '渋谷区']);
$check('a customer as a partner (T added, 様, the address)', $p === ['name' => '山田 太郎', 'default_title' => '様', 'invoice_registration_number' => 'T1234567890123',
    'qualified_invoice_issuer' => true, 'address_attributes' => ['zipcode' => '150-0001', 'street_name1' => '渋谷区']], $p);
$check('a registration number that is not one: left out', !isset(Mapper::toPartner(['customer_name' => 'X', 'registration_number' => '12-34'])['invoice_registration_number']));
$check('an item: its name (30 characters)', Mapper::toItem(['item_name' => str_repeat('あ', 40)]) === ['name' => str_repeat('あ', 30)] && Mapper::item(['name' => '保守', 'code' => 'M1']) === ['item_name' => '保守', 'item_code' => 'M1']);
$words = require dirname(__DIR__) . '/ExmentFreee/resources/lang/ja/freee.php';
$t = fn (string $key, array $replace = []) => is_string($words[$key] ?? null) ? $words[$key] : $key;
$summary = Mapper::summaryOf($p, $t);
$check('the trial of a customer: readable names, no code of freee', ($summary['名前'] ?? null) === '山田 太郎' && ($summary['敬称'] ?? null) === '様'
    && ($summary['登録番号'] ?? null) === 'T1234567890123' && str_contains($summary['住所'] ?? '', '渋谷区') && !array_key_exists('qualified_invoice_issuer', $summary)
    && !array_key_exists('name', $summary), $summary);
$check('a payment: settled, kept, or less due', Mapper::hasPayment(['status' => 'settled'])
    && Mapper::hasPayment(['status' => 'unsettled', 'payments' => [['amount' => 10]]])
    && Mapper::hasPayment(['status' => 'unsettled', 'amount' => 100, 'due_amount' => 60])
    && !Mapper::hasPayment(['status' => 'unsettled', 'amount' => 100, 'due_amount' => 100, 'payments' => []]));
$check('the company of the links', Mapper::companyUse('12', 12, true) === 'ok'
    && Mapper::companyUse(null, 12, true) === 'keep'
    && Mapper::companyUse('12', 13, false) === 'keep'
    && Mapper::companyUse('12', 13, true) === 'changed');
$check('the state of a deal', Mapper::invoiceStatus(['status' => 'settled', 'amount' => 100, 'due_amount' => 0]) === 'paid'
    && Mapper::invoiceStatus(['status' => 'unsettled', 'amount' => 100, 'due_amount' => 40]) === 'partially_paid'
    && Mapper::invoiceStatus(['status' => 'unsettled', 'amount' => 100, 'due_amount' => 100]) === null);
$taxes = [
    ['code' => 21, 'name' => 'sales_with_tax', 'display_category' => 'tax_8', 'available' => true],
    ['code' => 129, 'name' => 'sales_with_tax', 'display_category' => 'tax_10', 'available' => true],
    ['code' => 156, 'name' => 'sales_with_tax', 'display_category' => 'tax_r8', 'available' => true],
    ['code' => 999, 'name' => 'sales_with_tax', 'display_category' => 'tax_5', 'available' => false],
    ['code' => 34, 'name' => 'purchase_with_tax', 'display_category' => 'tax_10', 'available' => true],
];
$check('the tax codes: 10 %, 8 % (reduced), an unavailable one, 0 %', Mapper::taxCode($taxes, '10') === 129 && Mapper::taxCode($taxes, 8) === 156
    && Mapper::taxCode($taxes, '5') === null && Mapper::taxCode($taxes, '0') === null && Mapper::taxCode($taxes, null) === null);
$d = Mapper::toDeal(['invoice_no' => 'INV-1', 'invoice_date' => '2026-11-30', 'due_date' => '2026-12-31', 'price_mode' => 'exclusive', 'total' => 3499], [
    ['item_name' => 'お弁当', 'quantity' => 3, 'unit' => '個', 'unit_price' => 1080, 'amount' => 3240, 'tax_rate' => '8'],
    ['item_name' => '※ 注記', 'line_type' => 'text'],
], 55, 801, $taxes);
$check('an invoice as a deal of sales: the partner, the number, the dates', ($d['deal']['type'] ?? null) === 'income' && $d['deal']['partner_id'] === 55 && $d['deal']['ref_number'] === 'INV-1'
    && $d['deal']['issue_date'] === '2026-11-30' && $d['deal']['due_date'] === '2026-12-31', $d);
$check('a row a line with a price, with the tax, 売上高 and the tax code; the text line left out', count($d['deal']['details']) === 1
    && $d['deal']['details'][0] === ['account_item_id' => 801, 'tax_code' => 156, 'amount' => 3499, 'description' => 'お弁当 × 3個'], $d['deal']['details']);
$d2 = Mapper::toDeal(['invoice_date' => '2026-11-30', 'price_mode' => 'exclusive', 'total' => 2200], [
    ['item_name' => 'A', 'quantity' => 1, 'unit_price' => 333, 'tax_rate' => '10'],
    ['item_name' => 'B', 'quantity' => 1, 'unit_price' => 1667, 'tax_rate' => '10'],
], 1, 801, $taxes);
$check('the rounding: the total as Exment has it, the difference on the largest row, told', array_sum(array_column($d2['deal']['details'], 'amount')) === 2200
    && $d2['deal']['details'][0]['amount'] === 366 && $d2['notes'] === ['rounding:1'], $d2);
$d3 = Mapper::toDeal(['invoice_date' => '2026-11-30', 'price_mode' => 'inclusive'], [['item_name' => 'X', 'amount' => 1100, 'tax_rate' => '10'], ['item_name' => 'Y', 'amount' => 500, 'tax_rate' => '0']], 1, 801, $taxes);
$check('with the tax: as it is; a rate freee has no tax for: told', $d3['deal']['details'][0]['amount'] === 1100 && $d3['missing_tax'] === ['Y'], $d3);

// the words of the plugin: the seven languages of Exment, with the keys of ja
$langDir = dirname(__DIR__) . '/ExmentFreee/resources/lang/';
$jaKeys = array_keys(require $langDir . 'ja/freee.php');
sort($jaKeys);
foreach (['en', 'vi', 'zh_CN', 'ko', 'de', 'es'] as $lang) {
    $file = $langDir . $lang . '/freee.php';
    $keys = is_file($file) ? array_keys(require $file) : [];
    sort($keys);
    $check('the words in ' . $lang, $keys === $jaKeys, ['missing' => array_values(array_diff($jaKeys, $keys)), 'extra' => array_values(array_diff($keys, $jaKeys))]);
}

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
