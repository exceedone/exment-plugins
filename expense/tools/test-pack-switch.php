<?php

/**
 * 申請パック goes off and comes back with the feature of the plugin, when it was the setup that turned it on
 * (PackSwitch). Stand-ins of Exment, the tables in memory:
 *
 *   php expense/tools/test-pack-switch.php
 */

namespace Exceedone\Exment\Model {
    class CustomTable
    {
        public function __construct(public string $table_name)
        {
        }

        public static function getEloquent($name)
        {
            return new static($name);
        }
    }

    class Menu
    {
        public static function groupParentId($group)
        {
            return 1;
        }
    }

    class Plugin
    {
        public $id = 5;
        /** @var array<string, string> what is saved */
        public static array $saved = [];
        /** @var array<string, string> */
        private array $options;

        public function __construct()
        {
            $this->options = static::$saved;
        }

        public static function find($id)
        {
            return new static();
        }

        public function getOption($key, $default = null)
        {
            return $this->options[$key] ?? $default;
        }

        public function setOption($key, $value)
        {
            $this->options[$key] = $value;
            return $this;
        }

        public function save(): void
        {
            static::$saved = $this->options;
        }
    }

    class System
    {
        public static int $cleared = 0;

        public static function clearCache(): void
        {
            static::$cleared++;
        }
    }
}

namespace Exceedone\Exment\Services {
    class Features
    {
        /** @var array<string, mixed> */
        public static array $pack = ['enabled' => false, 'role_groups' => null, 'menu' => true];
        public static bool $locked = false;

        public static function setting(string $key): array
        {
            return static::$pack;
        }

        public static function locked(string $key): bool
        {
            return static::$locked;
        }

        public static function save(array $values): void
        {
            static::$pack = $values['request'];
        }
    }

    class FeaturePacks
    {
        public static function turnOff(string $key): void
        {
            Features::$pack['enabled'] = false;
        }
    }

    class MenuVisibility
    {
        public static function forgetRows(): void
        {
        }
    }
}

namespace {
    use App\Plugins\ExmentExpense\PackSwitch;
    use Exceedone\Exment\Model\Plugin;
    use Exceedone\Exment\Model\System;
    use Exceedone\Exment\Services\Features;

    /** A few of the methods of the query builder and of a collection. */
    final class Rows
    {
        public function __construct(private string $table, private array $tests = [])
        {
        }

        public function where($column, $value): self
        {
            return new self($this->table, array_merge($this->tests, [fn ($row) => $row[$column] == $value]));
        }

        public function whereIn($column, $values): self
        {
            return new self($this->table, array_merge($this->tests, [fn ($row) => in_array($row[$column], $values)]));
        }

        public function orderBy($column): self
        {
            return $this;
        }

        private function found(): array
        {
            return array_filter(DB::$tables[$this->table] ?? [], function ($row) {
                foreach ($this->tests as $test) {
                    if (!$test($row)) {
                        return false;
                    }
                }
                return true;
            });
        }

        public function exists(): bool
        {
            return count($this->found()) > 0;
        }

        public function get(): Items
        {
            return new Items(array_map(fn ($row) => (object) $row, array_values($this->found())));
        }

        public function pluck($column): Items
        {
            return new Items(array_column($this->found(), $column));
        }

        public function delete(): void
        {
            DB::$tables[$this->table] = array_values(array_diff_key(DB::$tables[$this->table], $this->found()));
        }

        public function insertGetId(array $row): int
        {
            $id = ++DB::$last;
            DB::$tables[$this->table][] = ['id' => $id] + $row;
            return $id;
        }
    }

    final class Items
    {
        public function __construct(private array $items)
        {
        }

        public function map(\Closure $do): self
        {
            return new self(array_map($do, $this->items));
        }

        public function all(): array
        {
            return $this->items;
        }
    }

    final class DB
    {
        /** @var array<string, array<int, array<string, mixed>>> */
        public static array $tables = [];
        public static int $last = 100;
        public static int $asked = 0;

        public static function table(string $name): Rows
        {
            static::$asked++;
            return new Rows($name);
        }

        public static function transaction(\Closure $do): void
        {
            $do();
        }
    }

    final class Cache
    {
        public static bool $free = true;

        public static function lock($key, $seconds): self
        {
            return new self();
        }

        public function get(\Closure $do)
        {
            return static::$free ? $do() : false;
        }
    }

    function getDBTableName($table): string
    {
        return $table->table_name;
    }

    // of Setup only the name of the pack is needed, of Menu only the group and the lock
    require __DIR__ . '/../ExmentExpense/Menu.php';
    require __DIR__ . '/../ExmentExpense/Setup.php';
    require __DIR__ . '/../ExmentExpense/PackSwitch.php';

    $bad = 0;
    $check = function (string $what, $got, $want) use (&$bad): void {
        $ok = $got === $want;
        $bad += $ok ? 0 : 1;
        echo($ok ? 'OK  ' : 'NG  ') . $what . ($ok ? '' : ': ' . json_encode($got) . ' for ' . json_encode($want)) . "\n";
    };
    $row = fn (int $id, string $type, string $name, int $parent = 1) => ['id' => $id, 'parent_id' => $parent, 'order' => $id, 'menu_type' => $type, 'menu_name' => $name, 'title' => 'T' . $name];
    $names = function (): array {
        $names = array_column(DB::$tables['admin_menu'], 'menu_name');
        sort($names);
        return $names;
    };
    $follow = fn (bool $on) => PackSwitch::follow(new Plugin(), $on);
    $start = function (array $menus) use ($row): void {
        DB::$tables = ['admin_menu' => array_merge([$row(1, 'parent_node', 'request', 0), $row(2, 'table', 'customer', 0)], $menus)];
        Plugin::$saved = ['menu_made' => '1'];
        Features::$pack = ['enabled' => false, 'role_groups' => null, 'menu' => true];
        Features::$locked = false;
        Cache::$free = true;
    };
    $setup = fn () => PackSwitch::record(new Plugin(), function () use ($row): void {
        Features::$pack['enabled'] = true;
        foreach (['workflow_task' => 'system', 'request_ringi' => 'table'] as $name => $type) {
            if (!in_array($name, array_column(DB::$tables['admin_menu'], 'menu_name'), true)) {
                DB::$tables['admin_menu'][] = $row(++DB::$last, $type, $name);
            }
        }
    });
    $without = ['customer', 'request'];
    $with = ['customer', 'request', 'request_ringi', 'workflow_task'];

    // the setup turned the pack on
    $start([]);
    $setup();
    $check('after the setup: the menus of the pack', $names(), $with);
    DB::$asked = 0;
    $follow(true);
    $check('on: no query', DB::$asked, 0);
    DB::$tables['admin_menu'][2]['title'] = 'Mine';
    Cache::$free = false;
    $follow(false);
    $check('off while the setup runs: nothing yet', $names(), $with);
    Cache::$free = true;
    $follow(false);
    $check('off: the menus of the pack are gone', $names(), $without);
    $check('off: the pack is off', Features::$pack['enabled'], false);
    $check('off: the other options stay', Plugin::$saved['menu_made'], '1');
    DB::$asked = 0;
    $follow(false);
    $check('still off: no query', DB::$asked, 0);
    $follow(true);
    $check('on again: the menus are back', $names(), $with);
    $check('on again: with the title of the site', in_array('Mine', array_column(DB::$tables['admin_menu'], 'title'), true), true);
    $check('on again: the pack is on', Features::$pack['enabled'], true);
    $follow(false);
    $check('off a second time', $names(), $without);

    // turned on by hand while the plugin is off
    $setup2 = Plugin::$saved;
    Features::$pack['enabled'] = true;
    DB::$tables['admin_menu'][] = $row(200, 'system', 'workflow_task');
    $follow(false);
    $check('the pack turned on by hand: its menus stay', $names(), ['customer', 'request', 'workflow_task']);
    $follow(true);
    $follow(false);
    $check('and it is the pack of the site from then on', [Features::$pack['enabled'], $names()], [true, ['customer', 'request', 'workflow_task']]);

    // the parent and one entry changed meanwhile
    Plugin::$saved = $setup2;
    Features::$pack['enabled'] = false;
    DB::$tables['admin_menu'] = [$row(2, 'table', 'customer', 0), $row(201, 'system', 'workflow_task')];
    $follow(true);
    $check('back without a second entry', $names(), ['customer', 'request_ringi', 'workflow_task']);

    // a site that had the pack before
    $start([$row(3, 'system', 'workflow_task'), $row(4, 'table', 'request_ringi')]);
    Features::$pack['enabled'] = true;
    $follow(false);
    $check('the site had the pack: nothing changes', [Features::$pack['enabled'], $names()], [true, $with]);

    // it had one of the menus only
    $start([$row(3, 'system', 'workflow_task')]);
    $setup();
    $follow(false);
    $check('the menu the site had stays', $names(), ['customer', 'request', 'workflow_task']);

    // the other tables of the pack are used
    $start([]);
    $setup();
    DB::$tables['request_ringi'] = [['id' => 1]];
    $follow(false);
    $check('稟議 is used: nothing changes', [Features::$pack['enabled'], $names()], [true, $with]);
    DB::$asked = 0;
    $follow(false);
    $check('and it is not asked again', DB::$asked, 0);

    // the site turned the pack off by hand, the plugin on
    $start([]);
    $setup();
    Features::$pack['enabled'] = false;
    $follow(false);
    $follow(true);
    $check('the pack the site turned off stays off', [Features::$pack['enabled'], $names()], [false, $with]);

    // a setup that stopped and ran again
    $start([]);
    $setup();
    Features::$pack['enabled'] = false;
    $setup();
    $follow(false);
    $check('two runs of the setup: all of it is taken back', $names(), $without);

    echo $bad === 0 ? "all OK\n" : "$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
