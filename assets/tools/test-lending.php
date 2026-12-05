<?php
// ExmentAssets: the rules of lending and returning (Lending). Plain PHP, no Exment needed:
//   php assets/tools/test-lending.php
$dir = dirname(__DIR__) . '/ExmentAssets';
require $dir . '/Lending.php';

use App\Plugins\ExmentAssets\Lending;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};
$today = '2026-12-05';

// which assets can be lent
$check('in stock and in use can be lent', Lending::lendable('stock') && Lending::lendable('in_use'));
$check('lent, in repair, disposed or no status cannot', !Lending::lendable('lending') && !Lending::lendable('repair') && !Lending::lendable('disposed') && !Lending::lendable(null) && !Lending::lendable(''));

// dates
$check('a date', Lending::date('2026-12-31') === '2026-12-31' && Lending::date(' 2026-12-31 ') === '2026-12-31');
$check('not a date', Lending::date('2026-02-30') === null && Lending::date('2026/12/31') === null && Lending::date('') === null && Lending::date('2026-12-31 10:00') === null);
$check('days', Lending::days('2026-12-05', '2026-12-12') === 7 && Lending::days('2026-12-05', '2026-12-01') === -4 && Lending::days('x', '2026-12-01') === 0);

// a lending
$r = Lending::lend(['status' => 'stock'], ['borrower' => '12', 'due_date' => '2026-12-12', 'note' => ' for the trip '], $today);
$check('a lending writes the lending and the asset', $r['ok'] === true
    && $r['lending'] === ['borrower' => 12, 'lend_date' => $today, 'due_date' => '2026-12-12', 'note' => 'for the trip']
    && $r['asset'] === ['status' => 'lending', 'user' => 12], $r);
$check('no note is null', Lending::lend(['status' => 'in_use'], ['borrower' => 3, 'due_date' => $today], $today)['lending']['note'] === null);
$check('a long note is cut', mb_strlen(strval(Lending::lend(['status' => 'stock'], ['borrower' => 3, 'due_date' => $today, 'note' => str_repeat('あ', 1200)], $today)['lending']['note'])) === 1000);
$check('an asset lent already', Lending::lend(['status' => 'lending'], ['borrower' => 3, 'due_date' => '2026-12-12'], $today) === ['ok' => false, 'error' => 'not_lendable']);
$check('an asset without status', Lending::lend([], ['borrower' => 3, 'due_date' => '2026-12-12'], $today)['error'] === 'not_lendable');
foreach (['', '0', '-1', 'abc', '1 OR 1=1', '3.5'] as $borrower) {
    $check('borrower ' . json_encode($borrower), Lending::lend(['status' => 'stock'], ['borrower' => $borrower, 'due_date' => '2026-12-12'], $today)['error'] === 'borrower');
}
foreach (['', '2026-12-04', '2028-01-01', 'tomorrow'] as $due) {
    $check('due date ' . json_encode($due), Lending::lend(['status' => 'stock'], ['borrower' => 3, 'due_date' => $due], $today)['error'] === 'due_date');
}
$check('due today is fine', Lending::lend(['status' => 'stock'], ['borrower' => 3, 'due_date' => $today], $today)['ok'] === true);

// a return
$r = Lending::giveBack(['due_date' => '2026-12-01'], $today);
$check('a return writes the date and puts the asset back in stock', $r === ['ok' => true, 'lending' => ['return_date' => $today], 'asset' => ['status' => 'stock', 'user' => null]], $r);
$check('returned already', Lending::giveBack(['return_date' => '2026-12-02'], $today) === ['ok' => false, 'error' => 'returned']);

// states
$check('late', Lending::state(['due_date' => '2026-12-04'], $today) === 'late');
$check('soon (today and up to 7 days)', Lending::state(['due_date' => $today], $today) === 'soon' && Lending::state(['due_date' => '2026-12-12'], $today) === 'soon');
$check('open', Lending::state(['due_date' => '2026-12-13'], $today) === 'open' && Lending::state([], $today) === 'open');
$check('returned', Lending::state(['due_date' => '2026-12-01', 'return_date' => '2026-12-02'], $today) === 'returned');

// the open lendings, late first
$open = Lending::open([
    ['id' => 1, 'due_date' => '2026-12-20'],
    ['id' => 2, 'due_date' => '2026-12-01'],
    ['id' => 3, 'due_date' => '2026-12-07'],
    ['id' => 4, 'due_date' => '2026-11-20', 'return_date' => '2026-11-21'],
    ['id' => 5, 'due_date' => '2026-11-30'],
], $today);
$check('open lendings: late, then soon, then open; returned left out', array_column($open, 'id') === [5, 2, 3, 1] && array_column($open, 'state') === ['late', 'late', 'soon', 'open'], $open);

// counts
$c = Lending::counts(['stock', 'stock', 'lending', 'disposed', 'in_use', null]);
$check('counts: by status, the disposed ones not in the total', $c['total'] === 5 && $c['by_status'] === ['stock' => 2, 'lending' => 1, 'disposed' => 1, 'in_use' => 1, '' => 1], $c);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
