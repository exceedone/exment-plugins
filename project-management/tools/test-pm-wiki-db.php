<?php
// ExmentPM: the wiki of a project page is the same whichever way it is read - the attachments of all the
// pages in one query and a page's label only when it has no title (the default), or one query a page as
// before (PmPortalController::$wikiLight false). And how long each takes.
// The page carries the list of the wiki, not the bodies of its pages: its bytes do not grow when the
// bodies do (PM_LONG pages, default 50, made PM_LONG_BYTES long, default 20,000), and a body is read when
// its page is opened (wikiPage), only for a page of that project.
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
$guard = strval(config('admin.auth.guard') ?: 'admin');
\Illuminate\Support\Facades\Auth::guard($guard)->setUser(LoginUser::where('base_user_id', 1)->first());
\Illuminate\Support\Facades\Auth::shouldUse($guard);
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
    $project->setValue(['name' => 'wiki test', 'project_code' => 'WK' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0, 'use_wiki' => 1]);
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

    // the bodies are not in the page: the same bytes with short and with long bodies
    $noBody = array_filter($new['pages'], function ($p) {
        return array_key_exists('content', $p);
    });
    ok(count($noBody) === 0, 'the page carries no body of a wiki page');
    $wikiBytes = function () use ($build) {
        [$w, , $q] = $build(true);
        $json = json_encode(array_map(function ($p) {
            unset($p['v'], $p['up']);   // the time of the change
            return $p;
        }, $w['pages']), JSON_UNESCAPED_UNICODE);

        return [strlen($json), $q];
    };
    [$shortBytes, $shortQ] = $wikiBytes();
    $longCount = min($count, max(1, intval(getenv('PM_LONG') ?: 50)));
    $longBytes = max(1000, intval(getenv('PM_LONG_BYTES') ?: 20000));
    $contentKey = strval($wk['content'] ?? '');
    $pageIds = array_map(function ($p) {
        return intval($p['id']);
    }, $new['pages']);
    $longText = '';
    if ($contentKey !== '') {
        foreach (array_slice($pageIds, 0, $longCount) as $n => $pid) {
            $page = $wikiTable->getValueModel()->newQueryWithoutScopes()->find($pid);
            $longText = "## long page $n\n" . str_repeat("A long line of the wiki page $n, with words. ", intdiv($longBytes, 44) + 1);
            $page->setValue($contentKey, $longText);
            $page->saveQuietly();
        }
    }
    [$longPageBytes, $longQ] = $wikiBytes();
    echo "     the wiki in the page: {$shortBytes} bytes with short bodies, {$longPageBytes} bytes with {$longCount} bodies of " . intdiv($longBytes, 1000) . " KB ({$shortQ} / {$longQ} queries)\n";
    ok($longPageBytes === $shortBytes, 'the page does not grow with the bodies of the wiki', "$shortBytes -> $longPageBytes");
    ok($longQ === $shortQ, 'nor its queries', "$shortQ -> $longQ");
    $before = config('exment.pmportal.wiki_bodies');
    config(['exment.pmportal.wiki_bodies' => true]);
    [$withBodies] = $build(true);
    config(['exment.pmportal.wiki_bodies' => $before]);
    ok($contentKey === '' || strlen(json_encode($withBodies, JSON_UNESCAPED_UNICODE)) > $longCount * $longBytes, 'exment.pmportal.wiki_bodies puts the bodies back');

    // a page's body when it is opened; a page of another project is not found from this one
    $open = function ($projectId, $pageId) use ($controller) {
        try {
            $res = $controller->wikiPage(request(), strval($projectId), strval($pageId));

            return [200, json_decode(strval($res->getContent()), true)];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return [$e->getStatusCode(), null];
        }
    };
    if ($contentKey !== '') {
        [$status, $body] = $open($project->id, $pageIds[0]);
        ok($status === 200 && ($body['ok'] ?? false) && strpos(strval($body['content'] ?? ''), '## long page 0') === 0, 'a page\'s body is read when it is opened', $status . ' ' . substr(json_encode($body), 0, 120));
        ok(isset($body['v']) && $body['v'] !== '', 'with the version of the page');
    }
    $other = $projectTable->getValueModel();
    $other->setValue(['name' => 'wiki test 2', 'project_code' => 'WK' . strtoupper(substr(md5(microtime() . '2'), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0, 'use_wiki' => 1]);
    $other->save();
    [$status] = $open($other->id, $pageIds[0]);
    ok($status === 404, 'a page of another project is not found', strval($status));
    // the wiki switched off for the project (a new project starts without it): its pages are not read
    $project->setValue('use_wiki', 0);
    $project->save();
    [$status] = $open($project->id, $pageIds[0]);
    ok($status === 404, 'nor a page of a project whose wiki is off', strval($status));
    [$status] = $open($project->id, 'x1');
    ok($status === 404, 'nor a page that is no number', strval($status));
} catch (\Throwable $e) {
    // an error is a failed check (the console would print it and end with 0)
    ok(false, 'the check ran to its end', get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
} finally {
    \DB::rollBack();
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
