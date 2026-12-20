<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Support\Facades\Log;

/**
 * A project that holds its status list (or its type list) twice.
 *
 * Every project gets its own copy of the lists the moment it is created
 * (PortalUpgrade::seedProject). A project whose lists were then also written by
 * hand or by a script through the API holds two rows for each name - two 未対応,
 * two 完了 - and its issues point at one copy or the other. The screens showed
 * each status twice (完了 1 and 完了 0 side by side), and 「終わっていないもの」,
 * which hides the project's final status, hid only the last 完了 and kept an
 * issue in the other 完了 on the list.
 *
 * - same() tells the list screen which statuses are another copy of an earlier
 *   one (same name, same done flag): the screen shows and offers each status
 *   once and counts the copies with it. Nothing stored changes.
 * - pickOnMove() is the status an issue moved to another project takes when the
 *   new project has none of the same name: the same kind (done or not) rather
 *   than simply the first status, which turned a finished issue into an open one.
 * - repair() puts the issues of the copies onto one row of each name and moves
 *   the rows no issue points at any more to the trash:
 *
 *     php artisan exment:batch --name=ExmentPM --param1=dup_lists                 (dry run: lists them)
 *     php artisan exment:batch --name=ExmentPM --param1=dup_lists --param2=apply  (puts them together)
 */
class PortalStatusSets
{
    /**
     * The statuses of the list payload, each copy of an earlier one marked with
     * "same": the key of the first status of that name and done flag.
     *
     * @param array<int, array<string, mixed>> $statuses k (key), l (label), done
     * @return array<int, array<string, mixed>>
     */
    public static function same(array $statuses): array
    {
        $first = [];
        foreach ($statuses as $n => $s) {
            $label = trim(strval($s['l'] ?? ''));
            if ($label === '') {
                continue;
            }
            $word = $label . "\0" . (empty($s['done']) ? '0' : '1');
            if (!array_key_exists($word, $first)) {
                $first[$word] = strval($s['k'] ?? '');
                continue;
            }
            $statuses[$n]['same'] = $first[$word];
        }

        return $statuses;
    }

    /**
     * The status an issue takes in the project it is moved to.
     *
     * The new project's status of the same name; else the one it had, where the
     * whole space shares the list; else one of the same kind: the project's
     * final status (the last that counts as done) for a finished issue, its
     * first open status for one that is not. A list without done flags gives
     * its first status, as before.
     *
     * @param string $now the status the issue has
     * @param string $label its name in the old project
     * @param bool|null $done whether it counts as done there (null: not known)
     * @param array<string, array<string, mixed>> $meta the new project's statuses by key (l, done)
     * @param array<int, string> $order their keys in the project's order
     */
    public static function pickOnMove(string $now, string $label, ?bool $done, array $meta, array $order): ?string
    {
        if ($label !== '') {
            foreach ($order as $key) {
                if (strval($meta[$key]['l'] ?? '') === $label) {
                    return strval($key);
                }
            }
        }
        if ($now !== '' && array_key_exists($now, $meta)) {
            // a list the whole space shares
            return $now;
        }
        if ($done !== null) {
            $pick = null;
            foreach ($order as $key) {
                if (!array_key_exists('done', $meta[$key] ?? [])) {
                    continue;
                }
                if ($done && !empty($meta[$key]['done'])) {
                    // the last one: the project's final status
                    $pick = strval($key);
                } elseif (!$done && empty($meta[$key]['done'])) {
                    return strval($key);
                }
            }
            if ($pick !== null) {
                return $pick;
            }
        }

        return isset($order[0]) ? strval($order[0]) : null;
    }

    /**
     * Which rows of a project's list are copies, and the row each one goes into.
     *
     * Rows of one project with the same name are one status (or type). The row
     * kept is the one most issues point at, then the first in the list's order.
     * Statuses of one name whose done flags differ are not put together: which
     * one is meant is for a person to say (they come back as "conflicts").
     * Shared rows (no project) are never touched.
     *
     * @param array<int, array{id: int, project: int|null, name: string, order: int, done: bool|null}> $rows
     * @param array<int, int> $uses issues per row id
     * @return array{merge: array<int, int>, conflicts: array<int, array<int, int>>}
     */
    public static function plan(array $rows, array $uses): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $name = trim(strval($r['name']));
            if ($r['project'] === null || $name === '') {
                continue;
            }
            $groups[intval($r['project']) . "\0" . $name][] = $r;
        }

        $merge = [];
        $conflicts = [];
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            $flags = array_unique(array_map(function ($r) {
                return $r['done'] === null ? '' : ($r['done'] ? '1' : '0');
            }, $group));
            if (count($flags) > 1) {
                $conflicts[] = array_map(function ($r) {
                    return intval($r['id']);
                }, $group);
                continue;
            }
            usort($group, function ($a, $b) use ($uses) {
                $ua = $uses[intval($a['id'])] ?? 0;
                $ub = $uses[intval($b['id'])] ?? 0;
                if ($ua !== $ub) {
                    return $ub <=> $ua;
                }
                if (intval($a['order']) !== intval($b['order'])) {
                    return intval($a['order']) <=> intval($b['order']);
                }

                return intval($a['id']) <=> intval($b['id']);
            });
            $keep = intval($group[0]['id']);
            foreach (array_slice($group, 1) as $r) {
                $merge[intval($r['id'])] = $keep;
            }
        }
        ksort($merge);

        return ['merge' => $merge, 'conflicts' => $conflicts];
    }

    /**
     * Put the copies of the status and type lists together (see the class).
     *
     * Each issue that points at a copy is saved with the row kept instead
     * (without notices; its history records the change), the issues in the
     * trash too; then the copy, which nothing points at any more, goes to
     * Exment's trash, where an administrator can bring it back. A dry run
     * changes nothing. Safe to run again: a second run finds nothing.
     *
     * @return array{found: array<int, array<string, mixed>>, conflicts: array<int, array<string, mixed>>, issues: int, removed: int, failed: array<int, int>}
     */
    public static function repair(bool $apply): array
    {
        $out = ['found' => [], 'conflicts' => [], 'issues' => 0, 'removed' => 0, 'failed' => []];
        $def = PortalDefinition::config();
        $issueTable = CustomTable::getEloquent(array_get($def, 'issue_table'));
        if (!isset($issueTable)) {
            return $out;
        }
        $lists = [
            'status' => ['status_table', 'status_row', array_get($def, 'issue.status')],
            'issue_type' => ['issue_type_table', 'issue_type_row', array_get($def, 'issue.type')],
        ];
        $touched = [];
        foreach ($lists as $kind => [$role, $rowKey, $issueColumn]) {
            $table = CustomTable::getEloquent(array_get($def, $role));
            $map = (array) array_get($def, $rowKey, []);
            if (!isset($table) || is_nullorempty($issueColumn) || CustomColumn::getEloquent($issueColumn, $issueTable) === null) {
                continue;
            }
            $nameCol = strval(array_get($map, 'name', 'name'));
            $orderCol = strval(array_get($map, 'order', 'display_order'));
            $doneCol = array_get($map, 'done');

            $rows = [];
            $names = [];
            foreach ($table->getValueModel()->newQuery()->get() as $row) {
                $v = (array) $row->value;
                $rows[] = [
                    'id' => intval($row->id),
                    'project' => is_null($row->parent_id) ? null : intval($row->parent_id),
                    'name' => strval(array_get($v, $nameCol, '')),
                    'order' => intval(array_get($v, $orderCol, 0)),
                    'done' => is_string($doneCol) && $doneCol !== '' ? boolval(array_get($v, $doneCol)) : null,
                ];
                $names[intval($row->id)] = strval(array_get($v, $nameCol, ''));
            }

            // the issues of every row, the ones in the trash too
            $uses = [];
            $byRow = [];
            $issueTable->getValueModel()->newQueryWithoutScopes()->select(array_merge(['id', 'parent_id', 'value'], PortalValueKey::valueSelect($issueTable)))
                ->chunkById(500, function ($chunk) use (&$uses, &$byRow, $issueColumn) {
                    foreach ($chunk as $issue) {
                        $ref = array_get((array) $issue->value, $issueColumn);
                        if (!is_scalar($ref) || !is_numeric($ref)) {
                            continue;
                        }
                        $uses[intval($ref)] = ($uses[intval($ref)] ?? 0) + 1;
                        $byRow[intval($ref)][] = intval($issue->id);
                    }
                });

            $plan = static::plan($rows, $uses);
            $project = array_column($rows, 'project', 'id');
            foreach ($plan['conflicts'] as $ids) {
                $out['conflicts'][] = ['kind' => $kind, 'project' => $project[$ids[0]] ?? null, 'name' => $names[$ids[0]] ?? '', 'rows' => $ids];
            }
            foreach ($plan['merge'] as $copy => $keep) {
                $out['found'][] = [
                    'kind' => $kind,
                    'project' => $project[$copy] ?? null,
                    'name' => $names[$copy] ?? '',
                    'copy' => $copy,
                    'keep' => $keep,
                    'issues' => count($byRow[$copy] ?? []),
                ];
            }
            if (!$apply) {
                continue;
            }

            foreach ($plan['merge'] as $copy => $keep) {
                $ok = true;
                foreach ($byRow[$copy] ?? [] as $issueId) {
                    try {
                        $issue = $issueTable->getValueModel()->newQueryWithoutScopes()->find($issueId);
                        if (!isset($issue)) {
                            continue;
                        }
                        $issue->saved_notify(false);
                        $issue->setValue([$issueColumn => strval($keep)]);
                        $issue->save();
                        $out['issues']++;
                        $touched[intval($issue->parent_id)] = true;
                    } catch (\Throwable $e) {
                        $ok = false;
                        $out['failed'][] = $issueId;
                        Log::error('ExmentPM dup lists: issue ' . $issueId . ' could not move to ' . $kind . ' ' . $keep . ': ' . $e->getMessage());
                    }
                }
                if (!$ok) {
                    // the copy stays while an issue still points at it
                    continue;
                }
                $row = $table->getValueModel()->newQuery()->find($copy);
                if (isset($row)) {
                    $row->delete();
                    $out['removed']++;
                    if (isset($project[$copy])) {
                        $touched[intval($project[$copy])] = true;
                    }
                }
            }
        }
        foreach (array_keys($touched) as $projectId) {
            PortalPayloadCache::projectChanged($projectId);
        }
        Log::info('ExmentPM dup lists repair' . ($apply ? '' : ' (dry run)') . ': copies ' . count($out['found'])
            . ', conflicts ' . count($out['conflicts']) . ', issues ' . $out['issues'] . ', removed ' . $out['removed']);

        return $out;
    }
}
