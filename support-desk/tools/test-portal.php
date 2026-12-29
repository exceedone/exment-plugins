<?php
// ExmentSupportDesk: the products, the amounts and the CSV of the product pages (Portal). Plain PHP:
//   php support-desk/tools/test-portal.php
require __DIR__ . '/../ExmentSupportDesk/Portal/ProductSpec.php';
require __DIR__ . '/../ExmentSupportDesk/Portal/MaintenanceCsv.php';
require __DIR__ . '/../ExmentSupportDesk/Portal/Company.php';
require __DIR__ . '/../ExmentSupportDesk/VirusScan.php';

use App\Plugins\ExmentSupportDesk\Portal\MaintenanceCsv as Csv;
use App\Plugins\ExmentSupportDesk\Portal\Company as Mail;
use App\Plugins\ExmentSupportDesk\Portal\ProductSpec as Spec;
use App\Plugins\ExmentSupportDesk\VirusScan as Scan;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
    $cond ? $ok++ : $bad++;
};

$products = [
    3 => ['name' => 'Alpha', 'code' => 'alpha', 'editions' => "pro,Pro,12000,1\r\nent,Enterprise,,0\n!bad,x,1,1\npro,Twice,1,1", 'unit' => 'license', 'tax_rate' => '10'],
    5 => ['name' => 'Beta', 'code' => 'beta', 'editions' => ''],
];
$all = Spec::choices($products);
$check('one choice for each edition, bad and repeated lines left out', array_keys($all) === ['3:pro', '3:ent', '5:'], array_keys($all));
$check('only the editions for a trial', array_keys(Spec::choices([3 => $products[3]], true)) === ['3:pro']);
$check('no price is null, 0 is no price', $all['3:ent']['price'] === null && Spec::price('0') === null && Spec::price('1,500') === 1500);
$lines = Spec::lines($all, ['3:pro' => '10', '3:ent' => '0', '9:x' => '1', '5:' => '-1', '3:pro ' => '5']);
$check('only known choices and good quantities', count($lines) === 1 && $lines[0]['unit_price'] === 12000 && $lines[0]['quantity'] === 10, $lines);
$check('not an array', Spec::lines($all, 'x') === [] && Spec::agentLines(null) === []);
$check('priced', Spec::priced($lines) && !Spec::priced([]) && !Spec::priced(Spec::lines($all, ['3:pro' => 1, '3:ent' => 1])));
$ask = Spec::lines($all, ['5:' => '20']);
$check('a product without a price is one, whatever the form sends', count($ask) === 1 && $ask[0]['quantity'] === 1 && $ask[0]['unit'] === '式', $ask);
$sum = Spec::totals([['quantity' => 3, 'unit_price' => 333, 'tax_rate' => 10], ['quantity' => 1, 'unit_price' => 99, 'tax_rate' => 8]]);
$check('the tax is rounded down once for each rate', $sum['subtotal'] === 1098 && $sum['tax'] === 99 + 7 && $sum['total'] === 1204, $sum);
$agent = Spec::agentLines([['name' => 'Discount', 'quantity' => '1', 'unit_price' => '-1,000', 'tax_rate' => '10'], ['name' => ''], ['name' => 'Later', 'quantity' => 'x', 'unit_price' => '']]);
$disc = Spec::agentLines([['name' => 'A', 'quantity' => '1', 'list_price' => '380,000', 'unit_price' => '266000', 'note' => str_repeat('x', 30)], ['name' => 'B', 'list_price' => '-5']]);
$check('the list price and the note of a line', $disc[0]['list_price'] === 380000 && $disc[0]['unit_price'] === 266000 && strlen($disc[0]['note']) === 20 && $disc[1]['list_price'] === null);
$check('the lines of an agent', count($agent) === 2 && $agent[0]['unit_price'] === -1000 && $agent[1]['unit_price'] === null && $agent[1]['quantity'] === 1, $agent);

$with = Spec::choices([3 => $products[3] + ['maintenance_rate' => '10'], 5 => $products[5]]);
$check('the maintenance is a rate of the price', $with['3:pro']['maintenance'] === 1200 && $with['3:ent']['maintenance'] === null && $with['5:']['maintenance'] === null && $all['3:pro']['maintenance'] === null
    && Spec::maintenance(12000, '0') === null && Spec::maintenance(12000, 'x') === null);
$cut = Spec::discounted([['unit_price' => 13000, 'list_price' => 13000], ['unit_price' => 999, 'list_price' => 999], ['unit_price' => null, 'list_price' => null]], 10);
$check('a discount: down to the yen, the list price stays, no price stays none', $cut[0]['unit_price'] === 11700 && $cut[0]['list_price'] === 13000 && $cut[1]['unit_price'] === 899 && $cut[2]['unit_price'] === null);
$check('no discount changes nothing', Spec::discounted($cut, 0) === $cut);
$check('the rate of a discount', array_map([Spec::class, 'discountRate'], ['10', 50, '', null, '0', '100', '-5', 'x', '99']) === [10, 50, 0, 0, 0, 0, 0, 0, 99]);
$only = Spec::lines($with, ['3:pro' => '5'], ['3:pro' => 'only']);
$check('the maintenance alone: one line, at the price of the maintenance', count($only) === 1 && $only[0]['unit_price'] === 1200 && $only[0]['quantity'] === 5 && $only[0]['name'] === $with['3:pro']['label'] . ' 年間保守' && Spec::priced($only));
$check('the maintenance alone is never replaced by the product', Spec::lines($with, ['3:ent' => '5', '5:' => '1'], ['3:ent' => 'only', '5:' => 'only']) === []);
$check('the maintenance alone needs a quantity', Spec::lines($with, ['3:pro' => ''], ['3:pro' => 'only']) === [] && Spec::lines($with, [], ['3:pro' => 'only']) === []);
$check('with, without and an unknown mark', count(Spec::lines($with, ['3:pro' => '1'], ['3:pro' => '1'])) === 2 && count(Spec::lines($with, ['3:pro' => '1'], ['3:pro' => ''])) === 1
    && count(Spec::lines($with, ['3:pro' => '1'], ['3:pro' => 'x'])) === 1 && count(Spec::lines($with, ['3:pro' => '1'], ['3:pro' => ['only']])) === 1);
$l = Spec::lines($with, ['3:pro' => '10', '3:ent' => '1'], ['3:pro' => '1', '3:ent' => '1', '9:x' => '1']);
$check('its line comes after the product, for the same quantity', count($l) === 3 && $l[1]['unit_price'] === 1200 && $l[1]['quantity'] === 10 && Spec::totals([$l[0], $l[1]])['subtotal'] === 132000, $l);
$check('no line without the mark or the quantity', count(Spec::lines($with, ['3:pro' => '1'], 'x')) === 1 && Spec::lines($with, ['3:pro' => '0'], ['3:pro' => '1']) === []);

$of = [\App\Plugins\ExmentSupportDesk\Portal\Company::class, 'of'];
$check('one company is one domain', $of('a@example.co.jp') === '@example.co.jp' && $of('b@example.co.jp') === '@example.co.jp' && $of('a@sub.example.co.jp') !== '@example.co.jp');
$check('free mail is one address', $of('a@gmail.com') === 'a@gmail.com' && $of('a@abc.ocn.ne.jp') === 'a@abc.ocn.ne.jp' && $of('a@notgmail.com') === '@notgmail.com' && $of('x') === 'x');

$csv = "ステータス,請求日,顧客,利用明細番号,小計,契約,注文,[共通]代理店注文番号\n"
    . "請求済,2026/11/30,ABC00012345678 株式会社サンプル,1,\"1,000\",S-1,O-1,\n"
    . "請求済,2026/12/31,ABC00012345678 株式会社サンプル,2,\"2,000\",S-1,O-1,\n"
    . "請求済,2026/12/31,ABC00012345678 株式会社サンプル,3,500,S-1,O-1,\n"
    . "請求済,2026/12/31,名前だけの会社,4,10,,O-2,\n";
foreach (['UTF-8' => $csv, 'UTF-8 with BOM' => "\xEF\xBB\xBF" . $csv, 'Shift_JIS' => mb_convert_encoding($csv, 'SJIS-win', 'UTF-8')] as $name => $text) {
    $r = Csv::read($text);
    $c = $r['contracts'][0] ?? [];
    $check($name . ': one contract, the lines of the last billing added up', count($r['contracts']) === 1 && $r['rows'] === 4 && $r['skipped'] === 1
        && $c['amount'] === 2500 && $c['last_billed_on'] === '2026-12-31' && $c['company'] === '株式会社サンプル' && $c['customer_code'] === 'ABC00012345678', $r);
    $check($name . ': no term in the file, none in the contract', !isset($c['end_on']) && !in_array('end_on', $r['columns'], true));
}
$r = Csv::read("契約番号,会社名,契約開始日,契約終了日,数量\nA1,サンプル,2026/4/1,2027/3/31,5\n");
$check('a CSV with the term', $r['contracts'][0]['start_on'] === '2026-04-01' && $r['contracts'][0]['end_on'] === '2027-03-31' && $r['contracts'][0]['quantity'] === '5', $r);
try {
    Csv::read("a,b\n1,2\n");
    $check('other columns are refused', false);
} catch (InvalidArgumentException $e) {
    $check('other columns are refused', $e->getMessage() === 'columns');
}

$check('free, phone and disposable mail is personal', Mail::isPersonal('a@gmail.com') && Mail::isPersonal('a@mail.docomo.ne.jp') && Mail::isPersonal('A@YOPMAIL.COM'));
$check('a company is not personal', !Mail::isPersonal('a@example.co.jp') && !Mail::isPersonal('a@notgmail.com'));
$check('clamd: only its OK is clean', Scan::clamdResult("stream: OK\0") === 'clean' && Scan::clamdResult("stream: Eicar FOUND\0") === 'infected'
    && Scan::clamdResult('INSTREAM size limit exceeded. ERROR') === 'error' && Scan::clamdResult('') === 'error');
$check('Defender: 2 without a threat is a failed scan', Scan::defenderResult(0, '') === 'clean' && Scan::defenderResult(2, 'Scanning x found 1 threats.') === 'infected'
    && Scan::defenderResult(2, 'CmdTool: Failed with hr = 0x80508023') === 'error' && Scan::defenderResult(1, '') === 'error');
$check('the address of clamd', Scan::isAddress('tcp://127.0.0.1:3310') && Scan::isAddress('unix:///run/clamav/clamd.ctl') && !Scan::isAddress('http://x/') && !Scan::isAddress('127.0.0.1'));

echo $bad ? "NG: $bad\n" : "all passed ($ok)\n";
exit($bad ? 1 : 0);
