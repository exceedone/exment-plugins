<?php
// ExmentExpense: the rules on the other ways to the data stay on while a part of the setup is missing (PluginEvent).
// Plain PHP, no Exment needed (stand-ins of Exment, of Claims and of Items):
//   php expense/tools/test-guards.php

namespace Exceedone\Exment\Model {
    class CustomTable
    {
        /** @var array<int, string> the tables that are there */
        public static array $there = [];

        public function __construct(public string $table_name)
        {
        }

        public static function getEloquent($name)
        {
            return in_array($name, static::$there, true) ? new static($name) : null;
        }
    }

    class CustomValue
    {
        public $custom_table;

        public function __construct(string $table, public bool $gone = false, public bool $moved = false)
        {
            $this->custom_table = new CustomTable($table);
        }

        public function trashed(): bool
        {
            return $this->gone;
        }

        public function isDirty($names): bool
        {
            return $this->moved;
        }

        public function isForceDeleting(): bool
        {
            return false;
        }
    }

    class WorkflowAction
    {
    }

    class WorkflowValue
    {
        public $morph_type = 'request_expense';
        public $morph_id = 7;
    }

    class Plugin
    {
    }
}

namespace Exceedone\Exment\Services\Plugin {
    class PluginEventBase
    {
        public $custom_value;
        public $workflow_action;
        public $pluginOptions;
    }
}

namespace Exceedone\Exment\Enums {
    class PluginEventTrigger
    {
        public const SAVING = 'saving';
    }
}

namespace Illuminate\Support\Facades {
    class Event
    {
        /** @var array<string, \Closure> */
        public static array $listeners = [];

        public static function listen(string $name, \Closure $do): void
        {
            static::$listeners[$name] = $do;
        }
    }
}

namespace App\Plugins\ExmentExpense {
    class Feature
    {
        public static bool $on = true;

        public static function on(): bool
        {
            return static::$on;
        }
    }

    class Setup
    {
        public static bool $ready = true;

        public static function ready(): bool
        {
            return static::$ready;
        }
    }

    class Calls
    {
        /** @var array<int, string> */
        public static array $made = [];
        /** @var array<int, \Closure> */
        public static array $end = [];

        public static function __callStatic(string $name, array $arguments)
        {
            Calls::$made[] = $name;
            return $name === 'mayDeleteFile' ? true : null;
        }
    }

    class Claims extends Calls
    {
        public const CLAIM = 'request_expense';
        public const DETAIL = 'request_expense_detail';
    }

    class Items extends Calls
    {
        public const TABLE = 'expense_item';
    }
}

namespace {
    use App\Plugins\ExmentExpense\Calls;
    use App\Plugins\ExmentExpense\Feature;
    use App\Plugins\ExmentExpense\PluginEvent;
    use App\Plugins\ExmentExpense\Setup;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\CustomValue;
    use Exceedone\Exment\Model\WorkflowAction;
    use Exceedone\Exment\Model\WorkflowValue;
    use Illuminate\Support\Facades\Event;

    function collect(array $items)
    {
        return new class ($items) {
            public function __construct(private array $items)
            {
            }

            public function every(\Closure $is): bool
            {
                return count(array_filter($this->items, $is)) === count($this->items);
            }
        };
    }
    function trans($key)
    {
        return $key;
    }
    function isMatchString($a, $b): bool
    {
        return strval($a) === strval($b);
    }
    function app()
    {
        return new class () {
            public function terminating(\Closure $do): void
            {
                Calls::$end[] = $do;
            }
        };
    }
    function request()
    {
        return new class () {
            public function route()
            {
                return null;
            }

            public function input()
            {
                return null;
            }

            public function get()
            {
                return null;
            }
        };
    }
    function optional($value)
    {
        return $value ?? new class () {
            public function __get($name)
            {
                return null;
            }

            public function __call($name, $arguments)
            {
                return null;
            }
        };
    }
    function toArray($value): array
    {
        return is_null($value) ? [] : (array)$value;
    }

    $dir = dirname(__DIR__) . '/ExmentExpense';
    require $dir . '/Pack.php';
    require $dir . '/PluginEvent.php';

    $bad = 0;
    $check = function (string $name, array $wanted) use (&$bad) {
        $missing = array_values(array_diff($wanted, Calls::$made));
        $ok = count($missing) === 0 && (count($wanted) > 0 || count(Calls::$made) === 0);
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  asked: ' . json_encode(Calls::$made)) . "\n";
        $bad += $ok ? 0 : 1;
        Calls::$made = [];
    };
    $step = function (string $on = 'request_expense', bool $saving = false) {
        $event = new PluginEvent();
        $event->custom_value = new CustomValue($on);
        $event->workflow_action = $saving ? null : new WorkflowAction();
        $event->pluginOptions = (object)['event_type' => $saving ? 'saving' : 'workflow_action_executing'];
        // picked() works on collections of Laravel, which are not here: what comes before it is what is asked about
        try {
            $event->execute();
        } catch (\Error $e) {
        }
    };
    $fire = fn (string $name, $data) => Event::$listeners[$name]($name, [$data]);

    PluginEvent::listen();
    $all = ['request_expense', 'request_expense_detail', 'expense_item'];

    foreach (['the setup is done' => true, 'a part of the setup is missing' => false] as $title => $ready) {
        Setup::$ready = $ready;
        CustomTable::$there = $all;
        $step();
        $check("$title: a step looks at whose claim it is", ['expect', 'checkApproval']);
        $step('request_expense_detail', true);
        $check("$title: a new line", ['checkNewLine']);
        $fire('eloquent.restoring: *', new CustomValue('request_expense'));
        $check("$title: out of the trash", ['checkNewLine', 'beforeRestore']);
        $fire('eloquent.restored: *', new CustomValue('request_expense'));
        $check("$title: after it, and its total", ['afterRestore', 'touch']);
        $fire('eloquent.saved: *', new CustomValue('request_expense_detail'));
        $check("$title: a line is changed, the total of its claim", ['touch']);
        $fire('eloquent.updating: *', new CustomValue('request_expense_detail', false, true));
        $check("$title: a line moves, the total of the claim it leaves", ['touch']);
        $fire('eloquent.updating: *', new CustomValue('request_expense_detail'));
        $check("$title: a line that stays is about to be written: nothing", []);
        $fire('eloquent.deleted: *', new CustomValue('request_expense_detail', true));
        $check("$title: a line is deleted", ['afterDelete', 'touch']);
        $fire('eloquent.saved: *', new CustomValue('request_expense'));
        $check("$title: a claim is saved: nothing", []);
        foreach (['Illuminate\\Foundation\\Http\\Events\\RequestHandled', 'Illuminate\\Queue\\Events\\JobProcessed'] as $end) {
            Event::$listeners[$end]();
            $check("$title: the totals at the end ($end)", ['recount']);
        }
        (Calls::$end[0])();
        $check("$title: the totals at the end of a command", ['recount']);
        Event::$listeners['eloquent.creating: ' . WorkflowValue::class](new WorkflowValue());
        $check("$title: the step is written", ['checkState']);
    }

    // the lines have no table any more: whose claim it is, is still asked
    CustomTable::$there = ['request_expense'];
    $step();
    $check('no table of the lines: a step looks at whose claim it is', ['checkApproval']);

    // nothing of the request pack, and the feature off
    CustomTable::$there = [];
    $step();
    $check('no tables: nothing is asked', []);
    CustomTable::$there = $all;
    Feature::$on = false;
    $step();
    $check('turned off after the setup: a step looks at whose claim it is', ['expect', 'checkApproval']);
    $step('request_expense_detail', true);
    $check('turned off after the setup: a new line', ['checkNewLine']);
    $fire('eloquent.restoring: *', new CustomValue('request_expense'));
    $check('turned off after the setup: out of the trash', ['checkNewLine', 'beforeRestore']);
    $said = [\App\Plugins\ExmentExpense\Pack::lacking()];
    CustomTable::$there = ['request_expense', 'request_expense_detail'];
    $step();
    $fire('eloquent.restoring: *', new CustomValue('request_expense'));
    $check('turned off, and the setup never ran: nothing is asked', []);
    Feature::$on = true;
    Setup::$ready = false;
    $said[] = \App\Plugins\ExmentExpense\Pack::lacking();
    Setup::$ready = true;
    $said[] = \App\Plugins\ExmentExpense\Pack::lacking();
    $ok = $said[0] === '' && $said[1] !== '' && $said[2] === '';
    echo ($ok ? 'OK  ' : 'NG  ') . "the word about the setup: only where it is incomplete, and the feature on\n";
    $bad += $ok ? 0 : 1;

    // whichever of the added columns is deleted: what the rules above run in Claims asks for none of them, nor for the setup. Only the
    // checks before a claim is submitted do, and those have a form of their own without the setup (checkWithoutSetup)
    preg_match_all('/^    (?:public|protected|private)(?: static)? function (\w+)\(.*?^    \}$/ms', file_get_contents($dir . '/Claims.php'), $m);
    $bodies = array_combine($m[1], $m[0]);
    $asked = ['checkState', 'checkApproval', 'checkNewLine', 'checkLine', 'expect', 'beforeRestore', 'afterRestore', 'afterDelete', 'touch', 'recount'];
    for ($i = 0; $i < count($asked); $i++) {
        preg_match_all('/static::(\w+)\(/', $bodies[$asked[$i]] ?? '', $calls);
        $asked = array_values(array_unique(array_merge($asked, array_intersect($calls[1], array_keys($bodies)))));
    }
    $wrong = array_filter($asked, fn ($name) => preg_match('/Setup::|CustomColumn::|getQueryKey|getIndexColumnName/', $bodies[$name] ?? 'Setup::') === 1);
    echo (count($wrong) === 0 ? 'OK  ' : 'NG  ') . 'a column that is deleted: no rule asks for it (' . count($asked) . ' functions)' . (count($wrong) === 0 ? '' : ': ' . implode(', ', $wrong)) . "\n";
    $bad += count($wrong) === 0 ? 0 : 1;

    echo $bad === 0 ? "all OK\n" : "$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
