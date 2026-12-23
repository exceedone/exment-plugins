<?php

/**
 * ExmentFreee: an item of freee with the name of an item already in Exment is that item, and is not made a second
 * time (FreeeConnector::write). The classes of Exment are small stand-ins; nothing reaches freee. Plain PHP (CI):
 *
 *   php freee/tools/test-item-by-name.php             an Exment with ValueKey (8.0)
 *   php freee/tools/test-item-by-name.php --before-8  an Exment without it (7.3)
 */

namespace Exceedone\Exment\Model {
    /** A table: its rows as the database holds them (the name in the JSON, or in the typed column only). */
    class CustomTable
    {
        /** @var array<int, array{json: array<string, mixed>, typed: array<string, mixed>}> */
        public array $rows = [];

        public function __construct(public bool $typedOnly)
        {
        }

        public function getValueModel(): CustomValue
        {
            return new CustomValue($this);
        }
    }

    class CustomValue
    {
        public ?int $id = null;
        /** @var array<string, mixed> */
        public array $value = [];

        public function __construct(public CustomTable $table)
        {
        }

        public function query(): Query
        {
            return new Query($this->table);
        }

        public function getValue(string $key): mixed
        {
            return $this->value[$key] ?? null;
        }

        /** @param array<string, mixed> $values */
        public function setValue(array $values): void
        {
            $this->value = array_merge($this->value, $values);
        }

        public function saved_notify(bool $notify): void
        {
        }

        public function save(): void
        {
            $this->id ??= count($this->table->rows) + 1;
            $this->table->rows[$this->id] = $this->table->typedOnly ? ['json' => [], 'typed' => $this->value] : ['json' => $this->value, 'typed' => []];
        }
    }

    /** Answers a where as the database does: the JSON path reads the JSON, the typed column its own value. */
    class Query
    {
        private string $key = '';
        private mixed $wanted = null;

        public function __construct(private CustomTable $table)
        {
        }

        public function where(string $key, mixed $value): self
        {
            [$this->key, $this->wanted] = [$key, $value];
            return $this;
        }

        public function first(): ?CustomValue
        {
            [$from, $column] = str_starts_with($this->key, 'value->') ? ['json', substr($this->key, 7)] : ['typed', substr($this->key, strlen('pcol_'))];
            foreach ($this->table->rows as $id => $row) {
                if (($row[$from][$column] ?? null) === $this->wanted) {
                    $found = new CustomValue($this->table);
                    $found->id = $id;
                    $found->value = $row['json'] + $row['typed'];
                    return $found;
                }
            }
            return null;
        }
    }

    class SyncConnection
    {
    }

    /** No link kept yet: the first time the items are read. */
    class SyncLink
    {
        public static function query(): self
        {
            return new self();
        }

        public function where(string $key, mixed $value): self
        {
            return $this;
        }

        public function value(string $key): mixed
        {
            return null;
        }
    }

    class SyncMapping
    {
        public int $id = 1;
        public string $remote_object = 'items';

        public function __construct(private CustomTable $table)
        {
        }

        public function customTable(): CustomTable
        {
            return $this->table;
        }
    }
}

namespace Exceedone\Exment\Services\Sync {
    interface SyncConnector
    {
    }
    interface SyncWriter
    {
    }
    interface SyncOAuth
    {
    }
    interface SyncExporter
    {
    }
    class RemoteItem
    {
        /** @param array<string, mixed> $values */
        public function __construct(public string $id, public array $values)
        {
        }
    }
    class SyncWriteResult
    {
        public const CREATED = 'created';
        public const UPDATED = 'updated';

        public function __construct(public string $kind, public ?int $id = null)
        {
        }
    }
}

namespace {
    if (!in_array('--before-8', $argv, true)) {
        // Exment 8.0: the typed column on a table without the JSON copy, else the JSON path
        eval('namespace Exceedone\Exment\Services\Storage; final class ValueKey {
            public static function of($table, $column) { return ($table->typedOnly ? "pcol_" : "value->") . $column; }
        }');
    }
    $dir = dirname(__DIR__) . '/ExmentFreee';
    require $dir . '/FreeeException.php';
    require $dir . '/FreeeApi.php';
    require $dir . '/Mapper.php';
    require $dir . '/EncryptedSent.php';
    require $dir . '/FreeeConnector.php';

    use App\Plugins\ExmentFreee\FreeeConnector;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\SyncMapping;
    use Exceedone\Exment\Services\Sync\RemoteItem;
    use Exceedone\Exment\Services\Sync\SyncWriteResult;

    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };

    $kinds = class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)
        ? ['a table with its values in JSON' => false, 'a table with its values in typed columns only' => true]
        : ['a table with its values in JSON (Exment before 8.0)' => false];
    foreach ($kinds as $label => $typedOnly) {
        $table = new CustomTable($typedOnly);
        $there = $table->getValueModel();
        $there->setValue(['item_name' => '保守サービス', 'unit_price' => '1000']);
        $there->save();

        $connector = new FreeeConnector();
        $result = $connector->write(new SyncMapping($table), new RemoteItem('901', ['id' => 901, 'name' => '保守サービス', 'code' => 'M-1']), false);
        $row = $table->rows[1]['json'] + $table->rows[1]['typed'];
        $check("$label: the item of the same name is that one, not a second one", $result->kind === SyncWriteResult::UPDATED && $result->id === 1 && count($table->rows) === 1, $table->rows);
        $check("$label: its own values kept, the empty ones filled", $row === ['item_name' => '保守サービス', 'unit_price' => '1000', 'item_code' => 'M-1'], $row);

        $result = $connector->write(new SyncMapping($table), new RemoteItem('902', ['id' => 902, 'name' => '保守サービス2']), false);
        $check("$label: an item of another name is made", $result->kind === SyncWriteResult::CREATED && count($table->rows) === 2, $table->rows);
    }
    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
