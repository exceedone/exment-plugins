<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use ExmentAdminCore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Strengths and assignment proposals (a feature, off at first: PortalWorkDone::enabled()).
 *
 *   GET  strengths                          the page: people x work types, and the queue
 *   GET  strengths/data                     who=me|members, days=90|180|365
 *   GET  strengths/issues                   user, kind: the issues behind a cell
 *   GET  strengths/queue                    skip=1,2: the next issue without an assignee, and the proposal
 *   GET  {id}/issue/{issue_id}/proposal     one person for an issue without an assignee
 *   POST {id}/issue/{issue_id}/proposal     answer=yes|no, user, reason, updated_at
 *
 * Who sees what is decided here, on the server. Everybody: their own numbers. The people and the
 * proposals (whose reason holds numbers of a person): who manages the project
 * (PortalMembership::canManage), for its members, counted over the projects they manage only.
 *
 * The system proposes one person with the reason, a person answers. Nothing is assigned without a
 * Yes, and a Yes is an ordinary save (PmIssueService::updateIssue): the same permissions, checks,
 * history and notices. No name leaves the server, and no AI is asked.
 */
trait PortalStrengthsTrait
{
    /** Work types shown as columns; how many more there are is said. */
    protected static $strengths_kinds = 12;

    /** Issues without an assignee the queue looks through. */
    protected static $strengths_queue = 500;

    /** Issues listed behind a cell. */
    protected static $strengths_list = 100;

    /** @var array{0: array<int|string, mixed>, 1: array<int|string, mixed>}|null the categories and the issue types */
    protected $strengths_meta = null;

    public function strengths(Request $request, Content $content)
    {
        $this->strengthsOn();
        if (PortalSetup::needsSetup()) {
            return redirect(PortalDefinition::url('setup'));
        }
        $title = strval(PortalDefinition::trans('strengths.title'));
        $this->setPageInfo($title, $title, '', 'fa-th');
        $cards = $this->topbarCards();
        $boot = [
            'manages' => $this->strengthsManaged($cards) !== [],
            'data_url' => PortalDefinition::url('strengths', 'data'),
            'issues_url' => PortalDefinition::url('strengths', 'issues'),
            'queue_url' => PortalDefinition::url('strengths', 'queue'),
            'base_url' => PortalDefinition::url(),
            'open_url' => PortalDefinition::url('issues', 'assignees'),
            'periods' => PortalStrengths::PERIODS,
            'period' => PortalStrengths::PERIOD,
            'min' => PortalStrengths::MIN_SAMPLE,
            'reasons' => PortalStrengths::REASONS,
            'csrf' => csrf_token(),
        ];

        return $this->AdminContent($content)->body(view(PortalDefinition::view('strengths'), [
            'boot' => $boot,
            'topbar' => ['page' => 'strengths'] + $this->topbarData(null, $cards),
        ]));
    }

    /** The numbers of the user, or of the members of the projects the user manages. */
    public function strengthsData(Request $request): JsonResponse
    {
        $this->strengthsOn();
        $cards = $this->topbarCards();
        list($projects, $users) = $this->strengthsScope($request, $cards);
        if (($wait = $this->strengthsWait()) !== null) {
            return $wait;
        }
        $days = PortalStrengths::period($request->query('days'));
        $table = $this->strengthsTable($projects, $users, $days);
        $loads = $this->strengthsLoads($cards, $users);

        // the columns: the work types with the most finished issues
        $sums = [];
        foreach ($table['numbers'] as $kinds) {
            foreach ($kinds as $kind => $numbers) {
                if ($kind !== '') {
                    $sums[$kind] = ($sums[$kind] ?? 0) + $numbers['n'];
                }
            }
        }
        $sums = array_filter($sums);
        arsort($sums);
        $shown = array_slice(array_keys($sums), 0, static::$strengths_kinds);
        $people = [];
        foreach ($this->usersFor($users) as $id => $user) {
            $mine = $table['numbers'][intval($id)] ?? [];
            $people[] = [
                'id' => intval($id),
                'n' => strval($user['n']),
                'all' => $mine[''] ?? null,
                'cells' => array_map(function ($kind) use ($mine) {
                    return $mine[$kind] ?? null;
                }, $shown),
                'open' => $loads[intval($id)]['open'] ?? 0,
                'late' => $loads[intval($id)]['late'] ?? 0,
            ];
        }
        // by name: nobody is ranked
        usort($people, function ($a, $b) {
            return strcmp($a['n'], $b['n']) ?: $a['id'] <=> $b['id'];
        });

        // the finished issues counted by their issue type (no category): the page asks for categories
        // when it is half of them or more
        $finished = $byType = 0;
        foreach ($table['rows'] as $row) {
            if (!empty($row['is_last'])) {
                $finished++;
                $byType += preg_grep('/^c/', (array) $row['kinds']) === [] ? 1 : 0;
            }
        }

        return $this->strengthsJson([
            'days' => $days,
            'has_gap' => $this->strengthsGapKnown($days),
            'by_type' => $finished > 0 && $byType * 2 >= $finished,
            'kinds' => array_map(function ($kind) use ($table) {
                return ['k' => strval($kind), 'l' => $table['labels'][$kind] ?? strval($kind)];
            }, $shown),
            'more' => count($sums) - count($shown),
            'people' => $people,
        ]);
    }

    /** The issues behind a cell, for who may see the cell. */
    public function strengthsIssues(Request $request): JsonResponse
    {
        $this->strengthsOn();
        $cards = $this->topbarCards();
        list($projects, $users) = $this->strengthsScope($request, $cards);
        $user = intval($request->query('user', \Exment::getUserId()));
        if (!in_array($user, $users, true)) {
            abort(403);
        }
        $kind = strval($request->query('kind', ''));
        $ends = [];
        foreach ($this->strengthsTable($projects, $users, PortalStrengths::period($request->query('days')))['rows'] as $row) {
            if ($row['is_last'] && intval($row['user_id']) === $user && ($kind === '' || in_array($kind, $row['kinds'], true))) {
                $ends[intval($row['issue_id'])] = $row;
                if (count($ends) >= static::$strengths_list) {
                    break;
                }
            }
        }
        $is = $this->def['issue'];
        list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
        $issues = [];
        // through the model: Exment's row permissions apply
        foreach ($this->dashboardLean($this->issue_table->getValueModel()->query())->whereIn('id', array_keys($ends))->get() as $issue) {
            $row = $this->dashboardRow($issue, $cards, $status_meta, [], $is, PortalTime::today());
            if ($row === null) {
                continue;
            }
            $end = $ends[intval($issue->id)];
            $issues[] = [
                'key' => $row['key'], 'subject' => $row['subject'], 'url' => $row['url'], 'project' => $row['project'],
                'done' => substr(strval($end['done_at']), 0, 10), 'due' => PortalStrengths::day($end['due_date']), 'on_time' => $end['on_time'],
            ];
        }
        usort($issues, function ($a, $b) {
            return strcmp($b['done'], $a['done']) ?: strcmp($a['key'], $b['key']);
        });

        return $this->strengthsJson(['issues' => $issues, 'max' => static::$strengths_list]);
    }

    /** The next issue without an assignee in the projects the user manages, and who is proposed. */
    public function strengthsQueue(Request $request): JsonResponse
    {
        $this->strengthsOn();
        $cards = $this->topbarCards();
        $managed = $this->strengthsManaged($cards);
        if ($managed === []) {
            abort(403);
        }
        if (($wait = $this->strengthsWait()) !== null) {
            return $wait;
        }
        $is = $this->def['issue'];
        list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
        list($priority_meta) = $this->selectMeta($this->issue_table, array_get($is, 'priority'), null);
        $today = PortalTime::today();
        $query = $this->dashboardLean($this->issue_table->getValueModel()->query())
            ->where('parent_type', $this->project_table->table_name)
            ->whereIn('parent_id', array_values(array_filter($managed, function ($id) use ($cards) {
                return empty(array_get($cards, $id . '.archived'));
            })));
        $this->strengthsWhereOpen($query, $status_meta);
        $this->strengthsWhereNobody($query);
        $rows = [];
        foreach (static::takeSorted($query->orderBy('id', 'desc'), static::$strengths_queue) as $issue) {
            $rows[intval($issue->id)] = $issue->value;
        }
        // a parent is the sum of its children: who does it is a question for them
        foreach (PortalWorkDone::parents($this->issue_table, array_keys($rows)) as $id) {
            unset($rows[$id]);
        }
        foreach (explode(',', strval($request->query('skip', ''))) as $id) {
            unset($rows[intval($id)]);
        }
        $order = [];
        foreach ($rows as $id => $value) {
            $priority = $priority_meta[strval(array_get($value, array_get($is, 'priority'), ''))]['o'] ?? null;
            $order[$id] = [$priority === null ? 999 : intval($priority), $this->rawDate(array_get($value, array_get($is, 'due'))) ?? '9999', $id];
        }
        asort($order);
        $left = count($order);
        foreach (array_keys($order) as $id) {
            $issue = $this->issue_table->getValueModel()->find($id);
            $project = isset($issue) ? $this->project_table->getValueModel()->find($issue->parent_id) : null;
            $row = isset($issue) ? $this->dashboardRow($issue, $cards, $status_meta, $priority_meta, $is, $today) : null;
            if (!isset($project) || $row === null || PortalDefinition::enableEdit($issue, true) !== true) {
                $left--;
                continue;
            }

            return $this->strengthsJson([
                'left' => $left,
                'issue' => [
                    'id' => intval($issue->id), 'project_id' => intval($project->id), 'key' => $row['key'], 'subject' => $row['subject'], 'url' => $row['url'],
                    'project' => $row['project'], 'priority' => $row['priority']['l'] ?? null, 'due' => $row['due'],
                    'kinds' => array_values($this->strengthsKinds($issue->value)),
                ],
            ] + $this->strengthsProposal($project, $issue, $cards, $managed));
        }

        return $this->strengthsJson(['left' => 0, 'issue' => null, 'proposal' => null]);
    }

    /** Who is proposed for an issue without an assignee. */
    public function issueProposal(Request $request, $id, $issue_id): JsonResponse
    {
        list($project, $issue, $cards, $managed) = $this->strengthsIssue($id, $issue_id);
        if ($this->strengthsClosed($project, $issue) || PortalDefinition::enableEdit($issue, true) !== true
            || PortalWorkDone::parents($this->issue_table, [intval($issue->id)]) !== []) {
            return $this->strengthsJson(['off' => true, 'proposal' => null]);
        }
        if (($wait = $this->strengthsWait()) !== null) {
            return $wait;
        }

        return $this->strengthsJson($this->strengthsProposal($project, $issue, $cards, $managed));
    }

    /** Yes: the person is assigned, by an ordinary save. No: the next person. */
    public function postIssueProposal(Request $request, $id, $issue_id): JsonResponse
    {
        list($project, $issue, $cards, $managed) = $this->strengthsIssue($id, $issue_id);
        $answer = $request->input('answer');
        $user = is_scalar($request->input('user')) ? intval($request->input('user')) : 0;
        if (!in_array($answer, ['yes', 'no'], true) || $user <= 0) {
            return $this->messageError(400, 'invalid_params');
        }
        if ($this->projectIsArchived($project)) {
            return $this->messageError(403, 'archived');
        }
        if (PortalDefinition::enableEdit($issue, true) !== true) {
            return PmIssueService::err(403, 'forbidden');
        }
        if ($this->strengthsClosed($project, $issue)) {
            // somebody was faster: never over an assignee there is
            return PortalDefinition::jsonError(409, 'assigned', ['message' => strval(PortalDefinition::trans('strengths.already'))]);
        }
        $candidates = $this->strengthsCandidates($project, $issue, $cards, $managed);
        if (!isset($candidates[$user])) {
            return $this->messageError(400, 'invalid_params');
        }
        $basis = array_intersect_key((array) $candidates[$user]['cell'], array_flip(['n', 'due_n', 'due_ok', 'ends', 'back']))
            + ['open' => $candidates[$user]['open'], 'late' => $candidates[$user]['late']];

        if ($answer === 'no') {
            PortalWorkDone::keepAnswer(intval($project->id), intval($issue->id), $user, 'no', PortalStrengths::reason($request->input('reason')), $basis);

            return $this->strengthsJson($this->strengthsProposal($project, $issue, $cards, $managed));
        }

        $column = strval(array_get($this->def, 'issue.assignees'));
        $custom_column = CustomColumn::getEloquent($column, $this->issue_table);
        $many = isset($custom_column) && boolval($custom_column->getOption('multiple_enabled'));
        $read = $request->input('updated_at');
        $saved = PmIssueService::updateIssue(
            intval($issue->id),
            [$column => $many ? [strval($user)] : strval($user)],
            is_string($read) && $read !== '' ? $read : strval($issue->updated_at)
        );
        if (!$saved['ok']) {
            return response()->json(['ok' => false] + $saved['data'], $saved['status'] >= 400 ? $saved['status'] : 500);
        }
        PortalWorkDone::keepAnswer(intval($project->id), intval($issue->id), $user, 'yes', null, $basis);

        return $this->strengthsJson(['assigned' => ['id' => $user, 'n' => $this->strengthsName($user)]]);
    }

    // ---- who may -------------------------------------------------------------

    protected function strengthsOn(): void
    {
        if (!PortalWorkDone::enabled() || !isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
    }

    /**
     * The projects of the bar the user manages.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<int, int>
     */
    protected function strengthsManaged(array $cards): array
    {
        $ids = array_map('intval', array_keys($cards));
        // (with nobody signed in canManage() says yes, for a batch: not here)
        if ($ids === [] || \Exment::user() === null) {
            return [];
        }
        $out = [];
        foreach ($this->project_table->getValueModel()->query()->whereIn('id', $ids)->get() as $project) {
            if (PortalMembership::canManage($project)) {
                $out[] = intval($project->id);
            }
        }

        return $out;
    }

    /**
     * Whose numbers a request is for, over which projects: who=members needs a project managed.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    protected function strengthsScope(Request $request, array $cards): array
    {
        if ($request->query('who') !== 'members') {
            return [array_map('intval', array_keys($cards)), [intval(\Exment::getUserId())]];
        }
        $managed = $this->strengthsManaged($cards);
        if ($managed === []) {
            abort(403);
        }
        $users = [];
        foreach ($this->project_table->getValueModel()->query()->whereIn('id', $managed)->get() as $project) {
            $users = array_merge($users, $this->strengthsMembers($project));
        }

        return [$managed, array_values(array_unique($users))];
    }

    /**
     * Who may be assigned: the managers and the members, not the viewers.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @return array<int, int>
     */
    protected function strengthsMembers($project): array
    {
        return array_map('intval', array_keys(array_filter(PortalMembership::roles((array) $project->value), function ($role) {
            return in_array($role, PortalMembership::EDITORS, true);
        })));
    }

    /**
     * @param mixed $id
     * @param mixed $issue_id
     * @return array{0: \Exceedone\Exment\Model\CustomValue, 1: \Exceedone\Exment\Model\CustomValue, 2: array<string, array<string, mixed>>, 3: array<int, int>}
     */
    protected function strengthsIssue($id, $issue_id): array
    {
        $this->strengthsOn();
        $project = $this->findProject($id);
        $issue = $this->findIssue($project, $issue_id);
        if (\Exment::user() === null || !PortalMembership::canManage($project)) {
            abort(403);
        }
        $cards = $this->topbarCards();

        return [$project, $issue, $cards, array_values(array_unique(array_merge([intval($project->id)], $this->strengthsManaged($cards))))];
    }

    /**
     * Whether there is nothing to propose: assigned, done, or the project archived.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param \Exceedone\Exment\Model\CustomValue $issue
     */
    protected function strengthsClosed($project, $issue): bool
    {
        $is = $this->def['issue'];

        return PortalStrengths::ids(array_get($issue->value, array_get($is, 'assignees'))) !== []
            || in_array(strval(array_get($issue->value, array_get($is, 'status'), '')), array_map('strval', $this->doneKeys($project, array_get($is, 'status'))), true)
            || $this->projectIsArchived($project);
    }

    // ---- the numbers -----------------------------------------------------------

    /** While the history was never read to its end: read a part now, and say so. Null when ready. */
    protected function strengthsWait(): ?JsonResponse
    {
        if (PortalWorkDone::ready() || PortalWorkDone::refresh(3)) {
            PortalWorkDone::tick();

            return null;
        }

        return $this->strengthsJson(['counting' => true]);
    }

    /** @param array<string, mixed> $data */
    protected function strengthsJson(array $data): JsonResponse
    {
        return response()->json(['ok' => true] + $data, 200, ['Cache-Control' => 'no-store']);
    }

    protected function strengthsName(int $user): string
    {
        return strval(array_get($this->usersFor([$user]), $user . '.n', ''));
    }

    /**
     * The numbers of these people over these projects, kept until the history is read on or an
     * issue changes.
     *
     * @param array<int, int> $projects
     * @param array<int, int> $users
     * @return array{rows: array<int, array<string, mixed>>, numbers: array<int, array<string, array<string, mixed>>>, labels: array<string, string>}
     */
    protected function strengthsTable(array $projects, array $users, int $days): array
    {
        sort($projects);
        sort($users);
        $since = now()->subDays($days)->format('Y-m-d');

        return $this->pmCached('strengths', [$projects, $users, $since, PortalWorkDone::mark(), $this->issueStamp()], function () use ($projects, $users, $since) {
            $labels = [];
            $rows = [];
            foreach (PortalWorkDone::rows($this->issue_table, $this->project_table->table_name, $projects, $users, $since) as $row) {
                $kinds = $this->strengthsKindsOf($row['category_keys'], $row['type_key']);
                $labels += $kinds;
                unset($row['category_keys'], $row['type_key'], $row['created_at'], $row['updated_at']);
                $rows[] = $row + ['kinds' => array_map('strval', array_keys($kinds))];
            }
            $numbers = PortalStrengths::table($rows, function ($row) {
                return $row['kinds'];
            });

            return ['rows' => $rows, 'numbers' => $numbers, 'labels' => $labels];
        });
    }

    /**
     * Whether the gap to the estimate is shown at all: somebody on the site has enough to compare
     * (the whole site, so that the column does not come and go with who is looking).
     */
    protected function strengthsGapKnown(int $days): bool
    {
        $since = now()->subDays($days)->format('Y-m-d');

        return boolval($this->pmCached('strengths_gap', [$since, PortalWorkDone::mark(), $this->issueStamp()], function () use ($since) {
            return PortalWorkDone::gapKnown($this->issue_table, $this->project_table->table_name, $since);
        }));
    }

    /**
     * The work types of an issue: its categories, else its issue type. The same name in two
     * projects is one work type.
     *
     * @param array<int, mixed> $categories
     * @param mixed $type
     * @return array<string, string> key => label
     */
    protected function strengthsKindsOf(array $categories, $type): array
    {
        if ($this->strengths_meta === null) {
            $is = $this->def['issue'];
            $this->strengths_meta = [
                $this->selectMeta($this->issue_table, array_get($is, 'category'), null)[0],
                $this->selectMeta($this->issue_table, array_get($is, 'type'), null)[0],
            ];
        }
        $out = [];
        foreach ($categories as $id) {
            $label = is_scalar($id) ? strval($this->strengths_meta[0][strval($id)]['l'] ?? '') : '';
            if ($label !== '') {
                $out['c' . md5(PortalStrengths::nameKey($label))] = $label;
            }
        }
        if ($out !== []) {
            return $out;
        }
        $label = is_scalar($type) ? strval($this->strengths_meta[1][strval($type)]['l'] ?? '') : '';
        if ($label === '') {
            return ['none' => strval(PortalDefinition::trans('strengths.kind_none'))];
        }

        return ['t' . md5(PortalStrengths::nameKey($label)) => strval(PortalDefinition::trans('strengths.kind_type', ['name' => $label]))];
    }

    /**
     * @param array<string, mixed> $value the value of an issue
     * @return array<string, string>
     */
    protected function strengthsKinds($value): array
    {
        $is = $this->def['issue'];

        return $this->strengthsKindsOf(array_values((array) array_get($value, array_get($is, 'category'), [])), array_get($value, array_get($is, 'type')));
    }

    /**
     * What each person has open, and how much of it is overdue, in the projects the user can open
     * (the same issues as the list by assignee), not the archived ones.
     *
     * @param array<string, array<string, mixed>> $cards
     * @param array<int, int> $users
     * @return array<int, array{open: int, late: int, latest: int}>
     */
    protected function strengthsLoads(array $cards, array $users): array
    {
        $projects = [];
        foreach ($cards as $card) {
            if (empty($card['archived'])) {
                $projects[] = intval($card['id']);
            }
        }
        if ($projects === []) {
            return [];
        }
        $today = PortalTime::today();
        $all = $this->pmCached('strengths_open', [$this->issueStamp(), $projects, $today], function () use ($projects, $today) {
            $is = $this->def['issue'];
            list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
            $key = PortalValueKey::key($this->issue_table, strval(array_get($is, 'assignees')));
            $due = $this->dashboardQueryKey(array_get($is, 'due'));
            $open = function () use ($projects, $status_meta) {
                $query = $this->issue_table->getValueModel()->query()
                    ->where('parent_type', $this->project_table->table_name)->whereIn('parent_id', $projects);
                $this->strengthsWhereOpen($query, $status_meta);

                return $query;
            };
            $late = $open();
            PortalValueKey::whereFilled($late, $due);
            $late->where($due, '<', $today);
            $out = [];
            foreach (['open' => $open(), 'late' => $late] as $what => $query) {
                foreach ($query->toBase()->get(['id', $key . ' as pm_who']) as $row) {
                    foreach (PortalStrengths::ids(json_decode(strval($row->pm_who), true)) as $user) {
                        $out[$user] = $out[$user] ?? ['open' => 0, 'late' => 0, 'latest' => 0];
                        $out[$user][$what]++;
                        $out[$user]['latest'] = max($out[$user]['latest'], intval($row->id));
                    }
                }
            }

            return $out;
        });

        return array_intersect_key($all, array_flip($users));
    }

    /**
     * @param mixed $query
     * @param array<int|string, mixed> $status_meta
     */
    protected function strengthsWhereOpen($query, array $status_meta): void
    {
        $done = $this->dashboardDoneIds($status_meta) ?: array_map('strval', (array) array_get($this->def, 'done_statuses', []));
        if ($done !== []) {
            $this->dashboardWhereOpen($query, $this->dashboardQueryKey(array_get($this->def, 'issue.status')), $done);
        }
    }

    /** @param mixed $query */
    protected function strengthsWhereNobody($query): void
    {
        $key = PortalValueKey::key($this->issue_table, strval(array_get($this->def, 'issue.assignees')));
        $query->where(function ($w) use ($key) {
            $w->whereNull($key)->orWhereIn($key, ['', '[]', 'null', '[""]', '[null]']);
        });
    }

    // ---- the proposal ------------------------------------------------------------

    /**
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @param array<string, array<string, mixed>> $cards
     * @param array<int, int> $managed
     * @return array<int, array{cell: array<string, mixed>|null, open: int, late: int, busy: bool, latest: int}>
     */
    protected function strengthsCandidates($project, $issue, array $cards, array $managed): array
    {
        $users = $this->strengthsMembers($project);
        $kinds = array_keys($this->strengthsKinds((array) $issue->value));
        $numbers = $this->strengthsTable($managed, $users, PortalStrengths::PERIOD)['numbers'];
        $loads = $this->strengthsLoads($cards, $users);
        $busy = PortalWorkDone::busy(intval($project->id));
        $there = $this->usersFor($users);
        $out = [];
        foreach ($users as $user) {
            if (!isset($there[strval($user)])) {
                continue;
            }
            // two categories: the one the person did more of
            $cell = null;
            foreach ($kinds as $kind) {
                $one = $numbers[$user][$kind] ?? null;
                if ($one !== null && ($cell === null || $one['n'] > $cell['n'])) {
                    $cell = $one;
                }
            }
            $out[$user] = [
                'cell' => $cell, 'open' => $loads[$user]['open'] ?? 0, 'late' => $loads[$user]['late'] ?? 0,
                'busy' => in_array($user, $busy, true), 'latest' => $loads[$user]['latest'] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * One person with the reason, or nobody left. Only that person goes to the browser.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @param array<string, array<string, mixed>> $cards
     * @param array<int, int> $managed
     * @return array{proposal: array<string, mixed>|null}
     */
    protected function strengthsProposal($project, $issue, array $cards, array $managed): array
    {
        $candidates = $this->strengthsCandidates($project, $issue, $cards, $managed);
        $answers = PortalWorkDone::answersOf(intval($issue->id));
        $default = $this->strengthsDefault($issue);
        $user = PortalStrengths::pick($candidates, $answers['refused'], IssueAutofill::assignCap(), $default, $answers['training']);
        if ($user === null) {
            return ['proposal' => null];
        }
        $c = $candidates[$user];
        $n = intval($c['cell']['n'] ?? 0);
        $share = $c['cell']['on_time'] ?? null;
        $words = [
            'kind' => implode(', ', $this->strengthsKinds((array) $issue->value)), 'n' => $n, 'pct' => intval($share), 'open' => $c['open'], 'late' => $c['late'],
        ];
        $why = [];
        if ($user === $default && !$answers['training']) {
            $why[] = 'why_default';
        }
        // what they have to do now first: on most sites it decides more than the work done before
        $why[] = $c['late'] > 0 ? 'why_open_late' : 'why_open';
        $why[] = $n < PortalStrengths::MIN_SAMPLE ? 'why_unknown' : ($share === null ? 'why_done' : 'why_known');

        return ['proposal' => [
            'user' => $user,
            'name' => $this->strengthsName($user),
            'why' => array_map(function ($key) use ($words) {
                return strval(PortalDefinition::trans('strengths.' . $key, $words));
            }, $why),
            // the version read: a Yes after somebody else's change is refused, not written over it
            'updated_at' => strval($issue->updated_at),
        ]];
    }

    /**
     * The default assignee of the issue's first category (as IssueAutofill reads it).
     *
     * @param \Exceedone\Exment\Model\CustomValue $issue
     */
    protected function strengthsDefault($issue): ?int
    {
        $table = CustomTable::getEloquent(array_get($this->def, 'category_table'));
        $category = PortalStrengths::ids(array_get($issue->value, array_get($this->def, 'issue.category')))[0] ?? null;
        $row = isset($table) && $category !== null ? $table->getValueModel()->find($category) : null;

        return isset($row) ? (PortalStrengths::ids(array_get((array) $row->value, PortalSchema::CATEGORY_COLUMNS['default_assignee']))[0] ?? null) : null;
    }
}
