<?php

namespace App\Plugins\ExmentRequests;

/**
 * The numbers of the screens, without Exment (tested by tools/test-summary.php): the requests by
 * kind and by status of the workflow, and the totals of the expense claims by month.
 *
 * The statuses are the names Exment's workflow gives (the request pack: 下書き, 申請中, 差し戻し,
 * 承認済み; a site may rename them or add its own). A request that has not moved yet is in the
 * start status of the workflow.
 */
class Summary
{
    /**
     * The requests by kind and status, and the total by status.
     *
     * @param array<int, array{kind: string, status: string|null}> $rows
     * @param string $startStatus the name of the start status (for a request with none)
     * @return array{by_kind: array<string, array<string, int>>, by_status: array<string, int>, total: int}
     */
    public static function byStatus(array $rows, string $startStatus): array
    {
        $byKind = [];
        $byStatus = [];
        foreach ($rows as $row) {
            $status = strval($row['status'] ?? '');
            $status = $status === '' ? $startStatus : $status;
            $kind = strval($row['kind']);
            $byKind[$kind][$status] = ($byKind[$kind][$status] ?? 0) + 1;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
        }

        return ['by_kind' => $byKind, 'by_status' => $byStatus, 'total' => count($rows)];
    }

    /**
     * The first and the last day (Y-m-d) of the month $offset months from the month of $today.
     *
     * @return array{0: string, 1: string}
     */
    public static function month(string $today, int $offset = 0): array
    {
        $first = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($today, 0, 7) . '-01');
        if ($first === false) {
            return ['', ''];
        }
        $first = $first->modify(($offset >= 0 ? '+' : '') . $offset . ' month');

        return [$first->format('Y-m-d'), $first->modify('last day of this month')->format('Y-m-d')];
    }

    /**
     * The expense claims of this month and the last month (by the date of the claim): the total
     * and the count of each, all and approved only.
     *
     * @param array<int, array{apply_date: mixed, total: mixed, status: string|null}> $rows
     * @return array{this: array{total: float, count: int, approved: float}, last: array{total: float, count: int, approved: float}}
     */
    public static function expenses(array $rows, string $today, string $approvedStatus): array
    {
        $out = [];
        foreach (['this' => 0, 'last' => -1] as $key => $offset) {
            [$from, $to] = static::month($today, $offset);
            $total = 0.0;
            $approved = 0.0;
            $count = 0;
            foreach ($rows as $row) {
                $date = substr(strval($row['apply_date'] ?? ''), 0, 10);
                if ($date === '' || $date < $from || $date > $to) {
                    continue;
                }
                $amount = is_numeric($row['total'] ?? null) ? floatval($row['total']) : 0.0;
                $total += $amount;
                $count++;
                if (strval($row['status'] ?? '') === $approvedStatus) {
                    $approved += $amount;
                }
            }
            $out[$key] = ['total' => $total, 'count' => $count, 'approved' => $approved];
        }

        return $out;
    }
}
