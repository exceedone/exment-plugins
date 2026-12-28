<?php
// ExmentMisoca: Misoca's data as the values of Exment's sales pack (Mapper), with the JSON of the
// API as documented (no real data here). Plain PHP (CI):
//   php misoca/tools/test-mapper.php
$dir = dirname(__DIR__) . '/ExmentMisoca';
require $dir . '/Mapper.php';

use App\Plugins\ExmentMisoca\Mapper;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the tax types
$check('the tax types', Mapper::rate('STANDARD_TAX_10') === 10 && Mapper::rate('REDUCED_TAX_8') === 8 && Mapper::rate('STANDARD_TAX_8') === 8
    && Mapper::rate('STANDARD_TAX_5') === 5 && Mapper::rate('EXEMPTED_TAX') === 0 && Mapper::rate('reduced_tax_8') === 8);
$check('an unknown tax type: null', Mapper::rate('NEW_TAX_12') === null && Mapper::rate(null) === null);

// the units, in the order the import reads them
$check('the units', Mapper::ORDER === ['contacts', 'dealing_items', 'estimates', 'invoices', 'delivery_slips']
    && array_keys(Mapper::OBJECTS) === Mapper::ORDER);
$check('no receipt (Misoca has no API for them)', !array_key_exists('receipts', Mapper::OBJECTS));

// a contact
$c = Mapper::customer(['id' => 11, 'recipient_name' => 'サンプル商事 株式会社', 'recipient_title' => '御中', 'zip_code' => '100-0001',
    'address1' => '東京都千代田区千代田1-1', 'address2' => 'サンプルビル 5F', 'tel' => '03-0000-0000', 'email' => 'billing@example.com']);
$check('a contact as a customer', $c['customer_name'] === 'サンプル商事 株式会社' && $c['honorific'] === 'onchu' && $c['postal_code'] === '100-0001'
    && $c['address'] === '東京都千代田区千代田1-1 サンプルビル 5F' && $c['email'] === 'billing@example.com' && $c['customer_type'] === 'customer', $c);
$check('様: a person', Mapper::customer(['recipient_name' => '山田 太郎', 'recipient_title' => '様'])['honorific'] === 'sama');
$check('another name of the field', Mapper::customer(['name' => 'B社'])['customer_name'] === 'B社');

// an item
$i = Mapper::item(['id' => 5, 'name' => '保守', 'unit_name' => '式', 'unit_price' => 50000, 'tax_type' => 'STANDARD_TAX_10', 'code' => 'M-1']);
$check('an item', $i === ['item_code' => 'M-1', 'item_name' => '保守', 'unit' => '式', 'unit_price' => 50000, 'tax_rate' => '10', 'active' => 1], $i);

// an invoice (the shape of the documentation; the numbers of a made-up one)
$invoice = [
    'id' => 7, 'invoice_number' => '202611-0002', 'issue_date' => '2026-10-31', 'payment_due_on' => '2026/11/30',
    'subject' => 'ライセンス追加', 'notes' => 'いつもありがとうございます。', 'contact_id' => 11,
    'items' => [
        ['name' => 'ライセンス（3 年 3 台）', 'quantity' => 2, 'unit_name' => '個', 'unit_price' => 15000, 'tax_type' => 'STANDARD_TAX_10', 'transaction_date' => '2026-10-16'],
        ['name' => '（送料は無料です）', 'quantity' => null, 'unit_price' => null, 'tax_type' => 'STANDARD_TAX_10'],
    ],
    'body' => ['total_amount' => 30000, 'tax' => 3000, 'total_amount_including_tax' => 33000],
];
$d = Mapper::document('invoices', $invoice);
$check('the invoice: Misoca\'s number, the dates, the subject, the note', $d['header'] === ['invoice_no' => '202611-0002', 'invoice_date' => '2026-10-31',
    'due_date' => '2026-11-30', 'subject' => 'ライセンス追加', 'note' => 'いつもありがとうございます。'], $d['header']);
$check('the lines: the name, quantity, unit, price, rate, the day of the line', $d['lines'][0] === ['sort_no' => 1, 'item_name' => 'ライセンス（3 年 3 台）',
    'quantity' => 2, 'unit' => '個', 'unit_price' => 15000, 'tax_rate' => '10', 'note' => '2026-10-16 納品分', 'line_type' => 'normal'], $d['lines'][0]);
$check('a line without a quantity and a price: a line of text', $d['lines'][1]['line_type'] === 'text');
$check('the totals agree: 33,000', Mapper::misocaTotal($invoice) === 33000 && Mapper::exmentTotal($d['lines']) === 33000);
$check('no unknown tax type', $d['unknown_tax'] === []);

// two rates; a total of Misoca that differs (another rounding) is seen
$lines = [['quantity' => 1, 'unit_price' => 50000, 'tax_rate' => '10'], ['quantity' => 3, 'unit_price' => 1080, 'tax_rate' => '8']];
$check('two rates: 50,000 + 3,240 + 5,000 + 259 = 58,499', Mapper::exmentTotal($lines) === 58499);
$check('the tax included', Mapper::exmentTotal([['quantity' => 1, 'unit_price' => 11000, 'tax_rate' => '10']], true) === 11000);
$check('a total of Misoca that differs', Mapper::misocaTotal(['body' => ['total_amount_including_tax' => 58500]]) !== Mapper::exmentTotal($lines));

// which line there each line of Misoca is
$line = fn (int $no, ?string $name, $quantity = 1, $price = 100, string $rate = '10') => ['sort_no' => $no, 'item_name' => $name, 'quantity' => $quantity, 'unit' => null,
    'unit_price' => $price, 'tax_rate' => $rate, 'note' => null, 'line_type' => $quantity === null ? 'text' : 'normal'];
$old = [21 => $line(1, 'A', '1', '100.00'), 22 => $line(2, 'B', 2, 200), 23 => $line(3, 'C', 3, 300)];
$check('the same lines: the same records (numbers as text too)', Mapper::matchLines($old, [$line(1, 'A'), $line(2, 'B', 2, 200), $line(3, 'C', 3, 300)]) === [21, 22, 23]);
$check('a line added in the middle: a new one', Mapper::matchLines($old, [$line(1, 'A'), $line(2, 'X', 9, 900), $line(3, 'B', 2, 200), $line(4, 'C', 3, 300)]) === [21, null, 22, 23]);
$check('a line taken out: the others keep theirs', Mapper::matchLines($old, [$line(1, 'B', 2, 200), $line(2, 'C', 3, 300)]) === [22, 23]);
$check('the lines in another order', Mapper::matchLines($old, [$line(1, 'C', 3, 300), $line(2, 'A'), $line(3, 'B', 2, 200)]) === [23, 21, 22]);
$check('another price, and moved', Mapper::matchLines($old, [$line(1, 'B', 5, 250), $line(2, 'A'), $line(3, 'C', 3, 300)]) === [22, 21, 23]);
$check('renamed at its place', Mapper::matchLines($old, [$line(1, 'A'), $line(2, 'B (new name)', 2, 200), $line(3, 'C', 3, 300)]) === [21, 22, 23]);
$check('another thing at the place of a line taken out: a new record', Mapper::matchLines($old, [$line(1, 'A'), $line(2, 'Y', 7, 700), $line(3, 'C', 3, 300)]) === [21, null, 23]);
$same = [31 => $line(1, 'A'), 32 => $line(2, 'A'), 33 => $line(3, 'A', 5)];
$check('lines alike: each record once, those at the same place first', Mapper::matchLines($same, [$line(1, 'A'), $line(2, 'A', 5), $line(3, 'A')]) === [31, 33, 32]
    && Mapper::matchLines($same, [$line(1, 'A'), $line(2, 'A'), $line(3, 'A'), $line(4, 'A')]) === [31, 32, 33, null]);
$check('a text line changed: a new one; 007 is not 7', Mapper::matchLines([41 => $line(1, 'text', null, null), 42 => $line(2, '7', 1, 5)], [$line(1, 'another text', null, null), $line(2, '007', 1, 6)]) === [null, null]);
$check('nothing there, and nothing in Misoca', Mapper::matchLines([], [$line(1, 'A')]) === [null] && Mapper::matchLines($old, []) === []);

// an estimate and a delivery slip
$e = Mapper::document('estimates', ['estimate_number' => 'E-1', 'issue_date' => '2026-11-01', 'expire_date' => '2026-11-30', 'subject' => '見積',
    'items' => [['name' => 'x', 'quantity' => 1, 'unit_price' => 100, 'tax_type' => 'NEW_TAX_12']]]);
$check('the estimate: number, dates, title', $e['header']['quote_no'] === 'E-1' && $e['header']['quote_date'] === '2026-11-01'
    && $e['header']['valid_until'] === '2026-11-30' && $e['header']['quote_title'] === '見積');
$check('an unknown tax type is told', $e['unknown_tax'] === ['NEW_TAX_12'] && $e['lines'][0]['tax_rate'] === null);
$s = Mapper::document('delivery_slips', ['delivery_slip_number' => 'D-1', 'issue_date' => '2026-11-02', 'items' => []]);
$check('the delivery slip', $s['header']['delivery_no'] === 'D-1' && $s['header']['delivery_date'] === '2026-11-02' && $s['lines'] === []);
try {
    Mapper::document('receipts', []);
    $check('not a document', false);
} catch (\InvalidArgumentException $ex) {
    $check('not a document', true);
}

// the names a person compares (the candidates of a customer)
$check('names: spaces, full-width, legal forms', Mapper::normalizeName('サンプル商事 株式会社') === Mapper::normalizeName('サンプル商事株式会社')
    && Mapper::normalizeName('(株)サンプル') === Mapper::normalizeName('株式会社サンプル')
    && Mapper::normalizeName('ＡＢＣ　商事') === Mapper::normalizeName('abc商事'));
$check('different names stay different', Mapper::normalizeName('サンプル商事') !== Mapper::normalizeName('サンプル商会'));

// dates
$check('dates', Mapper::date('2026/1/5') === '2026-01-05' && Mapper::date('2026-11-30T10:00:00+09:00') === '2026-11-30' && Mapper::date('') === null && Mapper::date('soon') === null);

// ---- the other way: Exment → Misoca (the export)
$check('tax types of the rates', Mapper::taxType('10') === 'STANDARD_TAX_10' && Mapper::taxType(8) === 'REDUCED_TAX_8' && Mapper::taxType('0') === 'EXEMPTED_TAX'
    && Mapper::taxType('7') === null && Mapper::taxType(null) === null);
$contact = Mapper::toContact(['customer_name' => 'テスト商事株式会社', 'document_name' => 'テスト商事 株式会社', 'honorific' => 'onchu', 'postal_code' => '150-0001', 'address' => '東京都渋谷区', 'tel' => '', 'email' => null]);
$check('a customer as a contact (the name on documents, 御中, empty ones left out)', $contact === ['recipient_name' => 'テスト商事 株式会社', 'recipient_title' => '御中',
    'zip_code' => '150-0001', 'address1' => '東京都渋谷区'], $contact);
$check('様 for sama', Mapper::toContact(['customer_name' => '山田 太郎', 'honorific' => 'sama'])['recipient_title'] === '様');
$item = Mapper::toItem(['item_name' => 'お弁当', 'unit' => '個', 'unit_price' => '1080', 'tax_rate' => '8']);
$check('an item as a dealing item', $item === ['name' => 'お弁当', 'unit_name' => '個', 'unit_price' => 1080.0, 'tax_type' => 'REDUCED_TAX_8'], $item);
$doc = Mapper::toDocument('invoices', ['invoice_no' => 'INV-1', 'invoice_date' => '2026-11-30', 'due_date' => '2026-12-31', 'subject' => '11 月分', 'note' => 'よろしく'], [
    ['item_name' => 'ライセンス', 'quantity' => '2', 'unit' => '個', 'unit_price' => '15000', 'tax_rate' => '10', 'line_type' => 'normal'],
    ['item_name' => '※ 年間契約', 'line_type' => 'text', 'quantity' => null, 'unit_price' => null],
], '555');
$check('an invoice: its number, dates, the contact, the notes, the lines', $doc === ['invoice_number' => 'INV-1', 'issue_date' => '2026-11-30', 'payment_due_on' => '2026-12-31',
    'subject' => '11 月分', 'contact_id' => '555', 'body' => ['notes' => 'よろしく'], 'items' => [
        ['name' => 'ライセンス', 'quantity' => 2.0, 'unit_name' => '個', 'unit_price' => 15000.0, 'tax_type' => 'STANDARD_TAX_10'],
        ['name' => '※ 年間契約'],
    ]], $doc);
$est = Mapper::toDocument('estimates', ['quote_no' => 'Q-1', 'quote_date' => '2026-11-01', 'valid_until' => '2026-11-30', 'quote_title' => '見積'], [], null);
$check('an estimate without a contact: no contact_id', $est === ['estimate_number' => 'Q-1', 'issue_date' => '2026-11-01', 'expire_date' => '2026-11-30', 'subject' => '見積', 'items' => []], $est);
$slip = Mapper::toDocument('delivery_slips', ['delivery_no' => 'D-1', 'delivery_date' => '2026-11-20'], [], '9');
$check('a delivery slip: the day of delivery as the date of issue too', ($slip['delivery_slip_number'] ?? null) === 'D-1' && ($slip['issue_date'] ?? null) === '2026-11-20' && ($slip['delivery_date'] ?? null) === '2026-11-20', $slip);

// ---- the states of an invoice (1: submitted / paid)
$check('Exment → state', Mapper::invoiceState('paid') === ['submitted' => true, 'paid' => true]
    && Mapper::invoiceState('overdue') === ['submitted' => true, 'paid' => false] && Mapper::invoiceState('issued') === ['submitted' => false, 'paid' => false]
    && Mapper::invoiceState('canceled') === null && Mapper::invoiceState(null) === null);
$check('Misoca → state (none when not given)', Mapper::misocaState(['invoice_status' => 1, 'payment_status' => 0]) === ['submitted' => true, 'paid' => false]
    && Mapper::misocaState(['id' => 1]) === null);
$check('Misoca → status of Exment', Mapper::invoiceStatus(['invoice_status' => 1, 'payment_status' => 1]) === 'paid'
    && Mapper::invoiceStatus(['invoice_status' => 1, 'payment_status' => 0]) === 'sent'
    && Mapper::invoiceStatus(['invoice_status' => 0, 'payment_status' => 0, 'issued' => true]) === 'issued'
    && Mapper::invoiceStatus(['invoice_status' => 0, 'payment_status' => 0]) === 'draft'
    && Mapper::invoiceStatus(['subject' => 'x']) === null);
$check('the status there kept when it means the same (overdue stays overdue)', Mapper::invoiceStatus(['invoice_status' => 1, 'payment_status' => 0], 'overdue') === 'overdue'
    && Mapper::invoiceStatus(['invoice_status' => 1, 'payment_status' => 1], 'overdue') === 'paid');
$calls = Mapper::stateCalls('12', ['submitted' => true, 'paid' => true], ['submitted' => false, 'paid' => false]);
$check('to paid: submitted first, then paid', $calls === [['PUT', 'invoice/12/submitted'], ['PUT', 'invoice/12/paid']], $calls);
$calls = Mapper::stateCalls('12', ['submitted' => false, 'paid' => false], ['submitted' => true, 'paid' => true]);
$check('back to draft: paid off first', $calls === [['DELETE', 'invoice/12/paid'], ['DELETE', 'invoice/12/submitted']], $calls);
$check('the same state: no call', Mapper::stateCalls('12', ['submitted' => true, 'paid' => false], ['submitted' => true, 'paid' => false]) === []);
$check('not known: every state set', count(Mapper::stateCalls('12', ['submitted' => true, 'paid' => false], null)) === 2);

// the trial before sending: the names of the fields, the customer by name, the total; no code of Misoca
$words = require dirname(__DIR__) . '/ExmentMisoca/resources/lang/ja/misoca.php';
$t = function (string $key, array $replace = []) use ($words) {
    $value = $words;
    foreach (explode('.', $key) as $part) {
        $value = is_array($value) ? ($value[$part] ?? $key) : $key;
    }
    return is_string($value) ? $value : $key;
};
$body = Mapper::toDocument('invoices', ['invoice_no' => 'INV-1', 'invoice_date' => '2026-12-05', 'due_date' => '2026-12-31', 'subject' => '保守', 'note' => 'よろしく'],
    [['item_name' => '作業', 'quantity' => '1', 'unit_price' => '30000', 'tax_rate' => '10']], '9876');
$summary = Mapper::summaryOf('invoices', $body, '株式会社お客様', 33000, $t);
$check('the trial: readable names, the customer, the total', $summary === [
    '取引先' => '株式会社お客様', '番号' => 'INV-1', '発行日' => '2026-12-05', 'お支払期限' => '2026-12-31', '件名' => '保守',
    '備考' => 'よろしく', '明細の行' => '1', '合計（税込）' => '¥33,000',
], $summary);
$check('the trial: no code of Misoca', !in_array('9876', $summary, true) && !array_key_exists('contact_id', $summary) && !array_key_exists('invoice_number', $summary));
$contact = Mapper::summaryOf('contacts', Mapper::toContact(['customer_name' => '株式会社お客様', 'postal_code' => '100-0001', 'tel' => '03']), null, null, $t);
$check('the trial of a customer', $contact === ['名前' => '株式会社お客様', '敬称' => '御中', '郵便番号' => '100-0001', '電話番号' => '03'], $contact);

// the words of the plugin: the seven languages of Exment, with the keys of ja
$flat = function (array $words, string $prefix = '') use (&$flat): array {
    $keys = [];
    foreach ($words as $key => $value) {
        $keys = is_array($value) ? array_merge($keys, $flat($value, $prefix . $key . '.')) : array_merge($keys, [$prefix . $key]);
    }
    sort($keys);
    return $keys;
};
$langDir = dirname(__DIR__) . '/ExmentMisoca/resources/lang/';
$jaKeys = $flat(require $langDir . 'ja/misoca.php');
foreach (['en', 'vi', 'zh_CN', 'ko', 'de', 'es'] as $lang) {
    $file = $langDir . $lang . '/misoca.php';
    $keys = is_file($file) ? $flat(require $file) : [];
    $check('the words in ' . $lang, $keys === $jaKeys, ['missing' => array_values(array_diff($jaKeys, $keys)), 'extra' => array_values(array_diff($keys, $jaKeys))]);
}

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
