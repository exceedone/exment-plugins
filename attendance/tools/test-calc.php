<?php
// php attendance/tools/test-calc.php — the arithmetic of the timesheet (no Exment)
namespace App\Plugins\ExmentAttendance;

require __DIR__ . '/../ExmentAttendance/JapaneseHolidays.php';
require __DIR__ . '/../ExmentAttendance/Calc.php';
require __DIR__ . '/../ExmentAttendance/CompanyHolidays.php';
require __DIR__ . '/../ExmentAttendance/Settings.php';
require __DIR__ . '/../ExmentAttendance/Rules.php';
require __DIR__ . '/../ExmentAttendance/Orgs.php';

// no Exment: no tables, so the company keeps the defaults (Saturdays and Sundays, half months)
class Att
{
    const T_HOLIDAY = 'att_holiday';
    const T_SETTING = 'att_setting';

    /** @var array<string, string> the settings of a test */
    public static $set = [];

    public static function table(string $name)
    {
        return $name === static::T_SETTING ? new Rows(static::$set) : null;
    }
}

/** The rows of the settings, as Settings::all() asks for them. */
class Rows
{
    private $set;

    public function __construct(array $set) { $this->set = $set; }

    public function __call($name, $args) { return $this; }

    public function get()
    {
        return array_map(function ($k, $v) {
            return (object) ['value' => ['setting_key' => $k, 'setting_value' => $v]];
        }, array_keys($this->set), $this->set);
    }
}

/** Do something with these settings. */
function with(array $set, \Closure $do)
{
    Att::$set = $set;
    Settings::forget();
    CompanyHolidays::forget();
    $got = $do();
    Att::$set = [];
    Settings::forget();
    CompanyHolidays::forget();

    return $got;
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
// the time away in the night: 18:00–2:00 (4 h of night), away 22:00–23:00
$eq('night away', Calc::day('work', '18:00', '02:00', '0', '1:00', '', '2027-04-07', false, '1:00')['night'], 180);
$eq('night away, more than away', Calc::day('work', '18:00', '02:00', '0', '1:00', '', null, false, '1:30')['error'] ?? '', 'night_away');
$eq('night away, no night', Calc::day('work', '09:00', '18:00', '0', '1:00', '', null, false, '0:30')['error'] ?? '', 'night_away');
$eq('has night', [Calc::hasNight('18:00', '02:00'), Calc::hasNight('09:00', '18:00'), Calc::hasNight('20:00', '')], [true, false, false]);

// what a company decides: Friday night into Saturday, a Saturday, a Sunday, no break entered
$four = function () {
    $r = [];
    foreach ([['work', '22:00', '07:00', '', '2027-04-09'], ['holiday_work', '10:00', '20:00', '1:00', '2027-04-10'], ['holiday_work', '10:00', '20:00', '1:00', '2027-04-11'], ['work', '09:00', '15:01', '', '2027-04-08']] as [$k, $s, $e, $b, $date]) {
        $c = Calc::day($k, $s, $e, $b, '', '', $date);
        $r[] = [$c['work'], $c['overtime'], $c['holiday']];
    }

    return $r;
};
$eq('rules: as before', $four(), [[480, 0, 373], [540, 0, 540], [540, 0, 540], [316, 0, 0]]);
$eq('rules: statutory Sunday', with(['legal_off' => '0'], $four), [[480, 0, 0], [540, 60, 0], [540, 0, 540], [316, 0, 0]]);
$eq('rules: by the first day', with(['midnight' => 'start'], $four), [[480, 0, 0], [540, 0, 540], [540, 0, 540], [316, 0, 0]]);
$eq('rules: no break by itself', with(['auto_break' => '0'], $four)[3], [361, 0, 0]);

// the closing unit from a month on
$unit = function () {
    return [Rules::closeUnit('2026-12'), Rules::closeUnit('2027-02'), Rules::closeUnit('2027-09'), count(Calc::periods('2027-01')), count(Calc::periods('2027-02'))];
};
$eq('unit', with(['close_unit' => 'half,2027-02:month,2027-09:half'], $unit), ['half', 'month', 'half', 2, 1]);
$eq('unit, a value of before', with(['close_unit' => 'month'], $unit), ['month', 'month', 'month', 1, 1]);
$eq('shift of the company', with(['weekly_off' => '3'], function () { return [Calc::defaultKind('2026-12-19'), Calc::defaultKind('2026-12-16')]; }), ['', 'off']);
$eq('approvers', with(['approver:org:0' => '4', 'approver:org:12' => '3,8', 'approver:org:x' => '9'], function () { return [Rules::approves(8), Rules::approves(4), Rules::approves(9), Rules::approves(0)]; }), [[12], [0], [], []]);
$eq('a list for a time', Calc::minutes(['9:00']), null);
echo $fail === 0 ? "OK\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
