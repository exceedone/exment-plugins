<?php

// The entry in the left menu of the apps (Assets, CRM, GA, HR, Requests): looked at once for an
// installation of the plugin, not on every request.
//
//   php .github/ci/test-menu-once.php
//
// Exment builds the page class of every plugin on every request; its constructor used to ask
// for the plugin and the menu each time (Menu::ensure). Menu::ensureOnce keeps the answer under
// a key that holds the plugin's row. Run against stand-ins of the database and the cache:
//   - the entry is there: one look, then none; a plugin updated (version, time written) or
//     switched on again is looked at afresh
//   - the entry is missing (the plugin was just installed): it is made, once
//   - the menu cannot be looked at (no table yet): nothing is kept, the next request looks again
//   - no working cache: looked at every time, as before

namespace {
    $GLOBALS['t'] = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0];

    class DB
    {
        public static function table($name)
        {
            return new FakeQuery();
        }

        public static function connection()
        {
            return new class () {
                public function getDatabaseName()
                {
                    return 'site_db';
                }
            };
        }
    }
    class FakeQuery
    {
        protected $where = [];

        public function where($k, $v)
        {
            $this->where[$k] = $v;

            return $this;
        }

        public function first()
        {
            $GLOBALS['t']['queries']++;
            foreach ($GLOBALS['t']['rows'] as $row) {
                if ($row->menu_name === ($this->where['menu_name'] ?? null)) {
                    return $row;
                }
            }

            return null;
        }

        public function insert(array $row)
        {
            $GLOBALS['t']['queries']++;
            $GLOBALS['t']['inserted']++;
            $GLOBALS['t']['rows'][] = (object) ($row + ['id' => count($GLOBALS['t']['rows']) + 1]);

            return true;
        }

        public function update(array $values)
        {
            $GLOBALS['t']['queries']++;

            return 1;
        }
    }
    class Cache
    {
        public static function get($key)
        {
            if ($GLOBALS['t']['cacheFails']) {
                throw new \RuntimeException('no cache');
            }

            return $GLOBALS['t']['cache'][$key] ?? null;
        }

        public static function put($key, $value, $ttl = null)
        {
            if ($GLOBALS['t']['cacheFails']) {
                throw new \RuntimeException('no cache');
            }
            $GLOBALS['t']['cache'][$key] = $value;

            return true;
        }
    }
    function hasTable($name)
    {
        return $GLOBALS['t']['hasTable'];
    }
    function now()
    {
        return new class () {
            public function addDay()
            {
                return $this;
            }
        };
    }
    function snake_case($value)
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $value));
    }
    function app($name = null)
    {
        // the translations are already read: Menu::loadTranslations has nothing to do
        return new class () {
            public function getLoader()
            {
                return $this;
            }

            public function namespaces()
            {
                return ['exment_exment_assets' => 1, 'exment_exment_c_r_m' => 1, 'exment_exment_g_a' => 1, 'exment_exment_h_r' => 1, 'exment_exment_requests' => 1];
            }
        };
    }
    class FakePlugin
    {
        public $id = 7;
        public $plugin_name = 'X';
        public $version = '1.0.0';
        public $updated_at = '2026-01-01 00:00:00';
        public $active_flg = 1;

        public function getFullPath($path = null)
        {
            return __DIR__ . '/none';
        }
    }
}

namespace Exceedone\Exment\Model {
    class System
    {
        public static function clearCache()
        {
            $GLOBALS['t']['cleared']++;
        }
    }
}

namespace {
    $apps = [
        ['assets/ExmentAssets', 'ExmentAssets', 'Assets'],
        ['crm/ExmentCRM', 'ExmentCRM', 'Crm'],
        ['ga/ExmentGA', 'ExmentGA', 'GA'],
        ['hr/ExmentHR', 'ExmentHR', 'HR'],
        ['requests/ExmentRequests', 'ExmentRequests', 'Requests'],
    ];
    $root = dirname(__DIR__, 2);
    $fail = 0;
    $ok = function ($cond, $label, $detail = '') use (&$fail) {
        echo($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $detail === '' ? '' : '  -> ' . $detail) . "\n";
        if (!$cond) {
            $fail++;
        }
    };

    foreach ($apps as list($dir, $name, $helper)) {
        // the app's own helper, as far as the menu asks it: the plugin and the title
        eval('namespace App\\Plugins\\' . $name . '; class ' . $helper . ' { public static $p; public static function plugin() { return static::$p; } public static function trans($key, array $replace = []) { return "Title of ' . $name . '"; } }');
        require $root . '/' . $dir . '/Menu.php';
        $menu = 'App\\Plugins\\' . $name . '\\Menu';
        $helperClass = 'App\\Plugins\\' . $name . '\\' . $helper;
        $plugin = new FakePlugin();
        $plugin->plugin_name = $name;
        $helperClass::$p = $plugin;
        $t = &$GLOBALS['t'];
        $t = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0];

        // just installed: no entry yet - it is made, once
        $menu::ensureOnce($plugin);
        $ok($t['inserted'] === 1 && $t['rows'][0]->menu_name === $menu::MENU_NAME && $t['rows'][0]->menu_target === 7 && $t['cleared'] === 1, "$name: the entry is made on the first request after the installation");
        $before = $t['queries'];
        $menu::ensureOnce($plugin);
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $before && $t['inserted'] === 1, "$name: then no query at all", ($t['queries'] - $before) . ' queries');

        // updated: looked at afresh (the entry is there: not made twice), then kept again
        $plugin->version = '1.1.0';
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $before + 1 && $t['inserted'] === 1, "$name: an updated plugin is looked at again, once");
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $before + 1, "$name: and kept");
        $plugin->updated_at = '2026-02-02 00:00:00';
        $menu::ensureOnce($plugin);
        $plugin->active_flg = 0;
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $before + 3, "$name: so is one written again, or switched");

        // the entry was taken away and the plugin installed again: made again
        $t['rows'] = [];
        $plugin->id = 8;
        $menu::ensureOnce($plugin);
        $ok($t['inserted'] === 2, "$name: installed again: the entry is made again");

        // the menu cannot be looked at: nothing is kept
        $t['hasTable'] = false;
        $t['rows'] = [];
        $plugin->id = 9;
        $kept = count($t['cache']);
        $menu::ensureOnce($plugin);
        $ok(count($t['cache']) === $kept && $menu::ensure() === false, "$name: no menu table yet: not kept, the next request looks again");
        $t['hasTable'] = true;
        $menu::ensureOnce($plugin);
        $ok(count($t['cache']) === $kept + 1 && $t['inserted'] === 3, "$name: and makes it when it can");

        // no working cache: every request looks, as before
        $t['cacheFails'] = true;
        $q = $t['queries'];
        $menu::ensureOnce($plugin);
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $q + 2 && $t['inserted'] === 3, "$name: without a cache it is looked at each time, and nothing breaks");

        // the page class: once in a request, and through the kept check
        $page = file_get_contents($root . '/' . $dir . '/' . ($name === 'ExmentCRM' ? 'PluginPage.php' : 'Plugin.php'));
        $ctor = substr($page, strpos($page, 'public function __construct($plugin)'));
        $ctor = substr($ctor, 0, strpos($ctor, "\n    }\n"));
        $ok(strpos($ctor, 'if (static::$registered) {') !== false && strpos($ctor, 'static::$registered = true;') < strpos($ctor, 'Feature::register($plugin);'), "$name: the constructor registers once in a request");
        $ok(strpos($ctor, 'Menu::ensureOnce($plugin);') !== false && strpos($ctor, 'Menu::ensure();') === false, "$name: and asks through the kept check");
    }

    echo $fail === 0 ? "all ok\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
