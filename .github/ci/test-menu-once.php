<?php

// The entry in the left menu of the apps (Assets, CRM, GA, HR, Requests, Sales): looked at once for an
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
// and the names of the entry in each language (name_locale_<locale>): given by the plugin on an
// Exment without PluginMenuNames::ensure, made by Exment with it (Exment 8.0 and later).

namespace {
    $GLOBALS['t'] = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0];

    class DB
    {
        public static function table($name)
        {
            return new FakeQuery($name);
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

        protected $table;

        public function __construct($table = '')
        {
            $this->table = $table;
        }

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
            if ($this->table === 'plugins') {
                // what the app keeps in its own row
                $GLOBALS['t']['kept'][] = $values;

                return 1;
            }
            $GLOBALS['t']['queries']++;
            $GLOBALS['t']['updates'][] = $values;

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
                return ['exment_exment_assets' => 1, 'exment_exment_c_r_m' => 1, 'exment_exment_g_a' => 1, 'exment_exment_h_r' => 1, 'exment_exment_requests' => 1, 'exment_exment_sales' => 1];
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
        public $options = null;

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

namespace Exceedone\Exment\Services\Plugin {
    // Exment 8.0 and later: the entry is made by Exment. Off ('ensure' false): as on an Exment
    // without it, the plugin makes the entry itself
    class PluginMenuNames
    {
        public static function ensure($plugin, string $menuName, array $names, array $menu = [])
        {
            if (empty($GLOBALS['t']['ensure'])) {
                return null;
            }
            $GLOBALS['t']['ensured'][] = ['plugin' => $plugin, 'menu_name' => $menuName, 'names' => $names, 'menu' => $menu];

            return 1;
        }
    }
}

namespace {
    $apps = [
        ['assets/ExmentAssets', 'ExmentAssets', 'Assets'],
        ['crm/ExmentCRM', 'ExmentCRM', 'Crm'],
        ['ga/ExmentGA', 'ExmentGA', 'GA'],
        ['hr/ExmentHR', 'ExmentHR', 'HR'],
        ['sales/ExmentSales', 'ExmentSales', 'Sales'],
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
        $plugin->options = null;
        $menu::ensureOnce($plugin);
        $ok($t['inserted'] === 2, "$name: installed again: the entry is made again");

        // deleted and installed again, with the entry left behind: it leads to the plugin of now, and is not made twice
        foreach ([false, true] as $byExment) {
            $kept = $t;
            $t['ensure'] = $byExment;
            $t['updates'] = $t['ensured'] = [];
            $t['rows'] = [(object) ['id' => 5, 'menu_name' => $menu::MENU_NAME, 'title' => 'Our own title', 'options' => null, 'menu_target' => '7']];
            $menu::ensureOnce($plugin);
            $t['cache'] = [];
            $menu::ensureOnce($plugin);
            $targets = array_column($t['updates'], 'menu_target');
            $ok($targets !== [] && array_unique($targets) === ['8'] && $t['inserted'] === 2, "$name: installed again" . ($byExment ? ' on Exment 8.0' : '') . ': the entry left behind leads to the plugin of now');
            $t = $kept;
        }

        // the menu cannot be looked at: nothing is kept
        $t['hasTable'] = false;
        $t['rows'] = [];
        $plugin->id = 9;
        $plugin->options = null;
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

        // an update that keeps the version and the row of the plugin: the key the code before kept
        // ("done") must not hide the new ensure() - the revision of the menu code is in the key
        $t = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0, 'updates' => []];
        $plugin->id = 20;
        $plugin->options = null;
        $menu::ensureOnce($plugin);
        $olds = defined($menu . '::OLD_NAMES') ? $menu::OLD_NAMES : [];
        $oldLang = array_key_first($olds);
        if ($oldLang !== null) {
            // the entry as the code before left it: the title of an earlier version
            $t['rows'][0]->title = $olds[$oldLang][0];
        }
        $q = $t['queries'];
        $menu::ensureOnce($plugin);
        $ok($t['queries'] === $q, "$name: the same code: kept, no query");
        $newer = 'Newer' . $name . 'Menu';
        eval('class ' . $newer . ' extends ' . $menu . ' { const REVISION = ' . ($menu::REVISION + 1) . '; }');
        $newer::ensureOnce($plugin);
        $ok($t['queries'] > $q, "$name: the code of a new revision looks again at once");
        if ($oldLang !== null) {
            $renamed = array_values(array_filter($t['updates'], function ($u) {
                return isset($u['title']);
            }));
            $ok(count($renamed) === 1 && $renamed[0]['title'] !== $olds[$oldLang][0], "$name: and renames the entry of the version before");
        }
        $q = $t['queries'];
        $newer::ensureOnce($plugin);
        $ok($t['queries'] === $q, "$name: then keeps it again");

        // the page class: once in a request, and through the kept check
        $page = file_get_contents($root . '/' . $dir . '/' . ($name === 'ExmentCRM' ? 'PluginPage.php' : 'Plugin.php'));
        $ctor = substr($page, strpos($page, 'public function __construct($plugin)'));
        $ctor = substr($ctor, 0, strpos($ctor, "\n    }\n"));
        $ok(strpos($ctor, 'if (static::$registered) {') !== false && strpos($ctor, 'static::$registered = true;') < strpos($ctor, 'Feature::register($plugin);'), "$name: the constructor registers once in a request");
        $ok(strpos($ctor, 'Menu::ensureOnce($plugin);') !== false && strpos($ctor, 'Menu::ensure();') === false, "$name: and asks through the kept check");

        // the names in each language: the entry made here has them (name_locale_<locale>)
        $t = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0, 'updates' => []];
        $plugin->options = null;
        $menu::ensure();
        $options = json_decode(strval($t['rows'][0]->options ?? ''), true);
        $ok(is_array($options) && ($options['name_locale_ja'] ?? '') !== '' && ($options['name_locale_en'] ?? '') !== '' && ($options['name_locale_vi'] ?? '') !== ''
            && $options['name_locale_en'] !== $options['name_locale_ja'], "$name: the entry made here has its name in ja, en and vi");
        $ok(count(array_filter(array_keys($options ?: []), function ($k) {
            return strpos($k, 'name_locale_') === 0;
        })) === 7, "$name: and in the 7 languages of Exment");
        $names = [];
        foreach ($options ?: [] as $k => $v) {
            $names[substr($k, strlen('name_locale_'))] = $v;
        }
        // an entry made before, with the title the plugin wrote: gets the names; one renamed by the site: not
        $t['rows'] = [(object) ['id' => 1, 'menu_name' => $menu::MENU_NAME, 'title' => $names['ja'], 'options' => null]];
        $menu::ensure();
        $given = json_decode(strval($t['updates'][0]['options'] ?? ''), true);
        $ok(count($t['updates']) === 1 && ($given['name_locale_en'] ?? null) === $names['en'], "$name: an entry made before gets the names while its title is the plugin's");
        $t['updates'] = [];
        $t['rows'] = [(object) ['id' => 1, 'menu_name' => $menu::MENU_NAME, 'title' => 'Our own title', 'options' => json_encode(['name_locale_en' => 'Mine'])]];
        $menu::ensure();
        $ok(count($t['updates']) === 0, "$name: a title the site gave stays, with no names added");

        // the title of an earlier version (OLD_NAMES): the title and the names of now; a name the site gave stays
        if (defined($menu . '::OLD_NAMES')) {
            foreach ($menu::OLD_NAMES as $lang => $oldTitles) {
                foreach ($oldTitles as $oldTitle) {
                $t['updates'] = [];
                $t['rows'] = [(object) ['id' => 1, 'menu_name' => $menu::MENU_NAME, 'title' => $oldTitle,
                    'options' => json_encode(['name_locale_' . $lang => $oldTitle, 'name_locale_xx' => 'Site'], JSON_UNESCAPED_UNICODE)]];
                $menu::ensure();
                $given = json_decode(strval($t['updates'][0]['options'] ?? ''), true);
                $ok(($t['updates'][0]['title'] ?? null) === $names[$lang] && ($given['name_locale_' . $lang] ?? null) === $names[$lang]
                    && ($given['name_locale_xx'] ?? null) === 'Site', "$name: the old title $oldTitle ($lang) becomes the one of now, in its names too");
                }
            }
            $t['updates'] = [];
            $t['rows'] = [(object) ['id' => 1, 'menu_name' => $menu::MENU_NAME, 'title' => 'Our own title', 'options' => null]];
            $menu::ensure();
            $ok(count($t['updates']) === 0, "$name: a title the site gave is not renamed");
        }

        // Exment 8.0 and later (PluginMenuNames::ensure): Exment makes it, with the same names, group and icon
        $t['ensure'] = true;
        $t['ensured'] = [];
        $t['rows'] = [];
        $t['inserted'] = 0;
        $plugin->options = null;
        $ok($menu::ensure() === true && $t['inserted'] === 0 && count($t['ensured']) === 1, "$name: on Exment 8.0 the entry is made by Exment");
        $e = $t['ensured'][0] ?? [];
        $ok(($e['menu_name'] ?? null) === $menu::MENU_NAME && ($e['names'] ?? null) == $names && ($e['plugin'] ?? null) === $plugin
            && ($e['menu'] ?? null) === ['group' => $menu::GROUP, 'icon' => $menu::ICON], "$name: with its menu_name, the names of each language, its group and icon");
        // an entry an administrator deleted: not made again, by the plugin or by Exment (the apps that keep it)
        if (defined($menu . '::MADE')) {
            foreach ([true, false] as $byExment) {
                $t = ['queries' => 0, 'rows' => [], 'inserted' => 0, 'cache' => [], 'cacheFails' => false, 'hasTable' => true, 'cleared' => 0, 'updates' => [], 'kept' => [], 'ensure' => $byExment, 'ensured' => []];
                $where = $byExment ? 'on Exment 8.0' : 'before Exment 8.0';
                $plugin->options = ['other' => 'x'];
                $menu::ensure();
                $kept = json_decode(strval($t['kept'][0]['options'] ?? ''), true);
                $ok(count($t['kept']) === 1 && ($kept[$menu::MADE] ?? null) === 1 && ($kept['other'] ?? null) === 'x', "$name: $where, that the entry was made is kept beside the other options");
                $made = $t['inserted'] + count($t['ensured']);
                $t['rows'] = [];
                $t['cache'] = [];
                $menu::ensureOnce($plugin);
                $plugin->version .= '.1';
                $menu::ensureOnce($plugin);
                $ok($made === 1 && $t['inserted'] + count($t['ensured']) === 1 && count($t['kept']) === 1, "$name: $where, an entry deleted does not come back, after an update either");
            }
        }
        $t['ensure'] = false;
    }

    echo $fail === 0 ? "all ok\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
