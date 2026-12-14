<?php
// ExmentRequests: the numbers of the screens (Summary). Plain PHP, no Exment needed:
//   php requests/tools/test-summary.php
$dir = dirname(__DIR__) . '/ExmentRequests';
require $dir . '/Summary.php';

use App\Plugins\ExmentRequests\Summary;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// by status
$s = Summary::byStatus([
    ['kind' => 'request_expense', 'status' => '申請中'],
    ['kind' => 'request_expense', 'status' => '承認済み'],
    ['kind' => 'request_expense', 'status' => '申請中'],
    ['kind' => 'request_leave', 'status' => null],
    ['kind' => 'request_leave', 'status' => ''],
], '下書き');
$check('by kind and status; no status is the start status', $s['by_kind'] === ['request_expense' => ['申請中' => 2, '承認済み' => 1], 'request_leave' => ['下書き' => 2]]
    && $s['by_status'] === ['申請中' => 2, '承認済み' => 1, '下書き' => 2] && $s['total'] === 5, $s);
$check('nothing', Summary::byStatus([], '下書き') === ['by_kind' => [], 'by_status' => [], 'total' => 0]);

// months
$check('this month', Summary::month('2026-12-05') === ['2026-12-01', '2026-12-31']);
$check('the last month, across a year', Summary::month('2026-01-15', -1) === ['2025-12-01', '2025-12-31']);
$check('February', Summary::month('2026-03-31', -1) === ['2026-02-01', '2026-02-28']);
$check('not a date', Summary::month('x', 0) === ['', '']);

// expenses
$e = Summary::expenses([
    ['apply_date' => '2026-12-01', 'total' => '1200', 'status' => '承認済み'],
    ['apply_date' => '2026-12-31', 'total' => 800, 'status' => '申請中'],
    ['apply_date' => '2026-11-30', 'total' => '5000', 'status' => '承認済み'],
    ['apply_date' => '2026-11-02 00:00:00', 'total' => 'x', 'status' => '差し戻し'],
    ['apply_date' => '2026-10-31', 'total' => 999, 'status' => '承認済み'],
    ['apply_date' => null, 'total' => 999, 'status' => '承認済み'],
], '2026-12-05', '承認済み');
$check('this month: total, count, approved', $e['this'] === ['total' => 2000.0, 'count' => 2, 'approved' => 1200.0], $e['this']);
$check('the last month: an amount not a number counts as 0, other months and no date left out', $e['last'] === ['total' => 5000.0, 'count' => 2, 'approved' => 5000.0], $e['last']);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
