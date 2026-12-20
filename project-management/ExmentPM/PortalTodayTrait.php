<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use ExmentAdminCore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Quick add in plain words, 今日 / 近日 and the inbox (PortalQuickAdd).
 *
 *   GET  quick/parse  what a line would make: the parts read, each with what it found
 *                     (one project / person, a question when more fit, nothing), and whether
 *                     it can be saved
 *   POST quick        make the issue (the same line, and the answers to the questions)
 *   GET  today | upcoming | inbox   the user's own views
 *
 * The issue is made through the portal's own create (LightApiController::create): the right to
 * add an issue to the project, the portal's rules (an assignee has to be on the project), the
 * bells and the mails are those of any new issue. The names are matched against what the user
 * may use only: the projects they may add an issue to (not archived), and on the project, the
 * people who may be assigned (its managers and members). A date dragged to another day is the
 * portal's own update of the issue (lightapi PATCH), which asks for the right to edit it.
 *
 * Depends on PortalTopbarTrait (topbarCards) and PortalDashboardTrait (the query helpers).
 */
trait PortalTodayTrait
{
    /** GET today, upcoming, inbox */
    public function myTasks(Request $request, Content $content, string $view)
    {
        if (PortalSetup::needsSetup()) {
            return redirect(PortalDefinition::url('setup'));
        }
        if (!PortalQuickAdd::allowed() || !isset($this->project_table) || !isset($this->issue_table)
            || !in_array($view, ['today', 'upcoming', 'inbox'], true)) {
            abort(404);
        }
        $title = strval(PortalDefinition::trans('quick.view_' . $view));
        $this->setPageInfo($title, $title, '', $view === 'inbox' ? 'fa-inbox' : 'fa-calendar-check-o');

        $me = intval(\Exment::getUserId());
        $cards = $this->topbarCards();
        $inboxId = PortalInbox::of($me);
        $inbox = $inboxId !== null ? $this->project_table->getValueModel()->find($inboxId) : null;
        $all = $cards;
        if ($inbox !== null) {
            $all[strval($inbox->id)] = $this->quickInboxCard($inbox);
        }

        $today = PortalTime::today();
        $rows = $this->quickViewRows($view, $me, $all, $today, $inbox);

        $days = [];
        $start = new \DateTimeImmutable($today);
        for ($i = 0; $i < PortalQuickAdd::UPCOMING_DAYS; $i++) {
            $days[] = $start->modify('+' . $i . ' day')->format('Y-m-d');
        }

        $issueTable = $this->issue_table->table_name;
        $boot = [
            'view' => $view,
            'me' => $me,
            'today' => $today,
            'days' => $view === 'upcoming' ? $days : [$today],
            'rows' => $rows,
            'limit' => PortalQuickAdd::VIEW_LIMIT,
            'due_col' => strval(array_get($this->def['issue'], 'due')),
            'patch_url' => PortalDefinition::url('lightapi', 'data', $issueTable) . '/',
            'move_base' => $inbox !== null ? PortalDefinition::url($inbox->id, 'issue') . '/' : '',
            'lang' => app()->getLocale(),
        ];

        $topbar = $this->topbarData(null, $cards);
        $topbar['page'] = $view;

        return $this->AdminContent($content)->body(view(PortalDefinition::view('my-tasks'), [
            'boot' => $boot,
            'view' => $view,
            'topbar' => $topbar,
            'urls' => PortalQuickAdd::urls(),
            'has_inbox' => $inbox !== null,
        ]));
    }

    /** GET quick/parse?text=…&drop=[ids]&current=…&pick_project=…&pick_users={"@name": id} */
    public function quickParse(Request $request)
    {
        if (!PortalQuickAdd::allowed() || !isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $r = $this->quickResolve($request);
        unset($r['_project'], $r['_value'], $r['_schedule']);

        return response()->json(['ok' => true] + $r, 200, ['Cache-Control' => 'no-store']);
    }

    /** POST quick: make the issue. */
    public function quickAdd(Request $request)
    {
        if (!PortalQuickAdd::allowed() || !isset($this->project_table) || !isset($this->issue_table)) {
            abort(404);
        }
        $me = intval(\Exment::getUserId());
        $r = $this->quickResolve($request);
        if (!$r['can_save']) {
            $out = $r;
            unset($out['_project'], $out['_value'], $out['_schedule']);

            return response()->json(['ok' => false, 'message' => $r['message'] !== '' ? $r['message'] : strval(PortalDefinition::trans('quick.cannot_save'))] + $out, 422);
        }

        $project = $r['_project'];
        if ($project === 'inbox') {
            [$project, $error] = $this->quickEnsureInbox($me);
            if ($project === null) {
                return response()->json(['ok' => false, 'message' => $error], 422);
            }
        }

        $value = $r['_value'];
        $api = app(LightApiController::class);
        \Exceedone\Exment\Middleware\Morph::defineMorphMap();
        $table = $this->issue_table->table_name;
        $parent = ['parent_id' => intval($project->id), 'parent_type' => $this->project_table->table_name];

        // the defaults of the project's create form first (its first status, its first type)
        try {
            $form = $api->createForm(Request::create('', 'GET', $parent), $table)->getData(true);
            $defaults = (array) array_get($form, 'row.value', []);
        } catch (\Throwable $e) {
            $defaults = [];
        }
        $value = array_merge($defaults, $value);

        $made = $api->create(Request::create('', 'POST', $parent + ['value' => $value]), $table);
        $body = $made->getData(true);
        if ($made->getStatusCode() !== 200 || empty($body['ok']) || empty($body['id'])) {
            $fields = (array) array_get($body, 'fields', []);
            $message = !empty($fields) ? implode(' ', array_map('strval', array_values($fields)))
                : strval(array_get($body, 'message', PortalDefinition::trans('quick.save_failed')));

            return response()->json(['ok' => false, 'message' => $message], $made->getStatusCode() === 200 ? 422 : $made->getStatusCode());
        }

        $issue = $this->issue_table->getValueModel()->find(intval($body['id']));
        $message = strval(PortalDefinition::trans(PortalInbox::isInbox($project->id) ? 'quick.added_inbox' : 'quick.added', [
            'name' => strval($project->getLabel()),
        ]));

        // a repeat the issue's own recurrence cannot say: a recurring schedule of the project, with
        // this issue as its template and its first date (so the schedule does not make it again)
        $scheduleUrl = '';
        if (!empty($r['_schedule'])) {
            $s = $r['_schedule'];
            [$sid, $errors] = PortalSchedule::save(intval($project->id), null, $s['form'] + [
                'name' => mb_substr(strval($r['title']), 0, 100),
                'template' => intval($body['id']),
                'start_date' => $s['first'],
                'end_date' => '',
                'rdates' => '',
                'shift' => BusinessCalendar::KEEP,
                'lead_days' => 7,
                // on only once its first date is this issue's (a run in between would make it again)
                'enabled' => 0,
            ], $me, $this->issue_table);
            if ($sid !== null && PortalSchedule::adopt(intval($sid), $s['first'], intval($body['id']))) {
                PortalSchedule::enable(intval($sid));
                $message .= ' ' . strval(PortalDefinition::trans('quick.added_schedule'));
                $scheduleUrl = PortalDefinition::url($project->id, 'schedules');
            } else {
                if ($sid !== null) {
                    // the first date could not be tied to this issue: the schedule would make it twice
                    PortalSchedule::delete(intval($project->id), intval($sid));
                }
                $message .= ' ' . strval(PortalDefinition::trans('quick.schedule_failed', ['error' => implode(' ', (array) $errors)]));
            }
        }

        return response()->json([
            'ok' => true,
            'id' => intval($body['id']),
            'url' => $issue !== null ? $this->issueUrl($project, $issue) : PortalDefinition::projectUrl($project),
            'key' => $issue !== null ? $this->issueKey($project, $issue->id) : '',
            'inbox' => PortalInbox::isInbox($project->id),
            'schedule_url' => $scheduleUrl,
            'message' => $message,
        ]);
    }

    /**
     * Read the line and find what it names, as the user may use it.
     *
     * @return array<string, mixed> title, chips, project, can_save, message, repeat; and for
     *         quickAdd: _project (a project row, 'inbox' or null) and _value (the issue's values)
     */
    protected function quickResolve(Request $request): array
    {
        $me = intval(\Exment::getUserId());
        $is = (array) $this->def['issue'];
        $text = mb_substr(strval(is_scalar($request->input('text')) ? $request->input('text') : ''), 0, PortalQuickAdd::MAX_TEXT);
        // drop and pick_users come as JSON (a name may hold a dot or a space)
        $json = function ($v) {
            if (is_string($v)) {
                $v = json_decode($v, true);
            }

            return is_array($v) ? $v : [];
        };
        $drop = array_values(array_filter($json($request->input('drop')), 'is_string'));
        $picksUsers = array_filter($json($request->input('pick_users')), 'is_scalar');
        $pickProject = $request->input('pick_project');
        $current = $request->input('current');

        $c = PortalTime::now();
        $now = new \DateTimeImmutable($c->format('Y-m-d H:i:s'), $c->getTimezone());
        $parsed = QuickAddParser::parse($text, $now, $drop);

        // the projects the user may add an issue to (the bar's own list, without the inboxes)
        $addable = [];
        foreach ($this->topbarCards() as $card) {
            if (!empty($card['can_add']) && empty($card['archived'])) {
                $addable[strval($card['id'])] = $card;
            }
        }
        $chips = [];
        $message = '';
        $ask = false;
        $none = false;
        $project = null;
        $projectInfo = null;

        $projectPart = null;
        foreach ($parsed['parts'] as $part) {
            if ($part['kind'] === 'project') {
                $projectPart = $part;
            }
        }
        if ($projectPart !== null) {
            $chip = $this->quickChip($projectPart);
            $picked = is_scalar($pickProject) ? strval($pickProject) : '';
            if ($picked !== '' && isset($addable[$picked])) {
                $found = ['state' => 'one', 'id' => $picked];
            } else {
                $candidates = [];
                foreach ($addable as $id => $card) {
                    $candidates[] = ['id' => strval($id), 'names' => [$card['name'], $card['key']]];
                }
                $found = QuickAddParser::match(strval($projectPart['value']), $candidates);
            }
            if ($found['state'] === 'one') {
                $card = $addable[strval($found['id'])];
                $chip['state'] = 'ok';
                $chip['label'] = $card['name'];
                $projectInfo = ['id' => strval($card['id']), 'name' => $card['name'], 'key' => $card['key'], 'inbox' => false];
            } elseif ($found['state'] === 'many') {
                $chip['state'] = 'ask';
                $chip['choices'] = array_map(function ($id) use ($addable) {
                    return ['id' => strval($id), 'label' => $addable[strval($id)]['name'], 'sub' => $addable[strval($id)]['key']];
                }, $found['ids']);
                $ask = true;
            } else {
                $chip['state'] = 'none';
                $chip['label'] = strval(PortalDefinition::trans('quick.no_project', ['name' => $projectPart['value']]));
                $none = true;
            }
            $chips[] = $chip;
        } else {
            $cur = is_scalar($current) ? strval($current) : '';
            if ($cur !== '' && isset($addable[$cur])) {
                $card = $addable[$cur];
                $projectInfo = ['id' => strval($card['id']), 'name' => $card['name'], 'key' => $card['key'], 'inbox' => false, 'implied' => true];
            } elseif ($this->quickInboxPossible($me)) {
                $projectInfo = ['id' => PortalInbox::of($me) !== null ? strval(PortalInbox::of($me)) : '', 'name' => strval(PortalDefinition::trans('quick.inbox')), 'key' => '', 'inbox' => true, 'implied' => true];
            } else {
                $message = strval(PortalDefinition::trans('quick.need_project'));
                $none = true;
            }
        }
        if ($projectInfo !== null) {
            $project = !empty($projectInfo['inbox']) ? 'inbox' : $this->project_table->getValueModel()->find(intval($projectInfo['id']));
            if ($project === null) {
                $projectInfo = null;
                $none = true;
            }
        }

        // people: the project's managers and members (the inbox: the user alone)
        $assignees = [];
        $people = [];
        $peopleRead = false;
        foreach ($parsed['parts'] as $part) {
            if ($part['kind'] !== 'assignee') {
                continue;
            }
            $chip = $this->quickChip($part);
            if ($project === null) {
                // nothing to look in until the project is known
                $chip['state'] = 'wait';
                $chip['label'] = strval($part['value']);
                $chips[] = $chip;
                continue;
            }
            if (!$peopleRead) {
                $people = $this->quickPeople($project === 'inbox' ? null : $project, $me);
                $peopleRead = true;
            }
            $picked = array_get($picksUsers, $part['text']);
            if ($picked !== null && isset($people[strval($picked)])) {
                $found = ['state' => 'one', 'id' => strval($picked)];
            } else {
                $candidates = [];
                foreach ($people as $id => $p) {
                    $candidates[] = ['id' => strval($id), 'names' => $p['names']];
                }
                $found = QuickAddParser::match(strval($part['value']), $candidates);
            }
            if ($found['state'] === 'one') {
                $chip['state'] = 'ok';
                $chip['label'] = $people[strval($found['id'])]['name'];
                $assignees[] = strval($found['id']);
            } elseif ($found['state'] === 'many') {
                $chip['state'] = 'ask';
                $chip['choices'] = array_map(function ($id) use ($people) {
                    return ['id' => strval($id), 'label' => $people[strval($id)]['name'], 'sub' => $people[strval($id)]['code']];
                }, $found['ids']);
                $ask = true;
            } else {
                $chip['state'] = 'none';
                $chip['label'] = strval(PortalDefinition::trans($project === 'inbox' ? 'quick.inbox_only_me' : 'quick.no_person', ['name' => $part['value']]));
                $none = true;
            }
            $chips[] = $chip;
        }

        // the rest: the priority (the n-th of the list, the most urgent first), the date and time
        $value = [];
        $hasDueTime = CustomColumn::getEloquent(strval(array_get($this->def, 'issue_extra.due_time', 'due_time')), $this->issue_table) !== null;
        foreach ($parsed['parts'] as $part) {
            if ($part['kind'] === 'priority') {
                $chip = $this->quickChip($part);
                list($meta, $order) = $this->selectMeta($this->issue_table, array_get($is, 'priority'), null);
                $id = $order[intval($part['value']) - 1] ?? null;
                if ($id !== null) {
                    $chip['state'] = 'ok';
                    $chip['label'] = strval(array_get($meta, $id . '.l', ''));
                    $chip['color'] = strval(array_get($meta, $id . '.c', ''));
                    $value[array_get($is, 'priority')] = $id;
                } else {
                    $chip['state'] = 'none';
                    $chip['label'] = strval(PortalDefinition::trans('quick.no_priority', ['n' => $part['value']]));
                    $none = true;
                }
                $chips[] = $chip;
            } elseif ($part['kind'] === 'due') {
                $value[array_get($is, 'due')] = $part['value'];
                if (empty($part['implied'])) {
                    $chip = $this->quickChip($part);
                    $chip['state'] = 'ok';
                    $chips[] = $chip;
                }
            } elseif ($part['kind'] === 'time') {
                $chip = $this->quickChip($part);
                if ($hasDueTime) {
                    $chip['state'] = 'ok';
                    $value[strval(array_get($this->def, 'issue_extra.due_time', 'due_time'))] = $part['value'];
                } else {
                    $chip['state'] = 'none';
                    $chip['label'] = strval(PortalDefinition::trans('quick.no_time'));
                    $none = true;
                }
                $chips[] = $chip;
            }
        }

        // the repeat: the issue's own recurrence when one of its kinds says exactly the same, or a
        // recurring schedule of the project (the project's managers, while schedules are on)
        $schedule = null;
        foreach ($parsed['parts'] as $part) {
            if ($part['kind'] !== 'repeat') {
                continue;
            }
            $chip = $this->quickChip($part);
            $rv = (array) $part['value'];
            $error = isset($rv['error']) ? 'rep_err_' . $rv['error'] : null;
            $how = null;
            if ($error === null) {
                $chip['label'] = $this->quickRepeatLabel((array) $rv['form']);
                $chip['first'] = strval($rv['first']);
                $recurColumn = PortalRecurrence::columnName();
                if (!empty($rv['simple']) && CustomColumn::getEloquent($recurColumn, $this->issue_table) !== null) {
                    $how = 'issue';
                    $value[$recurColumn] = strval($rv['simple']);
                } elseif ($project === null) {
                    $how = 'wait';
                } elseif ($project === 'inbox') {
                    $error = 'rep_err_inbox';
                } elseif (!PortalSchedule::enabled()) {
                    $error = 'rep_err_schedule_off';
                } elseif (!PortalMembership::canManage($project) || !PortalSchedule::saverMayAdd($project, $me, $this->issue_table)) {
                    $error = 'rep_err_manager';
                } else {
                    $how = 'schedule';
                    $schedule = ['form' => (array) $rv['form'], 'first' => strval($rv['first'])];
                }
            }
            if ($error !== null) {
                $chip['state'] = 'none';
                $chip['label'] = strval(PortalDefinition::trans('quick.' . $error));
                $none = true;
            } else {
                $chip['state'] = $how === 'wait' ? 'wait' : 'ok';
                $chip['how'] = $how;
                $chip['note'] = $how === 'wait' ? '' : strval(PortalDefinition::trans('quick.rep_as_' . $how));
            }
            unset($chip['value']);
            $chips[] = $chip;
        }

        // the inbox is the user's own: its issues are theirs
        if ($project === 'inbox' && empty($assignees)) {
            $assignees = [strval($me)];
        }
        if (!empty($assignees)) {
            $value[array_get($is, 'assignees')] = array_values(array_unique($assignees));
        }
        $value[array_get($is, 'subject')] = $parsed['title'];
        unset($value['']);

        $order = array_flip(QuickAddParser::KINDS);
        usort($chips, function ($a, $b) use ($order) {
            return ($order[$a['kind']] ?? 9) <=> ($order[$b['kind']] ?? 9);
        });

        if ($message === '' && $parsed['title'] === '' && trim($text) !== '') {
            $message = strval(PortalDefinition::trans('quick.need_title'));
        }

        return [
            'title' => $parsed['title'],
            'chips' => $chips,
            'project' => $projectInfo,
            'repeat' => $parsed['repeat'],
            'can_save' => $parsed['title'] !== '' && $project !== null && !$ask && !$none,
            'message' => $message,
            '_project' => $project,
            '_value' => $value,
            '_schedule' => $schedule,
        ];
    }

    /**
     * A repeat in words, from the fields of the schedule form (QuickAddRepeat): 毎週 月曜・水曜,
     * 毎月 第2火曜, Every 3 days.
     *
     * @param array<string, mixed> $form
     */
    protected function quickRepeatLabel(array $form): string
    {
        $t = function (string $key, array $args = []) {
            return strval(PortalDefinition::trans('quick.' . $key, $args));
        };
        $wd = function ($code) use ($t) {
            return $t('wd_' . strtolower(strval($code)));
        };
        $n = intval($form['interval'] ?? 1);
        $day = function () use ($form, $t, $wd) {
            if (($form['by'] ?? 'day') === 'nth') {
                $nth = intval($form['nth'] ?? 1);

                return $t('rep_nth', ['nth' => $t($nth === -1 ? 'nth_last' : 'nth_' . $nth), 'wd' => $wd($form['weekday'] ?? '')]);
            }
            $d = intval($form['monthday'] ?? 1);

            return $d === -1 ? $t('rep_last_day') : $t('rep_day', ['d' => $d]);
        };
        switch ($form['kind'] ?? '') {
            case 'daily':
                return $n > 1 ? $t('rep_days', ['n' => $n]) : $t('rep_daily');
            case 'weekly':
                $days = array_values((array) ($form['weekdays'] ?? []));
                if ($n === 1 && $days === QuickAddRepeat::WEEKDAYS) {
                    return $t('rep_weekdays');
                }
                $list = implode($t('wd_join'), array_map($wd, $days));

                return $n > 1 ? $t('rep_weeks', ['n' => $n, 'days' => $list]) : $t('rep_weekly', ['days' => $list]);
            case 'monthly':
                return $n > 1 ? $t('rep_months', ['n' => $n, 'day' => $day()]) : $t('rep_monthly', ['day' => $day()]);
            case 'yearly':
                return $t('rep_yearly', ['m' => intval($form['month'] ?? 1), 'day' => $day()]);
        }

        return '';
    }

    /** @param array<string, mixed> $part */
    protected function quickChip(array $part): array
    {
        return ['kind' => $part['kind'], 'id' => $part['id'], 'text' => $part['text'], 'value' => $part['value'], 'state' => 'ok', 'label' => ''];
    }

    /**
     * The people who may be assigned on the project: its managers and members, by id, with
     * the names they are found by (the name, the code, the mail; and 自分 / me for the user).
     * The inbox (null): the user alone.
     *
     * @return array<string, array{name: string, code: string, names: array<int, string>}>
     */
    protected function quickPeople($project, int $me): array
    {
        $ids = [$me];
        if ($project !== null) {
            $roles = PortalMembership::roles((array) $project->value);
            $ids = [];
            foreach ($roles as $id => $role) {
                if (in_array($role, PortalMembership::EDITORS, true)) {
                    $ids[] = intval($id);
                }
            }
        }
        $out = [];
        $users = CustomTable::getEloquent(SystemTableName::USER);
        if ($users === null || empty($ids)) {
            return [];
        }
        foreach ($users->getValueModel()->newQuery()->whereIn('id', $ids)->get() as $u) {
            $name = strval($u->getLabel());
            $code = strval(array_get($u->value, 'user_code', ''));
            $mail = strval(array_get($u->value, 'email', ''));
            $names = [$name, $code, $mail, strval(strtok($mail, '@'))];
            if (intval($u->id) === $me) {
                $names = array_merge($names, ['me', '自分', 'じぶん', '私', 'わたし', strval(PortalDefinition::trans('quick.me'))]);
            }
            $out[strval($u->id)] = ['name' => $name, 'code' => $code, 'names' => array_values(array_filter($names, 'strlen'))];
        }

        return $out;
    }

    /** Whether the user has an inbox or may have one made (may add a project). */
    protected function quickInboxPossible(int $me): bool
    {
        if (!PortalInbox::ready() || $me <= 0) {
            return false;
        }
        if (PortalInbox::of($me) !== null) {
            return true;
        }

        return $this->project_table->enableCreate(true) === true;
    }

    /**
     * The user's inbox project, made the first time (as the user, through the portal's create of
     * a project: their right to add a project is asked).
     *
     * @return array{0: \Exceedone\Exment\Model\CustomValue|null, 1: string} the project, or the reason
     */
    protected function quickEnsureInbox(int $me): array
    {
        $failed = strval(PortalDefinition::trans('quick.inbox_failed'));
        $id = PortalInbox::of($me);
        if ($id !== null) {
            $row = $this->project_table->getValueModel()->find($id);
            if ($row !== null) {
                return [$row, ''];
            }
        }
        if ($this->project_table->enableCreate(true) !== true) {
            return [null, strval(PortalDefinition::trans('quick.inbox_no_right'))];
        }
        if (!PortalInbox::claim($me)) {
            return [null, $failed];
        }
        try {
            $pj = (array) $this->def['project'];
            $user = \Exment::user();
            $value = $this->projectCreateDefaults();
            $value[array_get($pj, 'name', 'name')] = strval(PortalDefinition::trans('quick.inbox_name', ['name' => $user && $user->base_user ? strval($user->base_user->getLabel()) : strval($me)]));
            // the files, the wiki and the chart are not for an inbox
            foreach (['use_file', 'use_wiki', 'use_gantt'] as $switch) {
                if (CustomColumn::getEloquent($switch, $this->project_table) !== null) {
                    $value[$switch] = '0';
                }
            }
            $keyColumn = array_get($pj, 'key', 'project_code');
            $api = app(LightApiController::class);
            \Exceedone\Exment\Middleware\Morph::defineMorphMap();
            $made = null;
            for ($try = 1; $try <= 5; $try++) {
                $code = PortalInbox::code($me, $try);
                $taken = $this->project_table->getValueModel()->newQueryWithoutScopes()
                    ->where(PortalValueKey::key($this->project_table, $keyColumn), $code)->exists();
                if ($taken) {
                    continue;
                }
                $value[$keyColumn] = $code;
                $made = $api->create(Request::create('', 'POST', ['value' => $value]), $this->project_table->table_name);
                break;
            }
            $body = $made !== null ? $made->getData(true) : [];
            if ($made === null || $made->getStatusCode() !== 200 || empty($body['id'])) {
                PortalInbox::release($me);
                Log::warning('ExmentPM inbox of user ' . $me . ' not made: ' . json_encode(array_get($body, 'fields', array_get($body, 'error', ''))));

                return [null, $failed];
            }
            PortalInbox::made($me, intval($body['id']));
            // the shares of the projects were read for this request before the inbox was there
            // (topbarCards): read them again, or the first issue of the inbox is refused
            \Exceedone\Exment\Model\System::clearRequestSession(sprintf(\Exceedone\Exment\Model\Define::SYSTEM_KEY_SESSION_GRID_AUTHORITABLE, $this->project_table->id));
            $row = $this->project_table->getValueModel()->find(intval($body['id']));

            return [$row, $row === null ? $failed : ''];
        } catch (\Throwable $e) {
            PortalInbox::release($me);
            Log::error('ExmentPM inbox of user ' . $me . ': ' . $e->getMessage());

            return [null, $failed];
        }
    }

    /**
     * The login user's own inbox as a card keyed by id, for the lists that are the user's own (the
     * dashboard's "my issues" tabs, the bar's search), or none. Only its owner gets it: the
     * inbox of somebody else is never added, whatever the shares say.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function ownInboxCards(): array
    {
        if (!isset($this->project_table)) {
            return [];
        }
        $me = intval(\Exment::getUserId());
        $id = $me > 0 && PortalInbox::ready() ? PortalInbox::of($me) : null;
        if ($id === null) {
            return [];
        }
        $row = $this->project_table->getValueModel()->find($id);
        if ($row === null || !$this->project_table->hasPermissionData($row)) {
            return [];
        }

        return [strval($row->id) => $this->quickInboxCard($row)];
    }

    /** The card of the user's inbox, in the shape of topbarCards() (for dashboardRow). */
    protected function quickInboxCard($inbox): array
    {
        return [
            'id' => $inbox->id,
            'name' => strval(PortalDefinition::trans('quick.inbox')),
            'key' => strtoupper(strval(array_get($inbox->value, array_get($this->def['project'], 'key'), ''))),
            'url' => PortalDefinition::projectUrl($inbox),
            'starred' => false,
            'archived' => false,
            'parent_id' => '',
            'order' => '',
            'can_add' => true,
        ];
    }

    /**
     * The rows of a view: the user's open issues due up to today (today), in the next days
     * and before (upcoming), or the open issues of the inbox (inbox), as the dashboard draws
     * them, with whether the user may change the date and the time on the due date.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<int, array<string, mixed>>
     */
    protected function quickViewRows(string $view, int $me, array $cards, string $today, $inbox): array
    {
        $is = (array) $this->def['issue'];
        list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
        list($priority_meta) = $this->selectMeta($this->issue_table, array_get($is, 'priority'), null);
        $done_ids = $this->dashboardDoneIds($status_meta);
        $status_key = $this->dashboardQueryKey(array_get($is, 'status'));
        $due_key = $this->dashboardQueryKey(array_get($is, 'due'));
        $assignee_key = $this->dashboardQueryKey(array_get($is, 'assignees'));
        $timeColumn = strval(array_get($this->def, 'issue_extra.due_time', 'due_time'));

        $query = $this->dashboardLean($this->issue_table->getValueModel()->query())
            ->where('parent_type', $this->project_table->table_name);
        if (!empty($done_ids)) {
            $this->dashboardWhereOpen($query, $status_key, $done_ids);
        }
        if ($view === 'inbox') {
            if ($inbox === null) {
                return [];
            }
            $query->where('parent_id', $inbox->id);
            $issues = static::takeSorted($query->orderBy('id', 'desc'), PortalQuickAdd::VIEW_LIMIT);
        } else {
            $last = $view === 'upcoming'
                ? (new \DateTimeImmutable($today))->modify('+' . (PortalQuickAdd::UPCOMING_DAYS - 1) . ' day')->format('Y-m-d')
                : $today;
            $query->whereInArrayString($assignee_key, $me)
                ->whereNotNull($due_key)
                ->where($due_key, '<=', $last);
            // the newest first, so a long tail of old overdue issues is what is cut
            $issues = static::takeSorted($query->orderBy($due_key, 'desc'), PortalQuickAdd::VIEW_LIMIT);
        }
        $this->issue_table->setGridAuthoritable($issues);

        $out = [];
        foreach ($issues as $issue) {
            $row = $this->dashboardRow($issue, $cards, $status_meta, $priority_meta, $is, $today);
            // no project to link it to, or (the dated views) no date after all
            if ($row === null || ($view !== 'inbox' && $row['due'] === null)) {
                continue;
            }
            $time = trim(strval(array_get($issue->value, $timeColumn, '')));
            $row['time'] = preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) ? sprintf('%02d:%s', intval($m[1]), $m[2]) : '';
            $row['can_edit'] = PortalDefinition::enableEdit($issue, true) === true;
            $row['inbox'] = PortalInbox::isInbox($issue->parent_id);
            $out[] = $row;
        }
        $out = $this->dashboardParents($out, $cards);
        usort($out, function ($a, $b) {
            return [strval($a['due']), $a['time'] === '' ? '99' : $a['time'], intval($a['id'])]
                <=> [strval($b['due']), $b['time'] === '' ? '99' : $b['time'], intval($b['id'])];
        });

        return $out;
    }
}
