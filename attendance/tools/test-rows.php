<?php
// php attendance/tools/test-rows.php — reading, saving, clocking, applying and approving, on tables in memory (no Exment)
namespace Exceedone\Exment\Model {
    class CustomValue
    {
        public $exists = false;
        public $id;
        public $deleted_at;
        public $value = [];
        public $custom_table;

        public function __construct(CustomTable $table) { $this->custom_table = $table; }
        public function query() { return new \Q($this->custom_table); }
        public function newQueryWithoutScopes() { return $this->query(); }
        public function getKey() { return $this->id; }
        public function setValue($list) { $this->value = array_merge($this->value, $list); return $this; }

        public function save()
        {
            \T::fire('saving', $this);
            if (!$this->exists) {
                $this->id = $this->id ?? count($this->custom_table->rows) + 1;
                $this->exists = true;
            }
            \T::$log[] = 'write ' . $this->custom_table->table_name;
            // as the database would give it back: a copy, not this object
            $this->custom_table->rows[$this->id] = ['id' => $this->id, 'deleted_at' => $this->deleted_at, 'value' => $this->value];
        }

        public function delete()
        {
            \T::fire('deleting', $this);
            $this->custom_table->rows[$this->id]['deleted_at'] = 'now';
        }
    }
    class CustomTable
    {
        public static $all = [];
        public $rows = [];
        public $table_name;
        public static function getEloquent($name) { return static::$all[$name] ?? null; }
        public function getValueModel() { return new CustomValue($this); }
        public function hasPermission($p) { return false; }
        public static function make(string $name): self { $t = new self(); $t->table_name = $name; return static::$all[$name] = $t; }
        public function add(array $value, ?int $id = null): int
        {
            $id = $id ?? count($this->rows) + 1;
            $this->rows[$id] = ['id' => $id, 'deleted_at' => null, 'value' => $value];
            return $id;
        }
    }
    class CustomColumn { public static function getEloquent($c, $t) { return null; } }
    class CustomRelation { public static function getRelationNameByTables($a, $b) { return 'pivot'; } }
    class Plugin { }
}

namespace Exceedone\Exment\Enums {
    class SystemTableName { const USER = 'user'; const ORGANIZATION = 'organization'; }
    class Permission { const CUSTOM_VALUE_EDIT_ALL = 'all'; }
}

namespace Illuminate\Support\Facades {
    class Event { public static function listen($event, $do) { \T::$listen[explode(':', explode('.', $event)[1])[0]][] = $do; } }
}

namespace Illuminate\Validation {
    class ValidationException extends \Exception
    {
        public static function withMessages(array $m) { return new self(json_encode($m)); }
    }
}

namespace Illuminate\Database {
    class QueryException extends \Exception { public $errorInfo; }
}

namespace {
    class T
    {
        public static $now;
        public static $me = 1;
        public static $admin = false;
        public static $log = [];
        public static $listen = [];
        public static $pivot = [];
        public static $driver = 'mysql';
        /** something another request does while this one waits for the rows of the person */
        public static $meanwhile;
        public static function fire($what, $row)
        {
            foreach (static::$listen[$what] ?? [] as $do) {
                $do('eloquent.' . $what . ': x', [$row]);
            }
        }
    }
    /** As much of the query builder as the plugin uses. */
    class Q
    {
        private $table;
        private $tests = [];
        private $order = [];
        private $limit;
        public function __construct($table) { $this->table = $table; }
        private static function read($row, string $key) { return str_starts_with($key, 'value->') ? ($row['value'][substr($key, 7)] ?? null) : ($row[$key] ?? null); }
        private static function test($key, $how, $want): \Closure
        {
            // the index columns are texts: compared with a number, the index is not used
            if (strpos($key, 'value->') === 0 && !is_string($want)) {
                throw new \LogicException("$key is compared with a " . gettype($want));
            }
            return function ($row) use ($key, $how, $want) {
                $got = self::read($row, $key);
                if ($got === null) {
                    return false;
                }
                switch ($how) {
                    case '=': return strval($got) === strval($want);
                    case '>=': return strcmp(strval($got), $want) >= 0;
                    case '<=': return strcmp(strval($got), $want) <= 0;
                    case 'like': return (bool) preg_match('/^' . str_replace('%', '.*', preg_quote($want, '/')) . '$/u', strval($got));
                }
                throw new \LogicException($how);
            };
        }
        public function withoutGlobalScopes() { return $this; }
        // the parts Att::whereUsers() asks for: the kind of the database, the name in SQL, and its one text of SQL Server
        public function getModel() { return $this; }
        public function getConnection() { return $this; }
        public function getDriverName() { return T::$driver; }
        public function getQuery() { return $this; }
        public function getGrammar() { return $this; }
        public function wrap($key) { return '[' . $key . ']'; }
        public function whereRaw($sql, $bind)
        {
            // Att::whereUsersBetween(): the month in the text, the date, then the person; one month or two
            foreach ([1, 2] as $n) {
                $text = implode(' and ', array_fill(0, $n, '\[value\]'));
                $text = str_replace('\[value\]', 'charindex\(\?, \[value\] collate Latin1_General_BIN2\) = 0', $text);
                $days = '\(\[(.+?)\] < \? or \[\1\] > \?\)' . ($n === 2 ? ' and \(\[\1\] < \? or \[\1\] > \?\)' : '');
                $case = "/^case when $text then 0 when $days or \[\\1\] is null then 0"
                    . " when charindex\(',' \+ \[(.+?)\] \+ ',', \?\) > 0 or \[\\2\] like '0%' or \[\\2\] like '%\.%' then 1 else 0 end = 1$/";
                if (!preg_match($case, $sql, $m) || count($bind) !== 3 * $n + 1) {
                    continue;
                }
                T::$log[] = 'one text';
                $this->tests[] = ['and', function ($row) use ($m, $bind, $n) {
                    [$date, $user, $ids] = [self::read($row, $m[1]), self::read($row, $m[2]), $bind[3 * $n]];
                    $month = $day = false;
                    for ($i = 0; $i < $n; $i++) {
                        $month = $month || strpos(json_encode($row['value']), $bind[$i]) !== false;
                        $day = $day || ($date !== null && strcmp($date, $bind[$n + 2 * $i]) >= 0 && strcmp($date, $bind[$n + 2 * $i + 1]) <= 0);
                    }
                    return $month && $day && $user !== null && (strpos($ids, ',' . $user . ',') !== false || $user[0] === '0' || strpos($user, '.') !== false);
                }];
                return $this;
            }
            throw new \LogicException($sql);
        }
        public function whereNull($key) { $this->tests[] = ['and', function ($row) use ($key) { return self::read($row, $key) === null; }]; return $this; }
        public function whereKey($id) { return $this->where('id', $id); }
        public function where($key, $how = null, $want = null, $join = 'and')
        {
            if ($key instanceof \Closure) {
                $q = new self($this->table);
                $key($q);
                $this->tests[] = [$join, function ($row) use ($q) { return $q->passes($row); }];
            } else {
                if (func_num_args() === 2) {
                    [$how, $want] = ['=', $how];
                }
                $this->tests[] = [$join, self::test($key, $how, $want)];
            }
            return $this;
        }
        public function orWhere($key, $how, $want) { return $this->where($key, $how, $want, 'or'); }
        public function whereIn($key, $list)
        {
            array_map(function ($want) use ($key) { return self::test($key, '=', $want); }, $list);
            $list = array_flip(array_map('strval', $list));
            $this->tests[] = ['and', function ($row) use ($key, $list) { return isset($list[strval(self::read($row, $key))]); }];
            return $this;
        }
        public function orderBy($key) { $this->order[] = [$key, 1]; return $this; }
        public function orderByDesc($key) { $this->order[] = [$key, -1]; return $this; }
        public function limit($n) { $this->limit = $n; return $this; }
        public function lockForUpdate()
        {
            T::$log[] = 'lock';
            if (T::$meanwhile) {
                $do = T::$meanwhile;
                T::$meanwhile = null;
                $do();
            }
            return $this;
        }
        public function value($c) { return null; }
        public function passes($row): bool
        {
            $ok = true;
            foreach ($this->tests as $i => [$join, $test]) {
                $ok = $i === 0 ? $test($row) : ($join === 'or' ? $ok || $test($row) : $ok && $test($row));
            }
            return $ok;
        }
        private function rows(): array
        {
            T::$log[] = 'read ' . (is_array($this->table) ? 'pivot' : $this->table->table_name);
            $rows = array_values(array_filter(is_array($this->table) ? $this->table : $this->table->rows, [$this, 'passes']));
            usort($rows, function ($a, $b) {
                foreach ($this->order as [$key, $dir]) {
                    $c = self::read($a, $key) <=> self::read($b, $key);
                    if ($c !== 0) { return $c * $dir; }
                }
                return 0;
            });
            return isset($this->limit) ? array_slice($rows, 0, $this->limit) : $rows;
        }
        public function get()
        {
            return array_map(function ($row) {
                if (is_array($this->table)) { return (object) $row; }
                $m = $this->table->getValueModel();
                [$m->id, $m->deleted_at, $m->value, $m->exists] = [$row['id'], $row['deleted_at'], $row['value'], true];
                return $m;
            }, $this->rows());
        }
        public function first() { return $this->get()[0] ?? null; }
        public function pluck($c) { return new C(array_column($this->rows(), $c)); }
    }
    class C
    {
        private $list;
        public function __construct($list) { $this->list = $list; }
        public function map($do) { return new self(array_map($do, $this->list)); }
        public function all() { return $this->list; }
    }
    class DB { public static function transaction($do, $n = 1) { return $do(); } public static function table($name) { return new Q($name === 'pivot' ? T::$pivot : \Exceedone\Exment\Model\CustomTable::getEloquent('user')); } }
    class Exment
    {
        public static function user()
        {
            return new class {
                public function getUserId() { return T::$me; }
                public function isAdministrator() { return T::$admin; }
            };
        }
    }
    class Now extends \DateTimeImmutable
    {
        public function copy() { return $this; }
        public function subDay() { return $this->modify('-1 day'); }
        public function parse($s) { return new self($s); }
        public function addMinutes($n) { return $this->modify("+$n minutes"); }
        public function diffInMinutes($d, $abs) { return abs($this->getTimestamp() - $d->getTimestamp()) / 60; }
    }
    function now() { return new Now(T::$now); }
    function trans($key, $replace = []) { if (str_ends_with($key, '.md')) { return $replace['m'] . '/' . $replace['d']; } return substr($key, strrpos($key, '::') + 2) . ($replace ? ' ' . json_encode($replace, JSON_UNESCAPED_UNICODE) : ''); }
    function array_get($a, $k, $d = null) { return $a[$k] ?? $d; }
    function getDBTableName($n) { return $n; }
    function optional($x) { return $x; }
}

namespace App\Plugins\ExmentAttendance {
    use Exceedone\Exment\Model\CustomTable;
    use Illuminate\Validation\ValidationException;

    /** Nothing is asked of a server outside. */
    class Geocoder { public static function address($lat, $lng) { \T::$log[] = 'address'; return 'A'; } }

    foreach (['Att', 'Busy', 'JapaneseHolidays', 'Calc', 'CompanyHolidays', 'Settings', 'Rules', 'Orgs', 'Places', 'Schema', 'Guard', 'Timesheet', 'Approval'] as $class) {
        require __DIR__ . '/../ExmentAttendance/' . $class . '.php';
    }

    $fail = 0;
    $eq = function ($name, $got, $want) use (&$fail) {
        if ($got !== $want) {
            $fail++;
            echo "NG $name: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' != ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
        }
    };
    /** A new site at this time, with so many people. */
    $site = function (string $now, int $people = 3) {
        \T::$now = $now;
        [\T::$me, \T::$admin, \T::$pivot, \T::$log, \T::$meanwhile] = [1, false, [], [], null];
        foreach (['user', 'organization', Att::T_DAY, Att::T_PERIOD, Att::T_PLACE, Att::T_HOLIDAY, Att::T_SETTING] as $name) {
            CustomTable::make($name);
        }
        for ($i = 1; $i <= $people; $i++) {
            CustomTable::getEloquent('user')->add(['user_name' => "P$i"]);
        }
        Att::forget();
    };
    $table = function (string $name) { return CustomTable::getEloquent($name); };
    $values = function (string $name) use ($table) {
        return array_values(array_column(array_filter($table($name)->rows, function ($r) { return $r['deleted_at'] === null; }), 'value'));
    };
    $later = function (string $now) { \T::$now = $now; Att::forget(); };
    $refused = function (\Closure $do) { try { $do(); return false; } catch (ValidationException $e) { return true; } };
    $row = function (string $name, int $id) use ($table) { return $table($name)->getValueModel()->query()->whereKey($id)->first(); };
    Guard::listen();

    // clocking: once, again, forgotten, past midnight
    $site('2026-12-01 09:00');
    $eq('in', Timesheet::punch(1, 'in', 'ip'), ['ok' => true, 'time' => '09:00']);
    $eq('in again', Timesheet::punch(1, 'in', 'ip')['error'], 'already_in');
    $later('2026-12-01 12:00');
    Timesheet::punch(1, 'out', 'ip');
    $later('2026-12-01 18:05');
    $eq('out again', Timesheet::punch(1, 'out', 'ip'), ['ok' => true, 'time' => '18:05']);
    $v = $values(Att::T_DAY);
    $eq('one row', count($v), 1);
    $eq('the later end, its break and hours', [$v[0]['end_time'], $v[0]['break_minutes'], $v[0]['work_minutes']], ['18:05:00', 60, 485]);
    $day = Timesheet::month(1, '2026-12')['2026-12-01'];
    $eq('a break of the app is not in the field', [$day['break'], $day['break_auto']], ['', '1:00']);
    $eq('saved with an earlier end', Timesheet::save(1, '2026-12', ['2026-12-01' => ['kind' => 'work', 'start' => '09:00', 'end' => '12:00', 'break' => '']])['saved'], 1);
    $eq('no break left', $values(Att::T_DAY)[0]['break_minutes'], 0);
    Timesheet::save(1, '2026-12', ['2026-12-01' => ['kind' => 'work', 'start' => '09:00', 'end' => '17:30', 'break' => '0:30']]);
    $eq('an end by hand stays', Timesheet::punch(1, 'out', 'ip')['kept'] ?? '', '17:30');
    $eq('and a break by hand', $values(Att::T_DAY)[0]['break_minutes'], 30);
    $eq('nothing changed, nothing written', Timesheet::save(1, '2026-12', ['2026-12-01' => ['kind' => 'work', 'start' => '09:00', 'end' => '17:30', 'break' => '0:30', 'note' => '']])['saved'], 0);

    $site('2026-12-01 09:00');
    Timesheet::punch(1, 'in', 'ip');
    $later('2026-12-02 09:00');
    $eq('forgotten: a new day', [Timesheet::shiftDay(1), Timesheet::forgotten(1), Timesheet::punch(1, 'in', 'ip')['ok']], ['2026-12-02', '2026-12-01', true]);

    $site('2026-12-15 22:00');
    Timesheet::punch(1, 'in', 'ip');
    $table(Att::T_PERIOD)->add(['user' => '1', 'period_from' => '2026-12-16', 'period_to' => '2026-12-31', 'status' => 'applied']);
    $later('2026-12-16 07:00');
    $eq('the end of a night shift over the closing', Timesheet::punch(1, 'out', 'ip')['ok'], true);
    $v = $values(Att::T_DAY)[0];
    $eq('its row', [$v['work_date'], $v['end_time'], $v['end_next_day']], ['2026-12-15', '07:00:00', 1]);
    $eq('no start in the locked one', Timesheet::punch(1, 'in', 'ip')['error'], 'locked');

    // two requests at once: the other one is done when this one gets the rows
    $site('2026-12-01 09:00');
    \T::$meanwhile = function () { CustomTable::getEloquent(Att::T_DAY)->add(['user' => '1', 'work_date' => '2026-12-01', 'kind' => 'work', 'punch_in' => '09:00:00', 'start_time' => '09:00:00']); };
    $eq('in twice', [Timesheet::punch(1, 'in', 'ip')['error'] ?? '', count($values(Att::T_DAY))], ['already_in', 1]);
    \T::$meanwhile = function () { CustomTable::getEloquent(Att::T_PERIOD)->add(['user' => '1', 'period_from' => '2026-12-01', 'period_to' => '2026-12-15', 'status' => 'applied']); };
    $r = Timesheet::save(1, '2026-12', ['2026-12-02' => ['kind' => 'work', 'start' => '09:00', 'end' => '18:00']]);
    $eq('saved while applied for', [$r['saved'], $r['locked'], count($values(Att::T_DAY))], [0, 1, 1]);
    $site('2026-12-16 09:00');
    \T::$meanwhile = function () { CustomTable::getEloquent(Att::T_PERIOD)->add(['user' => '1', 'period_from' => '2026-12-01', 'period_to' => '2026-12-15', 'status' => 'applied']); };
    $eq('applied for twice', [Timesheet::apply(1, '2026-12', 1)['error'] ?? '', count($values(Att::T_PERIOD))], ['locked', 1]);
    \T::$log = [];
    Timesheet::punch(1, 'in', 'ip', ['lat' => '35', 'lng' => '139', 'accuracy' => 10]);
    $reads = function (?array $place) {
        \T::$log = [];
        Timesheet::forget();
        Timesheet::punch(1, 'out', 'ip', $place);
        return count(preg_grep('/read att_day/', \T::$log));
    };
    $eq('the address before the lock', array_search('address', \T::$log) < array_search('lock', \T::$log), true);
    $eq('a punch without a place reads the days once', [$reads(null), $reads(['lat' => '35', 'lng' => '139', 'accuracy' => 10])], [1, 2]);

    // ids of an import
    $site('2026-12-20 09:00', 12);
    foreach (['01', '1.0', '10', '11', '1'] as $i => $id) {
        $table(Att::T_DAY)->add(['user' => $id, 'work_date' => '2026-12-0' . ($i + 1), 'kind' => 'work', 'work_minutes' => 60]);
    }
    $eq('01 and 1.0', Timesheet::totals(Timesheet::month(1, '2026-12'))['days'], 3);
    Timesheet::forget();
    // SQL Server: the same people, looked for in one text
    $of = function (string $driver) {
        [\T::$driver, \T::$log] = [$driver, []];
        Timesheet::forget();
        Timesheet::load([1, 10, 11], '2026-12');
        $found = array_map(function ($u) { return Timesheet::totals(Timesheet::month($u, '2026-12'))['days']; }, [1, 10, 11]);
        \T::$driver = 'mysql';
        return [$found, in_array('one text', \T::$log, true)];
    };
    [$usual, $once] = [$of('mysql'), $of('sqlsrv')];
    $eq('SQL Server reads the same rows', [$usual, $once], [[[3, 1, 1], false], [[3, 1, 1], true]]);
    // one person, half a month, and a row of the month after beside them
    $table(Att::T_DAY)->add(['user' => '1', 'work_date' => '2027-01-02', 'kind' => 'work', 'work_minutes' => 60, 'note' => '2026-12']);
    $part = function (string $driver) {
        \T::$driver = $driver;
        Timesheet::forget();
        Timesheet::load([1], '2026-12', ['from' => '2026-12-02', 'to' => '2026-12-15']);
        $found = array_keys(array_filter(Timesheet::month(1, '2026-12'), function ($d) { return $d['kind'] === 'work'; }));
        \T::$driver = 'mysql';
        return $found;
    };
    $eq('SQL Server: one person and a part of the month', [$part('mysql'), $part('sqlsrv')], [['2026-12-02', '2026-12-05'], ['2026-12-02', '2026-12-05']]);
    // two months of one person: one reading on SQL Server, two by the index elsewhere, the same days
    $both = function (string $driver) {
        [\T::$driver, \T::$log] = [$driver, []];
        Timesheet::forget();
        Timesheet::loadBoth(1, '2026-12', '2027-01');
        $found = array_map(function ($m) { return array_keys(array_filter(Timesheet::month(1, $m), function ($d) { return $d['kind'] === 'work'; })); }, ['2026-12', '2027-01', '2027-02']);
        \T::$driver = 'mysql';
        return [$found, count(preg_grep('/read att_day/', \T::$log))];
    };
    $eq('two months: the usual way', $both('mysql'), [[['2026-12-01', '2026-12-02', '2026-12-05'], ['2027-01-02'], []], 3]);
    $eq('two months: SQL Server', $both('sqlsrv'), [[['2026-12-01', '2026-12-02', '2026-12-05'], ['2027-01-02'], []], 2]);
    Timesheet::forget();
    Timesheet::load([1, 10, 11], '2026-12');
    \T::$log = [];
    $eq('several at once', array_map(function ($u) { return Timesheet::totals(Timesheet::month($u, '2026-12'))['days']; }, [1, 10, 11]), [3, 1, 1]);
    $eq('without another reading of them', count(preg_grep('/att_(day|period)/', \T::$log)), 0);

    // the list: everyone, page by page, in few readings
    $site('2027-01-05 09:00', 620);
    \T::$admin = true;
    $table(Att::T_PERIOD)->add(['user' => '620', 'period_from' => '2026-12-16', 'period_to' => '2026-12-31', 'status' => 'applied']);
    \T::$log = [];
    $list = Approval::rows('2026-12', 2, 0, '', 7);
    $eq('the last page', [$list['people'], $list['pages'], count($list['rows']), $list['rows'][19]['id'], $list['count']['applied'], $list['count']['draft']], [620, 7, 20, 620, 1, 619]);
    $eq('readings of a page', count(preg_grep('/^read/', \T::$log)) < 15, true);
    $eq('only applied for', array_column(Approval::rows('2026-12', 2, 0, 'applied')['rows'], 'id'), [620]);

    // who approves whom
    $site('2027-01-05 09:00', 6);
    foreach ([['A', null], ['A1', '1'], ['B', null]] as [$name, $parent]) {
        $table('organization')->add(['organization_name' => $name, 'parent_organization' => $parent]);
    }
    foreach ([[1, 2], [2, 3], [3, 4], [1, 5], [3, 5], [1, 1]] as [$parent, $child]) {
        \T::$pivot[] = ['parent_id' => $parent, 'child_id' => $child];
    }
    foreach ([1, 2, 3, 4, 5] as $u) {
        $table(Att::T_PERIOD)->add(['user' => strval($u), 'period_from' => '2026-12-16', 'period_to' => '2026-12-31', 'status' => 'applied']);
    }
    $eq('nobody without being chosen', [Att::isChecker(), Approval::visible(), Approval::approve([2], '2026-12', 2)['count']], [false, [], 0]);
    Rules::addApprover(1, 1);
    $eq('of the department and below', [Att::isChecker(), Att::isApprover(), Approval::visible()], [true, false, [1, 2, 3, 5]]);
    CompanyHolidays::saveMainOrg(5, 3);
    $eq('not one whose main department is another', Approval::visible(), [1, 2, 3]);
    $eq('approve: their own and others are left', Approval::approve(['1', '2', '4', ['x'], '5'], '2026-12', 2), ['count' => 1, 'own' => true, 'busy' => 0]);
    $eq('return: not of another department', Approval::returnPeriod(4, '2026-12', 2, 'r')['error'] ?? '', 'not_found');
    $eq('return: not their own', Approval::returnPeriod(1, '2026-12', 2, 'r')['error'] ?? '', 'own');
    \T::$admin = true;
    Att::forget();
    $eq('an administrator too', Approval::approve(['1'], '2026-12', 2)['own'], true);
    Settings::set(Rules::SELF_APPROVE, '1');
    $eq('allowed', Approval::approve(['1'], '2026-12', 2)['count'], 1);
    $eq('and told', array_column(Approval::rows('2026-12', 2)['rows'], 'self', 'id')[1], true);

    // two rows of a period, and a row of another closing unit
    $site('2027-01-05 09:00');
    \T::$admin = true;
    \T::$me = 3;
    foreach ([1, 2] as $i) {
        $table(Att::T_PERIOD)->add(['user' => '1', 'period_from' => '2026-12-16', 'period_to' => '2026-12-31', 'status' => 'applied']);
    }
    Approval::approve(['1'], '2026-12', 2);
    $eq('both approved', array_column($values(Att::T_PERIOD), 'status'), ['approved', 'approved']);
    $table(Att::T_PERIOD)->add(['user' => '2', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'status' => 'approved']);
    Timesheet::forget();
    $eq('a month approved, then by halves', [array_column(Timesheet::periods(2, '2026-11'), 'status'), Timesheet::isLocked(2, '2026-11-20')], [['approved', 'approved'], true]);
    Rules::saveCloseUnit('month', '2027-02');
    $eq('the unit from February on', [Rules::closeUnit('2027-01'), Rules::closeUnit('2027-02'), Settings::get('close_unit')], ['half', 'month', 'half,2027-02:month']);
    Rules::saveCloseUnit('half', '2027-02');
    $eq('and back', Settings::get('close_unit'), 'half');

    // the other ways to the rows
    $site('2026-12-20 09:00');
    $table(Att::T_PERIOD)->add(['user' => '1', 'period_from' => '2026-12-01', 'period_to' => '2026-12-15', 'status' => 'approved']);
    $in = $table(Att::T_DAY)->add(['user' => '1', 'work_date' => '2026-12-10', 'note' => 'a']);
    $out = $table(Att::T_DAY)->add(['user' => '1', 'work_date' => '2026-12-20', 'note' => 'a']);
    $change = function (int $id, array $values) use ($row, $refused) {
        return $refused(function () use ($row, $id, $values) { $row(Att::T_DAY, $id)->setValue($values)->save(); });
    };
    $eq('a locked day', [$change($in, ['note' => 'b']), $change($in, ['work_date' => '2026-12-21']), $change($in, ['user' => '2'])], [true, true, true]);
    $eq('a locked day deleted', $refused(function () use ($row, $in) { $row(Att::T_DAY, $in)->delete(); }), true);
    $eq('into a locked period', $change($out, ['work_date' => '2026/12/11']), true);
    $eq('an open day', $change($out, ['note' => 'b']), false);
    $eq('the state of a period', $refused(function () use ($row) { $row(Att::T_PERIOD, 1)->setValue(['status' => 'draft'])->save(); }), true);
    $add = function (string $user) use ($table, $refused) {
        return $refused(function () use ($table, $user) { $table(Att::T_DAY)->getValueModel()->setValue(['user' => $user, 'work_date' => '2026-12-22'])->save(); });
    };
    $other = $table(Att::T_DAY)->add(['user' => '2', 'work_date' => '2026-12-20', 'note' => 'a']);
    $eq('somebody else\'s day', [$add('2'), $change($other, ['note' => 'b']), $change($out, ['user' => '2']), $change($other, ['user' => '1']), $add('1')], [true, true, true, true, false]);
    \T::$admin = true;
    Att::forget();
    $eq('an administrator', [$add('2'), $change($other, ['note' => 'b'])], [false, false]);
    \T::$admin = false;
    Att::forget();
    $eq('other tables', $refused(function () use ($row) { $row('user', 1)->save(); }), false);

    // the settings: the app alone writes them, and only an administrator allows approving one's own
    $site('2026-12-20 09:00');
    Rules::saveSelfApprove(true);
    $eq('allowed by an approver', [Rules::selfApprove(), $values(Att::T_SETTING)], [false, []]);
    \T::$admin = true;
    Rules::saveSelfApprove(false);
    $eq('nothing to change, nothing written', $values(Att::T_SETTING), []);
    Rules::saveSelfApprove(true);
    $eq('allowed by an administrator', Rules::selfApprove(), true);
    $eq('a setting on another way', [$refused(function () use ($row) { $row(Att::T_SETTING, 1)->setValue(['setting_value' => '0'])->save(); }), $refused(function () use ($row) { $row(Att::T_SETTING, 1)->delete(); }), $refused(function () use ($table) { $table(Att::T_SETTING)->getValueModel()->setValue(['setting_key' => 'self_approve', 'setting_value' => '1'])->save(); })], [true, true, true]);
    \T::$admin = false;
    Rules::saveSelfApprove(false);
    $eq('taken back by an approver', Rules::selfApprove(), true);
    \T::$admin = true;
    Rules::saveSelfApprove(false);
    $eq('the row stays', [Rules::selfApprove(), $values(Att::T_SETTING)], [false, [['setting_key' => 'self_approve', 'setting_value' => '0']]]);
    Rules::addApprover(0, 2);
    Rules::removeApprover(0, 2);
    $eq('the other settings', Rules::approvers(), []);

    // up to the next month
    $site('2026-12-31 09:00');
    $eq('the last month to apply for', Timesheet::lastMonth(), '2027-01');
    $eq('applied for ahead', [Timesheet::apply(1, '2027-01', 1)['ok'], Timesheet::apply(1, '2027-02', 1), count($values(Att::T_PERIOD))], [true, ['ok' => false, 'error' => 'far'], 1]);

    // odd input, places
    $site('2026-12-20 09:00');
    $eq('odd rows', Timesheet::save(1, '2026-12', ['2026-12-21' => 'x', 'y' => ['kind' => 'work'], '2026-12-22' => ['kind' => ['work'], 'start' => ['1']]])['saved'], 0);
    $eq('no point is not outside', [Places::isOutside(Places::NO_POINT), Places::isOutside(Places::NO_POINT_BEFORE), Places::isOutside('範囲外（本社 まで 2 km）'), Places::hasNoPoint(Places::NO_POINT_BEFORE)], [false, false, true, true]);
    $eq('blank working days', Timesheet::labels(Timesheet::blank(Timesheet::within(Timesheet::month(2, '2026-12'), ['from' => '2026-12-16', 'to' => '2026-12-31']))), ['12/16', '12/17', '12/18']);

    echo $fail === 0 ? "OK\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
