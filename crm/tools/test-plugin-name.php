<?php
// ExmentCRM: the plugin's names, its feature and its words. Plain PHP, no Exment needed (CI):
//   php crm/tools/test-plugin-name.php
// The internal names are ExmentCRM / exment_crm / App\Plugins\ExmentCRM, the shown name is
// 「Exment Plugin CRM（営業）」; the feature keys are exment_crm.*, the app starts off and does not
// require Exment's row "sales" (test-feature.php); every ja word is in en.
$dir = dirname(__DIR__) . '/ExmentCRM';
$bad = 0;
$check = function (string $name, bool $ok) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . "\n";
    if (!$ok) {
        $bad++;
    }
};

$config = json_decode((string) file_get_contents("$dir/config.json"), true);
$check('config.json reads', is_array($config));
$config = is_array($config) ? $config : [];
$check('plugin_name is ExmentCRM', ($config['plugin_name'] ?? null) === 'ExmentCRM');
$check('uri is exment_crm', ($config['uri'] ?? null) === 'exment_crm');
$check('plugin_view_name is 「Exment Plugin CRM（営業）」', ($config['plugin_view_name'] ?? null) === 'Exment Plugin CRM（営業）');
$check('uuid is a version 4 uuid', preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) ($config['uuid'] ?? '')) === 1);
$check('the first type is page (Plugin.php is the page)', strpos((string) ($config['plugin_type'] ?? ''), 'page') === 0);
$routes = array_column((array) ($config['route'] ?? []), 'function');
$page = (string) file_get_contents("$dir/PluginPage.php");
$missing = array_filter($routes, function ($f) use ($page) {
    return preg_match('/public function ' . preg_quote($f, '/') . '\(/', $page) !== 1;
});
$check('every route has its method in PluginPage' . ($missing ? ': ' . implode(', ', $missing) : ''), count($routes) > 0 && count($missing) === 0);

// the feature: keys, the row it needs, off at first, who decided by the tables
$feature = (string) file_get_contents("$dir/Feature.php");
preg_match_all("/const [A-Z_]+ = '([^']+)';/", $feature, $m);
$keys = array_values(array_filter($m[1], function ($k) {
    return strpos($k, '.') !== false;
}));
$check('feature keys are exment_crm.* (' . count($keys) . ')', count($keys) > 0
    && count(array_filter($keys, function ($k) {
        return strpos($k, 'exment_crm.') !== 0;
    })) === 0);
$check('the app does not require another row (its pages open once it is on)', strpos($feature, "'requires'") === false);
$check('the app starts off (existing: false, no default)', strpos($feature, "'existing' => false") !== false && strpos($feature, "'default'") === false);
$check('who may use it: the permissions of the tables (who: false)', strpos($feature, "'who' => false") !== false);

// the namespace of every PHP file
$left = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php' || substr($f->getFilename(), -10) === '.blade.php') {
        continue;
    }
    $s = (string) file_get_contents($f->getPathname());
    if (strpos(str_replace('\\', '/', $f->getPathname()), '/resources/lang/') !== false) {
        continue;
    }
    if (!preg_match('/^namespace (\S+);/m', $s, $ns) || $ns[1] !== 'App\\Plugins\\ExmentCRM') {
        $left[] = substr($f->getPathname(), strlen($dir) + 1);
    }
}
$check('every class is in App\\Plugins\\ExmentCRM' . ($left ? ': ' . implode(', ', $left) : ''), count($left) === 0);

// the words
$flat = function (array $a, string $p = '') use (&$flat) {
    $o = [];
    foreach ($a as $k => $v) {
        $key = $p === '' ? (string) $k : $p . '.' . $k;
        $o += is_array($v) ? $flat($v, $key) : [$key => (string) $v];
    }
    return $o;
};
$ja = $flat(require "$dir/resources/lang/ja/crm.php");
$en = $flat(require "$dir/resources/lang/en/crm.php");
$check('every ja word is in en', count(array_diff_key($ja, $en)) === 0);
$check('every en word is in ja', count(array_diff_key($en, $ja)) === 0);
foreach (['de', 'es', 'ko', 'vi', 'zh_CN'] as $locale) {
    $words = $flat(require "$dir/resources/lang/$locale/crm.php");
    $holes = function (string $text): array {
        preg_match_all('/:[a-z]+/', $text, $m);
        sort($m[0]);
        return $m[0];
    };
    $check("$locale: the words of en, with the same holes", array_keys($words) === array_keys($en)
        && array_map($holes, $words) === array_map($holes, $en) && !in_array('', array_map('trim', $words), true));
}
$check('the words of the feature row', isset($ja['feature.app'], $ja['feature.app_help'], $en['feature.app'], $en['feature.app_help']));
$used = [];
foreach (['PluginPage.php', 'PluginDashboard.php', 'PluginEvent.php', 'PipelineData.php', 'DealData.php', 'CopiesData.php', 'Schema.php', 'Menu.php', 'Feature.php'] as $file) {
    preg_match_all("/Crm::trans\\('([a-z_.]+)'\\s*[,)]/", (string) file_get_contents("$dir/$file"), $mm);
    $used = array_merge($used, $mm[1]);
}
foreach (glob("$dir/resources/views/*.blade.php") as $view) {
    preg_match_all("/\\\$Crm::trans\\('([a-z_.]+)'\\s*[,)]/", (string) file_get_contents($view), $mm);
    $used = array_merge($used, $mm[1]);
}
// the words made of a prefix and a key (the switches of the home)
require_once "$dir/Metrics.php";
foreach (\App\Plugins\ExmentCRM\Metrics::SCOPES as $scope) {
    $used[] = 'home.scope_' . $scope;
}
foreach (\App\Plugins\ExmentCRM\Metrics::PERIODS as $period) {
    $used[] = 'home.period_' . $period;
}
// and of the pipeline: its periods and the answers of a move
require_once "$dir/Pipeline.php";
foreach (\App\Plugins\ExmentCRM\Pipeline::PERIODS as $period) {
    $used[] = 'pipeline.period_' . $period;
}
foreach (\App\Plugins\ExmentCRM\Pipeline::ERRORS as $error) {
    $used[] = 'pipeline.error_' . $error;
}
// and of the page of a deal: the kinds of the timeline and the answers of an activity
require_once "$dir/Deal.php";
foreach (\App\Plugins\ExmentCRM\Deal::KINDS as $kind) {
    $used[] = 'deal.kind_' . $kind;
}
foreach (\App\Plugins\ExmentCRM\Deal::ERRORS as $error) {
    $used[] = 'deal.error_' . $error;
}
// and the labels of the copy settings (the buttons of Exment's screens)
require_once "$dir/Copies.php";
foreach (\App\Plugins\ExmentCRM\Copies::KINDS as $kind) {
    $used[] = 'copies.' . $kind;
}
// the event plugin: the triggers it needs on its row
$check('config.json: event type with saving and saved', strpos((string) ($config['plugin_type'] ?? ''), 'event') !== false
    && array_values(array_intersect(['saving', 'saved'], (array) ($config['event_triggers'] ?? []))) === ['saving', 'saved']);
$unknown = array_values(array_unique(array_filter($used, function ($k) use ($ja) {
    return !isset($ja[$k]);
})));
$check('every word used is in the lang files' . ($unknown ? ': ' . implode(', ', $unknown) : ''), count($used) > 0 && count($unknown) === 0);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
