<?php

// ExmentPM: the data of a project's page kept for a person while nothing changed (PortalPayloadCache).
//
//   php project-management/tools/test-pm-payload-cache.php
//
// Against stand-ins of the cache and the database:
//   - what the copy depends on has names; it is used while none of them moved, and says which
//     moved when it is not (for the Server-Timing header: pm-cache)
//   - a save moves the number of the project it belongs to - a comment on one of its issues, a
//     milestone or wiki page of it, a relation that touches it, an issue elsewhere put under one
//     of its issues - and not the numbers of the other projects; people and rows of no one
//     project move numbers of their own; a table the page does not show moves nothing
//   - a mark of a person moves that person's number of that project only
//   - a copy that shows issues of other projects is not used once one of those projects moved
//   - a person's copy is that person's; an empty map stays a map; nothing is kept when switched
//     off, without a person, without a working store, or too large
// and the places that use it (the controller, the page's script).

// The stand-ins carry the names of the real classes and helpers, so they are made from text: a
// tool that reads this folder for the plugin's classes must not take them for the real ones.
namespace {
    // what the stand-ins answer with, and what they were asked
    $GLOBALS['t'] = [
        'cache' => [], 'fails' => false, 'today' => '2026-12-08', 'user' => 1, 'seconds' => 60, 'locale' => 'ja', 'saves' => [],
        'rows' => ['custom_value_authoritables' => '10/10/2026-01-01', 'role_group_user_organizations' => '4/4/x', 'role_group_permissions' => '90/90/y',
            'custom_columns' => '120/862/2026-12-01'],
        // the settings of the site (name => value) and the plugins (id => version, on, written, options)
        'systems' => ['features' => '{"a":1}', 'system_admin_users' => '[1]', 'db_maintenance_log' => '[]', 'admin_notices_sent' => '[]'],
        'plugins' => [33 => ['1.13.2', 1, '2026-12-04', '{"set":1}'], 37 => ['1.3.3', 1, '2026-12-08 22:40:22', '{"state":{"batch_at":"22:40"}}']],
        'asked' => [],
        // issue id => its project; comment id => its issue
        'issues' => [101 => 20, 102 => 20, 201 => 21, 202 => 21], 'comments' => [501 => 101, 502 => 201],
        // pm_portal_attributes: whether the table is there, and its rows (project_id => [rows, deleted, newest id, newest change])
        'attrs_table' => true, 'attrs' => [0 => [2, 0, 7, '2026-12-10 15:00:00'], 20 => [1, 0, 5, '2026-12-01 09:00:00'], 21 => [3, 1, 9, '2026-12-02 09:00:00']],
    ];
    eval(<<<'STUBS'
namespace Illuminate\Support\Facades {
    class Cache
    {
        public static function get($key, $default = null)
        {
            if ($GLOBALS['t']['fails']) {
                throw new \RuntimeException('no cache');
            }

            $GLOBALS['t']['reads'] = ($GLOBALS['t']['reads'] ?? 0) + 1;

            return array_key_exists($key, $GLOBALS['t']['cache']) ? $GLOBALS['t']['cache'][$key] : $default;
        }

        public static function many(array $keys)
        {
            if ($GLOBALS['t']['fails']) {
                throw new \RuntimeException('no cache');
            }
            $GLOBALS['t']['reads'] = ($GLOBALS['t']['reads'] ?? 0) + 1;
            $out = [];
            foreach ($keys as $key) {
                $out[$key] = $GLOBALS['t']['cache'][$key] ?? null;
            }

            return $out;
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
                public $id;

                public function __construct($name)
                {
                    $this->name = $name;
                }

                public $in = null;

                public function whereIn($column, $values)
                {
                    $this->in = $values;
                    $GLOBALS['t']['asked'][] = [$this->name, $column, $values];

                    return $this;
                }

                public function where($column, $value)
                {
                    $this->id = $value;

                    return $this;
                }

                public function orderBy($column)
                {
                    return $this;
                }

                public function get($columns = null)
                {
                    $out = [];
                    if ($this->name === 'systems') {
                        foreach ($GLOBALS['t']['systems'] as $name => $value) {
                            if (in_array($name, (array) $this->in, true)) {
                                $out[] = (object) ['system_name' => $name, 'system_value' => $value];
                            }
                        }
                    }
                    if ($this->name === 'plugins') {
                        foreach ($GLOBALS['t']['plugins'] as $id => $row) {
                            $out[] = (object) ['id' => $id, 'version' => $row[0], 'active_flg' => $row[1]];
                        }
                    }

                    return $out;
                }

                public function selectRaw($sql)
                {
                    return $this;
                }

                public function value($column)
                {
                    return $GLOBALS['t']['issues'][$this->id] ?? null;
                }

                public function first($columns = null)
                {
                    if ($this->name === 'db_comment') {
                        $issue = $GLOBALS['t']['comments'][$this->id] ?? null;

                        return $issue === null ? null : (object) ['parent_type' => 'pm_issue', 'parent_id' => $issue];
                    }
                    if ($this->name === 'plugins') {
                        $row = $GLOBALS['t']['plugins'][$this->id] ?? null;

                        return $row === null ? null : (object) ['options' => $row[3], 'custom_options' => null];
                    }
                    if ($this->name === 'pm_portal_attributes') {
                        $n = 0; $d = 0; $id = 0; $at = '';
                        foreach ((array) $this->in as $pid) {
                            $r = $GLOBALS['t']['attrs'][$pid] ?? [0, 0, 0, ''];
                            $n += $r[0]; $d += $r[1]; $id = max($id, $r[2]); $at = max($at, $r[3]);
                        }

                        return (object) ['pm_n' => $n, 'pm_d' => $d, 'pm_id' => $id, 'pm_at' => $at];
                    }
                    list($n, $id, $at) = explode('/', $GLOBALS['t']['rows'][$this->name]);

                    return (object) ['pm_n' => $n, 'pm_id' => $id, 'pm_at' => $at];
                }
            };
        }
    }
}

namespace Exceedone\Exment\Enums {
    class SystemTableName
    {
        const USER = 'user';
        const ORGANIZATION = 'organization';
        const COMMENT = 'comment';
    }
}

namespace Exceedone\Exment\Model {
    class CustomTable
    {
        public $table_name;

        public $id;

        public static function getEloquent($name)
        {
            $t = new static();
            $t->table_name = $name;
            $t->id = ['pm_issue' => 44, 'project' => 42][$name] ?? 99;

            return $t;
        }
    }
    class CustomValue
    {
        public $custom_table;
        public $parent_type;
        public $parent_id;
        public $value = [];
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
    class PortalAttributes
    {
        const TABLE = 'pm_portal_attributes';
        const SHARED = 0;

        public static function exists()
        {
            return $GLOBALS['t']['attrs_table'];
        }
    }
    class PortalIssueGen
    {
        public static function get($projectId = null)
        {
            return intval($GLOBALS['t']['saves'][$projectId ?? 'all'] ?? 0);
        }

        const RIGHTS = 'rights';
        const SCHEMA = 'schema';
        const PORTAL = 'portal';

        // the numbers of the store, as the real one reads them (one read), 0 for one not there
        public static function values(array $keys)
        {
            return \Illuminate\Support\Facades\Cache::many($keys);
        }

        public static function bumpKey($key)
        {
            \Illuminate\Support\Facades\Cache::increment($key);
        }

        public static function named($name)
        {
            return intval($GLOBALS['t']['named'][$name] ?? 0);
        }

        public static function many(array $projectIds)
        {
            $GLOBALS['t']['gen_many'] = ($GLOBALS['t']['gen_many'] ?? 0) + 1;
            $out = [];
            foreach ($projectIds as $id) {
                $out[intval($id)] = static::get(intval($id));
            }

            return $out;
        }
    }
    class PortalDefinition
    {
        public static function config()
        {
            return ['issue_table' => 'pm_issue', 'project_table' => 'project', 'wiki_table' => 'pm_wiki', 'related_table' => 'pm_related_issue',
                'issue' => ['parent' => 'parent_issue'], 'related_row' => ['from' => 'from_issue', 'to' => 'to_issue']];
        }

        public static function plugin()
        {
            return (object) ['id' => 33];
        }

        public static function tableRoles()
        {
            return ['status_table' => 'pm_status', 'milestone_table' => 'pm_milestone', 'issue_table' => 'pm_issue'];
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
    function config($key, $default = null)
    {
        if ($key === 'exment.pmportal.embed_details') {
            return $GLOBALS['t']['embed'] ?? $default;
        }

        return $key === 'exment.pmportal.payload_cache_seconds' ? $GLOBALS['t']['seconds'] : $default;
    }
    function app()
    {
        return new class () {
            public function getLocale()
            {
                return $GLOBALS['t']['locale'];
            }
        };
    }
    function is_nullorempty($v)
    {
        return $v === null || $v === '';
    }
    function array_get($array, $key, $default = null)
    {
        foreach (explode('.', strval($key)) as $part) {
            if (!is_array($array) || !array_key_exists($part, $array)) {
                return $default;
            }
            $array = $array[$part];
        }

        return $array;
    }
    function getDBTableName($table)
    {
        return 'db_' . $table->table_name;
    }
    $GLOBALS['t']['record'] = function ($table, $parentType, $parentId, array $value) {
        $m = new \Exceedone\Exment\Model\CustomValue();
        $m->custom_table = \Exceedone\Exment\Model\CustomTable::getEloquent($table);
        $m->parent_type = $parentType;
        $m->parent_id = $parentId;
        $m->value = $value;

        return $m;
    };
}
STUBS
    );

    require __DIR__ . '/../ExmentPM/AssetVersion.php';
    require __DIR__ . '/../ExmentPM/PortalPayloadCache.php';

    $fail = 0;
    $check = function ($cond, $label) use (&$fail) {
        echo($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
        if (!$cond) {
            $fail++;
        }
    };
    $cache = 'App\\Plugins\\ExmentPM\\PortalPayloadCache';
    $project = (object) ['id' => 20];
    $other = (object) ['id' => 21];
    $stamp = '2000/2026-12-08 10:00:00/7/2026-12-01';
    $parts = function ($p = null, $s = null) use ($cache, $project, $stamp) {
        return $cache::parts($p ?? $project, $s ?? $stamp, ['pm_issue', 'project']);
    };
    $json = '{"project":{"id":20,"features":{"wiki":true}},"issues":[[1,"a"],[2,"b"]],"details":{},"users":{"1":{"n":"A"}},"empty_list":[],"can":{"manage":true},"rel_far":{}}';
    // a record as the listener hands it over
    $record = function ($table, $parentType = null, $parentId = null, array $value = []) {
        return call_user_func($GLOBALS['t']['record'], $table, $parentType, $parentId, $value);
    };
    // the copy of project 20 and of project 21 are kept; what a change leaves of them
    $keep = function () use ($cache, $parts, $project, $other, $json) {
        $cache::put($project, $parts(), $json);
        $cache::put($other, $parts($other), $json);
    };
    $state = function () use ($cache, $parts, $project, $other) {
        $a = $cache::get($project, $parts()) !== null ? 'hit' : $cache::$why;
        $b = $cache::get($other, $parts($other)) !== null ? 'hit' : $cache::$why;

        return [$a, $b];
    };

    // ---- the parts and the copy
    $p = $parts();
    $check(is_array($p) && $p['user'] === '1' && $p['project'] === '20' && $p['stamp'] === $stamp && $p['shares'] === '10/10/2026-01-01', 'what the copy depends on has names');
    $check(strlen($cache::word($p)) === 32 && $cache::word($parts()) === $cache::word($p), 'and one word (the ETag), the same while nothing moved');
    $check($cache::get($project, $p) === null && $cache::$why === 'no-copy', 'nothing kept yet: no-copy');
    $keep();
    $check($cache::get($project, $parts()) === $json && $cache::$why === 'hit', 'kept: the text comes back as it was (hit)');
    $check($cache::get($project, $parts(null, '2001/2026-12-08 10:00:05/8/2026-12-01')) === null && $cache::$why === 'key-changed:stamp', 'an issue of the project or its own row moved: key-changed:stamp');

    // ---- the custom attributes: rows written by SQL, past the settings' save (no number moves)
    $check($p['attributes'] === '3/0/7/2026-12-10 15:00:00', 'the attributes of the project and the shared ones (project_id 0) are a part', $p['attributes']);
    $check(in_array(['pm_portal_attributes', 'project_id', [0, 20]], $GLOBALS['t']['asked'], true), 'read for the shared ones and the ones of this project only');
    $GLOBALS['t']['attrs'][0] = [3, 0, 12, '2026-12-10 15:00:00'];
    $check($state() === ['key-changed:attributes', 'key-changed:attributes'], 'a shared attribute added by SQL (INSERT, updated_at as it was): the copy of every project is not used');
    $keep();
    $GLOBALS['t']['attrs'][20] = [1, 1, 5, '2026-12-01 09:00:00'];
    $check($state() === ['key-changed:attributes', 'hit'], 'an attribute of the project marked deleted by SQL without updated_at: the copy of that project only');
    $keep();
    $GLOBALS['t']['attrs'][21] = [3, 1, 9, '2026-12-10 16:00:00'];
    $check($state() === ['hit', 'key-changed:attributes'], 'an attribute of the other project changed (updated_at): the copy of the other project only');
    $keep();
    $GLOBALS['t']['attrs_table'] = false;
    $check($parts()['attributes'] === '', 'no attributes table (a site before them): an empty part, nothing breaks');
    $GLOBALS['t']['attrs_table'] = true;
    $plugin = $cache::version();
    $check(preg_match('/\A[0-9a-f]{32}:[0-9a-f]{12}\z/', $plugin) === 1, 'the plugin part: config.json and the content of the code', $plugin);
    $code = array_merge(glob(__DIR__ . '/../ExmentPM/*.php'), glob(__DIR__ . '/../ExmentPM/resources/lang/*/*.php'));
    $check(substr($plugin, 33) === \App\Plugins\ExmentPM\AssetVersion::ofFiles($code), 'the hash of the code is the one of its PHP files and its words');

    // ---- a save moves the number of the project it belongs to
    $saves = [
        'a comment on an issue of the project' => [$record('comment', 'pm_issue', 101), ['key-changed:records', 'hit']],
        'a comment on an issue of the other project' => [$record('comment', 'pm_issue', 201), ['hit', 'key-changed:records']],
        'a milestone under the project' => [$record('pm_milestone', 'project', 20), ['key-changed:records', 'hit']],
        'a wiki page that names the other project in its column' => [$record('pm_wiki', null, null, ['project' => '21']), ['hit', 'key-changed:records']],
        'a relation between an issue of each' => [$record('pm_related_issue', null, null, ['from_issue' => '101', 'to_issue' => '201']), ['key-changed:records', 'key-changed:records']],
        'an issue of the other project put under an issue of this one' => [$record('pm_issue', 'project', 21, ['parent_issue' => '102']), ['key-changed:records', 'hit']],
        'an issue under an issue of its own project (the stamp tells of it)' => [$record('pm_issue', 'project', 20, ['parent_issue' => '102']), ['hit', 'hit']],
        'the project\'s own row (the stamp tells of it)' => [$record('project'), ['hit', 'hit']],
        'a state that belongs to no one project' => [$record('pm_status'), ['key-changed:masters', 'key-changed:masters']],
        'a person' => [$record('user'), ['key-changed:people', 'key-changed:people']],
        'a team' => [$record('organization'), ['key-changed:people', 'key-changed:people']],
        'a record of a table the page does not show (another app, a log)' => [$record('sales_deal', 'project', 20), ['hit', 'hit']],
        'a comment on a record of another table' => [$record('comment', 'sales_deal', 7), ['hit', 'hit']],
    ];
    foreach ($saves as $name => list($model, $expect)) {
        $keep();
        $cache::recordChanged($model);
        $got = $state();
        $check($got === $expect, 'saved: ' . $name . ' -> this project ' . $expect[0] . ', the other ' . $expect[1] . ($got === $expect ? '' : ' (got ' . implode(' / ', $got) . ')'));
    }

    // ---- a mark of the person: that person's number of that project
    $marks = [
        'a first reading of an issue of the project' => [['pm_issue', 101], ['key-changed:marks', 'hit']],
        'a star on an issue of the other project' => [['pm_issue', 202], ['hit', 'key-changed:marks']],
        'a reaction on a comment of the project' => [['comment', 501], ['key-changed:marks', 'hit']],
        'the other project as a favourite' => [['project', 21], ['hit', 'key-changed:marks']],
        'a mark on something of no project' => [['pm_wiki', 9], ['key-changed:mine', 'key-changed:mine']],
        'an issue of the project already read, read again (only the reader\'s own view)' => [['pm_issue', 101, false], ['key-changed:mine-here', 'hit']],
    ];
    foreach ($marks as $name => list($args, $expect)) {
        $keep();
        $cache::markChanged($args[0], $args[1], $args[2] ?? true);
        $got = $state();
        $check($got === $expect, 'marked: ' . $name . ' -> ' . implode(' / ', $expect) . ($got === $expect ? '' : ' (got ' . implode(' / ', $got) . ')'));
    }
    // ---- another person's marks and changes of the project are seen at once; their own view is theirs
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::markChanged('pm_issue', 101);
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['key-changed:marks', 'hit'], 'another person\'s star, watch, reaction or first reading in the project: this person\'s copy of it is not used');
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::markChanged('pm_issue', 101, false);
    $cache::userChanged(20);
    $cache::userChanged();
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['hit', 'hit'], 'another person reading an issue again, or what is theirs alone: this person\'s copies stay');
    // ---- a reading is the reader's own: another person's kept copy stays (the list shows no readers)
    $keep();
    $GLOBALS['t']['user'] = 2;
    $keep();
    $cache::readChanged('pm_issue', 101, 2, true);
    $check($state() === ['key-changed:mine-here', 'hit'], 'a first reading: the reader\'s own copy of that project is not used (their "unread" marks)');
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['hit', 'hit'], 'a first reading by another person: this person\'s copy stays (hit)');
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::readChanged('pm_issue', 101, 2, false);
    $cache::readChanged('pm_issue', 202, 2);
    $cache::readChanged('comment', 501, 2);
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['hit', 'hit'], 'reading again, "mark all read", marking unread by another person: this person\'s copies stay');
    $keep();
    $cache::readChanged('pm_issue', 101, 1, true);
    $check($state() === ['key-changed:mine-here', 'hit'], 'the reader\'s number is the one named (not only the signed-in person\'s)');
    $keep();
    $cache::readChanged('pm_wiki', 9, 1, true);
    $check($state() === ['key-changed:mine', 'key-changed:mine'], 'a reading of something of no project: the reader\'s own number of no project');
    // the screens of issues come with the page (embed_details): who has read is on everybody's page
    $GLOBALS['t']['embed'] = 10;
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::readChanged('pm_issue', 101, 2, true);
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['key-changed:marks', 'hit'], 'with embed_details: a first reading by another person ends this person\'s copy, as before');
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::readChanged('pm_issue', 101, 2, false);
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['hit', 'hit'], 'with embed_details: reading again (who has read is the same) still leaves it');
    unset($GLOBALS['t']['embed']);
    // a comment after a reading: everybody's copy, as always
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::readChanged('pm_issue', 101, 2, true);
    $cache::recordChanged($record('comment', 'pm_issue', 101));
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['key-changed:records', 'hit'], 'a comment by the reader after it: this person\'s copy is not used');
    // (the other person's copies are not left for the tests below)
    $GLOBALS['t']['cache'] = [];
    $keep();
    $GLOBALS['t']['user'] = 2;
    $cache::projectChanged(20);
    $GLOBALS['t']['user'] = 1;
    $check($state() === ['key-changed:changes', 'hit'], 'a setting of the project changed through the portal by anybody: that project, for everybody');
    $keep();
    $cache::portalChanged();
    $check($state() === ['key-changed:masters', 'key-changed:masters'], 'a setting of the portal as a whole: every project');

    // ---- a write through the portal's API: the project of what was written
    $api = [
        'an issue saved by its id' => ['lightapi/data/pm_issue/101', [], ['key-changed:changes', 'hit']],
        'an issue of the other project saved' => ['lightapi/data/pm_issue/202', [], ['hit', 'key-changed:changes']],
        'an issue made under the other project' => ['lightapi/data/pm_issue', ['parent_id' => '21'], ['hit', 'key-changed:changes']],
        'the project\'s own row' => ['lightapi/data/project/20', [], ['key-changed:changes', 'hit']],
        'a comment by its id' => ['lightapi/data/comment/502', [], ['hit', 'key-changed:changes']],
        'a comment made on an issue' => ['lightapi/data/comment', ['parent_type' => 'pm_issue', 'parent_id' => '101'], ['key-changed:changes', 'hit']],
        'a wiki page made under the project' => ['lightapi/data/pm_wiki', ['parent_type' => 'project', 'parent_id' => 20], ['key-changed:changes', 'hit']],
        'a call that names the project' => ['lightapi/files/upload', ['project' => '21'], ['hit', 'key-changed:changes']],
        'a write that names no project (only the person\'s own number)' => ['lightapi/data/pm_status/3', [], ['key-changed:mine', 'key-changed:mine']],
    ];
    foreach ($api as $name => list($rest, $input, $expect)) {
        $keep();
        $cache::apiChanged($rest, $input);
        $got = $state();
        $check($got === $expect, 'API: ' . $name . ' -> ' . implode(' / ', $expect) . ($got === $expect ? '' : ' (got ' . implode(' / ', $got) . ')'));
    }

    // ---- shares, roles, the day, the language
    foreach ([
        'shares' => function () { $GLOBALS['t']['rows']['custom_value_authoritables'] = '11/11/2026-12-08'; },
        'roles' => function () { $GLOBALS['t']['rows']['role_group_user_organizations'] = '5/5/x'; },
        'role-rights' => function () { $GLOBALS['t']['rows']['role_group_permissions'] = '91/91/y'; },
        'site-settings' => function () { $GLOBALS['t']['systems']['features'] = '{"a":2}'; },
        'plugins' => function () { $GLOBALS['t']['plugins'][37][0] = '1.3.4'; },
        'columns' => function () { $GLOBALS['t']['rows']['custom_columns'] = '121/863/2026-12-08'; },
        'day' => function () { $GLOBALS['t']['today'] = '2026-12-09'; },
        'locale' => function () { $GLOBALS['t']['locale'] = 'en'; },
    ] as $name => $change) {
        $keep();
        $change();
        $check($state() === ['key-changed:' . $name, 'key-changed:' . $name], 'moved: ' . $name);
    }

    // ---- the plugins, the site, the columns: what a page depends on, not when a row was written
    $still = function ($name, $change) use ($keep, $state, $check) {
        $keep();
        $change();
        $check($state() === ['hit', 'hit'], 'does not move the copies: ' . $name);
    };
    $still('another plugin writes its own notes into its row (its time, its options)', function () {
        $GLOBALS['t']['plugins'][37][2] = '2026-12-08 22:45:22';
        $GLOBALS['t']['plugins'][37][3] = '{"state":{"batch_at":"22:45"}}';
    });
    $still('this plugin\'s row is written again with the same settings', function () { $GLOBALS['t']['plugins'][33][2] = '2026-12-09'; });
    $still('the site writes a row of its own (the log of its maintenance, the notices it sent)', function () {
        $GLOBALS['t']['systems']['db_maintenance_log'] = '[{"at":"22:45"}]';
        $GLOBALS['t']['systems']['admin_notices_sent'] = '["x"]';
    });
    foreach ([
        'another plugin switched off' => function () { $GLOBALS['t']['plugins'][37][1] = 0; },
        'a plugin installed' => function () { $GLOBALS['t']['plugins'][40] = ['0.1.0', 1, '2026-12-09', null]; },
        'this plugin\'s own settings' => function () { $GLOBALS['t']['plugins'][33][3] = '{"set":2}'; },
    ] as $name => $change) {
        $keep();
        $change();
        $check($state() === ['key-changed:plugins', 'key-changed:plugins'], 'moved: plugins - ' . $name);
    }
    $keep();
    $GLOBALS['t']['systems']['system_admin_users'] = '[1,2]';
    $check($state() === ['key-changed:site-settings', 'key-changed:site-settings'], 'moved: site-settings - who the administrators are');
    $GLOBALS['t']['asked'] = [];
    $parts();
    $check(in_array(['custom_columns', 'custom_table_id', [44, 42]], $GLOBALS['t']['asked'], true), 'the columns looked at are those of the issues\' and the projects\' tables');

    // ---- a share or a member deleted for good takes the count and the newest row back: the numbers that
    // only grow beside them (who may see what, the columns) end every copy
    $keep();
    $GLOBALS['t']['named']['rights'] = 1;
    $check($state() === ['key-changed:rights-gen', 'key-changed:rights-gen'], 'who may see what changed (a number that only grows): the copy of every project is not used');
    $keep();
    $GLOBALS['t']['named']['schema'] = 1;
    $check($state() === ['key-changed:schema-gen', 'key-changed:schema-gen'], 'a column changed: the copy of every project is not used');

    // ---- issues of other projects in the copy
    $cache::put($project, $parts(), $json, [21, 21, 20, 0]);
    $check($cache::get($project, $parts()) === $json, 'a copy that shows issues of another project is used while that project\'s issues stand');
    $GLOBALS['t']['saves'][21] = 1;
    $check($cache::get($project, $parts()) === null && $cache::$why === 'key-changed:other-project', 'and not once one of them was saved: key-changed:other-project');
    $GLOBALS['t']['saves'][22] = 5;
    $cache::put($project, $parts(), $json, [21]);
    $check($cache::get($project, $parts()) === $json, 'a project the copy shows nothing of does not matter');
    // the numbers of the other projects: read together, once for put() and once for get()
    $GLOBALS['t']['gen_many'] = 0;
    $cache::put($project, $parts(), $json, [21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31]);
    $check($GLOBALS['t']['gen_many'] === 1, 'put(): the numbers of eleven other projects in one read', $GLOBALS['t']['gen_many']);
    $GLOBALS['t']['gen_many'] = 0;
    $check($cache::get($project, $parts()) === $json && $GLOBALS['t']['gen_many'] === 1, 'get(): and in one read again', $GLOBALS['t']['gen_many']);
    $GLOBALS['t']['saves'][31] = 2;
    $check($cache::get($project, $parts()) === null && $cache::$why === 'key-changed:other-project', 'the last of them saved: key-changed:other-project');
    // the seven numbers of the parts: one read of the store, not seven
    $GLOBALS['t']['reads'] = 0;
    $cache::parts($project, $stamp, ['pm_issue', 'project']);
    $check($GLOBALS['t']['reads'] === 1, 'parts(): the seven numbers in one read of the store (was 7)', $GLOBALS['t']['reads']);

    // ---- a person's copy
    $keep();
    $GLOBALS['t']['user'] = 2;
    $theirs = $parts();
    $check($cache::word($theirs) !== $cache::word($p) && $cache::get($project, $theirs) === null && $cache::$why === 'no-copy', 'another person: another word, and no copy of this person\'s');
    $cache::put($project, $theirs, '{"me":2}');
    $GLOBALS['t']['user'] = 1;
    $check($cache::get($project, $parts()) === $json, 'their copy does not take this person\'s place');

    // ---- as the view reads it
    $data = $cache::decode($json);
    $check($data['project']['features']['wiki'] === true && $data['can']['manage'] === true && $data['users']['1']['n'] === 'A', 'maps are arrays for the view');
    $check($data['issues'] === [[1, 'a'], [2, 'b']] && $data['empty_list'] === [], 'lists stay lists');
    $check(is_object($data['details']) && is_object($data['rel_far']) && json_encode($data['details']) === '{}', 'an empty map stays a map (not a list) when it is handed on');
    $check($cache::decode('[1,2]') === null && $cache::decode('broken') === null, 'what is not the data is not used');

    // ---- nothing kept
    $GLOBALS['t']['seconds'] = 0;
    $check($parts() === null && $cache::$why === 'off', 'switched off (0 seconds): off');
    $GLOBALS['t']['seconds'] = 60;
    $GLOBALS['t']['user'] = null;
    $check($parts() === null && $cache::$why === 'no-user', 'nobody signed in: no-user');
    $GLOBALS['t']['user'] = 1;
    $good = $parts();
    $GLOBALS['t']['fails'] = true;
    $check($parts() === null && $cache::$why === 'store-failed', 'no working store: store-failed, nothing breaks');
    $check($cache::get($project, $good) === null && $cache::$why === 'store-failed' && $cache::put($project, $good, $json) === false && $cache::$why === 'store-failed', 'reading and keeping say so too');
    $cache::recordChanged($record('comment', 'pm_issue', 101));
    $cache::markChanged('pm_issue', 101);
    $cache::userChanged();
    $GLOBALS['t']['fails'] = false;
    $check(true, 'and what moves the numbers is quiet');
    $big = '"' . base64_encode(random_bytes(4000000)) . '"';
    $check($cache::put($other, $parts($other), $big) === false && $cache::$why === 'too-large', 'a copy too large is not kept: too-large');

    // ---- where it is used
    $dir = __DIR__ . '/../ExmentPM/';
    $self = str_replace("\r\n", "\n", file_get_contents($dir . 'PortalPayloadCache.php'));
    $check(strpos($self, "rowsStamp('plugins')") === false && strpos($self, "rowsStamp('systems'") === false, 'neither the plugins nor the site\'s settings by their newest row');
    $check(strpos($self, '__DIR__ . \'|\'') === false && strpos($self, 'filemtime') === false, 'neither the key nor the parts hold where the plugin\'s files are or when they were written');
    $ctl = str_replace("\r\n", "\n", file_get_contents($dir . 'PmPortalController.php'));
    $data = substr($ctl, strpos($ctl, 'public function projectData(Request $request, $id)'));
    $data = substr($data, 0, strpos($data, "\n    }\n"));
    $check(strpos($data, "\$asked === '\"' . PortalPayloadCache::word(\$parts) . '\"' && PortalPayloadCache::get(\$project, \$parts) !== null") !== false
        && strpos($data, "return response('', 304,") < strpos($data, '$this->wholePayload($project, $fresh)'), 'the data: "not modified" before anything is built, only while the copy is good');
    $check(strpos($data, "\$fresh = \$request->query('fresh') === '1';") !== false && strpos($data, "if (!\$fresh && \$asked !== '') {") !== false, 'fresh=1 is never "not modified" and never a kept copy');
    $whole = substr($ctl, strpos($ctl, 'protected function wholePayload($project, bool $fresh = false): array'));
    $whole = substr($whole, 0, strpos($whole, "\n    }\n"));
    $check(strpos($whole, 'if ($parts !== null && !$fresh) {') !== false && strpos($whole, 'PortalPayloadCache::get($project, $parts)') !== false
        && strpos($whole, 'PortalPayloadCache::put($project, $parts, $json, $this->payloadOthers)') !== false, 'the whole project\'s data: the kept copy, else built and kept with the other projects it shows');
    $check(strpos($whole, "PortalTiming::note('cache', 'hit');") !== false && strpos($whole, "PortalTiming::note('cache', 'miss:' . \$why);") !== false, 'and the answer says which: pm-cache hit, or miss and why');
    $check(substr_count($ctl, '$this->payloadOthers[] = intval(') === 3, 'the children, the parents and the related issues of other projects are noted while the data is built');
    $timing = file_get_contents($dir . 'PortalTiming.php');
    $check(strpos($timing, "sprintf('pm-%s;desc=\"%s\"'") !== false, 'a note is an entry of the Server-Timing header');
    $show = substr($ctl, strpos($ctl, 'public function show(Request $request, Content $content, $id = null)'));
    $show = substr($show, 0, strpos($show, 'public function embed('));
    $check(strpos($show, 'list($payload, $payloadJson, $payloadEtag) = $this->wholePayload($project);') !== false && strpos($show, '$this->findProject($id)') < strpos($show, '$this->wholePayload($project)'), 'the page: after the person\'s right to the project is checked, as on every request');
    $light = substr($ctl, strpos($ctl, 'protected function ownLightPage('));
    $light = substr($light, 0, strpos($light, 'protected static function lightScripts('));
    $check(strpos($light, 'wholePayload') === false && strpos($light, 'PortalPayloadCache') === false, 'a light page is built each time');
    $view = file_get_contents($dir . 'resources/views/index.blade.php');
    $check(strpos($view, 'id="pmportal-data" data-etag="{{ $payload_etag ?? \'\' }}">@if(isset($payload_json) && is_string($payload_json)){!! $payload_json !!}@else') !== false, 'the page carries the text as it was made, and its word');
    $event = file_get_contents($dir . 'PluginEvent.php');
    $check(strpos($event, 'PortalPayloadCache::recordChanged($model);') !== false && strpos($event, 'anyChanged') === false, 'every save, delete or restore of a record is sorted by what it belongs to');
    $page = str_replace("\r\n", "\n", file_get_contents($dir . 'PluginPage.php'));
    $note = substr($page, strpos($page, 'protected function noteWrite(): void'));
    $note = substr($note, 0, strpos($note, "\n    }\n"));
    $check(substr_count($page, '$this->noteWrite();') === 3 && strpos($note, "['GET', 'HEAD', 'OPTIONS']") !== false && strpos($note, 'PortalPayloadCache::projectChanged(intval($m[1]));') !== false
        && strpos($note, 'PortalPayloadCache::apiChanged($rest, (array) $request->all());') !== false && strpos($note, 'PortalPayloadCache::portalChanged();') !== false, 'a request that is not a reading tells: for the project in its address, the project of what the API wrote, or the portal');
    $check(strpos($note, '(issue/\\d+/read|reads|read-all|star)') !== false, 'a mark is told of where it is written, not by its address');
    $star = file_get_contents($dir . 'Star.php');
    $check(substr_count($star, 'PortalPayloadCache::markChanged($target_type, ') === 5 && strpos($star, 'PortalPayloadCache::userChanged(') === false, 'so does every mark, for the project of what was marked');
    $check(strpos($star, 'PortalPayloadCache::readChanged($target_type, $target_id, $user_id, $wasRead !== $read);') !== false
        && strpos($star, 'PortalPayloadCache::readChanged($target_type, !empty($target_ids) ? reset($target_ids) : null, $user_id);') !== false
        && substr_count($star, 'PortalPayloadCache::readChanged(') === 2, 'a reading (one, or many) tells the reader\'s own number, everybody\'s only when the page shows who has read');
    $check($cache::SECONDS === 600 && strpos($self, 'static::seconds())') !== false && substr_count($self, 'Cache::put(static::key($project)') === 1, 'a copy is kept ten minutes from when it was built - not longer for being used');
    $check(strpos($whole, "'\"now\":\"' . \$now . '\"'") !== false, 'the time "as of" of a copy that is used is now');
    $list = str_replace("\r\n", "\n", file_get_contents($dir . 'resources/js/src/list.js'));
    $check(strpos($list, "headers: conditional ? { 'If-None-Match': '\"' + LIVE.etag + '\"' } : {}") !== false && strpos($list, 'if (xhr && xhr.status === 304) { ok = true; return; }') !== false, 'the page sends the word it holds, and keeps its data on "not modified"');
    $check(strpos($list, "if (!conditional && !D.light) { dataUrl += (dataUrl.indexOf('?') < 0 ? '?' : '&') + 'fresh=1'; }") !== false && strpos($list, 'refreshData(false, undefined, true);') !== false
        && substr_count($list, ', undefined, true)') === 1, 'only the reading after the stamp moved is conditional; every other is built afresh');
    $panel = str_replace("\r\n", "\n", file_get_contents($dir . 'resources/js/src/panel.js'));
    $check(preg_match('/ppQueue\(function \(\) \{\s+if \(!alive\(\)\) \{ return null; \}\s+return new Promise\(function \(resolve\) \{ refreshData\(true, function \(\) \{ resolve\(\); \}\); \}\);\s+\}, true\)/', $panel) === 1, 'after a save in the panel the page under it reads its data in the background line');

    echo $fail === 0 ? "all ok\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
