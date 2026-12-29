<?php
// ExmentGroupware: on SQL Server the unique indexes of the chat leave out the rows without a value
// (an ordinary one takes a single NULL). Without Exment: a stand-in that keeps the list of indexes
// and reads the statements of the migration.
//
//   php groupware/tools/test-gw-chat-indexes.php

namespace Illuminate\Database\Migrations {
    abstract class Migration
    {
    }
}

namespace Illuminate\Support\Facades {
    class DB
    {
        public static $driver = 'sqlsrv';
        public static $prefix = '';
        /** name => [table, unique, filter, constraint, columns] */
        public static $indexes = [];
        public static $ran = [];
        public static $twice = [];
        public static $inTransaction = false;

        public static function getDriverName()
        {
            return static::$driver;
        }

        public static function getTablePrefix()
        {
            return static::$prefix;
        }

        public static function select($sql, $bind)
        {
            $rows = [];
            foreach (static::$indexes as $name => $i) {
                if ($i[0] !== $bind[0]) {
                    continue;
                }
                foreach ($i[4] as $c) {
                    $rows[] = (object) ['name' => $name, 'is_unique' => $i[1] ? '1' : '0', 'has_filter' => $i[2] ? '1' : '0', 'is_unique_constraint' => $i[3] ? '1' : '0', 'column_name' => $c];
                }
            }

            return $rows;
        }

        public static function transaction($f)
        {
            static::$inTransaction = true;
            $f();
            static::$inTransaction = false;
        }

        public static function statement($sql)
        {
            static::$ran[] = $sql;
            if (preg_match('/^drop index \[(.+?)\] on \[(.+?)\]$/', $sql, $m) || preg_match('/^alter table \[.+?\] drop constraint \[(.+?)\]$/', $sql, $m)) {
                if (!isset(static::$indexes[$m[1]]) || !static::$inTransaction) {
                    throw new \RuntimeException('cannot drop: ' . $sql);
                }
                if (static::$indexes[$m[1]][3] !== str_starts_with($sql, 'alter')) {
                    throw new \RuntimeException('the wrong way to drop it: ' . $sql);
                }
                unset(static::$indexes[$m[1]]);

                return;
            }
            if (!preg_match('/^create (unique )?index \[(.+?)\] on \[(.+?)\] \((.+?)\)(?: where \[(.+?)\] is not null)?$/', $sql, $m)) {
                throw new \RuntimeException('not understood: ' . $sql);
            }
            if (isset(static::$indexes[$m[2]])) {
                throw new \RuntimeException('there already: ' . $sql);
            }
            static::$indexes[$m[2]] = [$m[3], $m[1] !== '', isset($m[5]), false, explode('], [', trim($m[4], '[]'))];
        }

        public static function table($table)
        {
            return new class($table) {
                public $columns;

                public function __construct(public $table)
                {
                }

                public function select($c)
                {
                    $this->columns = $c;

                    return $this;
                }

                public function __call($name, $args)
                {
                    return $this;
                }

                public function count()
                {
                    return DB::$twice[$this->table . ':' . implode(',', $this->columns)] ?? 0;
                }
            };
        }
    }

    class Schema
    {
        public static $tables = ['gw_chat_rooms', 'gw_chat_members'];

        public static function hasTable($t)
        {
            return in_array($t, static::$tables, true);
        }
    }
}

namespace {
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;

    class Log
    {
        public static $lines = [];

        public static function warning($m)
        {
            static::$lines[] = $m;
        }
    }

    $bad = 0;
    $ok = function (bool $c, string $what) use (&$bad) {
        echo($c ? 'ok   ' : 'NG   ') . $what . "\n";
        $bad += $c ? 0 : 1;
    };
    $migration = require __DIR__ . '/../ExmentGroupware/database/migrations/2026_12_29_000000_gw_chat_unique_only_when_set.php';
    $before = fn (string $p = '', bool $constraint = false) => [
        $p . 'gw_chat_rooms_direct_key_unique' => [$p . 'gw_chat_rooms', true, false, $constraint, ['direct_key']],
        $p . 'gw_chat_members_user_id_index' => [$p . 'gw_chat_members', false, false, false, ['user_id']],
        $p . 'gw_chat_members_guest_id_index' => [$p . 'gw_chat_members', false, false, false, ['guest_id']],
        $p . 'gw_chat_members_room_id_user_id_unique' => [$p . 'gw_chat_members', true, false, $constraint, ['room_id', 'user_id']],
        $p . 'gw_chat_members_room_id_guest_id_unique' => [$p . 'gw_chat_members', true, false, $constraint, ['room_id', 'guest_id']],
    ];
    $run = function (array $indexes) use ($migration) {
        DB::$indexes = $indexes;
        DB::$ran = [];
        Log::$lines = [];
        $migration->up();
    };
    $right = function (string $p = '') {
        foreach (['gw_chat_rooms_direct_key_unique', 'gw_chat_members_room_id_user_id_unique', 'gw_chat_members_room_id_guest_id_unique'] as $n) {
            $i = DB::$indexes[$p . $n] ?? null;
            if (!$i || !$i[1] || !$i[2]) {
                return false;
            }
        }

        return count(DB::$indexes) === 6 && DB::$indexes[$p . 'gw_chat_members_room_id_index'] === [$p . 'gw_chat_members', false, false, false, ['room_id']];
    };

    $run($before());
    $ok($right(), 'the three indexes leave out the empty ones, under the same names; the room has an index of its own');
    $where = fn (string $n) => preg_match('/where \[(.+?)\] is not null/', implode("\n", preg_grep('/create unique index \[' . $n . '\]/', DB::$ran)), $m) ? $m[1] : '';
    $ok($where('gw_chat_rooms_direct_key_unique') === 'direct_key' && $where('gw_chat_members_room_id_user_id_unique') === 'user_id'
        && $where('gw_chat_members_room_id_guest_id_unique') === 'guest_id', 'each by its own column');
    $run(DB::$indexes);
    $ok(DB::$ran === [] && $right(), 'run again: nothing is done');

    DB::$prefix = 'ex_';
    $run($before('ex_', true));
    $ok($right('ex_'), 'with a prefix of the tables, and as constraints');
    DB::$prefix = '';

    $half = $before();
    unset($half['gw_chat_members_room_id_user_id_unique']);
    $run($half);
    $ok($right(), 'an index somebody took away is made');
    DB::$twice = ['gw_chat_members:room_id,user_id' => 2];
    $run($half);
    $ok(!isset(DB::$indexes['gw_chat_members_room_id_user_id_unique']) && count(Log::$lines) === 1 && DB::$indexes['gw_chat_rooms_direct_key_unique'][2], 'but not over rows that are there twice: a line in the log, and the others are made');
    DB::$twice = [];

    foreach (['mysql', 'mariadb'] as $d) {
        DB::$driver = $d;
        $run($before());
        $ok(DB::$ran === [] && DB::$indexes === $before(), $d . ': nothing changes');
    }
    DB::$driver = 'sqlsrv';
    Schema::$tables = [];
    $run([]);
    $ok(DB::$ran === [], 'without the tables: nothing');

    exit($bad ? 1 : 0);
}
