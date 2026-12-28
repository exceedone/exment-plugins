<?php
// ExmentSales: the customers and the items to choose from (Editor::customers, items, findCustomers,
// findItems): all of them, or with many the newest ones and a search. A fake Exment in memory. Plain PHP (CI):
//   php sales/tools/test-choices.php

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
    class CustomColumn
    {
        public function __construct(public string $column_name, public bool $index_enabled = true, private bool $freeword = false) {}
        public function getOption($name) { return $name === 'freeword_search' ? $this->freeword : null; }
    }
    class CustomValue
    {
        public int $id = 0;
        /** @var array<string, mixed> */
        public array $value = [];
        public ?CustomTable $custom_table = null;
        public function getValue($name) { return $this->value[$name] ?? null; }
        public function query() { return new Query($this->custom_table->seen); }
        public function setSearchQueryOrWhere(&$query, $q, $options)
        {
            CustomTable::$asked[] = [$q, array_map(fn ($c) => $c->column_name, $options['searchColumns'])];
            $query->only(function ($row) use ($q, $options) {
                foreach ($options['searchColumns'] as $column) {
                    if (str_starts_with(strval($row->value[$column->column_name] ?? ''), $q)) {
                        return true;
                    }
                }
                return false;
            });
        }
    }
    /** what of a query the plugin uses, over the records this user may see */
    class Query
    {
        private int $limit = PHP_INT_MAX;
        private int $offset = 0;
        /** @param array<int, CustomValue> $rows */
        public function __construct(private array $rows) {}
        public function only(callable $keep) { $this->rows = array_filter($this->rows, $keep); }
        public function orderBy($c) { ksort($this->rows); return $this; }
        public function orderByDesc($c) { krsort($this->rows); return $this; }
        public function limit($n) { $this->limit = $n; return $this; }
        public function offset($n) { $this->offset = $n; return $this; }
        public function whereIn($c, $ids) { return new self(array_intersect_key($this->rows, array_flip($ids))); }
        public function get() { CustomTable::$gets++; return array_slice(array_values($this->rows), $this->offset, $this->limit); }
    }
    class CustomTable
    {
        /** @var array<string, CustomTable> */
        public static array $tables = [];
        /** @var array<int, array<int, mixed>> */
        public static array $asked = [];
        public static int $gets = 0;
        /** @var array<int, CustomValue> */
        public array $seen = [];
        /** @param array<int, CustomColumn> $custom_columns */
        public function __construct(public array $custom_columns) {}
        public static function getEloquent($name) { return self::$tables[$name] ?? null; }
        public function getValueModel() { $value = new CustomValue(); $value->custom_table = $this; return $value; }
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
    use Exceedone\Exment\Model\CustomColumn;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Services\Encryption\EncryptedColumns;

    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };
    $fill = function (string $name, int $count, callable $value) {
        $table = CustomTable::$tables[$name];
        $table->seen = [];
        for ($i = 1; $i <= $count; $i++) {
            $row = $table->getValueModel();
            $row->id = $i;
            $row->value = $value($i);
            $table->seen[$i] = $row;
        }
    };
    $ids = fn (array $found) => array_map('intval', array_column($found['rows'], 'id'));
    $all = Editor::ALL_CHOICES;
    $few = Editor::FEW_CHOICES;

    // ---- the customers
    CustomTable::$tables['sales_customer'] = new CustomTable([new CustomColumn('customer_name', true, true), new CustomColumn('kana', true, true),
        new CustomColumn('tel'), new CustomColumn('note', false, true)]);
    $customer = fn ($i) => ['customer_name' => ($i % 2 ? 'Odd ' : 'Even ') . $i, 'kana' => 'k' . $i, 'closing_day' => '20', 'payment_term' => $i === 5 ? null : 'days_30'];
    $fill('sales_customer', $all, $customer);
    $found = Editor::customers('7');
    $check('up to the limit: all of them in their order, no search', $found['search'] === false && $ids($found) === range(1, $all));
    $check('with the billing terms', $found['rows'][0] === ['id' => '1', 'name' => 'Odd 1', 'closing_day' => '20', 'payment_term' => 'days_30'] && $found['rows'][4]['payment_term'] === '', $found['rows'][4]);

    $fill('sales_customer', 2500, $customer);
    $found = Editor::customers();
    $check('more: a search, and the newest first', $found['search'] === true && $ids($found) === range(2500, 2500 - $few + 1), $ids($found));
    $found = $ids(Editor::customers('3'));
    $check('the one chosen is there too, first', $found[0] === 3 && count($found) === $few + 1);
    $check('once, when it is a new one', count($ids(Editor::customers(2499))) === $few);
    $check('one the user may not see is not shown', !in_array(9999, $ids(Editor::customers('9999')), true));
    $check('not an id', count($ids(Editor::customers('x'))) === $few && count($ids(Editor::customers(['1']))) === $few);

    CustomTable::$asked = [];
    $found = Editor::findCustomers('  Odd 2499 ');
    $check('found by name (without the spaces around)', $ids($found) === [2499] && $found['more'] === false, $found);
    $check('the columns: of the search of the table, only those with an index', CustomTable::$asked[0] === ['Odd 2499', ['customer_name', 'kana']], CustomTable::$asked);
    $check('by another column of the search', $ids(Editor::findCustomers('k2498')) === [2498]);
    $found = Editor::findCustomers('Even');
    $check('many found: the first ones, and that there are more', $ids($found) === range(2, 2 * $few, 2) && $found['more'] === true);
    $check('none found', Editor::findCustomers('Nobody') === ['rows' => [], 'more' => false]);
    CustomTable::$asked = [];
    $check('nothing typed: nothing asked', Editor::findCustomers('   ') === ['rows' => [], 'more' => false] && CustomTable::$asked === []);
    Editor::findCustomers(str_repeat('あ', 500));
    $check('a long text is cut', mb_strlen(CustomTable::$asked[0][0]) === 100);

    EncryptedColumns::$names = ['customer_name'];
    $found = Editor::customers();
    $check('encrypted names: no search, all up to the limit, masked', $found['search'] === false && count($found['rows']) === Editor::MAX_CHOICES && $found['rows'][0]['name'] === '****1', $found['rows'][0]);
    $found = $ids(Editor::customers('2400'));
    $check('and the one chosen past the limit', in_array(2400, $found, true) && count($found) === Editor::MAX_CHOICES + 1);
    CustomTable::$asked = [];
    Editor::findCustomers('Odd');
    $check('an encrypted column is not searched', CustomTable::$asked[0][1] === ['kana']);
    EncryptedColumns::$names = [];
    $columns = CustomTable::$tables['sales_customer']->custom_columns;
    CustomTable::$tables['sales_customer']->custom_columns = [new CustomColumn('customer_name', false, true)];
    CustomTable::$asked = [];
    $check('a name without an index: no search', Editor::customers()['search'] === false && Editor::findCustomers('Odd') === ['rows' => [], 'more' => false] && CustomTable::$asked === []);
    CustomTable::$tables['sales_customer']->custom_columns = $columns;

    // ---- the items
    CustomTable::$tables['sales_item'] = new CustomTable([new CustomColumn('item_code'), new CustomColumn('item_name')]);
    $item = fn ($i) => ['item_code' => 'C' . $i, 'item_name' => 'Item ' . $i, 'unit' => '個', 'unit_price' => 100 + $i, 'active' => $i === 2 || ($i > 400 && $i <= 600) ? 0 : ($i === 3 ? null : 1)];
    $fill('sales_item', 10, $item);
    $found = Editor::items(['2', null, '', '2', '99']);
    $check('items: the ones in use (also when it is not said), no search', $ids($found) === [1, 3, 4, 5, 6, 7, 8, 9, 10] && $found['search'] === false, $ids($found));
    $check('the name of one of the lines not in use; not of one not seen', $found['chosen'] === [2 => 'C2 Item 2'], $found['chosen']);
    $check('what goes into a line', $found['rows'][0] === ['id' => '1', 'label' => 'C1 Item 1', 'line_code' => 'C1', 'line_name' => 'Item 1', 'unit' => '個', 'price' => '101', 'rate' => '10'], $found['rows'][0]);
    $fill('sales_item', 2500, $item);
    $found = Editor::items(['5']);
    $check('many items: the newest, and the names of the lines apart', $found['search'] === true && $ids($found) === range(2500, 2500 - $few + 1) && $found['chosen'] === [5 => 'C5 Item 5']);
    $check('by code and by name, though the search of the table has neither', $ids(Editor::findItems('C2499')) === [2499] && $ids(Editor::findItems('Item 2499')) === [2499]);
    $check('one not in use is not found', $ids(Editor::findItems('C500')) === []);
    $fill('sales_item', 700, fn ($i) => ['item_code' => 'X' . $i, 'item_name' => 'Same', 'active' => $i > 650 ? 1 : 0]);
    $check('the ones in use after many that are not', $ids(Editor::findItems('Same')) === range(651, 650 + $few));
    $fill('sales_item', 2500, fn ($i) => ['item_name' => 'Same', 'active' => $i > 950 && $i <= 970 ? 1 : 0]);
    $found = Editor::findItems('Same');
    $check('fewer than a page in use among those read: there may be more', $ids($found) === range(951, 970) && $found['more'] === true, count($found['rows']));
    $fill('sales_item', 1000, fn ($i) => ['item_name' => 'Same', 'active' => $i <= 20 ? 1 : 0]);
    $check('the newest ones in use, though the last many are not', $ids(Editor::items()) === range(20, 1), $ids(Editor::items()));
    $fill('sales_item', 5000, fn ($i) => ['item_name' => 'Same', 'active' => 0]);
    CustomTable::$gets = 0;
    $check('a search ends, and says that not all were read', Editor::findItems('Same') === ['rows' => [], 'more' => true] && CustomTable::$gets === Editor::MAX_SEARCHED / 100);
    EncryptedColumns::$names = ['item_name'];
    $fill('sales_item', 3, $item);
    $found = Editor::items(['1']);
    $check('an encrypted name: masked in the box, nothing into the line', $found['rows'][0]['label'] === 'C1 ****1' && $found['rows'][0]['line_name'] === '' && $found['chosen'] === [1 => 'C1 ****1'], $found['rows'][0]);
    EncryptedColumns::$names = [];

    CustomTable::$tables = [];
    $check('no such tables', Editor::customers('1') === ['rows' => [], 'search' => false] && Editor::items(['1']) === ['rows' => [], 'search' => false, 'chosen' => []]
        && Editor::findCustomers('a') === ['rows' => [], 'more' => false] && Editor::findItems('a') === ['rows' => [], 'more' => false]);

    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
