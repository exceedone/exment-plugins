<?php
// ExmentSns: DbStore in the webhook, against a stand-in of Exment's custom tables (plain PHP):
//   php sns/tools/test-sns-dbstore-scope.php
//
// The bug of ExmentLine 0.1.0, the plugin before this one (seen on a site with Exment 7.3.9): LINE's
// requests reached its webhook,
// but no friend was ever kept and LINE sent every event again. The webhook has no login, and in a
// web request without a user Exment's CustomValueModelScope makes a query of a custom table that
// is not a system table find nothing ("1 = 0", Exment 7.3 and later). DbStore read the account of
// the key through that scope: never found, 404 (and counted: after 20, 429 for 30 minutes).
//
// The stand-in here applies that rule the way Exment does (no user, not the console, not a system
// table: no row, unless the query is made withoutGlobalScope(CustomValueModelScope::class)). The
// real scope, a real database and a SaaS tenant (its own folder and .env, picked by the host name)
// cannot be had in plain PHP; this is the closest: DbStore's own code against that rule.

namespace Exceedone\Exment\Model {
    class CustomValueModelScope
    {
    }

    class CustomColumn
    {
        /** no indexed column: DbStore queries value->name */
        public static function getEloquent($column, $table = null)
        {
            return null;
        }
    }

    class CustomTable
    {
        /** @var array<string, CustomTable> */
        public static $tables = [];

        /** @var string */
        public $table_name;
        /** @var bool */
        public $system_flg = false;
        /** @var array<int, FakeValue> */
        public $rows = [];

        public function __construct(string $name)
        {
            $this->table_name = $name;
        }

        public static function getEloquent($name)
        {
            return static::$tables[$name] ?? null;
        }

        /** As Exment: a row by its id (through the scope), or a new row */
        public function getValueModel($id = null)
        {
            if ($id !== null) {
                return (new FakeBuilder($this))->find($id);
            }

            return new FakeValue($this);
        }
    }

    class FakeValue
    {
        /** @var CustomTable */
        public $table;
        /** @var int|null */
        public $id = null;
        /** @var array<string, mixed> */
        public $value = [];
        /** @var int */
        public $saved = 0;

        public function __construct(CustomTable $table)
        {
            $this->table = $table;
        }

        public function query()
        {
            return new FakeBuilder($this->table);
        }

        public function setValue(array $values): void
        {
            $this->value = $values + $this->value;
        }

        public function save(): void
        {
            if ($this->id === null) {
                $this->id = count($this->table->rows) + 1;
                $this->table->rows[$this->id] = $this;
            }
            $this->saved++;
        }
    }

    class FakeBuilder
    {
        /** @var CustomTable */
        protected $table;
        /** @var bool */
        protected $scoped = true;
        /** @var array<int, \Closure> */
        protected $wheres = [];
        /** @var int|null */
        protected $limit = null;

        public function __construct(CustomTable $table)
        {
            $this->table = $table;
        }

        public function withoutGlobalScope($scope)
        {
            if ($scope === CustomValueModelScope::class) {
                $this->scoped = false;
            }

            return $this;
        }

        protected function read(FakeValue $row, string $column)
        {
            return strpos($column, 'value->') === 0 ? ($row->value[substr($column, 7)] ?? null) : ($row->{$column} ?? null);
        }

        public function where($column, $value)
        {
            $this->wheres[] = function (FakeValue $row) use ($column, $value) {
                return strval($this->read($row, $column)) === strval($value);
            };

            return $this;
        }

        public function whereIn($column, array $values)
        {
            $this->wheres[] = function (FakeValue $row) use ($column, $values) {
                return in_array($this->read($row, $column), $values, false);
            };

            return $this;
        }

        public function orderBy($column)
        {
            return $this;
        }

        public function limit($n)
        {
            $this->limit = $n;

            return $this;
        }

        /** @return FakeValue[] */
        public function rows(): array
        {
            // Exment's CustomValueModelScope (7.3 and later) for a web request without a user
            if ($this->scoped && $GLOBALS['exment_user'] === null && !$GLOBALS['exment_console'] && !$this->table->system_flg) {
                return [];
            }
            $rows = array_values(array_filter($this->table->rows, function ($row) {
                foreach ($this->wheres as $w) {
                    if (!$w($row)) {
                        return false;
                    }
                }

                return true;
            }));

            return $this->limit === null ? $rows : array_slice($rows, 0, $this->limit);
        }

        public function first()
        {
            return $this->rows()[0] ?? null;
        }

        public function find($id)
        {
            foreach ($this->rows() as $row) {
                if ($row->id === intval($id)) {
                    return $row;
                }
            }

            return null;
        }
    }
}

namespace {
    $GLOBALS['exment_user'] = null;
    $GLOBALS['exment_console'] = false;
    if (!function_exists('config')) {
        function config($key = null, $default = null)
        {
            return $default;
        }
    }
}

namespace SnsTest {
    require __DIR__ . '/sns-test-lib.php';
    $dir = dirname(__DIR__) . '/ExmentSns';
    require_once $dir . '/Sns.php';
    require_once $dir . '/EncryptedText.php';
    require_once $dir . '/DbStore.php';

    use App\Plugins\ExmentSns\DbStore;
    use App\Plugins\ExmentSns\Sns;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\FakeValue;

    $accounts = new CustomTable(Sns::T_ACCOUNT);
    CustomTable::$tables[Sns::T_ACCOUNT] = $accounts;
    $GLOBALS['exment_console'] = true;
    $row = $accounts->getValueModel();
    $row->setValue(['name' => 'Shop', 'status' => 'active', 'webhook_key' => 'Kx7mP2qRs9TuVw3YzAb4CdEf']);
    $row->save();
    $id = intval($row->id);
    $key = 'Kx7mP2qRs9TuVw3YzAb4CdEf';
    $store = new DbStore();

    // ---- the batch (the console, no user): every row, as before ---------------------------
    check('the batch (console) finds the account of the key', ($store->accountByKey($key)['id'] ?? null) === $id);

    // ---- the webhook: a web request, no user ---------------------------------------------------
    $GLOBALS['exment_console'] = false;
    DbStore::$system = false;
    check('the bug of ExmentLine 0.1.0: without $system, the account of the key is not found (Exment\'s scope)', $store->accountByKey($key) === null);
    check('... nor the account by its id', $store->account($id) === null);

    DbStore::$system = true;
    $found = $store->accountByKey($key);
    check('as the system ($system, what WebhookController sets), the account of the key is found', ($found['id'] ?? null) === $id && $found['webhook_key'] === $key, $found);
    check('... and by its id', ($store->account($id)['id'] ?? null) === $id);
    check('a wrong key still finds nothing', $store->accountByKey('Zz7mP2qRs9TuVw3YzAb4CdEf') === null);
    $store->updateAccount($id, ['verified_at' => '2026-12-11 07:12:06']);
    /** @var FakeValue $saved */
    $saved = $accounts->rows[$id];
    check('"Verify" notes the time on the account (updateAccount finds the row)', $saved->saved === 2 && ($saved->value['verified_at'] ?? null) === '2026-12-11 07:12:06', $saved->value);

    // ---- the screens: a login user, the scope as before --------------------------------------
    DbStore::$system = false;
    $GLOBALS['exment_user'] = 'someone';
    check('with a login user (the screens) DbStore reads as before, through Exment\'s scope', ($store->accountByKey($key)['id'] ?? null) === $id);

    // ---- the code: every read of a custom table goes through query() / find() ---------------
    $src = (string) file_get_contents($dir . '/DbStore.php');
    $outside = preg_replace('/protected function (query|find)\(CustomTable \$table.*?\n    \}\n/s', '', $src);
    check('DbStore reads the custom tables only through query() and find() (which honour $system)', preg_match('/getValueModel\(\)->query\(\)|getValueModel\(\$|getValueModel\(intval/', (string) $outside) === 0);
    $controller = (string) file_get_contents($dir . '/WebhookController.php');
    $handle = substr($controller, (int) strpos($controller, 'public function handle('), 400);
    check('WebhookController sets DbStore::$system before it reads anything', preg_match('/public function handle\([^)]*\)\s*\{\s*DbStore::\$system = true;/', $handle) === 1);
    check('... and again in the work after the answer', preg_match('/terminating\(function \(\) use \([^)]*\) \{\s*DbStore::\$system = true;/', $controller) === 1);

    done();
}
