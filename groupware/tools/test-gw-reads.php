<?php
// ExmentGroupware: the chat's list of rooms (unread counts, last lines), the calendar of the rooms
// and the check of double bookings read the database a few times in all, not once or twice for each
// room of the chat or each booking, and say the same as counting them one by one. Without Exment: a
// small query builder over SQLite in memory.
//
//   php groupware/tools/test-gw-reads.php [another folder of ExmentGroupware, to compare]

namespace Illuminate\Support\Facades {
    class GwRows implements \IteratorAggregate, \Countable, \ArrayAccess
    {
        public $items;

        public function __construct(array $items)
        {
            $this->items = $items;
        }

        public function getIterator(): \Iterator
        {
            return new \ArrayIterator($this->items);
        }

        public function count(): int
        {
            return count($this->items);
        }

        public function offsetExists($k): bool
        {
            return isset($this->items[$k]);
        }

        #[\ReturnTypeWillChange]
        public function offsetGet($k)
        {
            return $this->items[$k];
        }

        public function offsetSet($k, $v): void
        {
            $this->items[$k] = $v;
        }

        public function offsetUnset($k): void
        {
            unset($this->items[$k]);
        }

        public function isEmpty(): bool
        {
            return empty($this->items);
        }

        public function all(): array
        {
            return $this->items;
        }

        public function keys(): self
        {
            return new self(array_keys($this->items));
        }

        public function filter(): self
        {
            return new self(array_filter($this->items));
        }

        public function map(callable $f): self
        {
            return new self(array_map($f, $this->items));
        }

        public function pluck(string $k): self
        {
            return new self(array_map(function ($r) use ($k) {
                return $r->$k;
            }, array_values($this->items)));
        }

        public function keyBy(string $k): self
        {
            $out = [];
            foreach ($this->items as $r) {
                $out[$r->$k] = $r;
            }

            return new self($out);
        }
    }

    class GwQuery
    {
        protected $table;
        protected $cols = '*';
        protected $where = '';
        protected $bind = [];
        protected $tail = '';
        protected $order = [];
        protected $lim = '';

        public function __construct(?string $table)
        {
            $this->table = $table;
        }

        public function from(string $table): self
        {
            $this->table = $table;

            return $this;
        }

        public function select(string $c): self
        {
            $this->cols = $c;

            return $this;
        }

        public function selectSub(\Closure $f, string $as): self
        {
            $sub = new self(null);
            $f($sub);
            [$sql, $bind] = $sub->sql();
            $this->cols .= ", ($sql) as $as";
            $this->bind = array_merge($bind, $this->bind);

            return $this;
        }

        public function whereColumn(string $a, string $op, ?string $b = null): self
        {
            return $this->add('and', $b === null ? "$a = $op" : "$a $op $b");
        }

        public function selectRaw(string $c): self
        {
            return $this->select($c);
        }

        protected function add(string $bool, string $sql, array $bind = []): self
        {
            $this->where .= ($this->where === '' ? '' : " $bool ") . $sql;
            $this->bind = array_merge($this->bind, $bind);

            return $this;
        }

        protected function cond(string $bool, array $a): self
        {
            if ($a[0] instanceof \Closure) {
                $sub = new self(null);
                $a[0]($sub);

                return $sub->where === '' ? $this : $this->add($bool, '(' . $sub->where . ')', $sub->bind);
            }

            return count($a) === 2 ? $this->add($bool, "$a[0] = ?", [$a[1]]) : $this->add($bool, "$a[0] $a[1] ?", [$a[2]]);
        }

        public function where(...$a): self
        {
            return $this->cond('and', $a);
        }

        public function orWhere(...$a): self
        {
            return $this->cond('or', $a);
        }

        public function when($if, callable $f): self
        {
            if ($if) {
                $f($this);
            }

            return $this;
        }

        public function whereNull(string $c): self
        {
            return $this->add('and', "$c is null");
        }

        public function orWhereNull(string $c): self
        {
            return $this->add('or', "$c is null");
        }

        public function whereNotNull(string $c): self
        {
            return $this->add('and', "$c is not null");
        }

        public function orWhereNotNull(string $c): self
        {
            return $this->add('or', "$c is not null");
        }

        protected function in(string $bool, string $c, $v): self
        {
            if ($v instanceof \Closure) {
                $sub = new self(null);
                $v($sub);
                [$sql, $bind] = $sub->sql();

                return $this->add($bool, "$c in ($sql)", $bind);
            }
            $v = array_values($v);

            return $this->add($bool, empty($v) ? '0 = 1' : "$c in (" . implode(',', array_fill(0, count($v), '?')) . ')', $v);
        }

        public function whereIn(string $c, $v): self
        {
            return $this->in('and', $c, $v);
        }

        public function orWhereIn(string $c, $v): self
        {
            return $this->in('or', $c, $v);
        }

        public function groupBy(string $c): self
        {
            $this->tail = " group by $c";

            return $this;
        }

        public function orderBy(string $c, string $d = 'asc'): self
        {
            $this->order[] = "$c $d";

            return $this;
        }

        public function orderByDesc(string $c): self
        {
            return $this->orderBy($c, 'desc');
        }

        public function limit(int $n): self
        {
            $this->lim = " limit $n";

            return $this;
        }

        public function sql(): array
        {
            return ["select $this->cols from $this->table" . ($this->where === '' ? '' : " where $this->where") . $this->tail
                . (empty($this->order) ? '' : ' order by ' . implode(', ', $this->order)) . $this->lim, $this->bind];
        }

        public function get(array $cols = []): GwRows
        {
            if (!empty($cols)) {
                $this->cols = implode(', ', $cols);
            }
            [$sql, $bind] = $this->sql();
            if (DB::$driver === 'sqlsrv' && count($bind) > 2100) {
                throw new \RuntimeException('SQL Server supports a maximum of 2100 parameters.');
            }
            DB::$count++;
            DB::$sql[] = $sql;
            $s = DB::$pdo->prepare($sql);
            foreach ($bind as $i => $v) {
                $s->bindValue($i + 1, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
            }
            $s->execute();

            return new GwRows($s->fetchAll(\PDO::FETCH_OBJ));
        }

        public function first()
        {
            return $this->limit(1)->get()->items[0] ?? null;
        }

        public function count(): int
        {
            return intval($this->select('count(*) as n')->first()->n);
        }

        public function pluck(string $c): GwRows
        {
            return $this->get()->pluck($c);
        }
    }

    class DB
    {
        /** @var \PDO */
        public static $pdo;
        public static $count = 0;
        public static $driver = 'mysql';
        public static $sql = [];

        public static function connection(): self
        {
            return new self();
        }

        public function getDriverName(): string
        {
            return static::$driver;
        }

        public static function table(string $t): GwQuery
        {
            return new GwQuery($t);
        }

        public static function put(string $t, array $v): int
        {
            $s = static::$pdo->prepare("insert into $t (" . implode(',', array_keys($v)) . ') values (' . implode(',', array_fill(0, count($v), '?')) . ')');
            $s->execute(array_values($v));

            return intval(static::$pdo->lastInsertId());
        }
    }

    class Log
    {
        public static function warning($m): void
        {
            fwrite(STDERR, $m . "\n");
        }
    }
}

namespace Exceedone\Exment\Enums {
    class SystemTableName
    {
        const USER = 'user';
    }
}

namespace {
    use App\Plugins\ExmentGroupware\Calendar\Events;
    use App\Plugins\ExmentGroupware\Calendar\Resources;
    use App\Plugins\ExmentGroupware\Chat\ChatService;
    use Illuminate\Support\Facades\DB;

    if (!extension_loaded('pdo_sqlite')) {
        echo "SKIP  no pdo_sqlite in this PHP\n";
        exit(0);
    }

    class Schema
    {
        public static function hasTable(string $t): bool
        {
            return true;
        }
    }
    class GwUsers
    {
        public static function withoutGlobalScopes(): self
        {
            return new self();
        }

        public function orderBy(string $c): self
        {
            return $this;
        }

        public function limit(int $n): self
        {
            return $this;
        }

        public function get(): array
        {
            return array_map(function ($i) {
                return (object) ['id' => $i, 'value' => ['user_name' => 'user ' . $i]];
            }, range(1, 9));
        }

        public function find(int $id)
        {
            return null;
        }
    }
    function getModelName($t): string
    {
        return GwUsers::class;
    }
    function array_get($a, $k, $d = null)
    {
        return $a[$k] ?? $d;
    }

    $dir = $argv[1] ?? __DIR__ . '/../ExmentGroupware';
    spl_autoload_register(function ($c) use ($dir) {
        $p = 'App\\Plugins\\ExmentGroupware\\';
        if (strpos($c, $p) === 0 && is_file($f = $dir . '/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php')) {
            require_once $f;
        }
    });

    $failed = 0;
    $check = function (string $name, bool $ok) use (&$failed) {
        echo($ok ? 'ok    ' : 'NG    ') . $name . "\n";
        $failed += $ok ? 0 : 1;
    };

    DB::$pdo = new PDO('sqlite::memory:');
    DB::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ([
        'gw_chat_rooms (id integer primary key, kind, name, direct_key, archived_at, last_message_id integer)',
        "gw_chat_members (id integer primary key, room_id integer, user_id integer, role default 'member', muted integer default 0, last_read_id integer default 0, joined_at)",
        'gw_chat_messages (id integer primary key, room_id integer, user_id integer, body, created_at, deleted_at)',
        "gw_cal_events (id integer primary key, owner_user_id integer, title, location, body, starts_at, ends_at, all_day integer default 0, tz default 'Asia/Tokyo', rrule, repeat_until, exdates, rdates, visibility default 'all', org_id, source default 'local', link_id, external_id, deleted_at, created_at, updated_at)",
        'gw_cal_overrides (id integer primary key, event_id integer, original_start, cancelled integer default 0, starts_at, ends_at, title, location)',
        "gw_cal_attendees (id integer primary key, event_id integer, user_id integer, response default 'none')",
        'gw_cal_resources (id integer primary key, name)',
        'gw_cal_event_resources (id integer primary key, event_id integer, resource_id integer)',
        'gw_cal_links (id integer primary key, user_id integer, name, color, show_as)',
        'gw_cal_reminders (id integer primary key, event_id integer, minutes_before integer)',
        'gw_cal_reminder_logs (id integer primary key, event_id integer, occurrence, user_id integer, minutes_before integer)',
    ] as $t) {
        DB::$pdo->exec('create table ' . $t);
    }

    // ---- the chat -------------------------------------------------------------------------
    mt_srand(7);
    $n = 0;
    $expected = [];
    for ($r = 1; $r <= 450; $r++) {
        DB::put('gw_chat_rooms', ['id' => $r, 'kind' => $r % 9 === 0 ? 'direct' : 'group', 'name' => 'room ' . $r, 'direct_key' => $r % 9 === 0 ? '1:' . (2 + $r % 7) : null, 'archived_at' => $r % 50 === 0 ? '2026-12-01 00:00:00' : null]);
        $joined = '2026-12-0' . mt_rand(1, 9) . ' 00:00:00';
        $messages = [];
        for ($i = mt_rand(0, 6); $i > 0; $i--) {
            $m = ['id' => ++$n, 'room_id' => $r, 'user_id' => [null, 1, 2, 3][mt_rand(0, 3)], 'body' => "line\n $n", 'created_at' => '2026-12-0' . mt_rand(1, 9) . ' 12:00:00', 'deleted_at' => mt_rand(0, 5) === 0 ? '2026-12-10 00:00:00' : null];
            DB::put('gw_chat_messages', $m);
            $messages[] = $m;
        }
        $read = empty($messages) ? 0 : $messages[array_rand($messages)]['id'] - mt_rand(0, 1);
        if (!empty($messages)) {
            DB::$pdo->exec("update gw_chat_rooms set last_message_id = $n where id = $r");
        }
        // user 2 is in every room too, having read nothing: their counts are not user 1's
        DB::put('gw_chat_members', ['room_id' => $r, 'user_id' => 2, 'joined_at' => '2026-01-01 00:00:00']);
        if ($r % 10 !== 1) {
            DB::put('gw_chat_members', ['room_id' => $r, 'user_id' => 1, 'last_read_id' => $read, 'joined_at' => $joined]);
            if ($r % 50 !== 0) {
                $expected[$r] = count(array_filter($messages, function ($m) use ($read, $joined) {
                    return $m['id'] > $read && $m['created_at'] >= $joined && $m['deleted_at'] === null && $m['user_id'] !== 1;
                }));
            }
        }
    }
    DB::$count = 0;
    $rooms = ChatService::rooms(1);
    $queries = DB::$count;
    $got = array_column($rooms, 'unread', 'id');
    ksort($got);
    $check('the unread count of each room of the person is its own', $got === $expected && array_sum($got) > 100);
    $lasts = true;
    foreach ($rooms as $room) {
        $m = DB::$pdo->query('select m.* from gw_chat_messages m join gw_chat_rooms r on r.last_message_id = m.id where r.id = ' . $room['id'])->fetch(PDO::FETCH_ASSOC);
        $lasts = $lasts && $room['last'] === ($m && $m['deleted_at'] === null ? 'line ' . $m['id'] : '') && $room['last_at'] === ($m ? $m['created_at'] : null);
    }
    $check('the last line and its time of each room', $lasts);
    $check('450 rooms: a few queries (' . $queries . ')', $queries <= 8);
    $check('a person in no room', ChatService::rooms(8) === []);

    // ---- the rooms of the calendar ------------------------------------------------------------
    $event = function (array $e, array $rooms, array $attendees = []) {
        $id = DB::put('gw_cal_events', $e + ['owner_user_id' => 2, 'title' => 'secret', 'visibility' => 'busy']);
        foreach ($rooms as $r) {
            DB::put('gw_cal_event_resources', ['event_id' => $id, 'resource_id' => $r]);
        }
        foreach ($attendees as $a) {
            DB::put('gw_cal_attendees', ['event_id' => $id, 'user_id' => $a]);
        }

        return $id;
    };
    foreach ([1, 2, 3] as $r) {
        DB::put('gw_cal_resources', ['id' => $r, 'name' => 'Room ' . $r]);
    }
    for ($i = 0; $i < 1200; $i++) {
        $day = (new DateTimeImmutable('2026-12-20'))->modify('-' . $i . ' day')->format('Y-m-d');
        $event(['starts_at' => $day . ' 01:00:00', 'ends_at' => $day . ' 02:00:00', 'owner_user_id' => 2 + $i % 6], [1 + $i % 3]);
    }
    $event(['starts_at' => '2026-12-22 01:00:00', 'ends_at' => '2026-12-22 02:00:00'], [1, 3]);
    $mine = $event(['starts_at' => '2026-12-22 03:00:00', 'ends_at' => '2026-12-22 04:00:00', 'title' => 'invited'], [1], [1, 3]);
    $all = $event(['starts_at' => '2026-12-23 03:00:00', 'ends_at' => '2026-12-23 04:00:00', 'title' => 'open', 'visibility' => 'all'], [2]);
    $weekly = $event(['starts_at' => '2026-01-07 05:00:00', 'ends_at' => '2026-01-07 06:00:00', 'rrule' => 'FREQ=WEEKLY'], [1]);
    // one moved from the 23rd to the 24th, and one of another month moved into the week
    DB::put('gw_cal_overrides', ['event_id' => $weekly, 'original_start' => '2026-12-23 05:00:00', 'starts_at' => '2026-12-24 07:00:00', 'ends_at' => '2026-12-24 08:00:00']);
    $over = $event(['starts_at' => '2026-10-01 05:00:00', 'ends_at' => '2026-10-01 06:00:00', 'rrule' => 'FREQ=DAILY;COUNT=3', 'repeat_until' => '2026-10-03 23:59:59'], [1]);
    DB::put('gw_cal_overrides', ['event_id' => $over, 'original_start' => '2026-10-02 05:00:00', 'starts_at' => '2026-12-25 07:00:00', 'ends_at' => '2026-12-25 08:00:00']);
    $event(['starts_at' => '2026-12-22 09:00:00', 'ends_at' => '2026-12-22 10:00:00', 'deleted_at' => '2026-12-21 00:00:00'], [1]);
    $event(['starts_at' => '2026-12-20 00:00:00', 'ends_at' => '2026-12-22 00:00:00'], [2]);
    $event(['starts_at' => '2026-12-22 11:00:00', 'ends_at' => '2026-12-22 12:00:00'], []);

    DB::$count = 0;
    $seen = Events::forResources('2026-12-21 00:00:00', '2026-12-28 00:00:00', [1, 2], 1, 'busy');
    $queries = DB::$count;
    $lines = array_map(function ($i) {
        return $i['start'] . ' ' . $i['title'] . ' ' . implode(',', $i['resources']) . (empty($i['busy']) ? '' : ' (busy)');
    }, $seen);
    $check('the bookings of the week, each as the person may see it', $lines === [
        '2026-12-20 00:00:00 busy 2 (busy)',
        '2026-12-22 01:00:00 busy 1 (busy)',
        '2026-12-22 03:00:00 invited 1',
        '2026-12-23 03:00:00 open 2',
        '2026-12-24 07:00:00 busy 1 (busy)',
        '2026-12-25 07:00:00 busy 1 (busy)',
    ]);
    if ($failed) {
        print_r($lines);
    }
    $check('1,200 past bookings: a few queries (' . $queries . ')', $queries <= 20);
    $check('nothing of a hidden event but its time', strpos(json_encode($seen), 'secret') === false);

    // more people than window() takes at once: the booking of each is there
    for ($i = 0; $i < 130; $i++) {
        $event(['starts_at' => '2027-02-0' . (1 + $i % 7) . ' 01:00:00', 'ends_at' => '2027-02-0' . (1 + $i % 7) . ' 02:00:00', 'title' => 'by ' . (100 + $i), 'visibility' => $i % 10 === 9 ? 'busy' : 'all', 'owner_user_id' => 100 + $i], [1 + $i % 2]);
    }
    DB::$count = 0;
    $many = Events::forResources('2027-01-31 00:00:00', '2027-02-08 00:00:00', [2], 1, 'busy');
    $queries = DB::$count;
    $owners = array_unique(array_column($many, 'owner'));
    sort($owners);
    $check('the bookings of 65 people in a room are all there', count($many) === 65 && $owners === range(101, 229, 2) && $queries <= 8);
    $check('each as the person may see it', count(array_filter($many, function ($i) {
        return !empty($i['busy']) === (($i['owner'] - 100) % 10 === 9) && $i['resources'] === [2] && $i['title'] === (empty($i['busy']) ? 'by ' . $i['owner'] : 'busy');
    })) === 65);

    DB::$count = 0;
    $clash = function (string $from, string $to, array $rooms, ?int $id = null, array $more = []) {
        return array_map(function ($c) {
            return $c['resource'] . ' ' . $c['name'] . ' ' . implode(',', array_column($c['times'], 'start'));
        }, Resources::clashes($id, ['starts_at' => $from, 'ends_at' => $to, 'tz' => 'Asia/Tokyo'] + $more, $rooms));
    };
    $check('a booking at the time of another clashes', $clash('2026-12-22 01:30:00', '2026-12-22 03:30:00', [1, 2]) === ['1 Room 1 2026-12-22 01:30:00']);
    $queries = DB::$count;
    $check('checked with a few queries (' . $queries . ')', $queries <= 6);
    $check('not with itself', $clash('2026-12-22 03:00:00', '2026-12-22 04:00:00', [1], $mine) === []);
    $check('nor with one that ends when it starts', $clash('2026-12-22 02:00:00', '2026-12-22 03:00:00', [1, 3]) === []);
    $check('with an occurrence moved to that time, of a repeat over since', $clash('2026-12-25 07:30:00', '2026-12-25 09:00:00', [1]) === ['1 Room 1 2026-12-25 07:30:00']);
    $check('not at the time it was moved from', $clash('2026-12-23 05:00:00', '2026-12-23 06:00:00', [1]) === []);
    $check('with a weekly one', $clash('2026-12-30 05:00:00', '2026-12-30 06:00:00', [1]) === ['1 Room 1 2026-12-30 05:00:00']);

    // ---- a person who attends many events: SQL Server takes 2,100 values at most in a statement ----
    for ($i = 0; $i < 2200; $i++) {
        $day = (new DateTimeImmutable('2025-12-20'))->modify('-' . ($i % 700) . ' day')->format('Y-m-d');
        $id = $event(['starts_at' => $day . ' 01:00:00', 'ends_at' => $day . ' 02:00:00', 'owner_user_id' => 301], [], [300]);
        DB::put('gw_cal_reminders', ['event_id' => $id, 'minutes_before' => 10]);
    }
    $event(['starts_at' => '2025-12-22 01:00:00', 'ends_at' => '2025-12-22 02:00:00', 'owner_user_id' => 301, 'title' => 'theirs'], [], [300]);
    $event(['starts_at' => '2025-12-22 03:00:00', 'ends_at' => '2025-12-22 04:00:00', 'owner_user_id' => 301, 'title' => 'not theirs'], []);
    $week = [];
    foreach (['mysql', 'sqlsrv'] as $driver) {
        DB::$driver = $driver;
        DB::$sql = [];
        try {
            $week[$driver] = Events::window('2025-12-21 00:00:00', '2025-12-28 00:00:00', [300], 300, 'busy');
            $check($driver . ': the reminders of 2,200 events are looked at', \App\Plugins\ExmentGroupware\Calendar\Reminders::run('2027-06-01 00:00:00') === ['sent' => 0, 'people' => 0]);
        } catch (\RuntimeException $e) {
            $week[$driver] = $e->getMessage();
            $check($driver . ': ' . $e->getMessage(), false);
        }
        $inside = count(preg_grep('/ in \(select event_id from gw_cal_attendees/', DB::$sql));
        $check($driver . ($driver === 'mysql' ? ': the events are given as a list, as before' : ': the database looks the events up'), $inside === ($driver === 'mysql' ? 0 : 2));
    }
    DB::$driver = 'mysql';
    $check('the week of a person who attends 2,200 events, the same on both', array_column((array) $week['mysql'], 'title') === ['theirs'] && $week['mysql'] === $week['sqlsrv']);

    echo $failed ? "\n$failed NG\n" : "\nall OK\n";
    exit($failed ? 1 : 0);
}
