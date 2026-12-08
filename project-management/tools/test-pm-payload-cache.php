<?php

// ExmentPM: the data of a project's page kept for a person while nothing changed (PortalPayloadCache).
//
//   php project-management/tools/test-pm-payload-cache.php
//
// Against stand-ins of the cache and the database:
//   - the word that names the data (the ETag) is the same while nothing changed, and another
//     after each thing that changes what the person sees: an issue, the project's row (its
//     members), a share, a role, any record saved, a mark of the person, the day, the language
//   - a person's copy is that person's: another person has another word and gets no copy
//   - the kept text comes back as it was; an empty map stays a map for the view
//   - nothing is kept when switched off, without a person, without a working cache
// and the places that use it (the controller, the page's script).

// The stand-ins carry the names of the real classes, so they are made from text: a tool that
// reads this folder for the plugin's classes must not take them for the real ones.
namespace {
    // what the stand-ins answer with, and what they were asked
    $GLOBALS['t'] = ['cache' => [], 'fails' => false, 'asked' => [], 'today' => '2026-12-08', 'gen' => 5, 'user' => 1,
        'rows' => ['custom_value_authoritables' => '10/10/2026-01-01', 'role_group_user_organizations' => '4/4/x', 'role_group_permissions' => '90/90/y']];
    eval(<<<'STUBS'
namespace Illuminate\Support\Facades {
    class Cache
    {

        public static function get($key, $default = null)
        {
            if ($GLOBALS['t']['fails']) {
                throw new \RuntimeException('no cache');
            }

            return array_key_exists($key, $GLOBALS['t']['cache']) ? $GLOBALS['t']['cache'][$key] : $default;
        }

        public static function put($key, $value, $ttl = null)
        {
            if ($GLOBALS['t']['fails']) {
                throw new \RuntimeException('no cache');
            }
            $GLOBALS['t']['cache'][$key] = $value;

            return true;
        }

        public static function forever($key, $value)
        {
            return static::put($key, $value);
        }

        public static function increment($key)
        {
            if ($GLOBALS['t']['fails']) {
                throw new \RuntimeException('no cache');
            }
            $GLOBALS['t']['cache'][$key] = intval($GLOBALS['t']['cache'][$key] ?? 0) + 1;

            return $GLOBALS['t']['cache'][$key];
        }
    }
    class DB
    {

        public static function connection()
        {
            return new class () {
                public function getDatabaseName()
                {
                    return 'site_db';
                }
            };
        }

        public static function table($name)
        {
            return new class ($name) {
                public $name;

                public function __construct($name)
                {
                    $this->name = $name;
                }

                public function whereIn($column, $values)
                {
                    $GLOBALS['t']['asked'][] = [$this->name, $column, $values];

                    return $this;
                }

                public function selectRaw($sql)
                {
                    return $this;
                }

                public function first()
                {
                    list($n, $id, $at) = explode('/', $GLOBALS['t']['rows'][$this->name]);

                    return (object) ['pm_n' => $n, 'pm_id' => $id, 'pm_at' => $at];
                }
            };
        }
    }
}

namespace App\Plugins\ExmentPM {
    class PortalTime
    {

        public static function today()
        {
            return $GLOBALS['t']['today'];
        }

        public static function differs()
        {
            return false;
        }

        public static function now()
        {
            return new \DateTime();
        }
    }
    class PortalIssueGen
    {

        public static function get($projectId = null)
        {
            return $GLOBALS['t']['gen'];
        }
    }
}

namespace {
    class Exment
    {

        public static function getUserId()
        {
            return $GLOBALS['t']['user'];
        }
    }
}
STUBS
    );
    $GLOBALS['cfg'] = ['seconds' => 60, 'locale' => 'ja'];
    // (the helpers of the framework too: made from text for the same reason)
    eval(<<<'HELPERS'
    function config($key, $default = null)
    {
        return $key === 'exment.pmportal.payload_cache_seconds' ? $GLOBALS['cfg']['seconds'] : $default;
    }
    function app()
    {
        return new class () {
            public function getLocale()
            {
                return $GLOBALS['cfg']['locale'];
            }
        };
    }
    function is_nullorempty($v)
    {
        return $v === null || $v === '';
    }
HELPERS
    );

    require __DIR__ . '/../ExmentPM/PortalPayloadCache.php';

    use App\Plugins\ExmentPM\PortalPayloadCache as C;

    $fail = 0;
    function ok($cond, $label)
    {
        global $fail;
        echo($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
        if (!$cond) {
            $fail++;
        }
    }
    $project = (object) ['id' => 20];
    $other = (object) ['id' => 21];
    $v = function ($p = null, $stamp = '2000/2026-12-08 10:00:00/7/2026-12-01') use ($project) {
        return C::validator($p ?? $project, $stamp, ['pm_issue', 'project']);
    };

    // ---- the word
    $a = $v();
    ok(is_string($a) && strlen($a) === 32, 'a word names the data');
    ok($v() === $a, 'the same while nothing changed');
    ok($GLOBALS['t']['asked'][0] === ['custom_value_authoritables', 'parent_type', ['pm_issue', 'project']], 'the shares of the issues and the projects are looked at');
    $changes = [
        'an issue of the project (its stamp)' => function () use ($v) { return $v(null, '2000/2026-12-08 10:00:05/8/2026-12-01'); },
        'the project\'s own row: its members, its switches (its stamp)' => function () use ($v) { return $v(null, '2000/2026-12-08 10:00:00/7/2026-12-08'); },
        'another project' => function () use ($v, $other) { return $v($other); },
    ];
    foreach ($changes as $name => $fn) {
        ok($fn() !== $a, 'another word after: ' . $name);
    }
    $step = function ($name, $change, $undo = null) use ($v, &$a) {
        $change();
        $b = $v();
        ok($b !== $a, 'another word after: ' . $name);
        if ($undo) {
            $undo();
            ok($v() === $a, '  and the first word again when it is as it was');
        } else {
            $a = $b;
        }
    };
    $step('an issue of another project saved (children, related issues)', function () { $GLOBALS['t']['gen']++; });
    $step('any record of the site saved (a comment, a wiki page, a milestone, a person)', function () { C::anyChanged(); });
    $step('a mark or a setting the person changed through the portal', function () { C::userChanged(); });
    $before = $v();
    C::userChanged(2);
    ok($v() === $before, 'what another person marks is theirs: this person\'s word stays (seen when the copy ends)');
    $step('a share added or taken away', function () { $GLOBALS['t']['rows']['custom_value_authoritables'] = '11/11/2026-12-08'; }, function () { $GLOBALS['t']['rows']['custom_value_authoritables'] = '10/10/2026-01-01'; });
    $step('someone put in or taken out of a role group', function () { $GLOBALS['t']['rows']['role_group_user_organizations'] = '5/5/x'; }, function () { $GLOBALS['t']['rows']['role_group_user_organizations'] = '4/4/x'; });
    $step('what a role group may do', function () { $GLOBALS['t']['rows']['role_group_permissions'] = '91/91/y'; }, function () { $GLOBALS['t']['rows']['role_group_permissions'] = '90/90/y'; });
    $step('the day', function () { $GLOBALS['t']['today'] = '2026-12-09'; }, function () { $GLOBALS['t']['today'] = '2026-12-08'; });
    $step('the language', function () { $GLOBALS['cfg']['locale'] = 'en'; }, function () { $GLOBALS['cfg']['locale'] = 'ja'; });

    // ---- a person's copy
    $json = '{"project":{"id":20,"features":{"wiki":true}},"issues":[[1,"a"],[2,"b"]],"details":{},"users":{"1":{"n":"A"}},"empty_list":[],"can":{"manage":true},"rel_far":{}}';
    C::put($project, $a, $json);
    ok(C::get($project, $a) === $json, 'the kept text comes back as it was');
    ok(C::get($project, md5('other')) === null, 'not under another word (something changed)');
    ok(C::get($other, $a) === null, 'not for another project');
    $GLOBALS['t']['user'] = 2;
    $theirs = $v();
    ok($theirs !== $a, 'another person has another word');
    ok(C::get($project, $a) === null && C::get($project, $theirs) === null, 'and gets no copy of this person\'s, under either word');
    C::put($project, $theirs, '{"me":2}');
    $GLOBALS['t']['user'] = 1;
    ok(C::get($project, $a) === $json, 'their copy does not take this person\'s place');

    // ---- as the view reads it
    $data = C::decode($json);
    ok($data['project']['features']['wiki'] === true && $data['can']['manage'] === true && $data['users']['1']['n'] === 'A', 'maps are arrays for the view');
    ok($data['issues'] === [[1, 'a'], [2, 'b']] && $data['empty_list'] === [], 'lists stay lists');
    ok(is_object($data['details']) && is_object($data['rel_far']) && json_encode($data['details']) === '{}', 'an empty map stays a map (not a list) when it is handed on');
    ok(C::decode('[1,2]') === null && C::decode('broken') === null, 'what is not the data is not used');

    // ---- nothing kept
    $GLOBALS['cfg']['seconds'] = 0;
    ok($v() === null, 'switched off (0 seconds): no word, nothing kept');
    $GLOBALS['cfg']['seconds'] = 60;
    $GLOBALS['t']['user'] = null;
    ok($v() === null, 'nobody signed in: nothing kept');
    $GLOBALS['t']['user'] = 1;
    $GLOBALS['t']['fails'] = true;
    ok($v() === null && C::get($project, $a) === null, 'no working cache: nothing kept, nothing breaks');
    C::put($project, $a, $json);
    C::anyChanged();
    C::userChanged();
    $GLOBALS['t']['fails'] = false;
    ok(true, 'and the writes are quiet');
    $big = '"' . base64_encode(random_bytes(4000000)) . '"';
    C::put($other, $a, $big);
    ok(C::get($other, $a) === null, 'a copy too large is not kept');

    // ---- where it is used
    $dir = __DIR__ . '/../ExmentPM/';
    $ctl = str_replace("\r\n", "\n", file_get_contents($dir . 'PmPortalController.php'));
    $data = substr($ctl, strpos($ctl, 'public function projectData(Request $request, $id)'));
    $data = substr($data, 0, strpos($data, "\n    }\n"));
    ok(strpos($data, "if (\$etag !== null && trim(strval(\$request->header('If-None-Match'))) === '\"' . \$etag . '\"') {") !== false
        && strpos($data, "return response('', 304,") < strpos($data, '$this->wholePayload($project, $fresh)'), 'the data: "not modified" before anything is built');
    ok(strpos($data, "\$fresh = \$request->query('fresh') === '1';") !== false && strpos($data, '$etag = $fresh ? null : $this->payloadValidator($project);') !== false, 'fresh=1 is never "not modified" and never a kept copy');
    ok(strpos($data, "'Cache-Control' => 'private, no-cache'") !== false, 'the answer is the person\'s own, checked each time');
    $whole = substr($ctl, strpos($ctl, 'protected function wholePayload($project, bool $fresh = false): array'));
    $whole = substr($whole, 0, strpos($whole, "\n    }\n"));
    ok(strpos($whole, 'if ($validator !== null && !$fresh) {') !== false && strpos($whole, 'PortalPayloadCache::get($project, $validator)') !== false && strpos($whole, 'PortalPayloadCache::put($project, $validator, $json);') !== false, 'the whole project\'s data: the kept copy, else built and kept');
    $show = substr($ctl, strpos($ctl, 'public function show(Request $request, Content $content, $id = null)'));
    $show = substr($show, 0, strpos($show, 'public function embed('));
    ok(strpos($show, 'list($payload, $payloadJson, $payloadEtag) = $this->wholePayload($project);') !== false && strpos($show, '$this->findProject($id)') < strpos($show, '$this->wholePayload($project)'), 'the page: after the person\'s right to the project is checked, as on every request');
    $light = substr($ctl, strpos($ctl, 'protected function ownLightPage('));
    $light = substr($light, 0, strpos($light, 'protected static function lightScripts('));
    ok(strpos($light, 'wholePayload') === false && strpos($light, 'PortalPayloadCache') === false, 'a light page is built each time');
    $view = file_get_contents($dir . 'resources/views/index.blade.php');
    ok(strpos($view, 'id="pmportal-data" data-etag="{{ $payload_etag ?? \'\' }}">@if(isset($payload_json) && is_string($payload_json)){!! $payload_json !!}@else') !== false, 'the page carries the text as it was made, and its word');
    ok(strpos(file_get_contents($dir . 'PluginEvent.php'), 'PortalPayloadCache::anyChanged();') !== false, 'every save, delete or restore of a record tells');
    $page = file_get_contents($dir . 'PluginPage.php');
    ok(substr_count($page, '$this->noteWrite();') === 3 && strpos($page, "['GET', 'HEAD', 'OPTIONS']") !== false && strpos($page, 'PortalPayloadCache::userChanged();') !== false, 'every request through the portal that is not a reading tells for its person');
    ok(substr_count(file_get_contents($dir . 'Star.php'), 'PortalPayloadCache::userChanged();') === 7, 'so does every mark (read, star, watch, reaction, review)');
    $list = str_replace("\r\n", "\n", file_get_contents($dir . 'resources/js/src/list.js'));
    ok(strpos($list, "headers: conditional ? { 'If-None-Match': '\"' + LIVE.etag + '\"' } : {}") !== false && strpos($list, "if (xhr && xhr.status === 304) { ok = true; return; }") !== false, 'the page sends the word it holds, and keeps its data on "not modified"');
    ok(strpos($list, "if (!conditional && !D.light) { dataUrl += (dataUrl.indexOf('?') < 0 ? '?' : '&') + 'fresh=1'; }") !== false && strpos($list, 'refreshData(false, undefined, true);') !== false
        && substr_count($list, ', undefined, true)') === 1, 'only the reading after the stamp moved is conditional; every other is built afresh');

    echo $fail === 0 ? "all ok\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
