<?php
// ExmentSales: the numbers of a document (Calc), the same as Exment writes when it is saved
// (7.3.1) and as the page computes while it is written. Plain PHP, no Exment needed (CI):
//   php sales/tools/test-calc.php
$dir = dirname(__DIR__) . '/ExmentSales';
require $dir . '/Calc.php';

use App\Plugins\ExmentSales\Calc;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the amount of a line: the quantity × the unit price, rounded toward zero
$check('1 × 50,000', Calc::amount(1, 50000) === 50000);
$check('3 × 1,080', Calc::amount('3', '1080') === 3240);
$check('1.5 × 333 → 499', Calc::amount('1.50', '333') === 499);
$check('a discount: 1 × -1,000', Calc::amount(1, -1000) === -1000);
$check('-1.5 × 333 → -499 (toward zero)', Calc::amount(-1.5, 333) === -499);
$check('a line of text: no amount', Calc::amount('', 100) === null && Calc::amount(1, null) === null && Calc::amount('abc', 1) === null);

// the totals: the tax rounded down once for each rate
$lines = [
    ['amount' => 50000, 'rate' => '10'],
    ['amount' => 12000, 'rate' => '10'],
    ['amount' => 3240, 'rate' => '8'],
    ['amount' => null, 'rate' => '10'],
];
$t = Calc::totals($lines);
$check('the sample invoice: 65,240 + 6,459 = 71,699', $t['subtotal'] === 65240 && $t['tax'] === 6459 && $t['total'] === 71699, $t);
$check('by rate, from the highest; 8% reduced', array_column($t['rates'], 'rate') === [10, 8] && $t['rates'][1]['reduced'] === true
    && $t['rates'][0]['tax'] === 6200 && $t['rates'][1]['tax'] === 259, $t['rates']);
$t = Calc::totals([['amount' => 50000, 'rate' => 10], ['amount' => 1080, 'rate' => 8], ['amount' => 499, 'rate' => 10]]);
$check('rounded once by rate (5,049 + 86)', $t['tax'] === 5135 && $t['subtotal'] === 51579 && $t['total'] === 56714, $t);
$t = Calc::totals([['amount' => 11000, 'rate' => 10]], true);
$check('tax included: 11,000 → 10,000 + 1,000', $t['subtotal'] === 10000 && $t['tax'] === 1000 && $t['total'] === 11000, $t);
$check('no lines', Calc::totals([]) === ['rates' => [], 'subtotal' => 0, 'tax' => 0, 'total' => 0]);

// the due date of an invoice
$check('the end of the next month (default)', Calc::dueDate('2026-12-05', null, null) === '2027-01-31');
$check('2027-01-31 → the end of February', Calc::dueDate('2027-01-31', 'next_month_end', 'end') === '2027-02-28');
$check('20日締め翌月末: 12/20 → 1/31', Calc::dueDate('2026-12-20', 'next_month_end', '20') === '2027-01-31');
$check('20日締め翌月末: 12/21 → 2/28', Calc::dueDate('2026-12-21', 'next_month_end', '20') === '2027-02-28');
$check('20日締め翌々月末: 12/25 → 3/31', Calc::dueDate('2026-12-25', 'next_next_month_end', '20') === '2027-03-31');
$check('当月末', Calc::dueDate('2027-01-05', 'month_end', 'end') === '2027-01-31');
$check('30 days after the closing', Calc::dueDate('2027-01-31', 'days_30', 'end') === '2027-03-02');
$check('a closing day out of 1–28 is the end of the month', Calc::dueDate('2026-12-05', 'next_month_end', '31') === '2027-01-31');
$check('no date', Calc::dueDate('', null, null) === null);

// the script of the page does the same (editor.blade.php)
$view = file_get_contents($dir . '/resources/views/editor.blade.php');
$check('the page rounds the amount toward zero', strpos($view, 'Math.floor(Math.abs(product) / 100)') !== false);
$check('the page rounds the tax once by rate', strpos($view, 'tax = down(sum * r, 100)') !== false && strpos($view, 'tax = down(sum * r, 100 + r)') !== false);
$check('the preview goes to a frame without scripts', strpos($view, 'sandbox=""') !== false && strpos($view, 'frame.srcdoc') !== false);

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
