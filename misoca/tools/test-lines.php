<?php
// ExmentMisoca: a document of Misoca written again (MisocaConnector::writeDocument): its lines keep
// their records. Exment is stood in for by small classes in memory, Misoca by made-up answers (no
// real call, no database). Plain PHP (CI):
//   php misoca/tools/test-lines.php

namespace {
    /** the records in memory, and the transaction: put back when it stops on the way */
    class Memory
    {
        /** @var array<string, array<int, array<string, mixed>>> table => id => record */
        public static array $rows = [];
        public static int $id = 100;
        /** @var callable|null called at each save and delete of a line: throws, to stop on the way */
        public static $stop = null;
        /** @var array<int, string> what was done to the lines */
        public static array $done = [];
    }
    class DB
    {
        public static function transaction(callable $callback)
        {
            $before = Memory::$rows;
            try {
                return $callback();
            } catch (\Throwable $e) {
                Memory::$rows = $before;
                throw $e;
            }
        }
    }
    function trans($key, $replace = [])
    {
        return $key;
    }
}

namespace Exceedone\Exment\Services\Sync {
    interface SyncConnector
    {
    }
    interface SyncWriter
    {
    }
    interface SyncFinisher
    {
    }
    class SyncException extends \RuntimeException
    {
    }
    class RemoteItem
    {
        public function __construct(public string $id, public array $values)
        {
        }
    }
    class SyncWriteResult
    {
        const CREATED = 'created';
        const UPDATED = 'updated';
        const SKIPPED = 'skipped';

        public function __construct(public string $kind, public ?int $id = null, public array $notes = [])
        {
        }
    }
}

namespace Exceedone\Exment\Model {
    class SyncMapping
    {
        public string $remote_object = 'invoices';
        public int $id = 1;
        public int $sync_connection_id = 1;
    }
    class CustomValue
    {
        public $id = null;
        public $parent_id = null;
        public $parent_type = null;
        public array $value = [];

        public function __construct(public string $table)
        {
        }

        public function getValue(string $name)
        {
            return $this->value[$name] ?? null;
        }

        public function setValue($values, $value = null): static
        {
            $this->value = array_merge($this->value, is_array($values) ? $values : [$values => $value]);

            return $this;
        }

        protected function told(string $what): void
        {
            if ($this->parent_id !== null) {
                \Memory::$done[] = $what;
                if (\Memory::$stop !== null) {
                    (\Memory::$stop)(count(\Memory::$done));
                }
            }
        }

        public function save(): bool
        {
            $this->told($this->id === null ? 'made' : 'saved');
            // as Exment: the amount of a line with a quantity and a price; without them it stays as it is
            if ($this->parent_id !== null && is_numeric($this->value['quantity'] ?? null) && is_numeric($this->value['unit_price'] ?? null)) {
                $this->value['amount'] = intval($this->value['quantity'] * $this->value['unit_price']);
            }
            $this->id ??= ++\Memory::$id;
            \Memory::$rows[$this->table][$this->id] = ['parent_id' => $this->parent_id, 'parent_type' => $this->parent_type, 'value' => $this->value];

            return true;
        }

        public function delete(): bool
        {
            $this->told('deleted');
            unset(\Memory::$rows[$this->table][$this->id]);

            return true;
        }

        public function query(): Query
        {
            return new Query($this->table);
        }
    }
    class Query
    {
        protected array $wheres = [];

        public function __construct(protected string $table)
        {
        }

        public function where(string $column, $value): static
        {
            $this->wheres[$column] = $value;

            return $this;
        }

        public function orderBy(string $column): static
        {
            return $this;
        }

        public function get(): array
        {
            $out = [];
            foreach (\Memory::$rows[$this->table] ?? [] as $id => $row) {
                if (array_intersect_key($row, $this->wheres) == $this->wheres) {
                    $out[] = CustomTable::getEloquent($this->table)->record($id);
                }
            }

            return $out;
        }
    }
    class CustomTable
    {
        public function __construct(public string $table_name)
        {
        }

        public static function getEloquent(string $name): static
        {
            return new static($name);
        }

        public function getValueModel(): CustomValue
        {
            return new CustomValue($this->table_name);
        }

        public function record(int $id): ?CustomValue
        {
            $row = \Memory::$rows[$this->table_name][$id] ?? null;
            if ($row === null) {
                return null;
            }
            $value = $this->getValueModel();
            $value->id = $id;
            $value->parent_id = $row['parent_id'];
            $value->parent_type = $row['parent_type'];
            $value->value = $row['value'];

            return $value;
        }
    }
}

namespace App\Plugins\ExmentMisoca {
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\CustomValue;
    use Exceedone\Exment\Model\SyncMapping;
    use Exceedone\Exment\Services\Sync\RemoteItem;
    use Exceedone\Exment\Services\Sync\SyncWriteResult;

    $dir = dirname(__DIR__) . '/ExmentMisoca';
    foreach (['Lang', 'Mapper', 'MisocaException', 'MisocaApi', 'MisocaConnector'] as $class) {
        require $dir . '/' . $class . '.php';
    }

    /** without the links of the data sync and the PDF: what is linked is told here */
    class TestConnector extends MisocaConnector
    {
        public ?int $invoice = null;

        protected function table(SyncMapping $mapping): CustomTable
        {
            return CustomTable::getEloquent('sales_invoice');
        }

        protected function linked(SyncMapping $mapping, string $remoteId, CustomTable $table): ?CustomValue
        {
            return $this->invoice !== null ? $table->record($this->invoice) : null;
        }

        protected function customerOf(SyncMapping $mapping, string $contactId): ?CustomValue
        {
            $customer = new CustomValue('sales_customer');
            $customer->id = 5;

            return $customer;
        }

        protected function keepPdf(SyncMapping $mapping, RemoteItem $item, CustomValue $value, string $number): void
        {
        }

        /** @param array<int, array<string, mixed>> $items */
        public function sync(array $items, string $subject = 's', bool $dry = false): SyncWriteResult
        {
            \Memory::$done = [];
            $result = $this->write(new SyncMapping(), new RemoteItem('7', ['id' => 7, 'invoice_number' => 'I-7', 'issue_date' => '2026-12-01',
                'subject' => $subject, 'contact_id' => 11, 'items' => $items]), $dry);
            $this->invoice ??= $result->id;

            return $result;
        }

        /** @return array<int, string> id => name, in the order of the document */
        public function lines(): array
        {
            $rows = \Memory::$rows['sales_invoice_detail'] ?? [];
            uasort($rows, fn ($a, $b) => $a['value']['sort_no'] <=> $b['value']['sort_no']);

            return array_map(fn ($row) => $row['value']['item_name'], $rows);
        }
    }

    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        if (!$ok) {
            $bad++;
        }
    };
    $item = fn (string $name, $quantity = 1, $price = 100, array $more = []) => ['name' => $name, 'quantity' => $quantity, 'unit_price' => $price, 'tax_type' => 'STANDARD_TAX_10'] + $more;

    $misoca = new TestConnector();
    // an invoice of another document: never touched
    \Memory::$rows['sales_invoice_detail'][1] = ['parent_id' => 99, 'parent_type' => 'sales_invoice', 'value' => ['sort_no' => 0, 'item_name' => 'other', 'quantity' => 1, 'unit_price' => 100]];
    $lines = fn () => array_diff_key($misoca->lines(), [1 => true]);

    $result = $misoca->sync([$item('A', 1, 100, ['unit_name' => '個']), $item('B', 2, 200), $item('C', 3, 300)]);
    $first = $lines();
    [$a, $b, $c] = array_keys($first);
    $check('made with its lines', $result->kind === SyncWriteResult::CREATED && array_values($first) === ['A', 'B', 'C'] && \Memory::$done === ['made', 'made', 'made']);

    // what a person added to a line stays
    \Memory::$rows['sales_invoice_detail'][$b]['value']['item'] = 77;

    $result = $misoca->sync([$item('A', 1, 100, ['unit_name' => '個']), $item('B', 2, 200), $item('C', 3, 300)], 'another subject');
    $check('only the subject changed: the same records', $result->kind === SyncWriteResult::UPDATED && $lines() === $first && !in_array('made', \Memory::$done, true) && !in_array('deleted', \Memory::$done, true));

    $misoca->sync([$item('A'), $item('X', 9, 900), $item('B', 2, 250), $item('C', 3, 300)]);
    $now = $lines();
    $check('a line added, a price changed: the others keep their ids', array_values($now) === ['A', 'X', 'B', 'C'] && array_diff_key($now, $first) !== [] && array_keys(array_intersect_key($now, $first)) === [$a, $b, $c], $now);
    $row = \Memory::$rows['sales_invoice_detail'][$b]['value'];
    $check('the new price and place, and what the person added', $row['unit_price'] === 250 && $row['sort_no'] === 3 && $row['item'] === 77, $row);
    $check('a unit taken out in Misoca goes', (\Memory::$rows['sales_invoice_detail'][$a]['value']['unit'] ?? null) === null);

    $misoca->sync([$item('C', 3, 300), $item('B', 2, 250)]);
    $check('lines taken out, and in another order', $lines() === [$c => 'C', $b => 'B'], $lines());

    // stopped on the way, at each step: everything as before, and the next run writes it whole
    $wanted = [$item('N', 4, 400), $item('B', 2, 260)];
    for ($step = 1; $step <= 3; $step++) {
        $before = \Memory::$rows;
        \Memory::$stop = function (int $count) use ($step) {
            if ($count === $step) {
                throw new \RuntimeException('stopped');
            }
        };
        $stopped = false;
        try {
            $misoca->sync($wanted, 'stopped on the way');
        } catch (\RuntimeException $e) {
            $stopped = $e->getMessage() === 'stopped';
        }
        \Memory::$stop = null;
        $check("stopped at step $step: nothing changed", $stopped && \Memory::$rows === $before);
    }
    $misoca->sync($wanted, 'run again');
    $now = $lines();
    $check('the run after it: whole, once', array_values($now) === ['N', 'B'] && array_key_last($now) === $b && count($now) === 2 && !isset($first[array_key_first($now)]), $now);

    // the amounts: the total of the lines there, as Exment adds them up (10%)
    $total = function () use ($lines): int {
        $sum = 0;
        foreach (array_keys($lines()) as $id) {
            $sum += intval(\Memory::$rows['sales_invoice_detail'][$id]['value']['amount'] ?? 0);
        }

        return $sum + intval(floor($sum * 10 / 100));
    };
    $text = ['name' => 'A', 'quantity' => null, 'unit_price' => null];
    $misoca->sync([$item('A', 2, 100, ['unit_name' => '個']), $item('B', 1, 1000)]);
    [$a, $b] = array_keys($lines());
    \Memory::$rows['sales_invoice_detail'][$a]['value']['item'] = 77;
    $check('two lines: 1,320', $total() === 1320, $total());
    $misoca->sync([$text, $item('B', 1, 1000)]);
    $row = \Memory::$rows['sales_invoice_detail'][$a]['value'] ?? [];
    $check('a line that is now a text: the same record, without its amount: 1,100', array_keys($lines()) === [$a, $b] && $total() === 1100 && $row['line_type'] === 'text'
        && $row['amount'] === null && $row['quantity'] === null && $row['unit_price'] === null && $row['tax_rate'] === null && $row['unit'] === null, [$total(), $row]);
    $check('what the person chose stays with the same name', $row['item'] === 77, $row);
    $misoca->sync([$item('A', 3, 100), $item('B', 1, 1000)]);
    $check('a text that is a line with an amount again: 1,430', array_keys($lines()) === [$a, $b] && $total() === 1430 && \Memory::$rows['sales_invoice_detail'][$a]['value']['line_type'] === 'normal', $total());
    $misoca->sync([$item('A', 3, 100)]);
    $check('a line taken out: 330', array_keys($lines()) === [$a] && $total() === 330, $total());
    \Memory::$rows['sales_invoice_detail'][$a]['value']['item_code'] = 'X1';
    \Memory::$rows['sales_invoice_detail'][$a]['value']['memo'] = 'by hand';
    $misoca->sync([$item('Another', 3, 100)]);
    $row = \Memory::$rows['sales_invoice_detail'][$a]['value'] ?? [];
    $check('another name with the same quantity and price: not the item of the name before', array_values($lines()) === ['Another'] && array_key_exists('item', $row) && $row['item'] === null
        && $row['item_code'] === null && $row['memo'] === 'by hand' && $total() === 330, $row);

    $before = \Memory::$rows;
    $misoca->sync([$item('Z')], 'dry', true);
    $check('a dry run writes nothing', \Memory::$rows === $before);
    $misoca->sync([]);
    $check('no lines in Misoca: none', $lines() === []);
    $check('the lines of another document stay', isset(\Memory::$rows['sales_invoice_detail'][1]));

    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
