<?php
// php attendance/tools/test-calc.php — the arithmetic of the timesheet (no Exment)
namespace App\Plugins\ExmentAttendance;

require __DIR__ . '/../ExmentAttendance/JapaneseHolidays.php';
require __DIR__ . '/../ExmentAttendance/Calc.php';
require __DIR__ . '/../ExmentAttendance/CompanyHolidays.php';

// no Exment: no tables, so the company keeps the defaults (Saturdays and Sundays, half months)
class Att
{
    const T_HOLIDAY = 'att_holiday';
    const T_SETTING = 'att_setting';

    public static function table(string $name) { return null; }
}

$fail = 0;
$eq = function ($name, $got, $want) use (&$fail) {
    if ($got !== $want) {
        $fail++;
        echo "NG $name: " . json_encode($got) . ' != ' . json_encode($want) . "\n";
    }
};
$d = function ($k, $s, $e, $b) { $r = Calc::day($k, $s, $e, $b); return $r['ok'] ? [$r['work'], $r['overtime'], $r['night'], $r['holiday']] : $r['error']; };

$eq('8h', $d('work', '09:00', '18:00', '1:00'), [480, 0, 0, 0]);
$eq('overtime', $d('work', '09:00', '20:30', '60'), [630, 150, 0, 0]);
$eq('night', $d('work', '13:00', '23:30', '1:00'), [570, 90, 90, 0]);
$eq('overnight', $d('work', '22:00', '07:00', '1:00'), [480, 0, 420, 0]);
$eq('after midnight', $d('work', '00:00', '06:00', '0'), [360, 0, 300, 0]);
$eq('holiday', $d('holiday_work', '10:00', '20:00', '1:00'), [540, 0, 0, 540]);
$eq('off', $d('off', '', '', ''), [0, 0, 0, 0]);
$eq('no end', $d('work', '09:00', '', '1:00'), 'times');
$eq('long break', $d('work', '09:00', '10:00', '1:00'), 'break');
$eq('bad break', $d('work', '09:00', '18:00', 'x'), 'break');
$eq('auto 6h', $d('work', '09:00', '15:00', ''), [360, 0, 0, 0]);
$eq('auto 45', $d('work', '09:00', '17:00', ''), [435, 0, 0, 0]);
$eq('auto 60', $d('work', '09:00', '18:00', ''), [480, 0, 0, 0]);
$eq('short punch', $d('work', '12:35', '12:49', ''), [14, 0, 0, 0]);
$eq('no break', $d('work', '09:00', '18:00', '0'), [540, 60, 0, 0]);
$eq('hm', Calc::hm(630), '10:30');
$eq('hhmm', Calc::hhmm('9:05:00'), '09:05');
$eq('bad time', Calc::minutes('25:00'), null);
$eq('periods', array_column(Calc::periods('2026-02'), 'to'), ['2026-02-15', '2026-02-28']);
$eq('sat', Calc::defaultKind('2026-12-19'), 'off');
$eq('weekday', Calc::defaultKind('2026-12-18'), '');
$eq('holiday 1/1', Calc::defaultKind('2027-01-01'), 'off');
$eq('away', Calc::day('work', '09:00', '19:00', '', '1:30')['work'], 465);
$eq('next day', Calc::day('work', '09:00', '11:30', '1:00', '', '', '2027-03-08', true)['work'], 1530);
$eq('paid with hours', Calc::day('paid', '10:00', '11:00', '0')['work'], 60);
$eq('off with hours', Calc::day('off', '10:00', '11:00', '0')['work'], 60);
$eq('paid no hours', Calc::day('paid', '', '', '')['work'], 0);
echo $fail === 0 ? "OK\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
