<?php
// ExmentPM: quick add in plain words (ISS02971 item 1). The parser alone: dates and times in
// Japanese and English, #project, @person, !priority, the title, the parts taken off the
// preview, the user's time zone, and names that fit more than one (asked, never guessed).
// Plain PHP, no Exment, no database:
//
//   php project-management/tools/test-pm-quick-add.php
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

// ---- repetitions (item 4, later): left in the title, not read as a date ---------------------
foreach (['毎週金曜 ゴミ出し', '毎日 日報', '毎週 金曜 会議', '毎月 第2火曜 定例', '毎月 15日 請求', 'every friday standup', 'every 2 weeks retro', 'daily report', 'every other monday 1on1'] as $t) {
    $r = $p($t);
    ok($r['repeat'] === true && part($r, 'due') === null && $r['title'] === $t, "repetition left as it is: $t");
}
$r = $p('毎週金曜 ゴミ出し 15時');
ok($r['repeat'] === true && part($r, 'time') === '15:00', 'a repetition with a time: the time is still read');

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
ok(strpos($page, 'PortalQuickAdd::registerFeature($plugin);') !== false, 'the feature is registered on every request');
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
if ($base === null) {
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
