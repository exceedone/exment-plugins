<?php

namespace App\Plugins\ExmentPM;

/**
 * The parent issue shown on the rows of the lists across the projects (担当者別・今日・
 * ダッシュボード・すべてのプロジェクトの課題・検索): the parts that need no database. The rows
 * carry the id of their parent (pa_id, PortalDashboardTrait::dashboardRow); the parents are read
 * in one query per list (dashboardParents) and put on the rows here.
 */
class PortalIssueParents
{
    /** The subject of a parent as the lists show it, at most this wide (a wide character is two). */
    const WIDTH = 48;

    /** A subject shortened for the small line above a row's own subject. */
    public static function short(string $subject): string
    {
        $subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? $subject);

        return mb_strwidth($subject, 'UTF-8') > static::WIDTH
            ? mb_strimwidth($subject, 0, static::WIDTH, '…', 'UTF-8')
            : $subject;
    }

    /**
     * The ids of the parents the rows point to, each once.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, int>
     */
    public static function ids(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = intval($row['pa_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * The parents put on the rows: pa = {id, k (key), s (shortened subject), u (where it opens)},
     * or null for no parent or one the user cannot open. pa_id is taken off.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array{id: int, k: string, s: string, u: string}> $parents id => parent
     * @return array<int, array<string, mixed>>
     */
    public static function attach(array $rows, array $parents): array
    {
        foreach ($rows as $i => $row) {
            $id = intval($row['pa_id'] ?? 0);
            unset($row['pa_id']);
            $row['pa'] = $id > 0 && isset($parents[$id]) && $id !== intval($row['id'] ?? 0) ? $parents[$id] : null;
            $rows[$i] = $row;
        }

        return $rows;
    }

    /**
     * The rows by parent, in the order the rows came in: a parent's group where its first row
     * was, the rows of a group in their order, the rows with no parent (「親なし」) last. The same
     * grouping the pages do in the browser (byParent in their scripts).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array{pa: ?array, rows: array<int, array<string, mixed>>}>
     */
    public static function group(array $rows): array
    {
        $out = [];
        $at = [];
        $none = [];
        foreach ($rows as $row) {
            $id = intval($row['pa']['id'] ?? 0);
            if ($id <= 0) {
                $none[] = $row;
                continue;
            }
            if (!isset($at[$id])) {
                $at[$id] = count($out);
                $out[] = ['pa' => $row['pa'], 'rows' => []];
            }
            $out[$at[$id]]['rows'][] = $row;
        }
        if (!empty($none)) {
            $out[] = ['pa' => null, 'rows' => $none];
        }

        return $out;
    }
}
