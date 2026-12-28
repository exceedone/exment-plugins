<?php
// ExmentSales: the kinds of documents and what the form sends, cleaned before it is saved
// (Sales::KINDS, Sales::clean), the names of the plugin and its words. Plain PHP (CI):
//   php sales/tools/test-editor.php
$dir = dirname(__DIR__) . '/ExmentSales';
require $dir . '/Sales.php';

use App\Plugins\ExmentSales\Sales;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the names (Exment's rules: ExmentXxx, exment_xxx, "Exment Plugin Xxx")
$config = json_decode(file_get_contents($dir . '/config.json'), true);
$check('plugin_name', $config['plugin_name'] === 'ExmentSales' && Sales::PLUGIN_NAME === 'ExmentSales');
$check('uri', $config['uri'] === 'exment_sales');
$check('the name shown', strpos($config['plugin_view_name'], 'Exment Plugin Sales') === 0);
$check('the words of the plugin', Sales::LANG === 'exment_exment_sales::sales.');

// the kinds: the tables of the sales pack of Exment 7.3.1
$check('five kinds', array_keys(Sales::KINDS) === ['quote', 'order', 'delivery', 'invoice', 'receipt']);
$check('the tables', array_column(Sales::KINDS, 'table') === ['sales_quote', 'sales_order', 'sales_delivery', 'sales_invoice', 'sales_receipt']);
$check('a receipt has no lines', Sales::KINDS['receipt']['lines'] === null);
$check('an invoice from a quote, an order, a delivery note', Sales::KINDS['quote']['to'] === ['invoice'] && Sales::KINDS['order']['to'] === ['invoice']
    && Sales::KINDS['delivery']['to'] === ['invoice'] && Sales::KINDS['invoice']['to'] === []);

// what the form sends, cleaned
$c = Sales::clean(Sales::KINDS['invoice'], [
    'customer' => '3', 'invoice_date' => ' 2026-12-01 ', 'due_date' => '', 'subject' => '保守', 'note' => 'n',
    'price_mode' => 'exclusive', 'total' => '1', 'invoice_no' => 'MINE-1', 'owner' => ['x'],
], [
    ['id' => '12', 'item_name' => '保守', 'quantity' => '1', 'unit_price' => '50000', 'tax_rate' => '10', 'amount' => '999'],
    ['item_name' => '', 'quantity' => '', 'unit_price' => ''],
    ['id' => 'x', 'item_name' => 'お弁当', 'quantity' => '3', 'unit_price' => '1080', 'tax_rate' => '8', 'unit' => '個'],
    'not a line',
]);
$check('only the columns of the kind (no total, no number: Exment writes them)',
    !array_key_exists('total', $c['header']) && !array_key_exists('invoice_no', $c['header']) && !array_key_exists('owner', $c['header']), $c['header']);
$check('trimmed, an empty value is null', $c['header']['invoice_date'] === '2026-12-01' && $c['header']['due_date'] === null && $c['header']['customer'] === '3');
$check('the empty line and what is not a line are left out', count($c['lines']) === 2);
$check('an amount sent is not kept (Exment computes it)', !array_key_exists('amount', $c['lines'][0]));
$check('the id of a line: a number or nothing', $c['lines'][0]['id'] === 12 && $c['lines'][1]['id'] === null);
$check('the columns of a line', array_keys($c['lines'][1]) === array_merge(Sales::LINE_COLUMNS, ['id']) && $c['lines'][1]['unit'] === '個');

$r = Sales::clean(Sales::KINDS['receipt'], ['customer' => '3', 'receipt_date' => '2027-01-15', 'amount' => '71699', 'receipt_for' => '保守代として'], [['item_name' => 'x']]);
$check('a receipt: its amount and "for", no lines', $r['header']['amount'] === '71699' && $r['header']['receipt_for'] === '保守代として' && $r['lines'] !== []);

// an invoice made from a document: where it comes from
$check('from a delivery note: the note, and its order', Sales::references(Sales::KINDS['delivery'], ['order_ref' => '7', 'status' => 'issued'], 12) === ['delivery_ref' => 12, 'order_ref' => '7']);
$check('a delivery note without an order: the note only', Sales::references(Sales::KINDS['delivery'], ['order_ref' => null], 12) === ['delivery_ref' => 12]
    && Sales::references(Sales::KINDS['delivery'], ['order_ref' => ''], 12) === ['delivery_ref' => 12]);
$check('from an order: the order, its quote and its deal', Sales::references(Sales::KINDS['order'], ['quote_ref' => '3', 'deal' => '5'], 7) === ['order_ref' => 7, 'quote_ref' => '3', 'deal' => '5']);
$check('from a quote: the quote and its deal', Sales::references(Sales::KINDS['quote'], ['deal' => '5'], 3) === ['quote_ref' => 3, 'deal' => '5']);

$targets = ['order_ref' => 'sales_order', 'delivery_ref' => 'sales_delivery', 'quote_ref' => 'sales_customer', 'customer' => 'sales_customer'];
$check('only into a column that selects the same table (not a text, a number, another table, a column that is not there)',
    Sales::fitting(['order_ref' => 7, 'delivery_ref' => 12, 'quote_ref' => 3, 'deal' => 5], $targets) === ['order_ref' => 7, 'delivery_ref' => 12]
    && Sales::fitting(['order_ref' => 7], []) === []);

// the words: the same keys in ja and en
$ja = require $dir . '/resources/lang/ja/sales.php';
$en = require $dir . '/resources/lang/en/sales.php';
$keys = function (array $a, string $p = '') use (&$keys) {
    $out = [];
    foreach ($a as $k => $v) {
        $out = array_merge($out, is_array($v) ? $keys($v, $p . $k . '.') : [$p . $k]);
    }
    return $out;
};
$check('ja and en have the same words', $keys($ja) === $keys($en), array_values(array_diff($keys($ja), $keys($en))));

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
