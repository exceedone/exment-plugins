<?php
// ExmentGA: the deadlines of the home (Deadlines). Plain PHP, no Exment needed:
//   php ga/tools/test-deadlines.php
require dirname(__DIR__) . '/ExmentGA/Deadlines.php';

use App\Plugins\ExmentGA\Deadlines;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};
$today = '2026-12-05';
$check('a date, with a time, not a date', Deadlines::date('2027-01-31') === '2027-01-31' && Deadlines::date('2027-01-31 00:00:00') === '2027-01-31' && Deadlines::date('2027-02-30') === null && Deadlines::date(null) === null);
$check('days', Deadlines::days($today, '2026-12-15') === 10 && Deadlines::days($today, '2026-12-01') === -4);
$check('late, soon (to the day), later, none', Deadlines::state('2026-12-04', $today, 30) === 'late' && Deadlines::state('2027-01-04', $today, 30) === 'soon'
    && Deadlines::state('2027-01-05', $today, 30) === 'later' && Deadlines::state('', $today, 30) === 'none');
$due = Deadlines::due([
    ['id' => 1, 'date' => '2027-03-06'],
    ['id' => 2, 'date' => '2026-12-20'],
    ['id' => 3, 'date' => '2026-11-30'],
    ['id' => 4, 'date' => null],
    ['id' => 5, 'date' => '2027-02-28'],
], $today, 90);
$check('due within 90 days: late first, by days, none and later left out', array_column($due, 'id') === [3, 2, 5] && array_column($due, 'state') === ['late', 'soon', 'soon'] && $due[0]['days'] === -5, $due);
echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
