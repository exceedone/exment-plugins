<?php
// ExmentPM: the wiki of a project page is the same whichever way it is read - the attachments of all the
// pages in one query and a page's label only when it has no title (the default), or one query a page as
// before (PmPortalController::$wikiLight false). And how long each takes.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-wiki-db.php
//   PM_PAGES=300 ...   the number of wiki pages (default 120)
// A project, its pages (some with no title) and their attachments (some pages with several, one with
// none) are made inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalDefinition;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}

config(['cache.default' => 'array']);
\Auth::guard('admin')->login(LoginUser::where('base_user_id', 1)->first());
$count = max(5, intval(getenv('PM_PAGES') ?: 120));
$def = PortalDefinition::config();
$wk = $def['wiki'];
$wikiTable = CustomTable::getEloquent(strval(array_get($def, 'wiki_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table')));
if (!$wikiTable || !$projectTable) {
    echo "FAIL the wiki or the project table is not there (set up ExmentPM first)\n";
    exit(1);
}
$controller = app(\App\Plugins\ExmentPM\PmPortalController::class);

\DB::beginTransaction();
try {
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'wiki test', 'project_code' => 'WK' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0]);
    $project->save();
    $docModel = getModelName(SystemTableName::DOCUMENT);
    $docs = 0;
    for ($i = 1; $i <= $count; $i++) {
        $page = $wikiTable->getValueModel();
        $page->parent_type = $projectTable->table_name;
        $page->parent_id = $project->id;
        // every 7th page has no title: its label is used
        $page->setValue(array_filter([
            $wk['title'] ?? '' => ($i % 7 === 0) ? null : "page $i",
            $wk['content'] ?? '' => "## $i\ntext",
        ], function ($v, $k) {
            return $k !== '' && $v !== null;
        }, ARRAY_FILTER_USE_BOTH));
        $page->saveQuietly();
        // 0 to 3 attachments a page, the pages' documents mixed in the order of the table
        for ($d = 0; $d < $i % 4; $d++) {
            $doc = new $docModel();
            $doc->parent_type = $wikiTable->table_name;
            $doc->parent_id = $page->id;
            $doc->setValue(['document_name' => "file-$i-$d.txt", 'file_uuid' => md5("wiki-test-$i-$d")]);
            $doc->saveQuietly();
            $docs++;
        }
    }
    echo "     {$count} pages, {$docs} attachments\n";

    $build = function (bool $light) use ($controller, $project) {
        \Illuminate\Support\Facades\Cache::flush();
        return (function ($light, $project) {
            $this->wikiLight = $light;
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $t = hrtime(true);
            $wiki = $this->buildWiki($project, \Exment::user());
            $ms = (hrtime(true) - $t) / 1e6;
            $queries = count(\DB::getQueryLog());
            \DB::disableQueryLog();
            $this->wikiLight = true;
            return [$wiki, $ms, $queries];
        })->call($controller, $light, $project);
    };
    $build(false);
    [$old, $oldMs, $oldQ] = $build(false);
    $build(true);
    [$new, $newMs, $newQ] = $build(true);
    printf("     before %7.1f ms %4d queries   now %7.1f ms %4d queries\n", $oldMs, $oldQ, $newMs, $newQ);

    $a = json_encode($old, JSON_UNESCAPED_UNICODE);
    $b = json_encode($new, JSON_UNESCAPED_UNICODE);
    if ($a !== $b) {
        $n = strspn($a ^ $b, "\0");
        echo '     differs at ' . $n . ":\n     before: " . substr($a, max(0, $n - 80), 200) . "\n     now:    " . substr($b, max(0, $n - 80), 200) . "\n";
    }
    ok($a === $b, 'the wiki is the same (' . strlen($a) . ' bytes)');
    ok(count($new['pages']) === $count, 'with every page', strval(count($new['pages'])));
    $withFiles = array_filter($new['pages'], function ($p) {
        return count($p['files']) > 0;
    });
    ok(count($withFiles) > 0 && count($withFiles) < $count, 'some pages with attachments, some without');
    $untitled = array_filter($new['pages'], function ($p) {
        return strpos($p['title'], 'page ') !== 0;
    });
    ok(count($untitled) > 0, 'the pages with no title show their label');
    ok($newQ < $oldQ, 'fewer queries', "$newQ vs $oldQ");
} finally {
    \DB::rollBack();
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
