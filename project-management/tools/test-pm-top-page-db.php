<?php
// ExmentPM: the top page (the dashboard: the cards, the "my issues" tabs, the unread tab, the feed) is the
// same whichever way the unread tab is read - light (rows of the base query, the reads and the comments
// without lists of thousands of ids: the default) or as before (PmPortalController::$dashLight false).
// And how long each part takes.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment), as the user 1:
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-top-page-db.php
// It reads what the site has; nothing is written. For a big case, keep a project of many issues first:
//   PM_ISSUES=5000 PM_KEEP=1 php .../test-pm-project-payload-db.php   (a test site only: it stays)
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalTiming;
use Illuminate\Http\Request;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}

// the cache in memory, emptied before each build: a kept list would make the two pages the same
config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true]);
\Auth::guard('admin')->login(\Exceedone\Exment\Model\LoginUser::where('base_user_id', 1)->first());
// what a request's middleware gives every view
view()->share('errors', new \Illuminate\Support\ViewErrorBag());

$controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
$build = function (bool $old) use ($controller) {
    \Illuminate\Support\Facades\Cache::flush();
    $html = (function ($old) {
        $this->dashLight = !$old;
        $page = $this->index(Request::create('/'), app(\ExmentAdminCore\Admin\Layout\Content::class));
        return is_object($page) && method_exists($page, 'render') ? strval($page->render()) : strval($page);
    })->call($controller, $old);
    $header = PortalTiming::header();
    return [$html, $header !== '' ? $header : PortalTiming::lastHeader()];
};
$times = function (string $header) {
    $out = [];
    foreach (explode(', ', $header) as $part) {
        if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+)/', $part, $m)) {
            $out[$m[1]] = floatval($m[2]);
        }
    }
    return $out;
};

// twice each, the second time counts (the first fills what PHP and the database keep)
$build(true);
list($old, $oldHeader) = $build(true);
$build(false);
list($new, $newHeader) = $build(false);
$t0 = $times($oldHeader);
$t1 = $times($newHeader);
foreach (array_unique(array_merge(array_keys($t0), array_keys($t1))) as $k) {
    printf("     %-14s old %8.1f ms   new %8.1f ms\n", $k, $t0[$k] ?? 0, $t1[$k] ?? 0);
}

// the same page from its content on (the token of the form is the session's, the same in both). The
// header is left out: each build in one process adds the admin's navbar items again (a second refresh
// button), which a request does once.
$cut = function (string $html) {
    $at = strpos($html, 'content-wrapper');
    return $at === false ? $html : substr($html, $at);
};
ok(strpos($old, 'content-wrapper') !== false, 'the page has its content');
$old = $cut($old);
$new = $cut($new);
$same = $old === $new;
if (!$same) {
    $n = strspn($old ^ $new, "\0");
    echo '     differs at ' . $n . ":\n     old: " . substr($old, max(0, $n - 80), 200) . "\n     new: " . substr($new, max(0, $n - 80), 200) . "\n";
}
ok($same, 'the top page is the same (' . strlen($old) . ' bytes)');
ok(strpos($new, 'unread') !== false, 'with its unread tab');

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
