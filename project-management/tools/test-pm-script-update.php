<?php
// ExmentPM: a project page opened through pjax after an update reads and boots the script it asks
// for, not an older copy still in the tab. Plain PHP (the browser check: e2e/pm-script-update.e2e.js).
//
//   php project-management/tools/test-pm-script-update.php
$fail = 0;
function ok($cond, $label)
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
}
$dir = __DIR__ . '/../ExmentPM/';
$script = file_get_contents($dir . 'resources/js/script.js');
$src = strpos($script, "window.PmPortalScriptSrc = (document.currentScript && document.currentScript.src) || window.PmPortalScriptSrc || '';");
$boot = strpos($script, 'window.PmPortalBoot = function () {');
ok($src !== false && $boot !== false && $src < $boot, 'the script says where it was read from, before the boot');
$build = file_get_contents(__DIR__ . '/build-pm-script.js');
ok(strpos($build, 'window.PmPortalScriptSrc = (document.currentScript') !== false, 'from the build (script.js is built)');
$view = file_get_contents($dir . 'resources/views/index.blade.php');
ok(strpos($view, "if (window.PmPortalScriptSrc === want) { if (window.PmPortalBoot) { window.PmPortalBoot(); } return; }") !== false, 'the page boots the script when it is the one it asks for');
ok(strpos($view, "s.src = want;\n    s.onload = function () { if (window.PmPortalBoot) { window.PmPortalBoot(); } };") !== false, 'else it reads its own one and boots that');
ok(strpos($view, "})(@json(\App\Plugins\ExmentPM\PortalDefinition::assetUrl('script')));</script>") !== false, 'the address is the asset with the hash of its content');
ok(strpos($view, '<script>window.PmPortalBoot && window.PmPortalBoot();</script>') === false, 'not the old call that ran whatever copy was there');
echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
