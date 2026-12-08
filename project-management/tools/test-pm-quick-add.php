<?php
// ExmentPM: quick add in plain words. The parser alone: dates and times in
// Japanese and English (also written without spaces), repeats (the schedule's rules), #project, @person, !priority, the title, the parts taken off the
// preview, the user's time zone, and names that fit more than one (asked, never guessed).
// Plain PHP, no Exment, no database:
//
//   php project-management/tools/test-pm-quick-add.php
require __DIR__ . '/../ExmentPM/JapaneseHolidays.php';
require __DIR__ . '/../ExmentPM/BusinessCalendar.php';
require __DIR__ . '/../ExmentPM/PortalRrule.php';
require __DIR__ . '/../ExmentPM/PortalSchedule.php';
require __DIR__ . '/../ExmentPM/QuickAddRepeat.php';
require __DIR__ . '/../ExmentPM/QuickAddParser.php';

use App\Plugins\ExmentPM\QuickAddParser as P;

$fail = 0;
$count = 0;
function ok($cond, $label)
{
    global $fail, $count;
    $count++;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
}
function part(array $r, string $kind)
{
    foreach ($r['parts'] as $p) {
        if ($p['kind'] === $kind) {
            return $p['value'];
        }
    }
    return null;
}
function parts(array $r, string $kind): array
{
    $out = [];
    foreach ($r['parts'] as $p) {
        if ($p['kind'] === $kind) {
            $out[] = $p['value'];
        }
    }
    return $out;
}

// Saturday 28 November 2026, 10:00 in Tokyo
$tz = new DateTimeZone('Asia/Tokyo');
$now = new DateTimeImmutable('2026-11-28 10:00:00', $tz);
$p = function (string $text, array $drop = []) use ($now) {
    return P::parse($text, $now, $drop);
};

// ---- the example of the issue -----------------------------------------------------------
$r = $p('明日 15時 見積を送る #営業案件 @山田 !1');
ok(part($r, 'due') === '2026-11-29', 'example: due tomorrow');
ok(part($r, 'time') === '15:00', 'example: 15:00');
ok(part($r, 'project') === '営業案件', 'example: project');
ok(parts($r, 'assignee') === ['山田'], 'example: assignee');
ok(part($r, 'priority') === 1, 'example: priority 1');
ok($r['title'] === '見積を送る', 'example: the title is what is left');
ok(array_column($r['parts'], 'kind') === ['due', 'time', 'project', 'assignee', 'priority'], 'parts in the order of the preview');
ok($r['repeat'] === false, 'example: no repetition');

// ---- Japanese dates ------------------------------------------------------------------------
$ja = [
    '今日' => '2026-11-28', 'きょう' => '2026-11-28', '本日' => '2026-11-28',
    '明日' => '2026-11-29', 'あした' => '2026-11-29', 'あす' => '2026-11-29',
    '明後日' => '2026-11-30', 'あさって' => '2026-11-30',
    '来週月曜' => '2026-11-30', '来週の月曜日' => '2026-11-30', '来週金曜' => '2026-12-04',
    '今週金曜' => '2026-11-27', '今週日曜' => '2026-11-29', '再来週水曜' => '2026-12-09',
    '来週' => '2026-11-30', '再来週' => '2026-12-07',
    '金曜' => '2026-12-04', '土曜日' => '2026-11-28', '月曜' => '2026-11-30',
    '月末' => '2026-11-30', '今月末' => '2026-11-30', '来月末' => '2026-12-31',
    '来月1日' => '2026-12-01', '来月15日' => '2026-12-15', '今月30日' => '2026-11-30',
    '11/30' => '2026-11-30', '12/3' => '2026-12-03', '1/5' => '2027-01-05',
    '11/28' => '2026-11-28', '11/27' => '2027-11-27',
    '12月3日' => '2026-12-03', '1月10日' => '2027-01-10', '2027年2月1日' => '2027-02-01',
    '2026/12/24' => '2026-12-24', '2026-12-24' => '2026-12-24',
    '3日後' => '2026-12-01', '2週間後' => '2026-12-12',
    '明日まで' => '2026-11-29', '金曜までに' => '2026-12-04', '12/3まで' => '2026-12-03',
    '１２月３日' => '2026-12-03', '１１／３０' => '2026-11-30',
];
foreach ($ja as $word => $want) {
    $r = $p($word . ' 資料');
    ok(part($r, 'due') === $want && $r['title'] === '資料', "ja: $word => $want (" . var_export(part($r, 'due'), true) . ')');
}

// ---- English dates -------------------------------------------------------------------------
$en = [
    'today' => '2026-11-28', 'tod' => '2026-11-28', 'tomorrow' => '2026-11-29', 'tmr' => '2026-11-29',
    'Tomorrow' => '2026-11-29',
    'next monday' => '2026-11-30', 'next fri' => '2026-12-04', 'this friday' => '2026-11-27',
    'next week' => '2026-11-30',
    'fri' => '2026-12-04', 'friday' => '2026-12-04', 'sat' => '2026-11-28', 'mon' => '2026-11-30',
    'dec 3' => '2026-12-03', 'Dec 3rd' => '2026-12-03', 'december 3' => '2026-12-03', '3 dec' => '2026-12-03',
    'dec 3 2027' => '2027-12-03', 'jan 5' => '2027-01-05', 'nov 1' => '2027-11-01',
    'in 3 days' => '2026-12-01', 'in 2 weeks' => '2026-12-12', 'end of month' => '2026-11-30', 'eom' => '2026-11-30',
];
foreach ($en as $words => $want) {
    $r = $p('send quote ' . $words);
    ok(part($r, 'due') === $want && $r['title'] === 'send quote', "en: $words => $want (" . var_export(part($r, 'due'), true) . ', "' . $r['title'] . '")');
}

// ---- times ---------------------------------------------------------------------------------
$times = [
    '15時' => '15:00', '9時' => '09:00', '15時30分' => '15:30', '15時半' => '15:30', '午後3時' => '15:00',
    '午後3時半' => '15:30', '午前10時' => '10:00', '午前0時' => '00:00', '午後0時' => '12:00',
    '15:30' => '15:30', '９:０５' => '09:05', '3pm' => '15:00', '3:30pm' => '15:30', '11am' => '11:00',
    '12am' => '00:00', '12pm' => '12:00', '3 pm' => '15:00', 'at 3pm' => '15:00', 'at 15:30' => '15:30',
    'at 3 pm' => '15:00', 'noon' => '12:00', '15時に' => '15:00',
];
foreach ($times as $words => $want) {
    $r = $p('会議 ' . $words);
    ok(part($r, 'time') === $want && $r['title'] === '会議', "time: $words => $want (" . var_export(part($r, 'time'), true) . ', "' . $r['title'] . '")');
}
$r = $p('会議 15時');
ok(part($r, 'due') === '2026-11-28', 'a time alone: due today');
$implied = array_values(array_filter($r['parts'], function ($x) { return $x['kind'] === 'due'; }));
ok(!empty($implied[0]['implied']), 'a time alone: the date is marked implied (not a chip of its own)');
$r = $p('明日15時 会議');
ok(part($r, 'due') === '2026-11-29' && part($r, 'time') === '15:00' && $r['title'] === '会議', 'one word with both: 明日15時');
$r = $p('来週月曜10:00 会議');
ok(part($r, 'due') === '2026-11-30' && part($r, 'time') === '10:00', 'one word with both: 来週月曜10:00');
$r = $p('12/3 15:00 会議');
ok(part($r, 'due') === '2026-12-03' && part($r, 'time') === '15:00', 'two words: 12/3 15:00');
$r = $p('dec 3 at 3pm review');
ok(part($r, 'due') === '2026-12-03' && part($r, 'time') === '15:00' && $r['title'] === 'review', 'dec 3 at 3pm');

// ---- not a date or a time: left in the title ------------------------------------------------
$not = ['25時', '2/30', '2027年2月29日', '13/1', '午後13時', '24:00', '13pm', '0am', '今週', '来月', '3日', 'まで', 'に',
    'Tom', 'may', 'sunday-ish', '3', '1/2/3', 'abc15時'];
foreach ($not as $w) {
    $r = $p('メモ ' . $w);
    ok(part($r, 'due') === null && part($r, 'time') === null && $r['title'] === 'メモ ' . $w, "not a date: $w");
}
$r = $p('明日 金曜 打合せ');
ok(part($r, 'due') === '2026-11-29' && $r['title'] === '金曜 打合せ', 'a second date stays in the title');
$r = $p('15時 16時 打合せ');
ok(part($r, 'time') === '15:00' && $r['title'] === '16時 打合せ', 'a second time stays in the title');

// ---- priority, project, people -----------------------------------------------------------------
foreach (['!1' => 1, '!4' => 4, 'p2' => 2, 'P3' => 3, '！２' => 2, 'ｐ４' => 4] as $w => $want) {
    ok(part($p("修正 $w"), 'priority') === $want, "priority: $w => $want");
}
ok(part($p('修正 !9'), 'priority') === 9 && $p('修正 !9')['title'] === '修正', 'priority: !9 is read (the server says there is no 9th)');
foreach (['p0', '!!1', 'p12', '!', '!0'] as $w) {
    $r = $p("修正 $w");
    ok(part($r, 'priority') === null && $r['title'] === "修正 $w", "not a priority: $w");
}
$r = $p('修正 !1 !2');
ok(part($r, 'priority') === 1 && $r['title'] === '修正 !2', 'the first priority counts, the second stays');
$r = $p('打合せ #"営業 案件" 資料');
ok(part($r, 'project') === '営業 案件' && $r['title'] === '打合せ 資料', 'a quoted project name of two words');
$r = $p('打合せ #「営業 案件」');
ok(part($r, 'project') === '営業 案件', 'a project name in 「」');
$r = $p('打合せ #"営業');
ok(part($r, 'project') === '"営業', 'no closing quote: one word as it is');
$r = $p('打合せ ＃営業 ＠山田');
ok(part($r, 'project') === '営業' && parts($r, 'assignee') === ['山田'], 'full-width # and @');
$r = $p('#A #B task');
ok(part($r, 'project') === 'A' && $r['title'] === '#B task', 'one project: a second # stays in the title');
$r = $p('レビュー @山田 @佐藤 @"Taro Suzuki"');
ok(parts($r, 'assignee') === ['山田', '佐藤', 'Taro Suzuki'], 'several people');
$r = $p('mail a@b.example about #1');
ok(parts($r, 'assignee') === [] && part($r, 'project') === '1' && $r['title'] === 'mail a@b.example about', 'an address is not a person');
$r = $p('# @ ! task');
ok($r['title'] === '# @ ! task' && $r['parts'] === [], 'a sign alone is not a part');
$many = $p('x ' . implode(' ', array_map(function ($i) { return '@u' . $i; }, range(1, 12))));
ok(count(parts($many, 'assignee')) === P::MAX_ASSIGNEES, 'at most ' . P::MAX_ASSIGNEES . ' people');

// ---- the preview: a part taken off goes back to the title -----------------------------------
$r = $p('明日 見積 !1', ['due:明日']);
ok(part($r, 'due') === null && $r['title'] === '明日 見積' && part($r, 'priority') === 1, 'drop the date: its word is in the title');
$r = $p('明日 見積 #営業 !1', ['project:#営業', 'priority:!1']);
ok(part($r, 'project') === null && part($r, 'priority') === null && $r['title'] === '見積 #営業 !1', 'drop the project and the priority');
$r = $p('明日15時 見積', ['time:明日15時']);
ok(part($r, 'due') === null && part($r, 'time') === null && $r['title'] === '明日15時 見積', 'a word with both goes back whole');
$r = $p('明日 明後日 見積', ['due:明日']);
ok(part($r, 'due') === '2026-11-30' && $r['title'] === '明日 見積', 'after a dropped date, the next one is read');
$r = $p('見積 @山田 @佐藤', ['assignee:@山田']);
ok(parts($r, 'assignee') === ['佐藤'] && $r['title'] === '見積 @山田', 'drop one person of two');
$ids = array_column($p('明日 15時 見積を送る #営業案件 @山田 !1')['parts'], 'id');
ok($ids === ['due:明日', 'time:15時', 'project:#営業案件', 'assignee:@山田', 'priority:!1'], 'chip ids: kind and the words');

// ---- repeats in plain words: the schedule's rule, its first date, the issue's own kind --------
// today is Saturday 28 November 2026 (Tokyo). [rule, first date, the issue's own recurrence or null]
$rep = function (array $r) {
    foreach ($r['parts'] as $x) {
        if ($x['kind'] === 'repeat') {
            return $x['value'];
        }
    }
    return null;
};
$repeats = [
    // Japanese
    '毎日' => ['FREQ=DAILY', '2026-11-28', 'daily'],
    '平日毎日' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', '2026-11-30', 'weekdays'],
    '毎平日' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', '2026-11-30', 'weekdays'],
    '毎週' => ['FREQ=WEEKLY;BYDAY=SA', '2026-11-28', 'weekly'],
    '毎週月曜' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    '毎週月曜日' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    '毎週 月曜' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    '毎週の金曜' => ['FREQ=WEEKLY;BYDAY=FR', '2026-12-04', 'weekly'],
    '毎週土曜' => ['FREQ=WEEKLY;BYDAY=SA', '2026-11-28', 'weekly'],
    '毎週日曜' => ['FREQ=WEEKLY;BYDAY=SU', '2026-11-29', 'weekly'],
    '毎週月・水' => ['FREQ=WEEKLY;BYDAY=MO,WE', '2026-11-30', null],
    '毎週 月・水' => ['FREQ=WEEKLY;BYDAY=MO,WE', '2026-11-30', null],
    '毎週月水金' => ['FREQ=WEEKLY;BYDAY=MO,WE,FR', '2026-11-30', null],
    '毎週水、月' => ['FREQ=WEEKLY;BYDAY=MO,WE', '2026-11-30', null],
    '毎週火曜と木曜' => ['FREQ=WEEKLY;BYDAY=TU,TH', '2026-12-01', null],
    '毎週土日' => ['FREQ=WEEKLY;BYDAY=SA,SU', '2026-11-28', null],
    '隔週金曜' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=FR', '2026-12-04', null],
    '2週間ごとの水曜' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=WE', '2026-12-02', null],
    '3日ごと' => ['FREQ=DAILY;INTERVAL=3', '2026-11-28', null],
    '1日おき' => ['FREQ=DAILY;INTERVAL=2', '2026-11-28', null],
    '隔日' => ['FREQ=DAILY;INTERVAL=2', '2026-11-28', null],
    '毎月' => ['FREQ=MONTHLY;BYMONTHDAY=28', '2026-11-28', 'monthly'],
    '毎月1日' => ['FREQ=MONTHLY;BYMONTHDAY=1', '2026-12-01', 'monthly'],
    '毎月 15日' => ['FREQ=MONTHLY;BYMONTHDAY=15', '2026-12-15', 'monthly'],
    '毎月の10日' => ['FREQ=MONTHLY;BYMONTHDAY=10', '2026-12-10', 'monthly'],
    '毎月28日' => ['FREQ=MONTHLY;BYMONTHDAY=28', '2026-11-28', 'monthly'],
    '毎月30日' => ['FREQ=MONTHLY;BYMONTHDAY=30', '2026-11-30', null],
    '毎月31日' => ['FREQ=MONTHLY;BYMONTHDAY=31', '2026-12-31', null],
    '毎月末' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', null],
    '毎月末日' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', null],
    '毎月最終日' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', null],
    '毎月第2火曜' => ['FREQ=MONTHLY;BYDAY=2TU', '2026-12-08', null],
    '毎月 第2火曜' => ['FREQ=MONTHLY;BYDAY=2TU', '2026-12-08', null],
    '毎月第１月曜日' => ['FREQ=MONTHLY;BYDAY=1MO', '2026-12-07', null],
    '毎月第4土曜' => ['FREQ=MONTHLY;BYDAY=4SA', '2026-11-28', null],
    '毎月最終金曜' => ['FREQ=MONTHLY;BYDAY=-1FR', '2026-12-25', null],
    '隔月15日' => ['FREQ=MONTHLY;INTERVAL=2;BYMONTHDAY=15', '2026-12-15', null],
    '3か月ごとの1日' => ['FREQ=MONTHLY;INTERVAL=3;BYMONTHDAY=1', '2026-12-01', null],
    '毎年' => ['FREQ=YEARLY;BYMONTH=11;BYMONTHDAY=28', '2026-11-28', 'yearly'],
    '毎年4/1' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    '毎年 4/1' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    '毎年4月1日' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    '毎年１２月２５日' => ['FREQ=YEARLY;BYMONTH=12;BYMONTHDAY=25', '2026-12-25', 'yearly'],
    '毎年2/29' => ['FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=29', '2028-02-29', null],
    '毎年3月末' => ['FREQ=YEARLY;BYMONTH=3;BYMONTHDAY=-1', '2027-03-31', null],
    '毎年11月第4木曜' => ['FREQ=YEARLY;BYMONTH=11;BYDAY=4TH', '2027-11-25', null],
    '毎週月曜から' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    // English
    'every day' => ['FREQ=DAILY', '2026-11-28', 'daily'],
    'daily' => ['FREQ=DAILY', '2026-11-28', 'daily'],
    'Every Day' => ['FREQ=DAILY', '2026-11-28', 'daily'],
    'every weekday' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', '2026-11-30', 'weekdays'],
    'every workday' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', '2026-11-30', 'weekdays'],
    'every monday' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    'every mon' => ['FREQ=WEEKLY;BYDAY=MO', '2026-11-30', 'weekly'],
    'every sat' => ['FREQ=WEEKLY;BYDAY=SA', '2026-11-28', 'weekly'],
    'every mon, wed' => ['FREQ=WEEKLY;BYDAY=MO,WE', '2026-11-30', null],
    'every monday and wednesday' => ['FREQ=WEEKLY;BYDAY=MO,WE', '2026-11-30', null],
    'every mon/wed/fri' => ['FREQ=WEEKLY;BYDAY=MO,WE,FR', '2026-11-30', null],
    'every other monday' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=MO', '2026-11-30', null],
    'every other week' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=SA', '2026-11-28', null],
    'every 2 weeks' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=SA', '2026-11-28', null],
    'every 2 weeks on friday' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=FR', '2026-12-04', null],
    'every week on tue and thu' => ['FREQ=WEEKLY;BYDAY=TU,TH', '2026-12-01', null],
    'weekly' => ['FREQ=WEEKLY;BYDAY=SA', '2026-11-28', 'weekly'],
    'every 3 days' => ['FREQ=DAILY;INTERVAL=3', '2026-11-28', null],
    'every other day' => ['FREQ=DAILY;INTERVAL=2', '2026-11-28', null],
    'monthly' => ['FREQ=MONTHLY;BYMONTHDAY=28', '2026-11-28', 'monthly'],
    'every month' => ['FREQ=MONTHLY;BYMONTHDAY=28', '2026-11-28', 'monthly'],
    'every month on the 1st' => ['FREQ=MONTHLY;BYMONTHDAY=1', '2026-12-01', 'monthly'],
    'every month on the 15th' => ['FREQ=MONTHLY;BYMONTHDAY=15', '2026-12-15', 'monthly'],
    'every 1st' => ['FREQ=MONTHLY;BYMONTHDAY=1', '2026-12-01', 'monthly'],
    'every 15th' => ['FREQ=MONTHLY;BYMONTHDAY=15', '2026-12-15', 'monthly'],
    'every 31st' => ['FREQ=MONTHLY;BYMONTHDAY=31', '2026-12-31', null],
    'every last day' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', null],
    'every month on the last day' => ['FREQ=MONTHLY;BYMONTHDAY=-1', '2026-11-30', null],
    'every 2nd tuesday' => ['FREQ=MONTHLY;BYDAY=2TU', '2026-12-08', null],
    'every second tuesday' => ['FREQ=MONTHLY;BYDAY=2TU', '2026-12-08', null],
    'every 2nd tuesday of the month' => ['FREQ=MONTHLY;BYDAY=2TU', '2026-12-08', null],
    'every last friday' => ['FREQ=MONTHLY;BYDAY=-1FR', '2026-12-25', null],
    'every 1st monday' => ['FREQ=MONTHLY;BYDAY=1MO', '2026-12-07', null],
    'every 3 months on the 10th' => ['FREQ=MONTHLY;INTERVAL=3;BYMONTHDAY=10', '2026-12-10', null],
    'every year' => ['FREQ=YEARLY;BYMONTH=11;BYMONTHDAY=28', '2026-11-28', 'yearly'],
    'yearly' => ['FREQ=YEARLY;BYMONTH=11;BYMONTHDAY=28', '2026-11-28', 'yearly'],
    'every apr 1' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    'every april 1st' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    'every 1 apr' => ['FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=1', '2027-04-01', 'yearly'],
    'every year on dec 25' => ['FREQ=YEARLY;BYMONTH=12;BYMONTHDAY=25', '2026-12-25', 'yearly'],
    'every feb 29' => ['FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=29', '2028-02-29', null],
];
foreach ($repeats as $words => [$rule, $first, $simple]) {
    $r = $p($words . ' 定例');
    $v = $rep($r);
    $got = $v === null ? 'none' : json_encode([$v['rrule'] ?? $v['error'] ?? '?', $v['first'] ?? null, $v['simple'] ?? null]);
    ok($v !== null && ($v['rrule'] ?? null) === $rule && ($v['first'] ?? null) === $first && array_key_exists('simple', $v) && $v['simple'] === $simple
        && part($r, 'due') === $first && $r['title'] === '定例' && $r['repeat'] === true, "repeat: $words => $rule from $first ($got, \"{$r['title']}\")");
}
// the form is the schedule form's own: the rule built from it is the rule shown
foreach (['毎月第2火曜', 'every mon, wed', '隔週金曜', '毎年3月末'] as $words) {
    $v = $rep($p($words . ' x'));
    ok(App\Plugins\ExmentPM\PortalSchedule::buildRule($v['form']) === $v['rrule'], "repeat: the form makes the same rule ($words)");
}

// what the schedules cannot say: an error part, never a nearby rule
$errors = [
    '完了から3日後' => 'after_done', '完了後3日' => 'after_done', 'every! 3 days' => 'after_done', 'every 3 days after done' => 'after_done',
    'every week after completion' => 'after_done',
    '毎時' => 'hourly', '2時間ごと' => 'hourly', 'every hour' => 'hourly', 'every 2 hours' => 'hourly',
    '毎月第5火曜' => 'nth', 'every 5th tuesday' => 'nth', 'every fifth friday' => 'nth',
    '毎年2/30' => 'no_date', '毎月32日' => 'no_date', 'every feb 30' => 'no_date', '毎年13月1日' => 'no_date',
    '毎週末' => 'unknown', 'every other' => 'unknown',
];
foreach ($errors as $words => $code) {
    $r = $p($words . ' 掃除');
    $v = $rep($r);
    ok($v !== null && ($v['error'] ?? null) === $code && !isset($v['rrule']) && part($r, 'due') === null && $r['title'] === '掃除',
        "repeat error: $words => $code (" . json_encode($v) . ", \"{$r['title']}\")");
}
// words that only look like one stay in the title
foreach (['check every file', 'do it every', '毎回確認', '毎朝 散歩', '完了報告を送る', 'every time we meet'] as $t) {
    $r = $p($t);
    ok($rep($r) === null && $r['title'] === $t && $r['repeat'] === false, "not a repeat: $t");
}

// with a date: the repeat starts there; with a time: both are read
$r = $p('12/10 毎週金曜 報告');
ok($rep($r)['first'] === '2026-12-11' && part($r, 'due') === '2026-12-11' && $r['title'] === '報告', 'a date with a repeat: the first Friday from it');
$r = $p('毎月1日 来年1月 請求');
ok(part($r, 'due') === '2026-12-01', 'a word that is not a date does not move the start');
$r = $p('来週から毎週金曜 報告');
ok(part($r, 'due') === '2026-12-04' && $r['title'] === '報告', '来週から: the first Friday of next week');
$r = $p('2027/1/15 every month on the 1st pay');
ok(part($r, 'due') === '2027-02-01' && $r['title'] === 'pay', 'a date with every month on the 1st: the 1st after it');
$r = $p('毎月1日 15時 請求');
ok(part($r, 'due') === '2026-12-01' && part($r, 'time') === '15:00', 'a repeat and a time');
$r = $p('毎週月曜10時 定例');
ok($rep($r)['rrule'] === 'FREQ=WEEKLY;BYDAY=MO' && part($r, 'time') === '10:00' && part($r, 'due') === '2026-11-30', 'one word with a repeat and a time');
$r = $p('every friday at 5pm report');
ok($rep($r)['rrule'] === 'FREQ=WEEKLY;BYDAY=FR' && part($r, 'time') === '17:00' && $r['title'] === 'report', 'every friday at 5pm');
$r = $p('毎日 毎週月曜 x');
ok($rep($r)['rrule'] === 'FREQ=DAILY' && $r['title'] === '毎週月曜 x', 'one repeat: a second one stays in the title');
$r = $p('毎週月曜 会議', ['repeat:毎週月曜']);
ok($rep($r) === null && part($r, 'due') === null && $r['title'] === '毎週月曜 会議', 'drop the repeat: its words go back, not read as a date');
$r = $p('毎週 月曜 会議', ['repeat:毎週 月曜']);
ok($rep($r) === null && part($r, 'due') === null && $r['title'] === '毎週 月曜 会議', 'drop a repeat of two words');
$r = $p('毎週月曜10時 定例', ['time:毎週月曜10時']);
ok($rep($r) === null && part($r, 'time') === null && $r['title'] === '毎週月曜10時 定例', 'drop the time of a repeat word: the word goes back whole');
$r = $p('毎週月曜 会議 !2 #営業');
ok(array_column($r['parts'], 'kind') === ['repeat', 'due', 'project', 'priority'], 'the repeat comes first in the preview');
ok(P::chipId('repeat', '毎週月曜') === 'repeat:毎週月曜', 'the id of a repeat chip');
foreach (['daily' => ['kind' => 'daily', 'interval' => 1], '' => ['kind' => 'daily', 'interval' => 2]] as $want => $form) {
    ok(App\Plugins\ExmentPM\QuickAddRepeat::simpleKind($form) === ($want === '' ? null : $want), 'simple kind of ' . json_encode($form));
}
ok(App\Plugins\ExmentPM\QuickAddRepeat::simpleKind(['kind' => 'weekly', 'interval' => 1, 'weekdays' => ['MO', 'TU']]) === null, 'two days a week: a schedule');
ok(App\Plugins\ExmentPM\QuickAddRepeat::simpleKind(['kind' => 'monthly', 'interval' => 1, 'by' => 'day', 'monthday' => 29]) === null, 'the 29th: a schedule (the issue\'s own monthly moves to the 28th in February and stays there)');
ok(App\Plugins\ExmentPM\QuickAddRepeat::simpleKind(['kind' => 'yearly', 'interval' => 1, 'month' => 2, 'by' => 'day', 'monthday' => 28]) === 'yearly', '28 February: the issue\'s own yearly');

// repeats in the user's time zone: the same moment is Monday in Tokyo and Sunday in New York
$at = (new DateTimeImmutable('2026-11-29 15:30:00', new DateTimeZone('UTC')))->getTimestamp();
$tk = P::nowIn('Asia/Tokyo', $at);
$nyc = P::nowIn('America/New_York', $at);
ok($rep(P::parse('毎週日曜 x', $tk))['first'] === '2026-12-06', 'Tokyo (Monday 00:30): 毎週日曜 is the 6th');
ok($rep(P::parse('毎週日曜 x', $nyc))['first'] === '2026-11-29', 'New York (Sunday 10:30): 毎週日曜 is today, the 29th');
ok($rep(P::parse('every day x', $tk))['first'] === '2026-11-30', 'Tokyo: every day starts on the 30th');
ok($rep(P::parse('every day x', $nyc))['first'] === '2026-11-29', 'New York: every day starts on the 29th');
ok($rep(P::parse('毎週 x', $tk))['rrule'] === 'FREQ=WEEKLY;BYDAY=MO', 'Tokyo: 毎週 alone is on Mondays (today there)');
ok($rep(P::parse('毎週 x', $nyc))['rrule'] === 'FREQ=WEEKLY;BYDAY=SU', 'New York: 毎週 alone is on Sundays (today there)');
$at2 = (new DateTimeImmutable('2026-11-30 15:30:00', new DateTimeZone('UTC')))->getTimestamp();
ok($rep(P::parse('毎月末 x', P::nowIn('Asia/Tokyo', $at2)))['first'] === '2026-12-31', 'Tokyo (1 December): 毎月末 is the 31st');
ok($rep(P::parse('毎月末 x', P::nowIn('America/New_York', $at2)))['first'] === '2026-11-30', 'New York (30 November): 毎月末 is today');
ok($rep(P::parse('毎月 x', P::nowIn('Asia/Tokyo', $at2)))['rrule'] === 'FREQ=MONTHLY;BYMONTHDAY=1', 'Tokyo: 毎月 alone is on the 1st (today there)');
$jan31 = new DateTimeImmutable('2027-01-31 09:00', $tz);
ok($rep(P::parse('毎月31日 x', $jan31))['first'] === '2027-01-31', '31 January: 毎月31日 is today');
ok($rep(P::parse('毎月30日 x', $jan31))['first'] === '2027-03-30', '31 January: 毎月30日 skips February');
ok($rep(P::parse('毎月末 x', $jan31))['first'] === '2027-01-31', '31 January: 毎月末 is today');
ok($rep(P::parse('毎月 x', $jan31))['rrule'] === 'FREQ=MONTHLY;BYMONTHDAY=31' && $rep(P::parse('毎月 x', $jan31))['simple'] === null, '31 January: 毎月 alone is on the 31st, a schedule');
$feb29 = new DateTimeImmutable('2028-02-29 09:00', $tz);
ok($rep(P::parse('毎年2/29 x', $feb29))['first'] === '2028-02-29', 'a leap day: 毎年2/29 is today');
ok($rep(P::parse('毎年 x', $feb29))['simple'] === null, 'a leap day: 毎年 alone needs a schedule (29 February)');
$nye = new DateTimeImmutable('2026-12-31 23:30', $tz);
ok($rep(P::parse('毎月1日 x', $nye))['first'] === '2027-01-01', 'over the new year: 毎月1日');
ok($rep(P::parse('every monday x', $nye))['first'] === '2027-01-04', 'over the new year: every monday');

// ---- Japanese without spaces -----------------------------------------------------------------
$glued = [
    '明日15時見積を送る' => ['2026-11-29', '15:00', '見積を送る'],
    '見積を送る明日15時' => ['2026-11-29', '15:00', '見積を送る'],
    '明日見積を送る' => ['2026-11-29', null, '見積を送る'],
    '来週月曜10時から定例' => ['2026-11-30', '10:00', '定例'],
    '金曜までに資料提出' => ['2026-12-04', null, '資料提出'],
    '１２／３までに請求書' => ['2026-12-03', null, '請求書'],
    '資料提出は12月3日' => ['2026-12-03', null, '資料提出は'],
    '会議15時' => ['2026-11-28', '15:00', '会議'],
    '午後3時半に電話' => ['2026-11-28', '15:30', '電話'],
    '3日後に返事' => ['2026-12-01', null, '返事'],
];
foreach ($glued as $t => [$due, $time, $title]) {
    $r = $p($t);
    ok(part($r, 'due') === $due && part($r, 'time') === $time && $r['title'] === $title, "no spaces: $t (" . json_encode([part($r, 'due'), part($r, 'time'), $r['title']], JSON_UNESCAPED_UNICODE) . ')');
}
$r = $p('毎週月曜定例');
ok($rep($r)['rrule'] === 'FREQ=WEEKLY;BYDAY=MO' && $r['title'] === '定例', 'no spaces: 毎週月曜定例');
$r = $p('毎月末締め');
ok($rep($r)['rrule'] === 'FREQ=MONTHLY;BYMONTHDAY=-1' && $r['title'] === '締め', 'no spaces: 毎月末締め');
$r = $p('毎日日報');
ok($rep($r)['rrule'] === 'FREQ=DAILY' && $r['title'] === '日報', 'no spaces: 毎日日報');
$r = $p('日報を毎日');
ok($rep($r)['rrule'] === 'FREQ=DAILY' && $r['title'] === '日報を', 'no spaces: a repeat at the end');
$r = $p('毎週水やり');
ok($rep($r)['rrule'] === 'FREQ=WEEKLY;BYDAY=SA' && $r['title'] === '水やり', 'no spaces: 毎週水やり is 毎週 (a day with no 曜 is read only at the end of a word)');
$r = $p('毎週月曜10時見積');
ok($rep($r)['rrule'] === 'FREQ=WEEKLY;BYDAY=MO' && part($r, 'time') === '10:00' && $r['title'] === '見積', 'no spaces: a repeat, a time, the title');
foreach (['今日の会議', '明日の準備', 'abc15時', 'あした会議', '来週の打合せ資料', '月曜日の朝会'] as $t) {
    $r = $p($t);
    ok(part($r, 'due') === null && $r['title'] === $t, "no spaces, not cut: $t");
}
$r = $p('明日15時見積を送る', ['due:明日15時']);
ok(part($r, 'due') === null && $r['title'] === '明日15時見積を送る', 'drop a cut date: the word goes back together');
$r = $p('毎週月曜定例', ['repeat:毎週月曜']);
ok($rep($r) === null && $r['title'] === '毎週月曜定例', 'drop a cut repeat: the word goes back together');
$r = $p('資料 明日見積');
ok(part($r, 'due') === '2026-11-29' && $r['title'] === '資料 見積', 'a cut word is not glued to the word before it');
$r = $p('#営業明日 x');
ok(part($r, 'project') === '営業明日' && part($r, 'due') === null, 'a #name is not cut');
$r = $p('明日15時見積を送る #営業案件 @山田 !1');
ok(part($r, 'due') === '2026-11-29' && part($r, 'time') === '15:00' && part($r, 'project') === '営業案件' && $r['title'] === '見積を送る', 'no spaces: the example of the issue');

// ---- the user's time zone ------------------------------------------------------------------
$ts = (new DateTimeImmutable('2026-11-28 20:00:00', new DateTimeZone('UTC')))->getTimestamp();
$tokyo = P::nowIn('Asia/Tokyo', $ts);
$ny = P::nowIn('America/New_York', $ts);
ok($tokyo->format('Y-m-d H:i') === '2026-11-29 05:00', 'Tokyo: 05:00 on the 29th');
ok($ny->format('Y-m-d H:i') === '2026-11-28 15:00', 'New York: 15:00 on the 28th');
ok(part(P::parse('今日 x', $tokyo), 'due') === '2026-11-29', 'Tokyo: 今日 is the 29th');
ok(part(P::parse('today x', $ny), 'due') === '2026-11-28', 'New York: today is the 28th');
ok(part(P::parse('明日 x', $ny), 'due') === '2026-11-29', 'New York: 明日 is the 29th');
ok(part(P::parse('fri x', $tokyo), 'due') === '2026-12-04', 'Tokyo (Sunday): fri is the 4th');
ok(part(P::parse('来週月曜 x', $tokyo), 'due') === '2026-11-30', 'Tokyo (Sunday): 来週月曜 is the 30th (weeks start on Monday)');
ok(P::nowIn('No/Such_Zone', $ts) instanceof DateTimeImmutable, 'an unknown zone: the server zone');
$eom = new DateTimeImmutable('2027-01-31 09:00', $tz);
ok(part(P::parse('来月末 x', $eom), 'due') === '2027-02-28', '31 January: 来月末 is 28 February');
ok(part(P::parse('来月1日 x', $eom), 'due') === '2027-02-01', '31 January: 来月1日 is 1 February');
$leap = new DateTimeImmutable('2028-01-10 09:00', $tz);
ok(part(P::parse('2/29 x', $leap), 'due') === '2028-02-29', 'a leap year: 2/29');
$dec = new DateTimeImmutable('2026-12-31 23:30', $tz);
ok(part(P::parse('明日 x', $dec), 'due') === '2027-01-01', 'over the new year: 明日');
ok(part(P::parse('1/1 x', $dec), 'due') === '2027-01-01', 'over the new year: 1/1');

// ---- names: one, a question, or nobody ------------------------------------------------------
$projects = [
    ['id' => 1, 'names' => ['営業案件', 'SALES']],
    ['id' => 2, 'names' => ['営業企画', 'PLAN']],
    ['id' => 3, 'names' => ['開発', 'DEV']],
    ['id' => 4, 'names' => ['Customer Portal', 'PORTAL']],
];
$m = function ($q) use ($projects) { return P::match($q, $projects); };
ok($m('営業案件') === ['state' => 'one', 'id' => 1], 'project: the whole name');
ok($m('営業') === ['state' => 'many', 'ids' => [1, 2]], 'project: two fit as well: asked');
ok($m('sales') === ['state' => 'one', 'id' => 1], 'project: by its code, any case');
ok($m('ＳＡＬＥＳ') === ['state' => 'one', 'id' => 1], 'project: full-width code');
ok($m('案件') === ['state' => 'one', 'id' => 1], 'project: a part of the name');
ok($m('開') === ['state' => 'one', 'id' => 3], 'project: the start of the name');
ok($m('customerportal') === ['state' => 'one', 'id' => 4], 'project: spaces do not count');
ok($m('cust') === ['state' => 'one', 'id' => 4], 'project: the start, any case');
ok($m('cprt') === ['state' => 'one', 'id' => 4], 'project: its letters in order');
ok($m('xyz') === ['state' => 'none'], 'project: nothing fits');
ok($m('') === ['state' => 'none'], 'project: an empty name');
ok(P::match('dev', [['id' => 3, 'names' => ['開発', 'DEV']], ['id' => 5, 'names' => ['DEVOPS']]]) === ['state' => 'one', 'id' => 3], 'the whole name wins over the start of another');

$users = [
    ['id' => 10, 'names' => ['山田 太郎', 'yamada.t', 'yamada.t@example.com']],
    ['id' => 11, 'names' => ['山田 花子', 'yamada.h']],
    ['id' => 12, 'names' => ['佐藤 一郎', 'sato']],
    ['id' => 13, 'names' => ['ﾀﾅｶ', 'tanaka']],
];
$u = function ($q) use ($users) { return P::match($q, $users); };
ok($u('山田') === ['state' => 'many', 'ids' => [10, 11]], 'person: two 山田: asked, not guessed');
ok($u('山田太郎') === ['state' => 'one', 'id' => 10], 'person: the whole name without the space');
ok($u('山田花') === ['state' => 'one', 'id' => 11], 'person: the start of the name');
ok($u('佐藤') === ['state' => 'one', 'id' => 12], 'person: one 佐藤');
ok($u('yamada') === ['state' => 'many', 'ids' => [10, 11]], 'person: two codes start the same');
ok($u('yamada.t') === ['state' => 'one', 'id' => 10], 'person: the code');
ok($u('タナカ') === ['state' => 'one', 'id' => 13], 'person: half-width katakana is the same name');
ok($u('鈴木') === ['state' => 'none'], 'person: nobody');
ok(P::match('山田', [['id' => 1, 'names' => ['山田']], ['id' => 2, 'names' => ['山田 太郎']]]) === ['state' => 'one', 'id' => 1], 'person: 山田 exactly wins over 山田 太郎');
$crowd = [];
for ($i = 1; $i <= 12; $i++) {
    $crowd[] = ['id' => $i, 'names' => ['user' . $i]];
}
ok(count(P::match('user', $crowd)['ids']) === 8, 'a question lists at most 8');

// ---- the wiring: one feature, off at first; the routes; the inboxes out of the lists --------
$dir = __DIR__ . '/../ExmentPM/';
$page = file_get_contents($dir . 'PluginPage.php');
$quick = file_get_contents($dir . 'PortalQuickAdd.php');
$topbar = file_get_contents($dir . 'PortalTopbarTrait.php');
$ctrl = file_get_contents($dir . 'PmPortalController.php');
$trait = file_get_contents($dir . 'PortalTodayTrait.php');
$config = json_decode(file_get_contents($dir . 'config.json'), true);
ok(strpos($page, 'PortalQuickAdd::registerFeature($plugin);') !== false, 'the feature is registered in every request (once)');
ok(strpos($quick, "const FEATURE = 'exment_pm.quick_add';") !== false, 'the feature key');
ok(strpos($quick, "'default'") === false && strpos($quick, "'existing'") === false, 'off at first (no default, not existing)');
ok(strpos($quick, "'allowed'") !== false, 'who may use it is asked (role groups of Feature management)');
ok(preg_match('/if \(!class_exists\(static::FEATURES\)\) \{\s*return false;/', $quick) === 1, 'without Feature management: off');
$uris = array_column($config['route'], 'uri');
foreach (['today', 'upcoming', 'inbox', 'quick/parse', 'quick'] as $uri) {
    $at = array_search($uri, $uris, true);
    ok($at !== false && $at < array_search('{id}', $uris, true), "route $uri, before {id}");
}
foreach (['todayView', 'upcomingView', 'inboxView', 'quickParse', 'quickAdd'] as $fn) {
    ok(strpos($page, 'public function ' . $fn . '()') !== false, "page method $fn");
}
foreach (['myTasks', 'quickParse', 'quickAdd'] as $fn) {
    $at = strpos($trait, 'public function ' . $fn . '(');
    $body = $at === false ? '' : substr($trait, $at, 600);
    ok($at !== false && strpos($body, '!PortalQuickAdd::allowed()') !== false, "$fn asks for the feature first");
}
ok(substr_count($topbar, 'PortalInbox::isInbox($value->id)') === 2, "the bar's lists leave the inboxes out");
ok(substr_count($ctrl, 'PortalInbox::isInbox(') === 3, 'the dashboard and the move targets leave the inboxes out, and a move into one is refused');
ok(preg_match('/\$target->enableAccess\(\) !== true \|\| PortalInbox::isInbox\(\$target->id\)\) \{\s*return \$this->messageError\(404, .move_no_target.\);/', $ctrl) === 1, 'moving an issue into an inbox (even your own): refused');
ok(strpos($trait, '$user->base_user->getLabel()') !== false && strpos($trait, '$user->getLabel()') === false, 'the inbox name: the user row of the login user (LoginUser has no label)');
$madeAt = strpos($trait, 'PortalInbox::made(');
$clearAt = strpos($trait, 'System::clearRequestSession(sprintf(\Exceedone\Exment\Model\Define::SYSTEM_KEY_SESSION_GRID_AUTHORITABLE, $this->project_table->id))');
ok($madeAt !== false && $clearAt !== false && $clearAt > $madeAt && $clearAt - $madeAt < 400, 'after the inbox is made: the shares read before are read again');
ok(strpos($ctrl, 'use PortalTodayTrait;') !== false, 'the controller has the views');
ok(strpos($trait, '$api->create(Request::create(') !== false, "issues are made through the portal's own create");
ok(strpos($trait, "!empty(\$card['can_add']) && empty(\$card['archived'])") !== false, 'projects: only where the user may add, not archived');
ok(strpos($trait, 'PortalMembership::EDITORS') !== false, "people: the project's managers and members");
// the repeat: the issue's own recurrence, or a schedule of the project (managers, schedules on)
ok(strpos($trait, '$value[$recurColumn] = strval($rv[\'simple\']);') !== false, "a simple repeat: the issue's own recurrence column");
ok(strpos($trait, "\$error = 'rep_err_inbox';") !== false, 'a repeat that needs a schedule is not put in the inbox');
ok(strpos($trait, '!PortalSchedule::enabled()') !== false, 'a schedule only while schedules are on');
ok(strpos($trait, '!PortalMembership::canManage($project) || !PortalSchedule::saverMayAdd($project, $me, $this->issue_table)') !== false, 'a schedule only by a manager who may add issues (as the schedule page)');
$saveAt = strpos($trait, 'PortalSchedule::save(intval($project->id), null,');
$adoptAt = strpos($trait, 'PortalSchedule::adopt(');
$enableAt = strpos($trait, 'PortalSchedule::enable(');
ok($saveAt !== false && $adoptAt > $saveAt && $enableAt > $adoptAt, 'the schedule is saved off, its first date tied to the new issue, then turned on');
ok(strpos($trait, "'template' => intval(\$body['id'])") !== false && strpos($trait, "'start_date' => \$s['first']") !== false, 'the schedule: this issue is its template, its first date the start');
ok(strpos($trait, 'PortalSchedule::delete(intval($project->id), intval($sid));') !== false, 'a schedule whose first date could not be tied is taken away (it would make the issue twice)');
$schedule = file_get_contents($dir . 'PortalSchedule.php');
ok(strpos($schedule, 'public static function adopt(int $scheduleId, string $original, int $issueId): bool') !== false, 'PortalSchedule::adopt');
foreach (['quickParse', 'quickAdd'] as $fn) {
    $at = strpos($trait, 'public function ' . $fn . '(');
    ok(strpos(substr($trait, $at, 1400), "'_schedule']") !== false, "$fn does not send the schedule plan to the browser");
}
// the inbox: in the bar's search and the dashboard's "my issues", for its owner only
ok(strpos($topbar, '$cards = $this->topbarCards() + $this->ownInboxCards();') !== false, "the bar's search finds the user's own inbox issues");
$dash = file_get_contents($dir . 'PortalDashboardTrait.php');
ok(strpos($dash, '$rowCards = $cards + $this->ownInboxCards();') !== false
    && strpos($dash, '$this->dashboardTabs($me, $done_ids, $rowCards,') !== false
    && strpos($dash, '$this->dashboardUnread($me, $rowCards,') !== false, "the dashboard's my-issues tabs (and 未読) list the user's own inbox issues");
ok(strpos($dash, 'dashboardProjectCounts($cards,') !== false && strpos($dash, 'dashboardProjectCounts($cards + ') === false, 'the inbox is not a project card of the dashboard');
$own = substr($trait, strpos($trait, 'protected function ownInboxCards()'), 700);
ok(strpos($own, 'PortalInbox::of($me)') !== false && strpos($own, 'hasPermissionData($row)') !== false, "only the login user's own inbox, and only when they may read it");
// the keys: ? on every page, q and g t / g u / g i
// the top bar: its view and its script (a cached asset since it left the view)
$tb = file_get_contents($dir . 'resources/views/_topbar.blade.php') . "
" . file_get_contents($dir . 'resources/js/topbar.js');
$boot = file_get_contents($dir . 'resources/js/src/boot.js');
$index = file_get_contents($dir . 'resources/views/index.blade.php');
ok(strpos($tb, 'id="pp-tkh-data"') !== false && strpos($tb, "if (document.getElementById('pmportal-data')) { return; }") !== false, '? on the pages outside a project (a project has its own list)');
ok(strpos($tb, "[['g', 't'], \$khT('kh_go_today')]") !== false && strpos($tb, "var GO = { t: URLS.today, u: URLS.upcoming, i: URLS.inbox };") !== false, 'g t / g u / g i go to today, upcoming, inbox');
ok(strpos($tb, "\$khPortal[] = ['q', \$khT('kh_quick')];") !== false, 'the list has q');
ok(strpos($tb, 'repeat_later') === false, 'no "repeats are not read yet" any more');
ok(strpos($boot, "KEY_HELP.push(['kh_portal',") !== false && strpos($boot, 'goTimer = setTimeout(') !== false, "a project's list has the portal keys; its g waits for g t");
foreach (['kh_portal', 'kh_quick', 'kh_go_today', 'kh_go_upcoming', 'kh_go_inbox'] as $k) {
    ok(strpos($index, "'$k'") !== false, "the project page sends the lang key $k");
}
foreach (['ja', 'en', 'vi', 'zh_CN', 'ko', 'de', 'es'] as $loc) {
    $lang = include $dir . 'resources/lang/' . $loc . '/pmportal.php';
    $q = $lang['quick'] ?? [];
    $missing = [];
    foreach (array_merge(App\Plugins\ExmentPM\QuickAddRepeat::ERRORS, ['inbox', 'schedule_off', 'manager']) as $code) {
        if (!isset($q['rep_err_' . $code])) {
            $missing[] = 'rep_err_' . $code;
        }
    }
    foreach (['help_repeat', 'rep_daily', 'rep_weekly', 'rep_monthly', 'rep_yearly', 'rep_nth', 'nth_last', 'wd_mo', 'wd_su', 'wd_join', 'rep_from', 'rep_as_issue', 'rep_as_schedule', 'added_schedule', 'schedule_failed'] as $k) {
        if (!isset($q[$k])) {
            $missing[] = $k;
        }
    }
    foreach (['kh_portal', 'kh_in_project', 'kh_quick', 'kh_go_today', 'kh_go_upcoming', 'kh_go_inbox', 'kh_then'] as $k) {
        if (!isset($lang[$k])) {
            $missing[] = $k;
        }
    }
    ok($missing === [] && !isset($q['repeat_later']), "lang $loc has the repeats and the keys" . ($missing ? ' (missing ' . implode(', ', $missing) . ')' : ''));
}

// No version bump in a PR: config.json keeps the version on main (a release is its own
// commit on main). CI fetches origin/main before this test. Without origin/main (a copy
// with no remote) the latest ExmentPM-v* tag is used; with neither, the check is skipped.
$base = null;
$baseFrom = '';
$root = escapeshellarg(dirname(__DIR__, 2));
$devNull = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$out = [];
exec('git -C ' . $root . ' show origin/main:project-management/ExmentPM/config.json 2>' . $devNull, $out, $rc);
$baseConfig = $rc === 0 ? json_decode(implode("\n", $out), true) : null;
if (is_array($baseConfig) && isset($baseConfig['version'])) {
    $base = $baseConfig['version'];
    $baseFrom = 'origin/main';
} else {
    $out = [];
    exec('git -C ' . $root . ' tag -l "ExmentPM-v*" --sort=-v:refname 2>' . $devNull, $out, $rc);
    if ($rc === 0 && isset($out[0]) && preg_match('/^ExmentPM-v(.+)$/', trim($out[0]), $tagMatch)) {
        $base = $tagMatch[1];
        $baseFrom = trim($out[0]);
    }
}
// a release PR (release/ExmentPM-<version>) is the one place where the version goes up
$headRef = strval(getenv('GITHUB_HEAD_REF') ?: '');
if (preg_match('#^release/ExmentPM-#', $headRef) === 1) {
    ok($base === null || $config['version'] !== $base, "a release PR raises the version (config.json {$config['version']})");
} elseif ($base === null) {
    echo "skip no version bump in a PR (no origin/main and no ExmentPM-v* tag)\n";
} else {
    ok($config['version'] === $base, "no version bump in a PR (config.json {$config['version']}, $baseFrom $base)");
}
foreach (['ja', 'en', 'vi', 'zh_CN', 'ko', 'de', 'es'] as $loc) {
    $lang = include $dir . 'resources/lang/' . $loc . '/pmportal.php';
    $q = $lang['quick'] ?? [];
    ok(isset($q['feature'], $q['placeholder'], $q['inbox'], $q['view_upcoming'], $q['no_person']), "lang $loc has the quick add");
}

echo $fail === 0 ? "all ok ($count)\n" : "$fail of $count failed\n";
exit($fail === 0 ? 0 : 1);
