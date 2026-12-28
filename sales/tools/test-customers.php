<?php
// ExmentSales: the customers to choose from (Editor::customers, Editor::findCustomers): all of them,
// or with many the newest ones and a search by name. A fake Exment in memory. Plain PHP (CI):
//   php sales/tools/test-customers.php

namespace Exceedone\Exment\Services\Encryption {
    class EncryptedColumns
    {
        /** @var array<int, string> */
        public static array $names = [];
        public static function namesOf($table): array { return self::$names; }
        public static function maskValues(array $value, $table): array
        {
            foreach (self::$names as $name) {
                if (isset($value[$name])) {
                    $value[$name] = '****' . substr($value[$name], -1);
                }
            }
            return $value;
        }
    }
}

namespace Exceedone\Exment\Model {
    class CustomValue
    {
        public int $id = 0;
        /** @var array<string, mixed> */
        public array $value = [];
        public ?CustomTable $custom_table = null;
        public function getValue($name) { return $this->value[$name] ?? null; }
        public function query() { return new Query(CustomTable::$seen); }
    }
    /** what of a query the plugin uses, over the customers this user may see */
    class Query
    {
        private int $limit = PHP_INT_MAX;
        /** @param array<int, CustomValue> $rows */
        public function __construct(private array $rows) {}
        public function orderBy($c) { ksort($this->rows); return $this; }
        public function orderByDesc($c) { krsort($this->rows); return $this; }
        public function limit($n) { $this->limit = $n; return $this; }
        public function get() { return array_slice(array_values($this->rows), 0, $this->limit); }
        public function find($id) { return $this->rows[$id] ?? null; }
    }
    class CustomTable
    {
        /** @var array<int, CustomValue> */
        public static array $seen = [];
        public static bool $there = true;
        /** @var array<int, array<int, mixed>> */
        public static array $asked = [];
        public static function getEloquent($name) { return self::$there && $name === 'sales_customer' ? new self() : null; }
        public function getValueModel() { return new CustomValue(); }
        public function searchValue($q, array $options)
        {
            self::$asked[] = [$q, $options];
            $found = array_filter(self::$seen, fn ($c) => str_starts_with($c->value['customer_name'], $q));
            return $found === [] ? null : array_slice(array_values($found), 0, $options['maxCount']);
        }
    }
}

namespace {
    if (!function_exists('array_get')) {
        function array_get($array, $key) { return $array[$key] ?? null; }
    }
    $dir = dirname(__DIR__) . '/ExmentSales';
    require $dir . '/Sales.php';
    require $dir . '/EncryptedText.php';
    require $dir . '/Editor.php';

    use App\Plugins\ExmentSales\Editor;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\CustomValue;
    use Exceedone\Exment\Services\Encryption\EncryptedColumns;

    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };
    $fill = function (int $count) {
        CustomTable::$seen = [];
        for ($i = 1; $i <= $count; $i++) {
            $c = new CustomValue();
            $c->id = $i;
            $c->custom_table = new CustomTable();
            $c->value = ['customer_name' => ($i % 2 ? 'Odd ' : 'Even ') . $i, 'closing_day' => '20', 'payment_term' => $i === 5 ? null : 'days_30'];
            CustomTable::$seen[$i] = $c;
        }
    };
    $ids = fn (array $found) => array_map('intval', array_column($found['rows'], 'id'));

    $fill(Editor::ALL_CUSTOMERS);
    $all = Editor::customers('7');
    $check('up to the limit: all of them, in order, no search', $all['search'] === false && $ids($all) === range(1, Editor::ALL_CUSTOMERS));
    $check('with the billing terms', $all['rows'][0] === ['id' => '1', 'name' => 'Odd 1', 'closing_day' => '20', 'payment_term' => 'days_30'] && $all['rows'][4]['payment_term'] === '', $all['rows'][4]);

    $fill(2500);
    $many = Editor::customers();
    $check('more: a search, and the newest first', $many['search'] === true && $ids($many) === range(2500, 2500 - Editor::FEW_CUSTOMERS + 1), $ids($many));
    $chosen = $ids(Editor::customers('3'));
    $check('the one chosen is there too, first', $chosen[0] === 3 && count($chosen) === Editor::FEW_CUSTOMERS + 1);
    $check('once, when it is a new one', count($ids(Editor::customers(2499))) === Editor::FEW_CUSTOMERS);
    $check('one the user may not see is not shown', !in_array(9999, $ids(Editor::customers('9999')), true) && count($ids(Editor::customers('9999'))) === Editor::FEW_CUSTOMERS);
    $check('not an id', count($ids(Editor::customers('x'))) === Editor::FEW_CUSTOMERS && count($ids(Editor::customers(['1']))) === Editor::FEW_CUSTOMERS);

    $found = Editor::findCustomers('  Odd 2499 ');
    $check('found by name (without the spaces around)', $ids($found) === [2499] && $found['more'] === false, $found);
    $found = Editor::findCustomers('Even');
    $check('many found: the first ones, and that there are more', count($found['rows']) === Editor::FEW_CUSTOMERS && $found['more'] === true);
    $check('none found', Editor::findCustomers('Nobody') === ['rows' => [], 'more' => false]);
    CustomTable::$asked = [];
    $check('nothing typed: nothing asked', Editor::findCustomers('   ') === ['rows' => [], 'more' => false] && CustomTable::$asked === []);
    Editor::findCustomers(str_repeat('あ', 500));
    $check('a long text is cut', mb_strlen(CustomTable::$asked[0][0]) === 100);

    EncryptedColumns::$names = ['customer_name'];
    $secret = Editor::customers();
    $check('encrypted names: no search, all up to the limit, masked', $secret['search'] === false && count($secret['rows']) === Editor::MAX_CHOICES && $secret['rows'][0]['name'] === '****1', $secret['rows'][0]);
    $late = $ids(Editor::customers('2400'));
    $check('and the one chosen past the limit', in_array(2400, $late, true) && count($late) === Editor::MAX_CHOICES + 1);
    EncryptedColumns::$names = [];

    CustomTable::$there = false;
    $check('no table of customers', Editor::customers('1') === ['rows' => [], 'search' => false] && Editor::findCustomers('a') === ['rows' => [], 'more' => false]);

    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
