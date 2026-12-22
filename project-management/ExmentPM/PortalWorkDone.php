<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomTable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What was finished, copied out of the history of the issues into a small table
 * (pm_portal_work_done: a row per completion and assignee), so that no page reads the history to
 * count it. Only the issues that changed since the last reading are read again: at night by the
 * batch, and after a page of the feature when the last reading is a while ago. A history cut
 * short by Exment (100 changes an issue) loses nothing already copied.
 *
 * A feature of Feature management, off at first: off, nothing is read and nothing is shown.
 */
class PortalWorkDone
{
    const FEATURE = 'exment_pm.strengths';
    const FEATURES = 'Exceedone\Exment\Services\Features';

    const DONE = 'pm_portal_work_done';
    const MARKS = 'pm_portal_work_marks';
    const ANSWERS = 'pm_portal_assign_answers';

    /** The hour (of the server) from which the batch reads the history once a day. */
    const NIGHT_HOUR = 3;

    /** A page of the feature reads on when the last reading is older than this. */
    const STALE_MINUTES = 30;

    /** Changes looked at in one step, and issues read together. */
    const STEP = 2000;
    const CHUNK = 20;

    /** Changes before the mark looked at again: a slower save may have got an earlier number. */
    const OVERLAP = 50;

    const LOCK_SECONDS = 300;

    /** The reasons to close that say the work was not done (PortalSchema::resolutionKeys). */
    const NOT_DONE = ['wontfix', 'invalid', 'duplicate', 'cannot_reproduce', 'pending'];

    public static function registerFeature(): void
    {
        if (!class_exists(static::FEATURES)) {
            return;
        }
        try {
            call_user_func([static::FEATURES, 'register'], static::FEATURE, [
                'label' => PortalDefinition::featureWord('strengths.feature'),
                'description' => PortalDefinition::featureWord('strengths.feature_help'),
                'who' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ExmentPM could not register the strengths feature: ' . $e->getMessage());
        }
    }

    public static function enabled(): bool
    {
        if (class_exists(static::FEATURES)) {
            try {
                return boolval(call_user_func([static::FEATURES, 'enabled'], static::FEATURE)) && static::exists();
            } catch (\Throwable $e) {
                return false;
            }
        }

        return IssueAutofill::flag('strengths_on', false) && static::exists();
    }

    public static function exists(): bool
    {
        try {
            return PortalTables::hasTable(static::DONE) && PortalTables::hasTable(static::MARKS) && PortalTables::hasTable(static::ANSWERS);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ---- when to read ------------------------------------------------------

    /** @return array{id: int, read_at: string|null} how far the history was read, and when to its end */
    public static function mark(): array
    {
        $row = DB::table(static::MARKS)->orderBy('id')->first();

        return ['id' => intval($row->last_revision_id ?? 0), 'read_at' => isset($row->read_at) ? strval($row->read_at) : null];
    }

    /** Whether the history was read to its end once: before that there is nothing to show. */
    public static function ready(): bool
    {
        return static::mark()['read_at'] !== null;
    }

    /** Whether the batch has the night's reading to do now. */
    public static function batchDue(): bool
    {
        if (!static::enabled()) {
            return false;
        }
        $at = static::mark()['read_at'];

        return $at === null || (intval(now()->format('G')) >= static::NIGHT_HOUR && substr($at, 0, 10) !== now()->format('Y-m-d'));
    }

    /** Read on after the answer of a page, when the last reading is a while ago. Never throws. */
    public static function tick(): void
    {
        try {
            $at = static::mark()['read_at'];
            if ($at !== null && strtotime($at) > now()->getTimestamp() - static::STALE_MINUTES * 60) {
                return;
            }
            app()->terminating(function () {
                static::refresh(20);
            });
        } catch (\Throwable $e) {
            Log::warning('ExmentPM strengths: ' . $e->getMessage());
        }
    }

    /**
     * Read the changes since the last reading, for $seconds at most.
     *
     * @return bool whether it got to the end
     */
    public static function refresh(float $seconds): bool
    {
        $key = 'pmportal_work_done:' . DB::connection()->getDatabaseName();
        try {
            if (!Cache::add($key, 1, static::LOCK_SECONDS)) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }
        try {
            return static::read(microtime(true) + $seconds);
        } catch (\Throwable $e) {
            Log::error('ExmentPM strengths: the history could not be read: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        } finally {
            Cache::forget($key);
        }
    }

    protected static function read(float $until): bool
    {
        $def = PortalDefinition::config();
        $table = CustomTable::getEloquent(array_get($def, 'issue_table'));
        if (!isset($table)) {
            return false;
        }
        $type = strval($table->table_name);
        $last = static::mark()['id'];
        // the history starts again at 1 (exment:refreshdata, a data migration): so does the copy
        if ($last > 0 && intval(DB::table('revisions')->max('id')) < $last) {
            DB::table(static::DONE)->delete();
            $last = 0;
        }
        // (nothing to look at again while the first reading is on its way)
        $from = static::ready() ? max(0, $last - static::OVERLAP) : $last;
        $words = static::words($def);
        while (true) {
            $found = DB::table('revisions')->where('revisionable_type', $type)->where('id', '>', $from)
                ->orderBy('id')->limit(static::STEP)->pluck('revisionable_id', 'id')->all();
            if (empty($found)) {
                break;
            }
            $copied = [];
            foreach (array_chunk(array_values(array_unique(array_map('intval', $found))), static::CHUNK) as $chunk) {
                static::copy($table, $type, $chunk, $def, $words);
                $copied += array_flip($chunk);
                if (microtime(true) > $until) {
                    // out of time: the mark goes to the last change whose issue was copied
                    foreach ($found as $revision => $issue) {
                        if (!isset($copied[intval($issue)])) {
                            break;
                        }
                        $from = intval($revision);
                    }
                    static::keepMark(max($last, $from), false);

                    return false;
                }
            }
            $from = intval(array_key_last($found));
            static::keepMark(max($last, $from), false);
        }
        static::keepMark(max($last, $from), true);

        return true;
    }

    protected static function keepMark(int $id, bool $end): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $set = ['last_revision_id' => $id, 'updated_at' => $now] + ($end ? ['read_at' => $now] : []);
        $row = DB::table(static::MARKS)->orderBy('id')->first();
        if ($row === null) {
            DB::table(static::MARKS)->insert($set + ['created_at' => $now]);
        } else {
            DB::table(static::MARKS)->where('id', $row->id)->update($set);
        }
    }

    /**
     * The statuses that mean done, and the reasons to close without the work.
     *
     * @param array<string, mixed> $def
     * @return array{done: array<int|string, bool>, not_done: array<int|string, bool>}
     */
    protected static function words(array $def): array
    {
        $done = [];
        foreach ((array) array_get($def, 'done_statuses', []) as $word) {
            $done[strval($word)] = true;
        }
        $status = CustomTable::getEloquent(array_get($def, 'status_table'));
        $flag = strval(array_get($def, 'status_row.done', array_get(PortalSchema::COLUMNS, 'status.done', 'is_done')));
        foreach (isset($status) ? $status->getValueModel()->newQueryWithoutScopes()->get() : [] as $row) {
            if (boolval(array_get((array) $row->value, $flag))) {
                $done[strval($row->id)] = true;
            }
        }
        $names = [];
        foreach (static::NOT_DONE as $key) {
            $names[] = strval(PortalDefinition::trans('schema.values.resolution.' . $key));
        }
        $notDone = [];
        $reasons = CustomTable::getEloquent(array_get($def, 'resolution_table'));
        $name = strval(array_get(PortalSchema::COLUMNS, 'resolution.name', 'name'));
        foreach (isset($reasons) ? $reasons->getValueModel()->newQueryWithoutScopes()->get() : [] as $row) {
            if (in_array(strval(array_get((array) $row->value, $name)), $names, true)) {
                $notDone[strval($row->id)] = true;
            }
        }

        return ['done' => $done, 'not_done' => $notDone];
    }

    /**
     * Read the history of some issues again and put their rows in place.
     *
     * @param array<int, int> $ids
     * @param array<string, mixed> $def
     * @param array{done: array<int|string, bool>, not_done: array<int|string, bool>} $words
     */
    protected static function copy(CustomTable $table, string $type, array $ids, array $def, array $words): void
    {
        $is = (array) $def['issue'];
        $columns = ['status' => strval(array_get($is, 'status')), 'assignees' => strval(array_get($is, 'assignees')), 'due' => strval(array_get($is, 'due'))];
        // hidden changes too: hiding one from the screen does not change what happened
        $history = [];
        foreach (DB::table('revisions')->where('revisionable_type', $type)->whereIn('revisionable_id', $ids)
            ->orderBy('id')->get(['id', 'revisionable_id', 'old_value', 'new_value', 'created_at']) as $r) {
            $old = json_decode(strval($r->old_value), true);
            $new = json_decode(strval($r->new_value), true);
            if (!is_array($new)) {
                continue;
            }
            $pick = function ($value) use ($columns) {
                return is_array($value) && $value !== [] ? array_intersect_key($value, array_flip($columns)) + ['' => 1] : [];
            };
            $history[intval($r->revisionable_id)][] = ['id' => intval($r->id), 'at' => strval($r->created_at), 'old' => $pick($old), 'new' => $pick($new)];
        }
        $issues = [];
        foreach ($table->getValueModel()->newQueryWithoutScopes()->whereIn('id', $ids)->whereNull('deleted_at')->get() as $issue) {
            $issues[intval($issue->id)] = (array) $issue->value;
        }
        $now = now()->format('Y-m-d H:i:s');
        foreach ($ids as $id) {
            if (!isset($issues[$id])) {
                DB::table(static::DONE)->where('issue_id', $id)->delete();
                continue;
            }
            $value = $issues[$id];
            $revisions = $history[$id] ?? [];
            if ($revisions === []) {
                continue;
            }
            $ends = PortalStrengths::completions($revisions, $words['done'], $columns, PortalStrengths::ids(array_get($value, $columns['assignees'])));
            $status = array_get($value, $columns['status']);
            $isDone = is_scalar($status) && isset($words['done'][strval($status)]);
            $resolution = array_get($value, PortalSchema::ISSUE_COLUMNS['resolution']);
            $resolution = is_array($resolution) ? reset($resolution) : $resolution;
            $kind = array_get($value, strval(array_get($is, 'type')));
            $common = [
                'estimate_h' => static::hours(array_get($value, strval(array_get($is, 'estimate')))),
                'actual_h' => static::hours(array_get($value, strval(array_get($is, 'actual')))),
                'type_key' => is_scalar($kind) && strval($kind) !== '' ? mb_substr(strval($kind), 0, 100) : null,
                'category_keys' => json_encode(array_map('strval', array_values(array_filter((array) array_get($value, strval(array_get($is, 'category')), []), 'is_scalar')))),
                'not_done' => is_scalar($resolution) && isset($words['not_done'][strval($resolution)]),
                'updated_at' => $now,
            ];
            $rows = [];
            foreach ($ends as $n => $end) {
                foreach ($end['users'] as $user => $onTime) {
                    $rows[] = $common + [
                        'issue_id' => $id, 'user_id' => $user, 'revision_id' => $end['rev'], 'done_at' => $end['at'], 'due_date' => $end['due'],
                        'on_time' => $onTime, 'reopened_at' => $end['back'],
                        'is_last' => $isDone && $n === count($ends) - 1 && $end['back'] === null,
                        'people' => count($end['users']), 'created_at' => $now,
                    ];
                }
            }
            DB::transaction(function () use ($id, $revisions, $rows, $common, $isDone) {
                // the rows older than the oldest change Exment still keeps stay
                DB::table(static::DONE)->where('issue_id', $id)->where('revision_id', '>=', $revisions[0]['id'])->delete();
                $older = DB::table(static::DONE)->where('issue_id', $id);
                if ($rows !== [] || !$isDone) {
                    (clone $older)->update($common + ['is_last' => false]);
                } else {
                    $older->update($common);
                }
                if ($rows !== []) {
                    DB::table(static::DONE)->insert($rows);
                }
            });
        }
    }

    /** @param mixed $raw */
    protected static function hours($raw): ?float
    {
        return is_numeric($raw) && floatval($raw) > 0 && floatval($raw) < 1000000 ? round(floatval($raw), 2) : null;
    }

    // ---- what the pages read -------------------------------------------------

    /**
     * Whether anybody on the site has enough finished issues with hours to compare (estimate and
     * actual, one assignee) since a day: MIN_SAMPLE or more of one person. Without it, the page
     * leaves the gap to the estimate out (it would be "not known yet" everywhere).
     */
    public static function gapKnown(CustomTable $issueTable, string $projectType, string $since): bool
    {
        $rows = DB::table(static::DONE . ' as w')
            ->join(getDBTableName($issueTable) . ' as i', 'i.id', '=', 'w.issue_id')
            ->whereNull('i.deleted_at')->where('i.parent_type', $projectType)
            ->where('w.done_at', '>=', $since . ' 00:00:00')->where('w.not_done', false)->where('w.is_last', true)
            ->where('w.people', 1)->where('w.estimate_h', '>', 0)->where('w.actual_h', '>', 0)
            ->get(['w.user_id', 'w.issue_id']);
        $parents = array_flip(static::parents($issueTable, array_values(array_unique(array_map('intval', $rows->pluck('issue_id')->all())))));
        $counts = [];
        foreach ($rows as $r) {
            if (!isset($parents[intval($r->issue_id)])) {
                $counts[intval($r->user_id)] = ($counts[intval($r->user_id)] ?? 0) + 1;
            }
        }

        return $counts !== [] && max($counts) >= PortalStrengths::MIN_SAMPLE;
    }

    /**
     * The completions of these people in these projects since a day, of the issues that are there
     * and have no children (a parent is the sum of its children, not work of its own).
     *
     * @param array<int, int> $projectIds
     * @param array<int, int> $userIds
     * @return array<int, array<string, mixed>>
     */
    public static function rows(CustomTable $issueTable, string $projectType, array $projectIds, array $userIds, string $since): array
    {
        if (empty($projectIds) || empty($userIds)) {
            return [];
        }
        $rows = DB::table(static::DONE . ' as w')
            ->join(getDBTableName($issueTable) . ' as i', 'i.id', '=', 'w.issue_id')
            ->whereNull('i.deleted_at')->where('i.parent_type', $projectType)->whereIn('i.parent_id', $projectIds)
            ->whereIn('w.user_id', $userIds)->where('w.done_at', '>=', $since . ' 00:00:00')->where('w.not_done', false)
            ->orderBy('w.done_at', 'desc')->orderBy('w.id', 'desc')
            ->get(['w.*'])->map(function ($r) {
                $r = (array) $r;
                $r['on_time'] = $r['on_time'] === null ? null : boolval($r['on_time']);
                $r['is_last'] = boolval($r['is_last']);
                $r['category_keys'] = (array) json_decode(strval($r['category_keys']), true);

                return $r;
            })->all();
        $parents = array_flip(static::parents($issueTable, array_values(array_unique(array_map('intval', array_column($rows, 'issue_id'))))));

        return array_values(array_filter($rows, function ($r) use ($parents) {
            return !isset($parents[intval($r['issue_id'])]);
        }));
    }

    /**
     * Which of these issues have a child issue.
     *
     * @param array<int, int> $ids
     * @return array<int, int>
     */
    public static function parents(CustomTable $issueTable, array $ids): array
    {
        $column = strval(array_get(PortalDefinition::config(), 'issue.parent', ''));
        if ($column === '' || \Exceedone\Exment\Model\CustomColumn::getEloquent($column, $issueTable) === null) {
            return [];
        }
        $key = PortalValueKey::key($issueTable, $column);
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $children = $issueTable->getValueModel()->newQueryWithoutScopes()->whereNull('deleted_at')
                ->whereIn($key, array_map('strval', $chunk))->get(array_merge(['id', 'value'], PortalValueKey::valueSelect($issueTable)));
            foreach ($children as $child) {
                $out[] = intval(array_get((array) $child->value, $column));
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The answers for one issue: who was refused, and whether the last No was "for training".
     * Only since the last Yes: an issue given and taken back is asked about afresh.
     *
     * @return array{refused: array<int, int>, training: bool}
     */
    public static function answersOf(int $issueId): array
    {
        $refused = [];
        $training = false;
        foreach (DB::table(static::ANSWERS)->where('issue_id', $issueId)->orderBy('id')->get(['user_id', 'answer', 'reason']) as $a) {
            if ($a->answer === 'yes') {
                $refused = [];
                $training = false;
                continue;
            }
            $refused[] = intval($a->user_id);
            $training = $a->reason === 'training';
        }

        return ['refused' => array_values(array_unique($refused)), 'training' => $training];
    }

    /** @return array<int, int> who was said to be busy in this project in the last days */
    public static function busy(int $projectId): array
    {
        return DB::table(static::ANSWERS)->where('project_id', $projectId)->where('reason', 'busy')
            ->where('created_at', '>=', now()->subDays(PortalStrengths::BUSY_DAYS)->format('Y-m-d H:i:s'))
            ->distinct()->pluck('user_id')->map(function ($v) {
                return intval($v);
            })->all();
    }

    /** @param array<string, mixed> $basis */
    public static function keepAnswer(int $projectId, int $issueId, int $userId, string $answer, ?string $reason, array $basis): void
    {
        $now = now()->format('Y-m-d H:i:s');
        DB::table(static::ANSWERS)->insert([
            'project_id' => $projectId, 'issue_id' => $issueId, 'user_id' => $userId, 'answer' => $answer, 'reason' => $reason,
            'basis' => json_encode($basis), 'created_user_id' => intval(\Exment::getUserId()) ?: null, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
