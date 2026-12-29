<?php
// Groupware on SQL Server: a row that is there already is left out without insertOrIgnore(), which SQL Server does not
// have, and the order of the tasks is written as SQL Server takes it. On MySQL and MariaDB nothing changes.
// Plain PHP, no database: this looks at the calls and the SQL, it does not run them.
//
//   php groupware/tools/test-gw-sqlserver.php

namespace Illuminate\Database {
    class QueryException extends \Exception
    {
        public $errorInfo;

        public function __construct($code)
        {
            parent::__construct('error ' . $code);
            $this->errorInfo = ['23000', $code, 'error'];
        }
    }
}

namespace Illuminate\Support\Facades {
    class DB
    {
        public static $driver = 'mysql';
        public static $rows = [];
        public static $ignored = 0;
        public static $code = 2601;

        public static function connection()
        {
            return new self();
        }

        public static function table($name)
        {
            return new self();
        }

        public function getDriverName()
        {
            return static::$driver;
        }

        public function insertOrIgnore($row)
        {
            if (static::$driver === 'sqlsrv') {
                throw new \RuntimeException('This database engine does not support inserting while ignoring errors.');
            }
            static::$ignored++;

            return 1;
        }

        public function insert($row)
        {
            if (in_array($row, static::$rows, true)) {
                throw new \Illuminate\Database\QueryException(static::$code);
            }
            static::$rows[] = $row;

            return true;
        }
    }
}

namespace {
    use App\Plugins\ExmentGroupware\GwDb;
    use Illuminate\Support\Facades\DB;

    $dir = __DIR__ . '/../ExmentGroupware/';
    require $dir . 'GwDb.php';

    $fail = 0;
    function same($want, $got, $label)
    {
        global $fail;
        $ok = $want === $got;
        echo ($ok ? 'ok   ' : 'FAIL ') . $label . ($ok ? '' : ': ' . var_export($got, true)) . "\n";
        $fail += $ok ? 0 : 1;
    }

    foreach (['mysql', 'mariadb'] as $driver) {
        DB::$driver = $driver;
        DB::$ignored = 0;
        same(1, GwDb::insertIgnore('t', ['a' => 1]), "$driver: insertOrIgnore, as before");
        same(1, DB::$ignored, "$driver: one statement");
        same([], DB::$rows, "$driver: no ordinary insert");
        same('done_at is not null', GwDb::withValueLast('done_at'), "$driver: the open ones first, as before");
        same('due is null', GwDb::withoutValueLast('due'), "$driver: the ones without a date last, as before");
    }

    DB::$driver = 'sqlsrv';
    same('CASE WHEN done_at IS NULL THEN 0 ELSE 1 END', GwDb::withValueLast('done_at'), 'sqlsrv: the open ones first');
    same('CASE WHEN due IS NULL THEN 1 ELSE 0 END', GwDb::withoutValueLast('due'), 'sqlsrv: the ones without a date last');
    same(1, GwDb::insertIgnore('t', ['a' => 1]), 'sqlsrv: a new row is written');
    same(0, GwDb::insertIgnore('t', ['a' => 1]), 'sqlsrv: a row of a unique index that is there already is left out');
    DB::$code = 2627;
    same(0, GwDb::insertIgnore('t', ['a' => 1]), 'sqlsrv: the same for a unique constraint');
    foreach ([547, 1205, 8152] as $code) {
        DB::$code = $code;
        $thrown = null;
        try {
            GwDb::insertIgnore('t', ['a' => 1]);
        } catch (\Illuminate\Database\QueryException $e) {
            $thrown = $e->errorInfo[1];
        }
        same($code, $thrown, "sqlsrv: any other error ($code) is not passed over");
    }

    // the ids of a statement: SQL Server takes 2,100 values at most
    $ids = range(1, 5000);
    foreach (['mysql', 'mariadb'] as $driver) {
        DB::$driver = $driver;
        same([$ids], GwDb::parts($ids), "$driver: the whole list at once, as before");
    }
    DB::$driver = 'sqlsrv';
    $parts = GwDb::parts($ids);
    same(true, max(array_map('count', $parts)) <= 2000 && array_merge(...$parts) === $ids, 'sqlsrv: in parts, each id once');

    // nothing of the plugin calls insertOrIgnore() by itself
    $direct = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && $file->getFilename() !== 'GwDb.php' && strpos(file_get_contents($file->getPathname()), '->insertOrIgnore(') !== false) {
            $direct[] = $file->getFilename();
        }
    }
    same([], $direct, 'no insertOrIgnore() outside GwDb');

    echo $fail ? "$fail failed\n" : "all ok\n";
    exit($fail ? 1 : 0);
}
