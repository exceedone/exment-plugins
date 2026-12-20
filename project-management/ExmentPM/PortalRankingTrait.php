<?php

namespace App\Plugins\ExmentPM;

use Carbon\Carbon;
use Exceedone\Exment\Enums\SystemTableName;
use ExmentAdminCore\Admin\Layout\Content;
use Illuminate\Http\Request;

/**
 * The ranking: who finished, filed, commented
 * and was thanked the most today, this week or this month, shown as an
 * Olympic podium for the top three and a list below.
 *
 * Only what the viewer can already read is counted: the projects come from
 * the same permission scoped read as the top bar's project menu, and every
 * count is taken over the issues of those projects (and their comments).
 * Archived projects are kept - finished work still counts in the period it
 * was done.
 *
 * Nobody is credited for their own ★ or reaction on their own issue or
 * comment, and a reaction given to oneself does not count as given either.
 */
trait PortalRankingTrait
{
    /** Points per thing in the 総合 ranking. Constants for now (v1). */
    protected static $rank_weights = [
        'done' => 3,
        'created' => 1,
        'comments' => 1,
        'rx_recv' => 1,
        'star' => 1,
    ];

    /** Rows shown below the podium. */
    protected static $rank_limit = 50;

    /** Revisions read per request for the 完了 count. */
    protected static $rank_revision_cap = 20000;

    /**
     * GET ranking?p=day|week|month&d=YYYY-MM-DD&c=<category>&pj=<project id>
     */
    public function ranking(Request $request, Content $content)
    {
        if (!isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $this->setPageInfo(PortalDefinition::trans('rank.title'), PortalDefinition::trans('rank.title'), '', 'fa-trophy');
        if ($request->get('v') === 'ts') {
            return $this->rankingSeries($request, $content);
        }

        $period = strval($request->get('p', 'week'));
        if (!in_array($period, ['day', 'week', 'month'], true)) {
            $period = 'week';
        }
        list($cards, $projects, $pj, $projectIds, $category, $categories) = $this->rankFilters($request);

        $today = Carbon::today();
        $anchor = $today->copy();
        $raw = $request->get('d');
        if (is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            try {
                $parsed = Carbon::createFromFormat('Y-m-d', $raw);
                if ($parsed instanceof Carbon) {
                    $anchor = $parsed->startOfDay();
                }
            } catch (\Throwable $e) {
                $anchor = $today->copy();
            }
        }
        if ($anchor->gt($today)) {
            $anchor = $today->copy();
        }
        list($from, $to) = static::rankRange($period, $anchor);

        $counts = $this->rankCounts($projectIds, $from, $to);

        // The chosen category, as rows: score, user, rank (ties share a rank).
        $scores = $counts[$category] ?? [];
        arsort($scores);
        $userIds = array_keys($scores);
        $users = $this->usersFor($userIds);
        $rows = [];
        foreach ($scores as $uid => $score) {
            if ($score <= 0 || !isset($users[strval($uid)])) {
                continue;
            }
            $rows[] = ['id' => intval($uid), 'score' => $score, 'user' => $users[strval($uid)]];
        }
        usort($rows, function ($a, $b) {
            return $b['score'] <=> $a['score'] ?: strcmp($a['user']['n'], $b['user']['n']);
        });
        $rank = 0;
        $last = null;
        $count = count($rows);
        for ($n = 0; $n < $count; $n++) {
            if ($rows[$n]['score'] !== $last) {
                $rank = $n + 1;
                $last = $rows[$n]['score'];
            }
            $rows[$n]['rank'] = $rank;
        }

        $me = intval(\Exment::getUserId());
        $mine = null;
        foreach ($rows as $row) {
            if ($row['id'] === $me) {
                $mine = $row;
                break;
            }
        }

        $prev = static::rankShift($period, $anchor, -1);
        $next = static::rankShift($period, $anchor, 1);
        $url = function (array $over) use ($period, $anchor, $category, $pj) {
            $q = array_merge(['p' => $period, 'd' => $anchor->format('Y-m-d'), 'c' => $category, 'pj' => $pj], $over);
            $q = array_filter($q, function ($v) {
                return $v !== '' && $v !== null;
            });

            return PortalDefinition::url('ranking') . '?' . http_build_query($q);
        };

        $topbar = $this->topbarData(null, $cards);
        $topbar['page'] = 'ranking';

        return $this->AdminContent($content)->body(view(PortalDefinition::view('ranking'), [
            'topbar' => $topbar,
            'period' => $period,
            'category' => $category,
            'categories' => $categories,
            'label' => static::rankLabel($period, $from, $to),
            'is_current' => static::rankRange($period, $today)[0]->eq($from),
            'prev_url' => $url(['d' => $prev->format('Y-m-d')]),
            'next_url' => $next->gt($today) ? '' : $url(['d' => $next->format('Y-m-d')]),
            'period_urls' => [
                'day' => $url(['p' => 'day', 'd' => $today->format('Y-m-d')]),
                'week' => $url(['p' => 'week', 'd' => $today->format('Y-m-d')]),
                'month' => $url(['p' => 'month', 'd' => $today->format('Y-m-d')]),
            ],
            'category_urls' => array_combine($categories, array_map(function ($c) use ($url) {
                return $url(['c' => $c]);
            }, $categories)),
            'projects' => $projects,
            'project' => $pj,
            'project_url' => PortalDefinition::url('ranking') . '?' . http_build_query(['p' => $period, 'd' => $anchor->format('Y-m-d'), 'c' => $category]),
            'podium' => array_values(array_filter($rows, function ($r) {
                return $r['rank'] <= 3;
            })),
            'rows' => array_slice($rows, 0, static::$rank_limit),
            'mine' => $mine,
            'total_people' => count($rows),
            'weights' => static::$rank_weights,
            'mode' => 'rank',
            'mode_urls' => static::rankModeUrls($category, $pj),
        ])->render());
    }

    /**
     * The filters of the ranking and of its series, read the same way: the projects the viewer
     * can read (the project menu's own list), the one project chosen (pj) and the category (c).
     *
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, string>, 2: string, 3: array<int, int>, 4: string, 5: array<int, string>}
     */
    protected function rankFilters(Request $request): array
    {
        $categories = ['total', 'done', 'created', 'comments', 'rx_recv', 'rx_given', 'star'];
        $category = strval($request->get('c', 'total'));
        if (!in_array($category, $categories, true)) {
            $category = 'total';
        }

        // Projects the viewer can read, the project menu's own list.
        $cards = $this->topbarCards();
        $projects = [];
        foreach ($cards as $card) {
            $projects[strval($card['id'])] = strval($card['name']);
        }
        $pj = strval($request->get('pj', ''));
        if ($pj !== '' && !array_key_exists($pj, $projects)) {
            $pj = '';
        }
        $projectIds = $pj !== '' ? [intval($pj)] : array_map('intval', array_keys($projects));

        return [$cards, $projects, $pj, $projectIds, $category, $categories];
    }

    /**
     * The two views of the head (ランキング / 推移), keeping the category and the project.
     *
     * @return array{rank: string, ts: string}
     */
    protected static function rankModeUrls(string $category, string $pj): array
    {
        $keep = array_filter(['c' => $category, 'pj' => $pj], 'strlen');

        return [
            'rank' => PortalDefinition::url('ranking') . '?' . http_build_query($keep),
            'ts' => PortalDefinition::url('ranking') . '?' . http_build_query(array_merge(['v' => 'ts'], $keep)),
        ];
    }

    /**
     * GET ranking?v=ts&u=day|week|month&n=<periods>&d=YYYY-MM-DD&c=<category>&pj=<project id>
     *
     * The ranking over time: the same categories, points, projects and filters, counted per
     * period. The page carries the lines (people and projects) and draws them.
     */
    protected function rankingSeries(Request $request, Content $content)
    {
        $data = $this->rankSeriesData($request);
        $s = $data['scope'];
        $url = function (array $over) use ($s) {
            $q = array_merge(['v' => 'ts', 'u' => $s['unit'], 'n' => $s['n'], 'd' => $s['end'], 'c' => $s['category'], 'pj' => $s['pj']], $over);

            return PortalDefinition::url('ranking') . '?' . http_build_query(array_filter($q, function ($v) {
                return $v !== '' && $v !== null;
            }));
        };
        $today = Carbon::today()->format('Y-m-d');
        $prevEnd = PortalRankingSeries::shift($s['unit'], $s['n'], $s['end'], -1, $today);
        $nextEnd = PortalRankingSeries::shift($s['unit'], $s['n'], $s['end'], 1, $today);
        $first = $data['buckets'][0];
        $last = $data['buckets'][count($data['buckets']) - 1];

        $topbar = $this->topbarData(null, $data['cards']);
        $topbar['page'] = 'ranking';

        $boot = [
            'unit' => $s['unit'],
            'category' => $s['category'],
            'buckets' => array_map(function ($b) {
                return ['k' => $b['k'], 'l' => $b['l']];
            }, $data['buckets']),
            'people' => array_slice($data['people'], 0, PortalRankingSeries::LIMIT),
            'projects' => array_slice($data['projects'], 0, PortalRankingSeries::LIMIT),
            'totals' => $data['totals'],
            'prev_sum' => $data['prev_sum'],
            'me' => intval(\Exment::getUserId()),
        ];
        $texts = [];
        foreach (['ts_total_bar', 'ts_col_name', 'project', 'ts_col_total', 'ts_col_prev', 'ts_col_diff', 'ts_pick', 'ts_back', 'ts_empty', 'ts_same', 'ts_new'] as $k) {
            $texts[$k] = strval(PortalDefinition::trans('rank.' . $k));
        }

        return $this->AdminContent($content)->body(view(PortalDefinition::view('ranking'), [
            'topbar' => $topbar,
            'mode' => 'ts',
            'mode_urls' => static::rankModeUrls($s['category'], $s['pj']),
            'category' => $s['category'],
            'categories' => $data['categories'],
            'category_urls' => array_combine($data['categories'], array_map(function ($c) use ($url) {
                return $url(['c' => $c]);
            }, $data['categories'])),
            'weights' => static::$rank_weights,
            'projects' => $data['names_projects'],
            'project' => $s['pj'],
            'project_url' => $url(['pj' => '']),
            'unit' => $s['unit'],
            'n' => $s['n'],
            'unit_urls' => array_combine(array_keys(PortalRankingSeries::UNITS), array_map(function ($u) use ($url, $today) {
                return $url(['u' => $u, 'n' => PortalRankingSeries::UNITS[$u]['default'], 'd' => $today]);
            }, array_keys(PortalRankingSeries::UNITS))),
            'n_urls' => array_combine(PortalRankingSeries::UNITS[$s['unit']]['choices'], array_map(function ($n) use ($url) {
                return $url(['n' => $n]);
            }, PortalRankingSeries::UNITS[$s['unit']]['choices'])),
            'label' => str_replace('-', '/', $first['k']) . '〜' . (new \DateTimeImmutable($last['to']))->modify('-1 day')->format('Y/m/d'),
            'prev_url' => $url(['d' => $prevEnd]),
            'next_url' => strcmp($s['end'], $today) >= 0 ? '' : $url(['d' => $nextEnd]),
            'export_url' => PortalDefinition::url('ranking', 'export') . '?' . http_build_query(array_filter([
                'u' => $s['unit'], 'n' => $s['n'], 'd' => $s['end'], 'c' => $s['category'], 'pj' => $s['pj'],
            ], 'strlen')),
            'boot' => $boot,
            'texts' => $texts,
        ])->render());
    }

    /**
     * GET ranking/export?u=&n=&d=&c=&pj=&by=people|projects: the series as a CSV file, every row.
     */
    public function rankingSeriesExport(Request $request)
    {
        if (!isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $data = $this->rankSeriesData($request);
        $byProjects = $request->get('by') === 'projects';
        $r = function ($key) {
            return strval(PortalDefinition::trans('rank.' . $key));
        };
        $heads = array_merge(['#', $r($byProjects ? 'project' : 'ts_col_name')], array_map(function ($b) {
            return $b['k'];
        }, $data['buckets']), [$r('ts_col_total'), $r('ts_col_prev'), $r('ts_col_diff')]);
        $lines = PortalRankingSeries::lines($byProjects ? $data['projects'] : $data['people'], $data['totals'], $data['prev_sum'], $r('ts_sum'));
        $s = $data['scope'];
        $file = 'ranking-' . $s['category'] . '-' . $s['unit'] . '-' . str_replace('-', '', $s['end']) . ($byProjects ? '-projects' : '') . '.csv';

        return $this->exportCsv($heads, $lines, $file);
    }

    /**
     * What the series page and its file show, for a request: the periods, the rows of people and
     * of projects, the sums of each period and of the periods before.
     *
     * @return array<string, mixed>
     */
    protected function rankSeriesData(Request $request): array
    {
        list($cards, $projects, $pj, $projectIds, $category, $categories) = $this->rankFilters($request);
        $today = Carbon::today()->format('Y-m-d');
        list($unit, $n, $end) = PortalRankingSeries::normalize($request->get('u'), $request->get('n'), $request->get('d'), $today);
        $buckets = PortalRankingSeries::buckets($unit, $n, $end);
        $before = PortalRankingSeries::previous($unit, $buckets);

        // one read for the periods and the ones before them, a row per day
        $daily = $this->rankDaily($projectIds, $before[0]['k'] . ' 00:00:00', $buckets[count($buckets) - 1]['to'] . ' 00:00:00');
        $scored = PortalRankingSeries::score($daily, $category, static::$rank_weights);

        $byUser = PortalRankingSeries::fold($scored, $unit, $buckets, 'u');
        $byUserBefore = PortalRankingSeries::fold($scored, $unit, $before, 'u');
        $names = [];
        foreach ($this->usersFor(array_unique(array_merge(array_keys($byUser), array_keys($byUserBefore)))) as $id => $user) {
            $names[intval($id)] = strval($user['n']);
        }
        // As in the ranking, somebody who is no longer a user is not counted: not in the rows,
        // nor in the sums, nor in the projects.
        $scored = array_values(array_filter($scored, function ($row) use ($names) {
            return isset($names[$row['u']]);
        }));
        $byUser = array_intersect_key($byUser, $names);
        $byUserBefore = array_intersect_key($byUserBefore, $names);

        return [
            'scope' => ['unit' => $unit, 'n' => $n, 'end' => $end, 'category' => $category, 'pj' => $pj],
            'cards' => $cards,
            'categories' => $categories,
            'names_projects' => $projects,
            'buckets' => $buckets,
            'people' => PortalRankingSeries::table($byUser, $byUserBefore, $buckets, $names),
            'projects' => PortalRankingSeries::table(
                PortalRankingSeries::fold($scored, $unit, $buckets, 'p'),
                PortalRankingSeries::fold($scored, $unit, $before, 'p'),
                $buckets,
                $projects
            ),
            'totals' => PortalRankingSeries::totals($byUser, $buckets),
            'prev_sum' => array_sum(array_map('array_sum', $byUserBefore)),
        ];
    }

    /** The day of a date and time column, as each database writes it. */
    protected static function rankDaySql(string $driver, string $column): string
    {
        if ($driver === 'sqlsrv') {
            return 'CONVERT(date, ' . $column . ')';
        }
        if ($driver === 'pgsql') {
            return 'CAST(' . $column . ' AS DATE)';
        }

        // mysql, mariadb, sqlite
        return 'DATE(' . $column . ')';
    }

    /**
     * The counts of the ranking per day, grouped in the database: one row per day, category,
     * person and project ({d, c, u, p, n}), over the issues of these projects, in [$fromS, $toS).
     * The same things are counted as in rankCounts(), and credited to the same people.
     *
     * @param array<int, int> $projectIds
     * @return array<int, array{d: string, c: string, u: int, p: int, n: int}>
     */
    protected function rankDaily(array $projectIds, string $fromS, string $toS): array
    {
        if (empty($projectIds)) {
            return [];
        }
        $issueModel = $this->issue_table->getValueModel();
        $db = $issueModel->getConnection();
        $driver = $db->getDriverName();
        $g = $db->getQueryGrammar();
        $issueSql = $issueModel->getTable();
        $issueName = $this->issue_table->table_name;
        $commentClass = getModelName(SystemTableName::COMMENT);
        $commentSql = (new $commentClass())->getTable();
        $starSql = (new Star())->getTable();
        $day = function (string $column) use ($driver, $g) {
            return static::rankDaySql($driver, $g->wrap($column));
        };
        // a star's target_id is a string, an issue's or a comment's id a number
        $targetIs = function (string $id) use ($driver, $g) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                return $g->wrap($id) . ' = ' . $g->wrap('s.target_id');
            }

            return $g->wrap('s.target_id') . ' = CAST(' . $g->wrap($id) . ($driver === 'sqlite' ? ' AS TEXT)' : ' AS VARCHAR(64))');
        };
        $issues = function ($query) use ($projectIds) {
            return $query->whereNull('i.deleted_at')
                ->where('i.parent_type', $this->project_table->table_name)
                ->whereIn('i.parent_id', $projectIds);
        };
        $out = [];
        $push = function (string $cat, $rows, string $who = 'u') use (&$out) {
            foreach ($rows as $row) {
                $out[] = ['d' => substr(strval($row->d), 0, 10), 'c' => $cat, 'u' => intval($row->{$who}), 'p' => intval($row->p), 'n' => intval($row->n)];
            }
        };

        // 登録: the issues filed in the period, for who filed them
        $push('created', $issues($db->table($issueSql . ' as i'))
            ->where('i.created_at', '>=', $fromS)->where('i.created_at', '<', $toS)
            ->selectRaw($day('i.created_at') . ' as d, ' . $g->wrap('i.created_user_id') . ' as u, ' . $g->wrap('i.parent_id') . ' as p, count(*) as n')
            ->groupByRaw($day('i.created_at') . ', ' . $g->wrap('i.created_user_id') . ', ' . $g->wrap('i.parent_id'))
            ->get());

        // コメント: written in the period on these issues
        $push('comments', $issues($db->table($commentSql . ' as c')->join($issueSql . ' as i', 'i.id', '=', 'c.parent_id'))
            ->where('c.parent_type', $issueName)->whereNull('c.deleted_at')
            ->where('c.created_at', '>=', $fromS)->where('c.created_at', '<', $toS)
            ->selectRaw($day('c.created_at') . ' as d, ' . $g->wrap('c.created_user_id') . ' as u, ' . $g->wrap('i.parent_id') . ' as p, count(*) as n')
            ->groupByRaw($day('c.created_at') . ', ' . $g->wrap('c.created_user_id') . ', ' . $g->wrap('i.parent_id'))
            ->get());

        // Reactions put in the period on these issues and on their comments: received by the
        // author of the issue or comment, given by who put them; none for oneself. And ★ on
        // these issues, for who filed them.
        $kinds = array_map(function ($kind) {
            return Star::REACTION_PREFIX . $kind;
        }, Star::REACTIONS);
        $marks = function (string $type, array $kindsIn) use ($db, $starSql, $fromS, $toS) {
            return $db->table($starSql . ' as s')
                ->where('s.target_type', $type)
                ->whereIn('s.star_type', $kindsIn)
                ->where('s.created_at', '>=', $fromS)->where('s.created_at', '<', $toS);
        };
        $byAuthor = function ($query, string $author) use ($day, $g) {
            $cols = $day('s.created_at') . ', ' . $g->wrap($author) . ', ' . $g->wrap('s.user_id') . ', ' . $g->wrap('i.parent_id');

            return $query->whereRaw('COALESCE(' . $g->wrap($author) . ', 0) <> ' . $g->wrap('s.user_id'))
                ->selectRaw($day('s.created_at') . ' as d, ' . $g->wrap($author) . ' as a, ' . $g->wrap('s.user_id') . ' as u, ' . $g->wrap('i.parent_id') . ' as p, count(*) as n')
                ->groupByRaw($cols)
                ->get();
        };
        $onIssue = function ($join) use ($targetIs) {
            $join->whereRaw($targetIs('i.id'));
        };
        $rx = [
            $byAuthor($issues($marks($issueName, $kinds)->join($issueSql . ' as i', $onIssue)), 'i.created_user_id'),
            $byAuthor($issues($marks('comment', $kinds)->join($commentSql . ' as c', function ($join) use ($targetIs) {
                $join->whereRaw($targetIs('c.id'));
            })->join($issueSql . ' as i', 'i.id', '=', 'c.parent_id'))->where('c.parent_type', $issueName)->whereNull('c.deleted_at'), 'c.created_user_id'),
        ];
        foreach ($rx as $rows) {
            $push('rx_recv', $rows, 'a');
            $push('rx_given', $rows, 'u');
        }
        $push('star', $byAuthor($issues($marks($issueName, [Star::TYPE_STAR])->join($issueSql . ' as i', $onIssue)), 'i.created_user_id'), 'a');

        foreach ($this->rankDailyDone($projectIds, $fromS, $toS, $driver) as $row) {
            $out[] = $row;
        }

        return $out;
    }

    /**
     * 完了 per day: a revision that moved the status from not done to done, credited to the
     * assignees it then had (else the issue's), as in rankCounts(). On MySQL / MariaDB the
     * revisions are picked and grouped in the database (JSON functions); elsewhere they are read
     * here, one at a time.
     *
     * @param array<int, int> $projectIds
     * @return array<int, array{d: string, c: string, u: int, p: int, n: int}>
     */
    protected function rankDailyDone(array $projectIds, string $fromS, string $toS, string $driver): array
    {
        $is = (array) $this->def['issue'];
        $statusCol = strval(array_get($is, 'status'));
        $assigneeCol = strval(array_get($is, 'assignees'));
        $done = [];
        foreach ($projectIds as $pid) {
            foreach ($this->doneKeys($pid, $statusCol) as $key) {
                $done[strval($key)] = true;
            }
        }
        unset($done['']);
        if ($statusCol === '' || empty($done)) {
            return [];
        }
        $issueModel = $this->issue_table->getValueModel();
        $db = $issueModel->getConnection();
        $g = $db->getQueryGrammar();
        $query = $db->table('revisions as r')
            ->join($issueModel->getTable() . ' as i', 'i.id', '=', 'r.revisionable_id')
            ->where('r.revisionable_type', $this->issue_table->table_name)
            ->whereNull('r.deleted_at')
            ->where('r.created_at', '>=', $fromS)->where('r.created_at', '<', $toS)
            ->whereNull('i.deleted_at')
            ->where('i.parent_type', $this->project_table->table_name)
            ->whereIn('i.parent_id', $projectIds);

        $out = [];
        $credit = function ($day, $pid, $assigneesThen, $assigneesNow, int $n) use (&$out) {
            $who = PortalMembership::ids($assigneesThen);
            if (empty($who)) {
                $who = PortalMembership::ids($assigneesNow);
            }
            foreach ($who as $uid) {
                $out[] = ['d' => substr(strval($day), 0, 10), 'c' => 'done', 'u' => intval($uid), 'p' => intval($pid), 'n' => $n];
            }
        };
        $plain = function (string $name) {
            return preg_match('/^[A-Za-z0-9_]+$/', $name) === 1;
        };
        if (($driver === 'mysql' || $driver === 'mariadb') && $plain($statusCol) && ($assigneeCol === '' || $plain($assigneeCol))) {
            $json = function (string $column, string $key, bool $unquote) use ($g) {
                $x = 'JSON_EXTRACT(' . $g->wrap($column) . ", '$.\"" . $key . "\"')";

                // a text that is not JSON reads as nothing, as json_decode() does
                return 'CASE WHEN JSON_VALID(' . $g->wrap($column) . ') THEN ' . ($unquote ? 'JSON_UNQUOTE(' . $x . ')' : $x) . ' END';
            };
            $now = $json('r.new_value', $statusCol, true);
            $was = $json('r.old_value', $statusCol, true);
            $keys = array_map('strval', array_keys($done));
            $in = implode(',', array_fill(0, count($keys), '?'));
            $then = $assigneeCol === '' ? 'NULL' : $json('r.new_value', $assigneeCol, false);
            // the JSON value, or the typed column on a table without the JSON copy (Exment 8.0)
            $current = $assigneeCol === '' ? 'NULL' : strval(PortalValueKey::sql($this->issue_table, $assigneeCol, 'i', false));
            $rows = $query
                ->whereRaw('(' . $now . ') IN (' . $in . ')', $keys)
                ->whereRaw('((' . $was . ') IS NULL OR (' . $was . ') NOT IN (' . $in . '))', $keys)
                ->selectRaw('DATE(' . $g->wrap('r.created_at') . ') as d, ' . $g->wrap('i.parent_id') . ' as p, ' . $then . ' as an, ' . $current . ' as ai, count(*) as n')
                ->groupByRaw('DATE(' . $g->wrap('r.created_at') . '), ' . $g->wrap('i.parent_id') . ', an, ai')
                ->get();
            foreach ($rows as $row) {
                $credit($row->d, $row->p, json_decode(strval($row->an), true), json_decode(strval($row->ai), true), intval($row->n));
            }

            return $out;
        }

        foreach ($query->orderBy('r.id')->select(['r.id', 'r.created_at', 'r.old_value', 'r.new_value', 'i.parent_id', 'i.value'])->cursor() as $rev) {
            $old = json_decode(strval($rev->old_value), true) ?: [];
            $new = json_decode(strval($rev->new_value), true) ?: [];
            $was = strval(array_get($old, $statusCol, ''));
            $now = strval(array_get($new, $statusCol, ''));
            if ($now === '' || $was === $now || !isset($done[$now]) || isset($done[$was])) {
                continue;
            }
            $value = is_string($rev->value) ? (json_decode($rev->value, true) ?: []) : (array) $rev->value;
            $credit($rev->created_at, $rev->parent_id, array_get($new, $assigneeCol), array_get($value, $assigneeCol), 1);
        }

        return $out;
    }

    /**
     * [start, end) of the period that holds $day. A week starts on Monday.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected static function rankRange(string $period, Carbon $day): array
    {
        if ($period === 'day') {
            $from = $day->copy()->startOfDay();

            return [$from, $from->copy()->addDay()];
        }
        if ($period === 'month') {
            $from = $day->copy()->startOfMonth();

            return [$from, $from->copy()->addMonth()];
        }
        $from = $day->copy()->startOfWeek(Carbon::MONDAY);

        return [$from, $from->copy()->addWeek()];
    }

    /** The same day one period earlier (-1) or later (1). */
    protected static function rankShift(string $period, Carbon $day, int $step): Carbon
    {
        if ($period === 'day') {
            return $day->copy()->addDays($step);
        }
        if ($period === 'month') {
            return $day->copy()->startOfMonth()->addMonths($step);
        }

        return $day->copy()->addWeeks($step);
    }

    /** "2026/11/19", "2026/11/17〜11/23" or the month in the user's language ("2026年11月"). */
    protected static function rankLabel(string $period, Carbon $from, Carbon $to): string
    {
        if ($period === 'day') {
            return $from->format('Y/m/d');
        }
        if ($period === 'month') {
            return strval(PortalDefinition::trans('rank.month_label', ['year' => $from->format('Y'), 'month' => $from->format('n')]));
        }

        return $from->format('Y/m/d') . '〜' . $to->copy()->subDay()->format('m/d');
    }

    /**
     * user id => count, per category, over the issues of these projects.
     *
     * @param array<int, int> $projectIds
     * @return array<string, array<int, int>>
     */
    protected function rankCounts(array $projectIds, Carbon $from, Carbon $to): array
    {
        $out = ['done' => [], 'created' => [], 'comments' => [], 'rx_recv' => [], 'rx_given' => [], 'star' => [], 'total' => []];
        if (empty($projectIds)) {
            return $out;
        }
        $add = function (string $cat, $uid, int $n = 1) use (&$out) {
            $uid = intval($uid);
            if ($uid <= 0) {
                return;
            }
            $out[$cat][$uid] = ($out[$cat][$uid] ?? 0) + $n;
        };

        $issueName = $this->issue_table->table_name;
        $is = (array) $this->def['issue'];
        $statusCol = strval(array_get($is, 'status'));
        $assigneeCol = strval(array_get($is, 'assignees'));
        $fromS = $from->format('Y-m-d H:i:s');
        $toS = $to->format('Y-m-d H:i:s');

        // The issues of these projects: who filed each one, for credit.
        $issues = $this->issue_table->getValueModel()->newQueryWithoutScopes()
            ->whereNull('deleted_at')
            ->where('parent_type', $this->project_table->table_name)
            ->whereIn('parent_id', $projectIds)
            ->get(array_merge(['id', 'parent_id', 'created_user_id', 'created_at', 'value'], PortalValueKey::valueSelect($this->issue_table)));
        $issueAuthor = [];
        $issueAssignees = [];
        foreach ($issues as $issue) {
            $issueAuthor[intval($issue->id)] = intval($issue->created_user_id);
            $issueAssignees[intval($issue->id)] = PortalMembership::ids(array_get((array) $issue->value, $assigneeCol));
            $created = strval($issue->created_at);
            if ($created >= $fromS && $created < $toS) {
                $add('created', $issue->created_user_id);
            }
        }
        $issueIds = array_keys($issueAuthor);
        if (empty($issueIds)) {
            return $out;
        }

        // 完了: a revision in the period that moved the status from not done
        // to done, credited to the assignees it then had.
        $done = [];
        foreach ($projectIds as $pid) {
            foreach ($this->doneKeys($pid, $statusCol) as $key) {
                $done[strval($key)] = true;
            }
        }
        if ($statusCol !== '' && !empty($done)) {
            $revs = \DB::table('revisions')
                ->where('revisionable_type', $issueName)
                ->whereIn('revisionable_id', $issueIds)
                ->whereNull('deleted_at')
                ->where('created_at', '>=', $fromS)
                ->where('created_at', '<', $toS)
                ->orderBy('created_at');
            $revs = static::takeSorted($revs, static::$rank_revision_cap, 0, ['id', 'revisionable_id', 'old_value', 'new_value']);
            foreach ($revs as $rev) {
                $old = json_decode(strval($rev->old_value), true) ?: [];
                $new = json_decode(strval($rev->new_value), true) ?: [];
                $was = strval(array_get($old, $statusCol, ''));
                $now = strval(array_get($new, $statusCol, ''));
                if ($now === '' || $was === $now || !isset($done[$now]) || isset($done[$was])) {
                    continue;
                }
                $who = PortalMembership::ids(array_get($new, $assigneeCol));
                if (empty($who)) {
                    $who = $issueAssignees[intval($rev->revisionable_id)] ?? [];
                }
                foreach ($who as $uid) {
                    $add('done', $uid);
                }
            }
        }

        // Comments on these issues: written in the period, and the author of
        // every one, for the reactions they receive.
        $commentModel = getModelName(SystemTableName::COMMENT);
        $commentAuthor = [];
        foreach (array_chunk($issueIds, 1000) as $chunk) {
            $rows = $commentModel::whereIn('parent_id', $chunk)
                ->where('parent_type', $issueName)
                ->get(['id', 'created_user_id', 'created_at']);
            foreach ($rows as $comment) {
                $commentAuthor[intval($comment->id)] = intval($comment->created_user_id);
                $created = strval($comment->created_at);
                if ($created >= $fromS && $created < $toS) {
                    $add('comments', $comment->created_user_id);
                }
            }
        }

        // Reactions and ★ put in the period, on these issues and comments.
        $marks = function (string $targetType, array $ids, bool $reactions) use ($fromS, $toS) {
            if (empty($ids)) {
                return [];
            }
            $query = Star::whereIn('target_id', array_map('strval', $ids))
                ->where('target_type', $targetType)
                ->where('created_at', '>=', $fromS)
                ->where('created_at', '<', $toS);
            if ($reactions) {
                $query->where('star_type', 'like', Star::REACTION_PREFIX . '%');
            } else {
                $query->where('star_type', Star::TYPE_STAR);
            }

            return $query->get(['star_type', 'target_id', 'user_id'])->all();
        };
        foreach ([[$issueName, $issueAuthor], ['comment', $commentAuthor]] as [$type, $authors]) {
            foreach (array_chunk(array_keys($authors), 1000) as $chunk) {
                foreach ($marks($type, $chunk, true) as $mark) {
                    if (!Star::isReaction(strval($mark->star_type))) {
                        continue;
                    }
                    $author = $authors[intval($mark->target_id)] ?? 0;
                    if ($author === intval($mark->user_id)) {
                        continue;
                    }
                    $add('rx_recv', $author);
                    $add('rx_given', $mark->user_id);
                }
            }
        }
        foreach (array_chunk($issueIds, 1000) as $chunk) {
            foreach ($marks($issueName, $chunk, false) as $mark) {
                $author = $issueAuthor[intval($mark->target_id)] ?? 0;
                if ($author === intval($mark->user_id)) {
                    continue;
                }
                $add('star', $author);
            }
        }

        foreach (static::$rank_weights as $cat => $weight) {
            foreach ($out[$cat] as $uid => $n) {
                $add('total', $uid, $n * $weight);
            }
        }

        return $out;
    }
}
