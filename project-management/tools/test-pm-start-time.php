<?php
// ExmentPM: the time on the start date of an issue (schema 33), like the due time (schema 22).
// The column, the midnight rule, the export, and the rule that the start is not after the due
// on the same day. Plain PHP, no database: the rule's two functions are run on their own.
//
//   php project-management/tools/test-pm-start-time.php
$fail = 0;
function ok($cond, $label)
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
}
$dir = __DIR__ . '/../ExmentPM/';

// -- the column -------------------------------------------------------------
$schema = file_get_contents($dir . 'PortalSchema.php');
ok(preg_match('/const VERSION = (\d+);/', $schema, $m) === 1 && intval($m[1]) >= 33, 'schema 33');
ok(strpos($schema, "'start_time' => 'start_time',") !== false, 'start_time is one of the issue columns');
ok(strpos($schema, "static::column(\$ic['start_time'], 'issue.start_time', 'time', [") !== false, 'a time column, added by the data-structure update');

// -- 00:00 is no time, for both times ----------------------------------------
$event = file_get_contents($dir . 'PluginEvent.php');
ok(strpos($event, "foreach (['due_time', 'start_time'] as \$role) {") !== false, 'midnight is cleared on the start time too');

// -- the rows, the screen and the export -------------------------------------
$ctl = file_get_contents($dir . 'PmPortalController.php');
ok(strpos($ctl, "'stm' => \$this->dueTimeIn(\$v, \$p['start_time']),") !== false, 'the list rows carry the start time (stm)');
ok(strpos($ctl, "\$plan['start_time'] = strval(\$extra('start_time'));") !== false, 'from the column of the definition (issueRowPlan)');
ok(strpos($ctl, "'dt' => '', 'stm' => '',") !== false, 'and leave it out when empty');
ok(strpos($ctl, "['difficulty', 'notified_users', 'start_time']") !== false, 'the screen is told whether the column is there');
$export = file_get_contents($dir . 'PortalExportTrait.php');
ok(strpos($export, "'start_time' => ['label' => \$t('start_time'), 'type' => 'text', 'col' => \$extra['start_time'] ?? 'start_time'],") !== false, 'the export has the start time');
ok(strpos($export, "return \$this->dueTime(\$issue->value, \$key);") !== false, 'as HH:MM');

// -- the words, in every language --------------------------------------------
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $lang) {
    $words = file_get_contents($dir . 'resources/lang/' . $lang . '/pmportal.php');
    ok(substr_count($words, "'start_time' => ") === 3 && strpos($words, "'col_stm' => ") !== false && strpos($words, "'time_order' => ") !== false, $lang . ': the words of the start time');
}

// -- the rule: start <= due, with the times on the same day ------------------
$rules = file_get_contents($dir . 'PortalRules.php');
$cut = function ($src, $head) {
    $at = strpos($src, $head);
    if ($at === false) {
        return '';
    }
    $fn = substr($src, $at);
    $fn = substr($fn, 0, strpos($fn, "\n    }\n") + 6);

    return $fn;
};
$hm = $cut($rules, 'public static function hourMinute(');
$order = $cut($rules, 'protected static function dateOrder(');
ok($hm !== '' && $order !== '', 'the rule\'s functions are found');
ok(strpos($rules, "static::column(\$def, 'issue_extra.start_time', 'start_time'),\n            static::column(\$def, 'issue_extra.due_time', 'due_time')") !== false, 'an issue compares the times too');

if (!function_exists('array_get')) {
    function array_get($a, $k, $d = null)
    {
        return is_array($a) && array_key_exists($k, $a) ? $a[$k] : $d;
    }
}
if (!function_exists('is_nullorempty')) {
    function is_nullorempty($v)
    {
        return $v === null || $v === '' || (is_array($v) && count($v) === 0);
    }
}
eval('namespace PmStartTimeTest;
class CustomValue { public $value = []; }
class PortalDefinition { public static function trans($k) { return $k; } }
class R {
    public static function row(array $v) { $c = new CustomValue(); $c->value = $v; return $c; }
    ' . $hm . '
    ' . str_replace('protected static function', 'public static function', $order) . '
}');
$R = 'PmStartTimeTest\\R';
$row = function (array $value) use ($R) {
    return $R::row($value);
};
$check = function (array $input, $current) use ($R) {
    return $R::dateOrder($input, $current, 'start_date', 'due_date', 'start_time', 'due_time');
};

ok($R::hourMinute('9:05') === '09:05' && $R::hourMinute('15:00:00') === '15:00', 'a time as HH:MM');
ok($R::hourMinute('00:00') === null && $R::hourMinute('') === null && $R::hourMinute(null) === null, 'midnight and empty are no time');

ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-09'], null) === 'rules.date_order', 'a due date before the start date: refused as before');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-11', 'start_time' => '18:00', 'due_time' => '09:00'], null) === null, 'another day: the times do not matter');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'start_time' => '18:00', 'due_time' => '09:00'], null) === 'rules.time_order', 'the same day, the due time before the start time: refused');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'start_time' => '09:00', 'due_time' => '09:00'], null) === null, 'the same time: allowed');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'start_time' => '09:00', 'due_time' => '18:00'], null) === null, 'the start before the due: allowed');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'start_time' => '18:00', 'due_time' => ''], null) === null, 'no due time (the whole day): allowed');
ok($check(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'start_time' => '', 'due_time' => '09:00'], null) === null, 'no start time: allowed');
$stored = $row(['start_date' => '2026-12-10', 'due_date' => '2026-12-10', 'due_time' => '09:00']);
ok($check(['start_time' => '10:00'], $stored) === 'rules.time_order', 'only the start time changed: checked against the row as stored');
ok($check(['start_time' => '08:30'], $stored) === null, 'and an earlier one is fine');
ok($check(['subject' => 'x'], $stored) === null, 'a write that touches none of them is not checked');
ok($R::dateOrder(['start_date' => '2026-12-10', 'due_date' => '2026-12-10'], null, 'start_date', 'due_date') === null, 'a project (no times) as before');

echo $fail ? "\n{$fail} failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
