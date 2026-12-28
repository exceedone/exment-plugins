<?php
// ExmentExpense: which lines come back from the trash with their claim (Trash). Plain PHP, no Exment needed:
//   php expense/tools/test-trash.php
date_default_timezone_set('Asia/Tokyo');
require dirname(__DIR__) . '/ExmentExpense/Trash.php';

use App\Plugins\ExmentExpense\Trash;

$bad = 0;
$check = function (string $name, $got, $wanted) use (&$bad) {
    $ok = $got === $wanted;
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  ' . json_encode($got) . ' instead of ' . json_encode($wanted)) . "\n";
    $bad += $ok ? 0 : 1;
};
// deleted, and brought back: the lines that stay in the trash
$back = function (string $claimAt, array $lines, array $went): array {
    foreach (Trash::times($claimAt, $lines, $went) as $time => $ids) {
        foreach ($ids as $id) {
            $lines[$id] = $time;
        }
    }
    $stay = Trash::stay($claimAt, $lines);
    sort($stay);
    return $stay;
};

$check('a slow server: 3 seconds between the lines, all of them come back', $back('2026-12-01 10:00:09', [1 => '2026-12-01 10:00:00', 2 => '2026-12-01 10:00:03', 3 => '2026-12-01 10:00:06'], [1, 2, 3]), []);
$check('a line taken out a moment before stays', $back('2026-12-01 10:00:02', [1 => '2026-12-01 10:00:01', 2 => '2026-12-01 10:00:02'], [2]), [1]);
$check('the same second: it stays', $back('2026-12-01 10:00:02', [1 => '2026-12-01 10:00:02', 2 => '2026-12-01 10:00:02'], [2]), [1]);
$check('all the lines were taken out a moment before: none comes back', $back('2026-12-01 10:00:02', [1 => '2026-12-01 10:00:01', 2 => '2026-12-01 10:00:02'], []), [1, 2]);
$check('taken out long before: its time is not touched', Trash::times('2026-12-01 10:00:02', [1 => '2026-11-01 09:00:00', 2 => '2026-12-01 10:00:02'], [2]), []);
$check('across midnight', Trash::times('2026-12-01 00:00:01', [1 => '2026-12-01 00:00:00'], []), ['2026-11-30 23:59:58' => [1]]);
$check('no lines', $back('2026-12-01 10:00:02', [], []), []);

// a claim deleted before the lines got its time
$check('before: one after the other, two seconds at most', Trash::stay('2026-12-01 10:00:05', [1 => '2026-12-01 09:00:00', 2 => '2026-12-01 10:00:01', 3 => '2026-12-01 10:00:03']), [1]);

echo $bad === 0 ? "all OK\n" : "$bad NG\n";
exit($bad === 0 ? 0 : 1);
