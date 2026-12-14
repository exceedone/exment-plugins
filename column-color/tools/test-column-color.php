<?php
// ExmentColumnColor against the installed Exment: on Exment 8.0 (the plugin type "column") the
// class is a column item of a plugin, its type and icon, the value shown (upper case, escaped,
// a swatch only for a color) and the rule; config.json says it needs Exment 8.0, so a site of
// Exment 7.3 is not offered it. On an Exment without column types only config.json is checked.
//
//   php column-color/tools/test-column-color.php   (Exment from .github/ci/vendor; composer update there first)

require __DIR__ . '/../../.github/ci/bootstrap.php';

use App\Plugins\ExmentColumnColor\Plugin;
use Exceedone\Exment\Model\Plugin as PluginModel;
use Exceedone\Exment\Services\Plugin\PluginColumnBase;
use Exceedone\Exment\Services\Plugin\PluginColumnTypes;
use Composer\Semver\Semver;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}

// config.json: one type, column; Exment 8.0 or later (a release candidate of 8.0 too)
$config = json_decode(strval(file_get_contents(__DIR__ . '/../ExmentColumnColor/config.json')), true);
check('config: the type column', ($config['plugin_type'] ?? null) === 'column');
check('config: needs Exment 8.0', ($config['exment_requires'] ?? null) === '>=8.0.0');
if (class_exists(Semver::class)) {
    // as the plugin store of Exment compares them (composer/semver)
    check('config: not for 7.3', !Semver::satisfies('7.3.12', strval($config['exment_requires'] ?? '')));
    check('config: for 8.0 and its release candidates', Semver::satisfies('8.0.0', strval($config['exment_requires'] ?? '')) && Semver::satisfies('8.0.0-rc5', strval($config['exment_requires'] ?? '')) && Semver::satisfies('8.1.0', strval($config['exment_requires'] ?? '')));
}
check('config: one class file', array_map('basename', glob(__DIR__ . '/../ExmentColumnColor/*.php') ?: []) === ['Plugin.php']);

if (!class_exists(PluginColumnBase::class)) {
    echo "This Exment has no column types of plugins (8.0 or later): the class is not checked.\n";
    echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
    exit($failed === 0 ? 0 : 1);
}

require_once __DIR__ . '/../ExmentColumnColor/Plugin.php';

check('class: a column item of a plugin', is_subclass_of(Plugin::class, PluginColumnBase::class));
check('class: its icon', Plugin::ICON === 'fa-paint-brush');

$model = new PluginModel();
$model->setRawAttributes(['plugin_name' => 'ExmentColumnColor', 'plugin_view_name' => 'Exment Plugin Column Color']);
check('type: plugin_exment_column_color', PluginColumnTypes::typeOf($model) === 'plugin_exment_column_color');

// the protected methods of the item, without a column (not encrypted, not in a grid)
$item = (new ReflectionClass(Plugin::class))->newInstanceWithoutConstructor();
foreach (['options' => [], 'custom_column' => null] as $name => $value) {
    if (property_exists($item, $name)) {
        $property = new ReflectionProperty($item, $name);
        $property->setAccessible(true);
        $property->setValue($item, $value);
    }
}
$call = function (string $method, ...$args) use ($item) {
    $m = new ReflectionMethod($item, $method);
    $m->setAccessible(true);
    return $m->invoke($item, ...$args);
};
check('text: upper case', $call('_text', '#a1b2c3') === '#A1B2C3');
check('text: empty', $call('_text', null) === null && $call('_text', '') === null);
$html = strval($call('_html', '#a1b2c3'));
check('html: a swatch and the text', str_contains($html, 'background-color:#A1B2C3') && str_ends_with($html, ' #A1B2C3'));
$html = strval($call('_html', '<b>"x"</b>'));
check('html: not a color, escaped, no swatch', !str_contains($html, '<b>') && !str_contains($html, 'background-color') && str_contains($html, '&lt;B&gt;'));
$html = strval($call('_html', 'red;background:url(x)'));
check('html: no style from a value', !str_contains($html, 'background-color') && !str_contains($html, 'style'));

// the rule
foreach (['#A1B2C3' => true, '#a1b2c3' => true, '#abc' => false, 'A1B2C3' => false, '#A1B2C3 ' => false, "#A1B2C3\n" => false, '#G1B2C3' => false] as $value => $ok) {
    check('rule: ' . json_encode($value), (preg_match(Plugin::PATTERN, strval($value)) === 1) === $ok);
}

echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
