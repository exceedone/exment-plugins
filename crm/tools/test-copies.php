<?php
// ExmentCRM: "New quote" and "New contract" on the page of a deal (Copies). Plain PHP, no Exment
// needed (CI):
//   php crm/tools/test-copies.php
// The copy settings name only columns of the sales pack, their suuids are fixed, and the address
// is the one Exment's new-record form reads (copy_from, copy_from_id).
$dir = dirname(__DIR__) . '/ExmentCRM';
require $dir . '/Crm.php';
require $dir . '/Copies.php';

use App\Plugins\ExmentCRM\Copies;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the columns of Exment's sales pack (7.3.0) the settings use
$pack = [
    'sales_deal' => ['deal_name', 'customer', 'stage', 'expected_amount', 'expected_date', 'probability', 'owner', 'detail'],
    'sales_quote' => ['quote_title', 'customer', 'deal', 'quote_date', 'valid_until', 'total', 'note'],
    'sales_contract' => ['contract_name', 'customer', 'deal', 'contract_date', 'start_date', 'end_date', 'auto_renewal', 'amount', 'document', 'note'],
];
$definitions = Copies::definitions();
$check('a setting for each kind', array_keys($definitions) === Copies::KINDS);
foreach ($definitions as $kind => $definition) {
    $to = $definition['to'];
    $check("$kind: to a table of the pack ($to)", isset($pack[$to]));
    foreach ($definition['columns'] as [[$type, $from], $toName]) {
        $check("$kind: $type $from → $toName", in_array($toName, $pack[$to] ?? [], true)
            && ($type === 'system' ? $from === 'id' : in_array($from, $pack['sales_deal'], true)));
    }
    $check("$kind: the deal itself into the column deal", in_array([['system', 'id'], 'deal'], $definition['columns'], true));
    $check("$kind: the customer", in_array([['column', 'customer'], 'customer'], $definition['columns'], true));
}
$check('contract: the amount of the deal', in_array([['column', 'expected_amount'], 'amount'], $definitions['contract']['columns'], true));
$check('quote: no amount (its total is the sum of its lines)', !in_array('total', array_column($definitions['quote']['columns'], 1), true));

$q = Copies::suuid('quote');
$c = Copies::suuid('contract');
$check('suuids: 20 hex, fixed, different', preg_match('/^[0-9a-f]{20}$/', $q) === 1 && preg_match('/^[0-9a-f]{20}$/', $c) === 1 && $q !== $c && $q === Copies::suuid('quote'));
$check('the query of the new-record form', Copies::query('quote', 42) === ['copy_from' => $q, 'copy_from_id' => '42']);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
