<?php
// ExmentPM: simple by default (schema 30). A new project starts without the Wiki and the chart;
// every project there already is keeps what it has. Plain PHP, no database.
//
//   php project-management/tools/test-pm-features.php
require __DIR__ . '/../ExmentPM/PortalSchema.php';
require __DIR__ . '/../ExmentPM/PortalUpgrade.php';

use App\Plugins\ExmentPM\PortalSchema;
use App\Plugins\ExmentPM\PortalUpgrade;

$fail = 0;
function ok($cond, $label)
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
}

$cols = ['use_wiki', 'use_gantt'];
ok(PortalSchema::VERSION >= 30, 'schema 30 or later');
ok(PortalSchema::QUIET_FEATURES === $cols, 'the Wiki and the chart start off');
foreach (PortalSchema::QUIET_FEATURES as $role) {
    ok(array_key_exists($role, PortalSchema::PROJECT_COLUMNS), $role . ' is a project column');
}
ok(PortalUpgrade::keepFeaturesPatch([], $cols) === ['use_wiki' => '1', 'use_gantt' => '1'], 'never saved: both kept on');
ok(PortalUpgrade::keepFeaturesPatch(['use_wiki' => '', 'use_gantt' => null], $cols) === ['use_wiki' => '1', 'use_gantt' => '1'], 'empty: kept on');
ok(PortalUpgrade::keepFeaturesPatch(['use_wiki' => '0', 'use_gantt' => '1'], $cols) === [], 'a choice made stays as it is');
ok(PortalUpgrade::keepFeaturesPatch(['use_wiki' => 0, 'use_gantt' => '1'], $cols) === [], 'a 0 stays off');

$schema = file_get_contents(__DIR__ . '/../ExmentPM/PortalSchema.php');
ok(strpos($schema, "[\$pc['use_wiki'], 'project.use_wiki', '0', 31]") !== false, 'a new install: the Wiki off');
ok(strpos($schema, "[\$pc['use_gantt'], 'project.use_gantt', '0', 33]") !== false, 'a new install: the chart off');
ok(strpos($schema, "[\$pc['use_file'], 'project.use_file', '1', 32]") !== false, 'files stay on');
$up = file_get_contents(__DIR__ . '/../ExmentPM/PortalUpgrade.php');
ok(preg_match('/if \(\$applied < 30\) \{\s*\$quieted = static::quietNewProjects/', $up) === 1, 'once, on the way past 30');

// The page class is built by Exment on every request (more than once in one on some versions):
// what its constructor registers is registered once in a request, without a query, and the
// words of the features are read together from what is kept, not looked up one by one.
$dirPm = __DIR__ . '/../ExmentPM/';
$page = file_get_contents($dirPm . 'PluginPage.php');
$ctor = substr($page, strpos($page, 'public function __construct($plugin)'));
$ctor = substr($ctor, 0, strpos($ctor, "\n    }\n"));
ok(strpos($ctor, 'if (static::$registered) {') !== false && strpos($ctor, 'static::$registered = true;') < strpos($ctor, 'PluginEvent::registerGuards();'), 'the constructor registers once in a request');
$def = file_get_contents($dirPm . 'PortalDefinition.php');
ok(strpos($def, 'static::$featureWords = static::transMany(static::FEATURE_WORDS);') !== false, 'the words of the features: read together, kept by language');
ok(strpos($def, 'return is_string($word) ? $word : strval(static::trans($key));') !== false, 'a word not among them is looked up as before');
preg_match('/const FEATURE_WORDS = \[(.*?)\];/s', $def, $m);
preg_match_all("/'([a-z_]+\.feature(?:_help)?)'/", $m[1] ?? '', $listed);
$used = [];
foreach (glob($dirPm . 'Portal*.php') as $file) {
    $src = file_get_contents($file);
    ok(preg_match("/strval\(PortalDefinition::trans\('[a-z_]+\.feature(_help)?'\)\)/", $src) !== 1, basename($file) . ': no word of a feature looked up on its own');
    if (preg_match_all("/PortalDefinition::featureWord\('([a-z_]+\.feature(?:_help)?)'\)/", $src, $w)) {
        $used = array_merge($used, $w[1]);
    }
}
sort($used);
$have = $listed[1];
sort($have);
ok(count($used) === 22 && $used === $have, 'every word a feature registers with is in the list read together', json_encode(array_diff($used, $have)));
$ja = require $dirPm . 'resources/lang/ja/pmportal.php';
$missing = array_filter($have, function ($key) use ($ja) {
    list($group, $leaf) = explode('.', $key, 2);

    return !isset($ja[$group][$leaf]);
});
ok($missing === [], 'and each is a line of the lang file', json_encode(array_values($missing)));
// the Git webhook's route: only for a request to its own address (and on the command line)
$git = file_get_contents($dirPm . 'PortalGitHooks.php');
$routes = substr($git, strpos($git, 'public static function registerRoutes(): void'));
$routes = substr($routes, 0, strpos($routes, "\n    }\n"));
ok(strpos($routes, "if (!app()->runningInConsole() && !request()->is(static::PREFIX . '/hook/*')) {") !== false
    && strpos($routes, "!request()->is(static::PREFIX . '/hook/*')") < strpos($routes, 'Route::post('), 'the webhook route is added for a delivery, not for every request');

echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
