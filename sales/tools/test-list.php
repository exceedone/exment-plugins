<?php
// ExmentSales: the rules of the list (the state of a document, the filters, the totals) and of
// delivery notes put into one invoice. Plain PHP (CI):
//   php sales/tools/test-list.php
$dir = dirname(__DIR__) . '/ExmentSales';
require $dir . '/Listing.php';
require $dir . '/Merge.php';

use App\Plugins\ExmentSales\Listing;
use App\Plugins\ExmentSales\Merge;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the state of a document
$check('a draft', Listing::state(null, false, null) === 'draft');
$check('issued (a PDF kept)', Listing::state('draft', true, null) === 'issued');
$check('issued (the status)', Listing::state('issued', false, null) === 'issued');
$check('sent (a sending)', Listing::state('issued', true, 'sent') === 'sent');
$check('sent (the status)', Listing::state('sent', true, null) === 'sent');
$check('opened', Listing::state('sent', true, 'opened') === 'opened');
$check('downloaded is opened', Listing::state('sent', true, 'downloaded') === 'opened');
$check('a link stopped or ended: as issued', Listing::state('issued', true, 'revoked') === 'issued' && Listing::state(null, true, 'expired') === 'issued');
$check('paid before everything', Listing::state('paid', true, 'opened') === 'paid' && Listing::state('partially_paid', false, null) === 'paid');

// the filters of the query
$f = Listing::filters(['state' => 'opened', 'from' => '2026-12-01', 'to' => '2026-12-31', 'customer' => '12']);
$check('filters', $f === ['state' => 'opened', 'from' => '2026-12-01', 'to' => '2026-12-31', 'customer' => 12], $f);
$f = Listing::filters(['state' => 'nope', 'from' => '12/01', 'to' => ['x'], 'customer' => '1 OR 1=1']);
$check('bad filters dropped', $f === ['state' => null, 'from' => null, 'to' => null, 'customer' => null], $f);

// narrowed by the state, the totals
$rows = [
    ['state' => 'draft', 'amount' => 1100],
    ['state' => 'sent', 'amount' => '2200'],
    ['state' => 'sent', 'amount' => null],
    ['state' => 'paid', 'amount' => 3300.4],
];
$all = Listing::narrow($rows, null);
$check('all: count and sum', $all['count'] === 4 && $all['amount'] === 6600, $all);
$sent = Listing::narrow($rows, 'sent');
$check('sent: count and sum', $sent['count'] === 2 && $sent['amount'] === 2200, $sent);
$check('none', Listing::narrow($rows, 'opened')['count'] === 0);

// delivery notes into one invoice
$d1 = ['customer' => '3', 'date' => '2026-12-10', 'number' => 'D-202612-0002', 'lines' => [['id' => 9, 'sort_no' => '1', 'item_name' => 'B', 'quantity' => '1', 'unit_price' => '200']]];
$d2 = ['customer' => '3', 'date' => '2026-12-05', 'number' => 'D-202612-0001', 'lines' => [['id' => 7, 'item_name' => 'A', 'quantity' => '2', 'unit_price' => '100']]];
$check('two of one customer', Merge::refusal([$d1, $d2]) === null);
$check('one is not enough', Merge::refusal([$d1]) === 'merge.two');
$check('two customers', Merge::refusal([$d1, ['customer' => '4'] + $d2]) === 'merge.one_customer');
$check('no customer', Merge::refusal([['customer' => null] + $d1, ['customer' => null] + $d2]) === 'merge.one_customer');
$check('too many', Merge::refusal(array_fill(0, Merge::MAX + 1, $d1)) === 'merge.too_many');
$lines = Merge::lines([$d1, $d2], ':date 納品分（:number）');
$check('by date, a line of text each', array_column($lines, 'item_name') === ['2026/12/05 納品分（D-202612-0001）', 'A', '2026/12/10 納品分（D-202612-0002）', 'B'], $lines);
$check('the text lines', $lines[0]['line_type'] === 'text' && $lines[0]['quantity'] === null && $lines[2]['line_type'] === 'text');
$check('the ids of the lines not copied', !array_key_exists('id', $lines[1]) && !array_key_exists('id', $lines[3]) && !array_key_exists('sort_no', $lines[3]));

$check('a text line has no tax rate', array_key_exists('tax_rate', $lines[0]) && $lines[0]['tax_rate'] === null);
$check('delivery notes of one order: the order', Merge::order([['order' => '7'] + $d1, ['order' => 7] + $d2]) === '7');
$check('of two orders, or one without an order: none', Merge::order([['order' => '7'] + $d1, ['order' => '8'] + $d2]) === null
    && Merge::order([['order' => '7'] + $d1, $d2]) === null && Merge::order([$d1, $d2]) === null);
$ordered = Merge::ordered([$d1, $d2]);
$check('the notes in the order of the lines', array_column($ordered, 'number') === ['D-202612-0001', 'D-202612-0002']);

$check('the language of the document: the layout, else the site', Merge::locale('en', 'ja') === 'en' && Merge::locale(null, 'vi') === 'vi'
    && Merge::locale('fr', 'ko') === 'ko' && Merge::locale(null, 'xx') === 'ja');

// the words of the plugin: the seven languages of Exment, with the keys of ja
$flat = function (array $words, string $prefix = '') use (&$flat): array {
    $keys = [];
    foreach ($words as $key => $value) {
        $keys = is_array($value) ? array_merge($keys, $flat($value, $prefix . $key . '.')) : array_merge($keys, [$prefix . $key]);
    }
    sort($keys);
    return $keys;
};
$ja = $flat(require $dir . '/resources/lang/ja/sales.php');
foreach (['en', 'vi', 'zh_CN', 'ko', 'de', 'es'] as $lang) {
    $file = $dir . '/resources/lang/' . $lang . '/sales.php';
    $keys = is_file($file) ? $flat(require $file) : [];
    $check('the words in ' . $lang, $keys === $ja, ['missing' => array_values(array_diff($ja, $keys)), 'extra' => array_values(array_diff($keys, $ja))]);
}

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
