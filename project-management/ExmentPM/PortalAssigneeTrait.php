<?php

namespace App\Plugins\ExmentPM;

use ExmentAdminCore\Admin\Layout\Content;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Http\Request;

/**
 * The open issues of chosen assignees, across every project the user can read: the list a
 * meeting goes through, person by person or project by project.
 *
 *   GET issues/assignees          the page (its first list comes inside it)
 *   GET issues/assignees/data     the list for other people or filters
 *   GET issues/assignees/export   the same rows as a CSV file
 *
 * ?as=3,8 (user ids, "me"), st= (status labels), due=week|overdue, group=pj|as. The address of
 * the page carries them, so a list can be kept as a bookmark.
 *
 * Read the way the dashboard's lists are: through CustomTable::getValueModel(), so Exment's row
 * permissions apply, and only from the projects the user can open (topbarCards), the archived
 * ones left out. One query over the issues: the ids that match first, then those rows
 * (takeSorted). Kept until an issue changes (pmCached).
 */
trait PortalAssigneeTrait
{
    public function assigneeIssues(Request $request, Content $content)
    {
        if (PortalSetup::needsSetup()) {
            return redirect(PortalDefinition::url('setup'));
        }
        if (!isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $title = strval(PortalDefinition::trans('asg.title'));
        $this->setPageInfo($title, $title, '', 'fa-users');
        $cards = $this->topbarCards();
        $boot = [
            'me' => intval(\Exment::getUserId()),
            'page_url' => PortalDefinition::url('issues', 'assignees'),
            'data_url' => PortalDefinition::url('issues', 'assignees') . '/data',
            'export_url' => PortalDefinition::url('issues', 'assignees') . '/export',
            'people' => $this->assigneePeople($cards),
            'status' => array_values(array_filter($this->allLabels('status', true), function ($s) {
                return empty($s['done']);
            })),
            'max' => PortalAssigneeList::MAX_PEOPLE,
            'list' => $this->assigneeRead($request, $cards),
        ];

        return $this->AdminContent($content)->body(view(PortalDefinition::view('by-assignee'), [
            'boot' => $boot,
            'topbar' => ['page' => 'assignees'] + $this->topbarData(null, $cards),
        ]));
    }

    public function assigneeIssuesData(Request $request)
    {
        if (!isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }

        return response()->json(['ok' => true] + $this->assigneeRead($request, $this->topbarCards()), 200, ['Cache-Control' => 'no-store']);
    }

    /** The rows of the screen as a CSV file (UTF-8 with the byte order mark, for Excel). */
    public function assigneeIssuesExport(Request $request)
    {
        if (!isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $list = $this->assigneeRead($request, $this->topbarCards());
        $a = function ($key) {
            return strval(PortalDefinition::trans('all.' . $key));
        };
        $heads = [$a('col_as'), $a('col_project'), $a('col_key'), $a('col_subject'), $a('col_status'), $a('col_due'), $a('col_priority'), $a('col_up')];
        try {
            return $this->exportCsv($heads, PortalAssigneeList::lines($list['groups'], $list['names']), 'issues-by-assignee-' . now()->format('Ymd') . '.csv');
        } catch (\Throwable $e) {
            \Log::error('pm_portal export by assignee failed: ' . $e->getMessage(), ['exception' => $e]);

            return PortalDefinition::jsonError(500, 'export_failed');
        }
    }

    /**
     * Who may be chosen: the members of the projects the user can open, by name. Kept until a
     * project changes (and at most an hour: a team's own members are not part of a project's row).
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<int, array{id: int, n: string}>
     */
    protected function assigneePeople(array $cards): array
    {
        $ids = array_map('intval', array_keys($cards));
        if (empty($ids)) {
            return [];
        }
        $stamp = $this->project_table->getValueModel()->query()->selectRaw('count(*) as pm_n, max(updated_at) as pm_at')->first();
        // (and the number of the saves of the portal's records: a project deleted for good takes the count
        // and the newest change back)
        $key = [$ids, intval(array_get($stamp, 'pm_n', 0)), strval(array_get($stamp, 'pm_at', '')), date('YmdH'), PortalIssueGen::named(PortalIssueGen::PORTAL)];

        return $this->pmCached('asg_people', $key, function () use ($ids) {
            $users = [];
            foreach ($this->project_table->getValueModel()->query()->whereIn('id', $ids)->get() as $project) {
                foreach (array_keys(PortalMembership::roles($project->value)) as $userId) {
                    $users[intval($userId)] = true;
                }
            }
            $table = CustomTable::getEloquent(SystemTableName::USER);
            if (!isset($table) || empty($users)) {
                return [];
            }
            $out = [];
            foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereIn('id', array_keys($users))->get() as $user) {
                $out[] = ['id' => intval($user->id), 'n' => strval($user->getLabel())];
            }
            usort($out, function ($a, $b) {
                return strcmp($a['n'], $b['n']) ?: ($a['id'] <=> $b['id']);
            });

            return $out;
        });
    }

    /**
     * The list for a request: who, the filters as they were understood, the groups of rows.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<string, mixed>
     */
    protected function assigneeRead(Request $request, array $cards): array
    {
        $me = intval(\Exment::getUserId());
        $list = function ($name) use ($request) {
            $raw = $request->query($name);
            $items = is_array($raw) ? $raw : explode(',', strval($raw ?? ''));

            return array_values(array_filter(array_map(function ($v) {
                return trim(strval($v));
            }, $items), 'strlen'));
        };
        $people = $this->assigneePeople($cards);
        $nameOf = [];
        foreach ($people as $p) {
            $nameOf[$p['id']] = $p['n'];
        }
        $chosen = PortalAssigneeList::chosen($list('as'), $me, array_keys($nameOf));
        $due = in_array($request->query('due'), ['week', 'overdue'], true) ? strval($request->query('due')) : '';
        $by = $request->query('group') === 'as' ? 'as' : 'pj';
        $labels = $list('st');
        sort($labels);

        // the projects in the order of the bar, the archived ones left out
        $open = array_filter($cards, function ($c) {
            return empty($c['archived']);
        });
        $today = PortalTime::today();
        $read = $this->pmCached('asg_rows3', [$this->issueStamp(), $chosen, $labels, $due, $today, md5(json_encode($open))], function () use ($open, $chosen, $labels, $due, $today) {
            return $this->assigneeRows($open, $chosen, $labels, $due, $today);
        });

        // the names: the chosen ones first, then whoever else is on the rows
        $names = [];
        foreach ($chosen as $id) {
            $names[$id] = $nameOf[$id] ?? ($read['names'][$id] ?? '');
        }
        // the viewer may be a member of no project (an administrator): the name from the user's row
        $missing = array_keys(array_filter($names, function ($n) {
            return $n === '';
        }));
        if (!empty($missing)) {
            $table = CustomTable::getEloquent(SystemTableName::USER);
            foreach (isset($table) ? $table->getValueModel()->query()->withoutGlobalScopes()->whereIn('id', $missing)->get() : [] as $user) {
                $names[intval($user->id)] = strval($user->getLabel());
            }
        }

        return [
            'as' => $chosen,
            'due' => $due,
            'st' => $labels,
            'group' => $by,
            'chosen' => array_map(function ($id) use ($names) {
                return ['id' => $id, 'n' => strval($names[$id])];
            }, $chosen),
            'names' => $names + $read['names'],
            'groups' => PortalAssigneeList::arrange($read['rows'], array_map('strval', array_keys($open)), $names, $by),
            'total' => count($read['rows']),
            // of the issues, each once (by assignee an issue of two of the people is in two groups)
            'late' => count(array_filter($read['rows'], function ($r) {
                return !empty($r['late']);
            })),
            'more' => $read['more'],
            'today' => $today,
        ];
    }

    /**
     * The open issues of some people in some projects: the one query of the page.
     *
     * @param array<string, array<string, mixed>> $cards the projects to read
     * @param array<int, int> $chosen user ids
     * @param array<int, string> $labels status labels, none for every open status
     * @return array{rows: array<int, array<string, mixed>>, names: array<int, string>, more: bool}
     */
    protected function assigneeRows(array $cards, array $chosen, array $labels, string $due, string $today): array
    {
        $none = ['rows' => [], 'names' => [], 'more' => false];
        if (empty($cards) || empty($chosen)) {
            return $none;
        }
        $is = $this->def['issue'];
        list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
        list($priority_meta) = $this->selectMeta($this->issue_table, array_get($is, 'priority'), null);
        $done_ids = $this->dashboardDoneIds($status_meta);
        $status_key = $this->dashboardQueryKey(array_get($is, 'status'));
        $due_key = $this->dashboardQueryKey(array_get($is, 'due'));
        $assignee_key = $this->dashboardQueryKey(array_get($is, 'assignees'));

        $query = $this->dashboardLean($this->issue_table->getValueModel()->query())
            ->where('parent_type', $this->project_table->table_name)
            ->whereIn('parent_id', array_map('intval', array_keys($cards)))
            ->whereInArrayString($assignee_key, $chosen);
        if (!empty($done_ids)) {
            $this->dashboardWhereOpen($query, $status_key, $done_ids);
        }
        if (!empty($labels)) {
            $ids = array_values(array_diff(array_map('strval', $this->allIdsOfLabels($status_meta, $labels)), $done_ids));
            if (empty($ids)) {
                return $none;
            }
            $query->whereIn($status_key, $ids);
        }
        $range = PortalAssigneeList::dueRange($due, $today);
        if ($range !== null) {
            PortalValueKey::whereFilled($query, $due_key);
            if ($range[0] !== null) {
                $query->where($due_key, '>=', $range[0]);
            }
            if ($range[1] !== null) {
                $query->where($due_key, '<=', $range[1]);
            }
        }
        $query->orderByRaw('CASE WHEN ' . PortalValueKey::emptySql($due_key) . " THEN 1 ELSE 0 END, $due_key asc")->orderBy('id', 'desc');

        $issues = static::takeSorted($query, PortalAssigneeList::MAX_ROWS + 1);
        $more = $issues->count() > PortalAssigneeList::MAX_ROWS;
        $names = $this->allUserNames($issues, array_get($is, 'assignees'));
        $rows = [];
        foreach ($issues->take(PortalAssigneeList::MAX_ROWS) as $issue) {
            $row = $this->dashboardRow($issue, $cards, $status_meta, $priority_meta, $is, $today);
            if ($row === null) {
                continue;
            }
            // further than tomorrow: the days left, not the date once more under the date
            $days = PortalAssigneeList::daysLeft($row['due'], $today);
            if ($days !== null && $days >= 2) {
                $row['due_label'] = strval(PortalDefinition::trans('asg.days_left', ['n' => $days]));
            }
            $row['as'] = PortalMembership::ids(array_get($issue->value, array_get($is, 'assignees')));
            $row['up'] = $this->fmtAt($issue->updated_at ?? $issue->created_at);
            $rows[] = $row;
        }

        return ['rows' => $this->dashboardParents($rows, $cards), 'names' => $names, 'more' => $more];
    }
}
