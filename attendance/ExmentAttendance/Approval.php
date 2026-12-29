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
 *
 * An approver of a department sees and approves the people of it and of the departments below it;
 * an approver of the whole company, everyone. Nobody approves or returns their own, unless the
 * company allows it (Rules::selfApprove).
 */
class Approval
{
    /** So many people on one page of the list. */
    const PER_PAGE = 100;

    /**
     * The people the person may check: null everyone, an array these only.
     *
     * @return int[]|null
     */
    public static function visible(): ?array
    {
        if (Att::isApprover()) {
            return null;
        }
        $orgs = Rules::approves(Att::me());
        if (count($orgs) === 0) {
            return [];
        }
        $people = static::people();
        Orgs::load($people);

        return array_values(array_filter($people, function ($user) use ($orgs) {
            return count(array_intersect(Orgs::effective($user), $orgs)) > 0;
        }));
    }

    public static function mayCheck(int $user): bool
    {
        if (Att::isApprover()) {
            return true;
        }

        return count(array_intersect(Orgs::effective($user), Rules::approves(Att::me()))) > 0;
    }

    /** Whether the person may approve and return the periods of this one. */
    public static function mayDecide(int $user): bool
    {
        return static::mayCheck($user) && ($user !== Att::me() || Rules::selfApprove());
    }

    /** @return int[] the ids of all users of Exment */
    protected static function people(): array
    {
        return CustomTable::getEloquent(SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()
            ->whereNull('deleted_at')->orderBy('id')->pluck('id')->map(function ($id) {
                return intval($id);
            })->all();
    }

    /**
     * One page of the people (users of Exment) with the state and the totals of the period, and
     * the number of people in each state over all pages.
     *
     * @param int $org only this department and the ones below it (0: all)
     * @param string $status only these: approved, applied, open (draft and returned), "" all
     * @return array{rows: array<int, array<string, mixed>>, count: array<string, int>, people: int, found: int, page: int, pages: int}
     */
    public static function rows(string $month, int $half, int $org = 0, string $status = '', int $page = 1): array
    {
        $ids = static::visible() ?? static::people();
        if ($org > 0) {
            Orgs::load($ids);
            $orgs = Orgs::withChildren($org);
            $ids = array_values(array_filter($ids, function ($id) use ($orgs) {
                return count(array_intersect(Orgs::belong($id), $orgs)) > 0;
            }));
        }
        // the states of everyone from one reading of the periods of the month; the days only of the people shown
        Timesheet::loadPeriods($ids, $month);
        $count = array_fill_keys(array_keys(Schema::STATUSES), 0);
        $periods = [];
        $found = [];
        foreach ($ids as $id) {
            $periods[$id] = Calc::pick(Timesheet::periods($id, $month), $half);
            $state = $periods[$id]['status'];
            $count[$state] = ($count[$state] ?? 0) + 1;
            if ($status === '' || $status === $state || ($status === 'open' && !$periods[$id]['locked'])) {
                $found[] = $id;
            }
        }
        $pages = max(1, intval(ceil(count($found) / static::PER_PAGE)));
        $page = max(1, min($pages, $page));
        $shown = array_slice($found, ($page - 1) * static::PER_PAGE, static::PER_PAGE);
        Timesheet::load($shown, $month, Calc::pick(Calc::periods($month), $half));
        Orgs::load($shown);
        $names = Att::names($shown);

        $rows = [];
        foreach ($shown as $id) {
            $days = Timesheet::within(Timesheet::month($id, $month), $periods[$id]);
            $rows[] = [
                'id' => $id,
                'name' => $names[$id] ?? '',
                'orgs' => implode('、', array_intersect_key(Orgs::names(), array_flip(Orgs::belong($id)))),
                'status' => $periods[$id]['status'],
                'totals' => Timesheet::totals($days),
                'missing' => count(array_filter($days, [Timesheet::class, 'lacksTime'])),
                'empty' => count(Timesheet::blank($days)),
                'outside' => count(array_filter($days, function ($d) {
                    return Places::isOutside($d['in_area']) || Places::isOutside($d['out_area']);
                })),
                'no_point' => count(array_filter($days, function ($d) {
                    return Places::hasNoPoint($d['in_area']) || Places::hasNoPoint($d['out_area']);
                })),
                'reason' => $periods[$id]['reason'],
                'decide' => static::mayDecide($id),
                'self' => $periods[$id]['self'],
            ];
        }

        return ['rows' => $rows, 'count' => $count, 'people' => count($ids), 'found' => count($found), 'page' => $page, 'pages' => $pages];
    }

    /**
     * Approve the periods of the people chosen (only those applied for).
     *
     * @param array<mixed> $users
     * @return array{count: int, own: bool, busy: int} own: the person's own was among them and is left
     */
    public static function approve(array $users, string $month, int $half): array
    {
        $result = ['count' => 0, 'own' => false, 'busy' => 0];
        foreach (array_unique(array_map([Att::class, 'person'], $users)) as $user) {
            if (!static::mayDecide($user)) {
                $result['own'] = $result['own'] || ($user === Att::me() && $user > 0);
                continue;
            }
            try {
                $result['count'] += static::decide($user, $month, $half, ['applied'], 'approved', '') ? 1 : 0;
            } catch (Busy $e) {
                // the others go on
                $result['busy']++;
            }
        }

        return $result;
    }

    /**
     * Return the period of a person with a reason (applied for or approved).
     *
     * @return array{ok: bool, error?: string}
     * @throws Busy
     */
    public static function returnPeriod(int $user, string $month, int $half, string $reason): array
    {
        if (!static::mayDecide($user)) {
            return ['ok' => false, 'error' => $user === Att::me() ? 'own' : 'not_found'];
        }
        $reason = mb_substr(trim($reason), 0, 200);
        if ($reason === '') {
            return ['ok' => false, 'error' => 'reason'];
        }

        return static::decide($user, $month, $half, Timesheet::LOCKED, 'returned', $reason) ? ['ok' => true] : ['ok' => false, 'error' => 'not_applied'];
    }

    /**
     * Give the period of a person its new state, when it is in one of $from now. All rows of the
     * person that touch the period follow: two tabs may have made two, and a row of another closing
     * unit would keep its days locked.
     *
     * @param string[] $from
     * @throws Busy
     */
    protected static function decide(int $user, string $month, int $half, array $from, string $status, string $reason): bool
    {
        return Att::alone($user, function () use ($user, $month, $half, $from, $status, $reason) {
            $period = Calc::pick(Timesheet::periods($user, $month), $half);
            if (!isset($period) || !in_array($period['status'], $from, true)) {
                return false;
            }
            foreach (Timesheet::touching($user, $period) as $row) {
                if (!in_array(Timesheet::status($row), $from, true)) {
                    continue;
                }
                $row->setValue([
                    'status' => $status,
                    'checked_by' => Att::me(),
                    'checked_at' => now()->format('Y-m-d H:i:s'),
                    'return_reason' => $reason,
                ]);
                Guard::app(function () use ($row) {
                    $row->save();
                });
            }
            Timesheet::forget();

            return true;
        });
    }
}
