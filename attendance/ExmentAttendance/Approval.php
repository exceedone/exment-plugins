<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;

/**
 * The check of the timesheets by the approver (screen 7): the people of one period with their
 * state and hours, approving the ones applied for and returning one with a reason.
 *
 * A period applied for can be approved or returned; an approved one can be returned (to correct
 * it). A returned period is open again for the person, who applies once more.
 */
class Approval
{
    /** At most this many people on the list. */
    const LIMIT = 500;

    /**
     * The people (users of Exment) with the state and the totals of the period.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rows(string $month, int $half): array
    {
        $users = CustomTable::getEloquent(SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()
            ->whereNull('deleted_at')->orderBy('id')->limit(static::LIMIT)->get();
        $result = [];
        foreach ($users as $user) {
            $id = intval($user->id);
            $period = Calc::pick(Timesheet::periods($id, $month), $half);
            $days = array_filter(Timesheet::month($id, $month), function ($d) use ($period) {
                return $d['date'] >= $period['from'] && $d['date'] <= $period['to'];
            });
            $totals = Timesheet::totals($days);
            $missing = 0;
            $outside = 0;
            foreach ($days as $d) {
                if (Places::isOutside($d['in_area']) || Places::isOutside($d['out_area'])) {
                    $outside++;
                }
                if (in_array($d['kind'], Calc::TIMED, true) && ($d['start'] === '' || $d['end'] === '')) {
                    $missing++;
                }
            }
            $result[] = [
                'id' => $id,
                'name' => strval(array_get((array) $user->value, 'user_name', '')),
                'status' => $period['status'],
                'totals' => $totals,
                'missing' => $missing,
                'outside' => $outside,
                'reason' => $period['reason'],
            ];
        }

        return $result;
    }

    /**
     * Approve the periods of the people chosen (only those applied for).
     *
     * @param int[] $users
     * @return array{ok: bool, count: int}
     */
    public static function approve(array $users, string $month, int $half): array
    {
        $count = 0;
        foreach (array_unique(array_map('intval', $users)) as $user) {
            $period = Calc::pick(Timesheet::periods($user, $month), $half);
            if ($period['status'] !== 'applied') {
                continue;
            }
            static::write($user, $period, 'approved', '');
            $count++;
        }

        return ['ok' => true, 'count' => $count];
    }

    /**
     * Return the period of a person with a reason (applied for or approved).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function returnPeriod(int $user, string $month, int $half, string $reason): array
    {
        $reason = mb_substr(trim($reason), 0, 200);
        if ($reason === '') {
            return ['ok' => false, 'error' => 'reason'];
        }
        $period = Calc::pick(Timesheet::periods($user, $month), $half);
        if (!in_array($period['status'], ['applied', 'approved'], true)) {
            return ['ok' => false, 'error' => 'not_applied'];
        }
        static::write($user, $period, 'returned', $reason);

        return ['ok' => true];
    }

    /** @param array<string, mixed> $period */
    protected static function write(int $user, array $period, string $status, string $reason): void
    {
        $table = Att::table(Att::T_PERIOD);
        $row = $table->getValueModel()->query()->withoutGlobalScopes()->whereKey($period['id'])->first();
        $row->setValue(array_merge((array) $row->value, [
            'status' => $status,
            'checked_by' => Att::me(),
            'checked_at' => now()->format('Y-m-d H:i:s'),
            'return_reason' => $reason,
        ]));
        $row->save();
    }
}
