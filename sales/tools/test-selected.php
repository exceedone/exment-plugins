<?php
// ExmentSales: the records selected in a document (its customer, its order, the items of its lines) when the
// user does not see one: shown without its number, kept when the document is saved, not taken into an invoice.
// A fake Exment in memory. Plain PHP (CI):
//   php sales/tools/test-selected.php

namespace Exceedone\Exment\Model {
    class CustomColumn
    {
        public function __construct(public string $column_name, public string $column_type = 'text', private ?string $target = null) {}
        public function getOption($name) { return $name === 'select_target_table' ? $this->target : null; }
    }
    class CustomValue
    {
        public $id = null;
        public $parent_id = null;
        public $parent_type = null;
        /** @var array<string, mixed> */
        public array $value = [];
        public function __construct(public CustomTable $custom_table) {}
        /** as Exment: the record selected; a text when the user does not see it; nothing ([]) when it is gone */
        public function getValue($name)
        {
            $id = $this->value[$name] ?? null;
            foreach ($this->custom_table->custom_columns as $column) {
                if ($column->column_name === $name && $column->column_type === 'select_table' && $id !== null) {
                    $table = CustomTable::getEloquent($column->getOption('select_target_table'));
                    if (!isset($table->rows[$id])) {
                        return [];
                    }
                    return $table->seen ? $table->rows[$id] : '(no permission)';
                }
            }
            return $id;
        }
        public function setValue($values)
        {
            $names = array_map(fn ($column) => $column->column_name, $this->custom_table->custom_columns);
            $this->value = array_merge($this->value, array_intersect_key($values, array_flip($names)));
            return $this;
        }
        public function save()
        {
            $this->id ??= ++CustomTable::$last;
            $this->custom_table->rows[$this->id] = $this;
            return true;
        }
        public function delete() { unset($this->custom_table->rows[$this->id]); return true; }
        public function query() { return new Query($this->custom_table->rows); }
    }
    class Query
    {
        /** @param array<int, CustomValue> $rows */
        public function __construct(private array $rows) {}
        public function where($name, $is) { return new self(array_filter($this->rows, fn ($row) => strval($row->$name) === strval($is))); }
        public function whereIn($name, $in) { return new self(array_filter($this->rows, fn ($row) => in_array($row->$name, $in))); }
        public function whereNotIn($name, $in) { return new self(array_filter($this->rows, fn ($row) => !in_array($row->$name, $in))); }
        public function find($id) { return $this->rows[$id] ?? null; }
        public function get() { return new Rows($this->rows); }
    }
    class Rows extends \ArrayObject
    {
        public function keyBy($name) { return $this; }
    }
    class CustomTable
    {
        /** @var array<string, CustomTable> */
        public static array $tables = [];
        public static int $last = 0;
        /** @var array<int, CustomValue> */
        public array $rows = [];
        public bool $seen = true;
        /** @param array<int, CustomColumn> $custom_columns */
        public function __construct(public string $table_name, public array $custom_columns) { self::$tables[$table_name] = $this; }
        public static function getEloquent($name) { return self::$tables[$name] ?? null; }
        public function getValueModel($id = null) { return $id === null ? new CustomValue($this) : ($this->rows[$id] ?? null); }
        public function enableCreate($child = false) { return true; }
    }
}

namespace {
    class DB
    {
        public static function transaction(callable $callback) { return $callback(); }
    }
    function array_get($array, $key) { return $array[$key] ?? null; }
    function exmtrans($key) { return $key; }
    function trans($key, $replace = [], $locale = null) { return $key; }
    function config($key) { return 'ja'; }
    function collect() { return []; }

    $dir = dirname(__DIR__) . '/ExmentSales';
    foreach (['Sales', 'EncryptedText', 'Merge', 'Editor', 'Actions'] as $class) {
        require $dir . '/' . $class . '.php';
    }

    use App\Plugins\ExmentSales\Actions;
    use App\Plugins\ExmentSales\Editor;
    use App\Plugins\ExmentSales\Sales;
    use Exceedone\Exment\Model\CustomColumn;
    use Exceedone\Exment\Model\CustomTable;

    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };
    $texts = fn (string ...$names) => array_map(fn ($name) => new CustomColumn($name), $names);
    $select = fn (string $name, string $table) => new CustomColumn($name, 'select_table', $table);
    $line = fn () => array_merge([$select('item', 'sales_item')], $texts('sort_no', 'item_code', 'item_name', 'quantity', 'unit', 'unit_price', 'tax_rate', 'line_type', 'note'));
    new CustomTable('sales_customer', $texts('customer_name'));
    new CustomTable('sales_item', $texts('item_name'));
    new CustomTable('sales_order', $texts('subject'));
    new CustomTable('sales_delivery', array_merge([$select('customer', 'sales_customer'), $select('order_ref', 'sales_order')], $texts('delivery_no', 'delivery_date', 'subject', 'note', 'status')));
    new CustomTable('sales_delivery_detail', $line());
    new CustomTable('sales_invoice', array_merge([$select('customer', 'sales_customer'), $select('order_ref', 'sales_order'), $select('delivery_ref', 'sales_delivery')], $texts('invoice_no', 'invoice_date', 'subject', 'note', 'status')));
    new CustomTable('sales_invoice_detail', $line());
    $make = function (string $table, array $values, $parent = null) {
        $row = CustomTable::getEloquent($table)->getValueModel();
        $row->parent_id = $parent->id ?? null;
        $row->parent_type = $parent->custom_table->table_name ?? null;
        $row->setValue($values)->save();
        return $row;
    };
    $customer = $make('sales_customer', ['customer_name' => 'A']);
    $other = $make('sales_customer', ['customer_name' => 'B']);
    [$item, $item2] = [$make('sales_item', ['item_name' => 'I']), $make('sales_item', ['item_name' => 'J'])];
    [$order, $order2] = [$make('sales_order', []), $make('sales_order', [])];
    $delivery = function ($order) use ($make, $customer, $item) {
        $row = $make('sales_delivery', ['customer' => $customer->id, 'order_ref' => $order->id, 'delivery_date' => '2026-12-03', 'delivery_no' => 'D']);
        $make('sales_delivery_detail', ['item' => $item->id, 'item_name' => 'I', 'quantity' => '1', 'unit_price' => '100', 'sort_no' => 1], $row);
        return $row;
    };
    $linesOf = fn ($row) => array_values((array) CustomTable::getEloquent($row->custom_table->table_name . '_detail')->getValueModel()->query()->where('parent_id', $row->id)->get());
    $see = function (bool $seen, string ...$tables) {
        foreach ($tables as $table) {
            CustomTable::getEloquent($table)->seen = $seen;
        }
    };
    $kind = Sales::KINDS['delivery'];
    $sent = fn (array $form) => Sales::clean($kind, $form['header'], $form['lines']);
    $id = fn ($value) => $value === null ? null : (int) $value;
    $words = 'common.message.notfound_or_deny';

    // ---- all of them seen
    $note = $delivery($order);
    $form = Editor::formValues($kind, $note);
    $check('seen: the ids', $form['header']['order_ref'] === strval($order->id) && $form['lines'][0]['item'] === strval($item->id) && $form['masked'] === [] && $form['lines'][0]['masked'] === [], $form);
    Editor::save($kind, $note, $sent(['header' => ['order_ref' => ''] + $form['header'], 'lines' => [['item' => ''] + $form['lines'][0]]]));
    $check('seen, and taken out by the person: empty', $note->value['order_ref'] === null && $linesOf($note)[0]->value['item'] === null);
    $check('an invoice has the order and the item', $id(Editor::invoiceFrom($kind, $delivery($order))->value['order_ref']) === $order->id);
    $same = Actions::merge([$delivery($order), $delivery($order)]);
    $check('two delivery notes of one order: the order', $id($same->value['order_ref']) === $order->id && $id($linesOf($same)[1]->value['item']) === $item->id);
    $check('of two orders: none', !isset(Actions::merge([$delivery($order), $delivery($order2)])->value['order_ref']));

    // ---- the order and the item are not seen
    $see(false, 'sales_order', 'sales_item');
    $note = $delivery($order);
    $form = Editor::formValues($kind, $note);
    $check('not seen: empty in the form, with words and without the number', $form['header']['order_ref'] === null && $form['lines'][0]['item'] === null
        && $form['masked'] === ['order_ref' => $words] && $form['lines'][0]['masked'] === ['item' => $words], $form);
    Editor::save($kind, $note, $sent($form));
    $check('saved as it was opened: the same order and item', $note->value['order_ref'] === $order->id && $linesOf($note)[0]->value['item'] === $item->id, [$note->value, $linesOf($note)[0]->value]);
    $stale = ['header' => ['order_ref' => '(no permission)'] + $form['header'], 'lines' => [['item' => '(no permission)'] + $form['lines'][0]]];
    Editor::save($kind, $note, $sent($stale));
    $check('the words sent back are not a value', $note->value['order_ref'] === $order->id && $linesOf($note)[0]->value['item'] === $item->id, $note->value);
    $invoice = Editor::invoiceFrom($kind, $note);
    $check('an invoice from it: no order and no item, the delivery note', !isset($invoice->value['order_ref']) && !isset($linesOf($invoice)[0]->value['item'])
        && $id($invoice->value['delivery_ref']) === $note->id && $linesOf($invoice)[0]->value['item_name'] === 'I', $invoice->value);
    $check('delivery notes of two orders in one invoice: none', !isset(Actions::merge([$delivery($order), $delivery($order2)])->value['order_ref']));
    $check('of one order: none either (it is not seen)', !isset(Actions::merge([$delivery($order), $delivery($order)])->value['order_ref']));
    $see(true, 'sales_item');
    $form = Editor::formValues($kind, $note);
    $form['lines'][0]['item'] = strval($item2->id);
    $form['header']['order_ref'] = strval($order2->id);
    Editor::save($kind, $note, $sent($form));
    $check('another one chosen: that one', $id($note->value['order_ref']) === $order2->id && $id($linesOf($note)[0]->value['item']) === $item2->id);
    $see(true, 'sales_order');

    // ---- the customer is not seen
    $see(false, 'sales_customer');
    $note = $delivery($order);
    $form = Editor::formValues($kind, $note);
    Editor::save($kind, $note, $sent($form));
    $check('the customer: empty in the form, kept', $form['header']['customer'] === null && $form['masked'] === ['customer' => $words] && $note->value['customer'] === $customer->id, $note->value);
    $elsewhere = $delivery($order);
    $elsewhere->setValue(['customer' => $other->id]);
    $check('delivery notes of customers not seen are not put together', Actions::merge([$note, $elsewhere]) === 'merge.one_customer');
    $see(true, 'sales_customer');

    // ---- the order is gone
    $note = $delivery($order2);
    $order2->delete();
    $form = Editor::formValues($kind, $note);
    Editor::save($kind, $note, $sent($form));
    $check('a record that is gone: empty in the form, the number stays (it may be in the trash)', $form['header']['order_ref'] === null && $note->value['order_ref'] === $order2->id, $note->value);

    // ---- a column of the same name that is a text
    foreach (CustomTable::getEloquent('sales_delivery')->custom_columns as $column) {
        if ($column->column_name === 'order_ref') {
            $column->column_type = 'text';
        }
    }
    $note = $delivery($order);
    $note->setValue(['order_ref' => 'PO-7']);
    $form = Editor::formValues($kind, $note);
    Editor::save($kind, $note, $sent($form));
    $check('a text of the site stays a text', $form['header']['order_ref'] === 'PO-7' && $note->value['order_ref'] === 'PO-7', $note->value);

    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
