<?php

// ExmentPM: the number of saves of a project's issues (PortalIssueGen), read once a request.
//
//   php project-management/tools/test-pm-issue-gen.php
//
// Against a stand-in of Laravel's cache (an array store that counts its reads and misses):
//   - a number never raised is put in the store at its first reading (0), so the next request
//     finds it instead of missing it again on every request
//   - the numbers of several projects are read in one round trip (many), and a number read once
//     in a request is not read again in it
//   - a save in this request is seen by the readings after it; a new request reads again; a
//     command or a worker reads each time
//   - a number raised in between is not put back to 0; without a working store: 0, nothing kept

namespace {
    $GLOBALS['g'] = ['cache' => [], 'fails' => false, 'trips' => 0, 'reads' => 0, 'misses' => 0, 'writes' => 0,
        'console' => false, 'request' => new \stdClass(), 'raceKey' => null];
    eval(<<<'STUBS'
namespace Illuminate\Support\Facades {
    class Cache
    {
        protected static function one($key)
        {
            $GLOBALS['g']['reads']++;
            if (!array_key_exists($key, $GLOBALS['g']['cache'])) {
                $GLOBALS['g']['misses']++;

                return null;
            }

            return $GLOBALS['g']['cache'][$key];
        }

        protected static function check()
        {
            if ($GLOBALS['g']['fails']) {
                throw new \RuntimeException('no cache');
            }
        }

        public static function get($key, $default = null)
        {
            static::check();
            $GLOBALS['g']['trips']++;
            $v = static::one($key);

            return $v ?? $default;
        }

        public static function many(array $keys)
        {
            static::check();
            $GLOBALS['g']['trips']++;
            $out = [];
            foreach ($keys as $key) {
                $out[$key] = static::one($key);
            }

            return $out;
        }

        public static function add($key, $value, $ttl = null)
        {
            static::check();
            $GLOBALS['g']['trips']++;
            // another request raised the number between the reading and this
            if ($GLOBALS['g']['raceKey'] === $key) {
                $GLOBALS['g']['cache'][$key] = 1;
                $GLOBALS['g']['raceKey'] = null;
            }
            if (array_key_exists($key, $GLOBALS['g']['cache'])) {
                return false;
            }
            $GLOBALS['g']['writes']++;
            $GLOBALS['g']['cache'][$key] = $value;
            $GLOBALS['g']['ttl'][$key] = $ttl;

            return true;
        }

        public static function increment($key, $by = 1)
        {
            static::check();
            $GLOBALS['g']['trips']++;
            $GLOBALS['g']['writes']++;
            $GLOBALS['g']['cache'][$key] = intval($GLOBALS['g']['cache'][$key] ?? 0) + $by;

            return $GLOBALS['g']['cache'][$key];
        }

        public static function forever($key, $value)
        {
            static::check();
            $GLOBALS['g']['trips']++;
            $GLOBALS['g']['writes']++;
            $GLOBALS['g']['cache'][$key] = $value;

            return true;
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

                public function getName()
                {
                    return 'main';
                }

                public function transactionLevel()
                {
                    return $GLOBALS['g']['level'] ?? 0;
                }

                // as Laravel: kept for the commit inside a transaction, run at once outside one
                public function afterCommit($callback)
                {
                    if (($GLOBALS['g']['level'] ?? 0) > 0) {
                        $GLOBALS['g']['after'][] = $callback;
                    } else {
                        $callback();
                    }
                }
            };
        }
    }
}

namespace Exceedone\Exment\Model {
    class CustomValue
    {
        public $custom_table;
        public $parent_type = 'project';
        public $parent_id;
        public $original = null;

        public function isDirty($name)
        {
            return $this->original !== null;
        }

        public function wasChanged($name)
        {
            return false;
        }

        public function getOriginal($name)
        {
            return $this->original;
        }
    }
}

namespace App\Plugins\ExmentPM {
    class PortalDefinition
    {
        public static function config()
        {
            return ['issue_table' => 'pm_issue'];
        }
    }
}

namespace {
    function app($abstract = null)
    {
        if ($abstract === 'request') {
            return $GLOBALS['g']['request'];
        }

        return new class () {
            public function runningInConsole()
            {
                return $GLOBALS['g']['console'];
            }
        };
    }
    function array_get($array, $key, $default = null)
    {
        return is_array($array) && array_key_exists($key, $array) ? $array[$key] : $default;
    }
    // an issue as the listener hands it over (made here: the stand-in carries the name of the real class)
    $GLOBALS['g']['issue'] = function ($projectId, $from = null) {
        $m = new \Exceedone\Exment\Model\CustomValue();
        $m->custom_table = (object) ['table_name' => 'pm_issue'];
        $m->parent_id = $projectId;
        $m->original = $from;

        return $m;
    };
}
STUBS
    );

    require __DIR__ . '/../ExmentPM/PortalIssueGen.php';

    $fail = 0;
    $check = function ($cond, $label) use (&$fail) {
        echo($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
        if (!$cond) {
            $fail++;
        }
    };
    $gen = 'App\\Plugins\\ExmentPM\\PortalIssueGen';
    $count = function () {
        foreach (['trips', 'reads', 'misses', 'writes'] as $k) {
            $GLOBALS['g'][$k] = 0;
        }
    };
    $seen = function () {
        return sprintf('%d round trips, %d keys read, %d missed, %d written',
            $GLOBALS['g']['trips'], $GLOBALS['g']['reads'], $GLOBALS['g']['misses'], $GLOBALS['g']['writes']);
    };
    // a new request: another request object
    $request = function () {
        $GLOBALS['g']['request'] = new \stdClass();
    };
    // what a project's page asks for: the number of its project (issueStamp), then of the eleven
    // other projects it shows issues of, once for the kept copy (get) and once for the new one (put)
    $others = [21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31];
    $page = function () use ($gen, $others) {
        $gen::get(20);
        $gen::many($others);
        $gen::many($others);
        $gen::get(20);
    };
    $issue = function ($projectId, $from = null) {
        return call_user_func($GLOBALS['g']['issue'], $projectId, $from);
    };

    // ---- a number never raised
    $count();
    $page();
    $check($GLOBALS['g']['trips'] === 2 + 12 && $GLOBALS['g']['misses'] === 12 && $GLOBALS['g']['writes'] === 12,
        'the first request: 12 numbers missed once each and put there as 0 (' . $seen() . ')');
    $seeded = $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:20'] ?? null;
    $check(is_int($seeded) && abs($seeded - intval(microtime(true) * 1000000)) < 60000000 && ($GLOBALS['g']['ttl']['pmportal_issue_gen:site_db:20'] ?? 0) > 86400,
        'kept from the time in microseconds (not 0), longer than anything kept under it (a day)');
    $count();
    $request();
    $page();
    $check($GLOBALS['g']['trips'] === 2 && $GLOBALS['g']['reads'] === 12 && $GLOBALS['g']['misses'] === 0 && $GLOBALS['g']['writes'] === 0,
        'the next request: 12 numbers found in 2 round trips, nothing missed or written (' . $seen() . ')');
    $count();
    $page();
    $page();
    $check($GLOBALS['g']['trips'] === 0, 'the same request asking again: nothing read (' . $seen() . ')');

    // ---- the values
    $request();
    $at = function ($k) {
        return $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:' . $k] ?? null;
    };
    $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:22'] = 7;
    $check($gen::many([21, 22, '23']) === [21 => $at(21), 22 => 7, 23 => $at(23)], 'many(): the number of each project, by id');
    $check($gen::get(22) === 7 && $gen::get(null) === $at('all') && $at('all') > 1000000, 'get(): of one project, of all');

    // ---- a save in this request, and in another
    $count();
    $gen::changed($issue(22));
    $allBefore = $at('all');
    $gen::changed($issue(22));
    $check($gen::get(22) === 9 && $gen::get(null) === $allBefore + 1, 'a save in this request: the readings after it see it');
    $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:22'] = 20;
    $check($gen::get(22) === 9, 'a save in another request: not read again in this one (as issueStamp keeps its stamp)');
    $request();
    $check($gen::get(22) === 20, 'and read in the next request');
    $was23 = $at(23);
    $gen::changed($issue(23, 22));
    $request();
    $check($gen::many([22, 23]) === [22 => 21, 23 => $was23 + 1], 'an issue moved: the project it left and the one it went to');

    // ---- the comments on issues: their own number (the newest comment of others, kept on the home)
    $request();
    $before = $gen::comments();
    $c = $issue(22);
    $c->custom_table = (object) ['table_name' => 'comment'];
    $c->parent_type = 'pm_issue';
    $issues = $gen::get(22);
    $gen::changed($c);
    $check($gen::comments() === $before + 1 && $gen::get(22) === $issues, 'a comment on an issue (added, edited, in the trash, restored, deleted): the number of the comments, not of the issues');
    $c->parent_type = 'pm_wiki';
    $gen::changed($c);
    $check($gen::comments() === $before + 1, 'a comment on something else: nothing');

    // ---- a command or a queue's worker: one request object for all its work
    $GLOBALS['g']['console'] = true;
    $request();
    $check($gen::get(24) === $at(24) && $at(24) > 1000000, 'a command reads the number');
    $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:24'] = 3;
    $count();
    $check($gen::get(24) === 3 && $GLOBALS['g']['trips'] === 1, 'and reads it again each time: a worker sees what other processes raised, or a cache emptied');
    $gen::changed($issue(24));
    $check($gen::get(24) === 4, 'its own save too');
    $GLOBALS['g']['console'] = false;

    // ---- raised in between
    $request();
    $GLOBALS['g']['raceKey'] = 'pmportal_issue_gen:site_db:40';
    $check($gen::get(40) === 1 && $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:40'] === 1,
        'a number raised between the reading and putting the first one: not put back, read as it is');

    // ---- no working store
    $request();
    $GLOBALS['g']['fails'] = true;
    $check($gen::get(50) === 0 && $gen::many([50, 51]) === [50 => 0, 51 => 0], 'without a working store: 0');
    $GLOBALS['g']['fails'] = false;
    $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:50'] = 4;
    $check($gen::get(50) === 4, 'and nothing kept of it: read again once the store works');

    // ---- a number lost (its time over, the cache emptied, put out by the store): never back to a value it had
    $request();
    $GLOBALS['g']['cache']['pmportal_issue_gen:site_db:60'] = intval(microtime(true) * 1000000) + 5;
    $old = $gen::get(60);
    unset($GLOBALS['g']['cache']['pmportal_issue_gen:site_db:60']);
    usleep(20);
    $request();
    $again = $gen::get(60);
    $check($again > $old - 5 && $again !== $old, 'lost and read again: from the time, beyond what it was (' . $old . ' -> ' . $again . ')');
    unset($GLOBALS['g']['cache']['pmportal_issue_gen:site_db:61']);
    $request();
    $gen::changed($issue(61));
    $check($at(61) > 1000000, 'lost and raised (a store that counts a missing key up from 0, as Redis): from the time, not from 1 (' . $at(61) . ')');
    // the named numbers
    $request();
    $p0 = $gen::named($gen::PORTAL);
    $gen::changed($issue(62));
    $r0 = $gen::named($gen::RIGHTS);
    $gen::raise($gen::RIGHTS);
    $check($gen::named($gen::PORTAL) === $p0 + 1 && $gen::named($gen::RIGHTS) === $r0 + 1, 'the portal\'s records (an issue saved) and who may see what: their own numbers');
    $doc = $issue(62);
    $doc->custom_table = (object) ['table_name' => 'document'];
    $gen::changed($doc);
    $other = $issue(62);
    $other->custom_table = (object) ['table_name' => 'somebody_elses_table'];
    $gen::changed($other);
    $check($gen::named($gen::PORTAL) === $p0 + 2, 'a file: the portal\'s number; a record of another table: nothing');

    // ---- in a transaction: raised at once, and once more after the commit (a reader between the two read
    // the rows of before and kept them under the new number); once per key and transaction
    $request();
    $GLOBALS['g']['level'] = 1;
    $GLOBALS['g']['after'] = [];
    $start = $gen::named($gen::PORTAL);
    for ($n = 0; $n < 50; $n++) {
        $gen::changed($issue(70));
    }
    $check($gen::named($gen::PORTAL) === $start + 50 && count($GLOBALS['g']['after']) === 3,
        'fifty saves in one transaction: raised at once each, and one raise after the commit per number (the portal, the project, all: ' . count($GLOBALS['g']['after']) . ')');
    $GLOBALS['g']['level'] = 0;
    foreach ($GLOBALS['g']['after'] as $callback) {
        $callback();
    }
    $check($gen::named($gen::PORTAL) === $start + 51, 'the commit: raised once more, past what a reader in between kept');
    $GLOBALS['g']['level'] = 1;
    $GLOBALS['g']['after'] = [];
    $gen::changed($issue(70));
    $check(count($GLOBALS['g']['after']) === 3, 'the next transaction asks for its own raise after its commit');
    $GLOBALS['g']['after'] = [];
    $gen::rolledBack();
    $gen::changed($issue(70));
    $check(count($GLOBALS['g']['after']) === 3, 'after a rollback (its raises dropped with it): asked for again');
    $GLOBALS['g']['level'] = 0;
    $GLOBALS['g']['after'] = [];
    $before = $gen::named($gen::PORTAL);
    $gen::changed($issue(70));
    $check($gen::named($gen::PORTAL) === $before + 1 && $GLOBALS['g']['after'] === [], 'outside a transaction: raised once, at once');

    // ---- the places that read it
    $cacheCode = file_get_contents(__DIR__ . '/../ExmentPM/PortalPayloadCache.php');
    $check(strpos($cacheCode, 'PortalIssueGen::get(') === false && substr_count($cacheCode, 'PortalIssueGen::many(') === 2,
        'the kept copy reads the numbers of the other projects together (get and put)');

    echo $fail === 0 ? "all ok\n" : "{$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}
