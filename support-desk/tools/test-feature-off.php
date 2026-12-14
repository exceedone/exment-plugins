<?php
// ExmentSupportDesk: the desk turned off in Exment's feature management (or not for this user).
// - the left menu has no entry of the plugin (Feature::hidesMenu, the rule of MenuVisibility)
// - the first page says why (feature_off), not Exment's 404: Exment stops every page under the
//   plugin but not the first one (the endpoint "<base>/*")
// Plain PHP, with small stand-ins for Exment: php support-desk/tools/test-feature-off.php

namespace Exceedone\Exment\Services {
    class Features
    {
        public static $registered = [];
        public static $enabled = [];
        public static $allowed = [];

        public static function register(string $key, array $definition): void
        {
            static::$registered[$key] = $definition;
        }

        public static function enabled(string $key): bool
        {
            return !empty(static::$enabled[$key]);
        }

        public static function allowed(string $key): bool
        {
            return static::enabled($key) && (static::$allowed[$key] ?? true);
        }
    }

    class MenuVisibility
    {
        public static $rules = [];

        public static function addHideRule(callable $rule): void
        {
            static::$rules[] = $rule;
        }
    }
}

namespace {
    use App\Plugins\ExmentSupportDesk\Feature;
    use Exceedone\Exment\Services\Features;
    use Exceedone\Exment\Services\MenuVisibility;

    function snake_case($value)
    {
        return strtolower(preg_replace('/(.)(?=[A-Z])/u', '$1_', $value));
    }

    function admin_url($path = '')
    {
        return 'https://example.test/admin/' . $path;
    }

    require __DIR__ . '/../ExmentSupportDesk/Feature.php';

    $ok = 0;
    $bad = 0;
    $check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
        echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
        $cond ? $ok++ : $bad++;
    };

    $plugin = new class () {
        public $id = 12;
        public $plugin_name = 'ExmentSupportDesk';

        public function getRouteUri(...$parts)
        {
            return implode('/', array_merge(['plugins', 'exment_support_desk'], $parts));
        }
    };
    Feature::register($plugin);
    $desk = Features::$registered[Feature::DESK] ?? [];

    // pathIn() as Exment has it (Services\Features, 7.3 and 8.0)
    $pathIn = function (string $path, string $endpoint): bool {
        if (strpos($endpoint, '*') === false) {
            return $path === $endpoint || strpos($path, $endpoint . '/') === 0 || strpos($path, $endpoint . '.') === 0;
        }
        $pattern = implode('[^/]+', array_map(function ($part) {
            return preg_quote($part, '#');
        }, explode('*', $endpoint)));
        return preg_match('#\A' . $pattern . '(?:[/.]|\z)#u', $path) === 1;
    };
    $stops = function (string $path) use ($desk, $pathIn) {
        foreach ((array) ($desk['endpoints'] ?? []) as $endpoint) {
            if ($pathIn($path, trim($endpoint, '/'))) {
                return true;
            }
        }
        return false;
    };
    $check('the desk is a feature', $desk !== []);
    $check('Exment does not stop the first page (it says why itself)', !$stops('plugins/exment_support_desk'));
    // every route of config.json other than the first page is stopped by Exment
    $config = json_decode(file_get_contents(__DIR__ . '/../ExmentSupportDesk/config.json'), true);
    $open = [];
    foreach ($config['route'] as $r) {
        if ($r['uri'] === '') {
            continue;
        }
        $path = 'plugins/exment_support_desk/' . preg_replace('/\{[a-z]+\}/', '5', $r['uri']);
        if (!$stops($path)) {
            $open[] = $path;
        }
    }
    $check('Exment stops every other page, the ajax and the API (' . (count($config['route']) - 1) . ' routes)', $open === [], $open);
    $check('not the pages of another plugin', !$stops('plugins/exment_support_desk_other') && !$stops('plugins/exment_pm'));

    // the menu
    Feature::hideMenuWhenClosed($plugin);
    Feature::hideMenuWhenClosed($plugin);
    $check('one rule of the menu, however often the class is made', count(MenuVisibility::$rules) === 1);
    $rule = MenuVisibility::$rules[0] ?? function () {
        return false;
    };
    $entry = ['menu_type' => 'plugin', 'menu_target' => '12', 'menu_name' => 'sd_desk', 'plugin_name' => 'ExmentSupportDesk'];
    $other = ['menu_type' => 'plugin', 'menu_target' => '13', 'menu_name' => 'pm', 'plugin_name' => 'ExmentPM'];
    $table = ['menu_type' => 'table', 'menu_target' => '12', 'menu_name' => 'sd_ticket'];

    Features::$enabled = [];
    $check('off: the entry is hidden', $rule($entry) === true);
    $check('off: also by the id alone (an older Exment without plugin_name)', $rule(['menu_type' => 'plugin', 'menu_target' => 12]) === true);
    $check('off: the menus of the others stay', $rule($other) === false && $rule($table) === false);
    $check('off: not allowed', !Feature::allowed(Feature::DESK));

    Features::$enabled = [Feature::DESK => true];
    $check('on: the entry shows', $rule($entry) === false);
    $check('on: allowed', Feature::allowed(Feature::DESK));

    Features::$allowed = [Feature::DESK => false];
    $check('on, not for this user: hidden', $rule($entry) === true && !Feature::allowed(Feature::DESK));
    Features::$allowed = [];

    // the page
    $page = (string) file_get_contents(__DIR__ . '/../ExmentSupportDesk/PluginPage.php');
    preg_match('/public function index\(\)\s*\{(.*?)\n    \}/s', $page, $m);
    $index = $m[1] ?? '';
    $check('the first page asks deskClosed() before the desk', strpos($index, 'deskClosed()') !== false
        && strpos($index, 'deskClosed()') < strpos($index, '->index('));
    preg_match('/protected function deskClosed\(\)\s*\{(.*?)\n    \}/s', $page, $m);
    $closed = $m[1] ?? '';
    $check('403, not 404', strpos($closed, 'setStatusCode(403)') !== false && strpos($closed, '404') === false);
    $check('a request for JSON gets Exment\'s answer', strpos($closed, '::deny(Feature::DESK') !== false);
    $check('pjax (the menu) gets the page', strpos($closed, "has('X-PJAX')") !== false);
    $check('the link only for a system administrator', strpos($closed, '$off && $admin ? Feature::manageUrl()') !== false);
    $check('the menu rule is added with the features', strpos($page, 'Feature::hideMenuWhenClosed($plugin)') !== false);

    // the words of the page in every language
    $view = (string) file_get_contents(__DIR__ . '/../ExmentSupportDesk/resources/views/feature_off.blade.php');
    preg_match_all("/\\\$T\('([a-z_.]+)'\)/", $view, $m);
    $keys = array_unique($m[1]);
    $check('the page has its words (' . count($keys) . ')', count($keys) >= 5, $keys);
    $missing = [];
    foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $locale) {
        $lines = require __DIR__ . "/../ExmentSupportDesk/resources/lang/$locale/sd.php";
        foreach ($keys as $key) {
            $value = $lines;
            foreach (explode('.', $key) as $part) {
                $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
            }
            if (!is_string($value) || trim($value) === '') {
                $missing[] = "$locale:$key";
            }
        }
    }
    $check('every word in the 7 languages', $missing === [], $missing);
    $ja = require __DIR__ . '/../ExmentSupportDesk/resources/lang/ja/sd.php';
    $check('ja: what the administrator reads', $ja['v_feature_off']['desk_is_off'] . '。' . $ja['v_feature_off']['turn_it_on_in_feature_management']
        === 'サポートデスクの機能がオフです。［機能の管理］でオンにしてください。');
    $check('ja: what the others read', $ja['v_feature_off']['desk_cannot_be_used'] . '。' . $ja['v_feature_off']['ask_an_administrator']
        === 'サポートデスクは使えません。管理者に連絡してください。');

    echo "\n", $bad === 0 ? "all passed ($ok)" : "$bad failed, $ok passed", "\n";
    exit($bad === 0 ? 0 : 1);
}
