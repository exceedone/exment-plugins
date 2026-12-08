<?php

/**
 * ExmentPM: the 未読 tab of the dashboard - which issues are unread and the one
 * line about each (PortalUnread), without a database.
 *
 *   php project-management/tools/test-pm-unread.php
 */

use App\Plugins\ExmentPM\PortalUnread;

require __DIR__ . '/../ExmentPM/PortalUnread.php';

$failed = 0;
function pm_unread_check($name, $cond)
{
    global $failed;
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
}

$me = 7;
$since = '2026-11-08 00:00:00';
$issues = [
    1 => ['at' => '2026-12-01 10:00:00', 'by' => 3],    // changed by another, read before: unread
    2 => ['at' => '2026-12-01 10:00:00', 'by' => 3],    // changed by another, read after: read
    3 => ['at' => '2026-12-02 09:00:00', 'by' => 7],    // my own change only
    4 => ['at' => '2026-12-02 09:00:00', 'by' => 7],    // my change, but a comment of another later
    5 => ['at' => '2026-10-01 09:00:00', 'by' => 3],    // another's change, but before the window
    6 => ['at' => '2026-12-03 08:00:00', 'by' => 4],    // never opened: unread
    8 => ['at' => '2026-10-01 09:00:00', 'by' => 7],    // marked unread by hand
];
$comments = [
    4 => '2026-12-03 12:00:00',
    5 => '2026-10-02 09:00:00',    // before the window too
];
$reads = [
    '1' => '2026-11-30 10:00:00',
    '2' => '2026-12-01 11:00:00',
    '3' => '2026-11-01 00:00:00',
    '4' => '2026-12-02 09:00:01',
    '8' => '',
];
$picked = PortalUnread::pick($issues, $comments, $reads, $me, $since);
pm_unread_check('unread: changed or commented on by others after the last read, never opened, or by hand', array_keys($picked) === [4, 6, 1, 8]);
pm_unread_check('my own changes never make an issue unread', !isset($picked[3]));
pm_unread_check('read after the change: read', !isset($picked[2]));
pm_unread_check('older than the window: not news', !isset($picked[5]));
pm_unread_check('a comment of another after my own change counts', ($picked[4] ?? '') === '2026-12-03 12:00:00');
pm_unread_check('newest first', array_values($picked) === ['2026-12-03 12:00:00', '2026-12-03 08:00:00', '2026-12-01 10:00:00', '2026-10-01 09:00:00']);

$words = ['comments' => ':n comments', 'created' => 'New issue', 'more' => 'and :n more'];
$events = [
    ['tp' => 'cmt', 'at' => '2026-12-03 10:00:00', 'by' => 3],
    ['tp' => 'cmt', 'at' => '2026-12-03 11:00:00', 'by' => 4],
    ['tp' => 'cmt', 'at' => '2026-12-03 12:00:00', 'by' => 7],      // mine: left out
    ['tp' => 'cmt', 'at' => '2026-11-20 10:00:00', 'by' => 3],      // before the read: left out
    ['tp' => 'chg', 'at' => '2026-12-02 10:00:00', 'by' => 3, 'changes' => [['Status', 'Open', 'In progress']]],
    ['tp' => 'chg', 'at' => '2026-12-02 11:00:00', 'by' => 3, 'changes' => [['Status', 'In progress', 'Review'], ['Due', '', '2026-12-10']]],
    ['tp' => 'chg', 'at' => '2026-12-02 12:00:00', 'by' => 4, 'changes' => [['Assignee', 'A', 'B']]],
];
$s = PortalUnread::summary($events, '2026-12-01 00:00:00', $me, $words);
pm_unread_check('comments counted, the newest value of each field, two fields and the rest counted', $s['line'] === '2 comments · Assignee → B · Status → Review · and 1 more');
pm_unread_check('who and when: the newest of others', $s['by'] === 4 && $s['at'] === '2026-12-03 11:00:00');

$s = PortalUnread::summary([['tp' => 'add', 'at' => '2026-12-05 10:00:00', 'by' => 3]], null, $me, $words);
pm_unread_check('never opened, created by another', $s['line'] === 'New issue' && $s['by'] === 3);

$s = PortalUnread::summary([['tp' => 'cmt', 'at' => '2026-12-05 10:00:00', 'by' => 7]], null, $me, $words);
pm_unread_check('only my own: nothing to say', $s['line'] === '' && $s['by'] === 0 && $s['at'] === '');

echo PHP_EOL . ($failed ? "$failed failed" : 'all passed') . PHP_EOL;
exit($failed ? 1 : 0);
