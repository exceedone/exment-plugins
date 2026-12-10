<?php
// ExmentPM: the "v" of the assets' addresses is a hash of the file's content (AssetVersion), so an
// update without a new version in config.json still gives the browser new addresses. Plain PHP:
//   php project-management/tools/test-asset-version.php
require __DIR__ . '/../ExmentPM/AssetVersion.php';
use App\Plugins\ExmentPM\AssetVersion as V;

$ok = 0; $bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) { echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n"; $cond ? $ok++ : $bad++; };

$dir = sys_get_temp_dir() . '/exment-pm-asset-v-' . getmypid() . '-' . mt_rand();
@mkdir($dir, 0777, true);
$a = $dir . '/a.js';
$b = $dir . '/b.js';
$c = $dir . '/c.js';
file_put_contents($a, "console.log('one');\n");
file_put_contents($b, "console.log('two');\n");
file_put_contents($c, "console.log('one');\n");
touch($c, time() - 3600);

$va = V::of($a);
$vb = V::of($b);
$vc = V::of($c);
$check('12 hex characters', preg_match('/\A[0-9a-f]{12}\z/', $va) === 1, $va);
$check('the md5 of the content', $va === substr(md5_file($a), 0, 12), $va);
$check('different content: a different v', $va !== $vb, [$va, $vb]);
$check('same content (another file, another time): the same v', $va === $vc, [$va, $vc]);
$check('asked again: the same v', V::of($a) === $va);

// a deploy: new content in the same file (another size) - a new v, though nothing else changed
file_put_contents($a, "console.log('one, changed');\n");
clearstatcache(true, $a);
$check('the file changed: a new v', V::of($a) !== $va && V::of($a) === substr(md5_file($a), 0, 12), V::of($a));
$check('no file: 0', V::of($dir . '/none.js') === '0');

// the built ExmentPM bundle (tools/build-pm-script.js writes resources/js/script.js) and the other assets
$pm = __DIR__ . '/../ExmentPM/';
foreach (['resources/js/script.js', 'resources/js/topbar.js', 'resources/js/issue-panel.js', 'resources/css/topbar.css', 'resources/views/style.blade.php'] as $f) {
    $check($f . ': its own hash', V::of($pm . $f) === substr(md5_file($pm . $f), 0, 12));
}
$def = file_get_contents($pm . 'PortalDefinition.php');
$check('PortalDefinition::assetUrl takes the v from AssetVersion', strpos($def, "AssetVersion::of(__DIR__ . '/' . static::ASSETS[\$name]['file'])") !== false);
$check('not from the time of the file any more', strpos($def, 'md5((string) filemtime($file)') === false);

// ofFiles: one hash of the content of several files (the code of the plugin, PortalPayloadCache::version)
clearstatcache();
$all = V::ofFiles([$a, $b]);
$check('ofFiles: 12 hex characters', preg_match('/\A[0-9a-f]{12}\z/', $all) === 1, $all);
$check('ofFiles: the order the files are given in does not matter', V::ofFiles([$b, $a]) === $all);
file_put_contents($b, "console.log('two, changed');\n");
clearstatcache(true, $b);
$check('ofFiles: one of the files changed: a new hash', V::ofFiles([$a, $b]) !== $all);
$check('ofFiles: none of the files can be read: 0', V::ofFiles([$dir . '/none.js']) === '0');
$pmCode = glob($pm . '*.php');
$check('ofFiles: the code of ExmentPM', preg_match('/\A[0-9a-f]{12}\z/', V::ofFiles($pmCode)) === 1);

foreach ([$a, $b, $c] as $f) {
    @unlink($f);
}
@rmdir($dir);

echo "\n", $bad === 0 ? "all passed ($ok)" : "$bad failed, $ok passed", "\n";
exit($bad === 0 ? 0 : 1);
