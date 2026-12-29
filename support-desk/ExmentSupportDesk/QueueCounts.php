<?php

namespace App\Plugins\ExmentSupportDesk;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How many tickets each list of the desk has. All of them come from one reading of the tickets, grouped by what the
 * lists ask for (Desk::queueQuery()), and it is kept until a ticket changes: every list counted by itself read the
 * whole table once more, 13 times for one page (on MariaDB; for the others see Desk::countsOf()).
 *
 * The counts are the same for every agent: the lists do not look at the rights on a row. Only "mine" asks who.
 */
class QueueCounts
{
    /** Another name when what is kept changes its form: just after an update, the numbers of the version before are still there. */
    const KEY = 'sd_queue_counts_138';

    /** A change that no event tells (a row written to the database directly) is counted after this many seconds. */
    const KEEP = 60;

    /** @var bool */
    protected static $listening = false;

    /** The name in the cache: of this database and this table, for several sites that use one cache. */
    public static function name(): string
    {
        return static::KEY . ':' . md5(DB::connection()->getDatabaseName() . '|' . Tickets::query()->getModel()->getTable());
    }

    /** A ticket was saved, deleted or taken out of the trash. After the commit: before it another request would count the old one again. */
    public static function forget(): void
    {
        DB::afterCommit(function () {
            try {
                Cache::forever(static::name() . ':v', bin2hex(random_bytes(6)));
            } catch (\Throwable $e) {
                // no working cache: nothing is kept in it either. The ticket is saved
            }
        });
    }

    /** Called when Exment builds the page of the plugin, in a request and in a command. */
    public static function listen(): void
    {
        if (static::$listening) {
            return;
        }
        static::$listening = true;
        foreach (['saved', 'deleted', 'restored', 'forceDeleted'] as $event) {
            \Illuminate\Support\Facades\Event::listen("eloquent.$event: *", function (string $name, array $data) {
                $row = $data[0] ?? null;
                if ($row instanceof \Exceedone\Exment\Model\CustomValue && $row->custom_table?->table_name === Its::T_TICKET) {
                    static::forget();
                }
            });
        }
    }

    /**
     * @param array<int, string> $queues
     * @param string $group '' for all
     * @return array<string, int> queue => tickets
     */
    public static function of(array $queues, string $group, string $me): array
    {
        $boxes = Tickets::boxes();
        $inGroup = array_map('strval', array_keys(array_filter($boxes, fn ($box) => $box['group'] === $group)));
        $counts = array_fill_keys($queues, 0);
        $stamp = static::stamp();
        // most tickets are done, and most lists do not ask for them
        $done = array_intersect($queues, ['resolved', 'closed', 'all']) !== [];
        foreach (array_merge(static::rows(true, $stamp), $done ? static::rows(false, $stamp) : []) as [$status, $assignee, $category, $late, $monitor, $replied, $n]) {
            $in = $group === '' || in_array($category, $inGroup, true) || ($group === 'it' && $category === '');
            $active = in_array($status, Its::ACTIVE_STATUSES, true);
            $waiting = in_array($status, ['new', 'open'], true);
            foreach ($queues as $queue) {
                $yes = $in && match ($queue) {
                    'todo' => $waiting,
                    'mine' => $active && $me !== '' && $assignee === $me,
                    'unassigned' => $active && $assignee === '',
                    'replied' => $waiting && $replied,
                    'sla' => $late,
                    'pending', 'on_hold', 'resolved', 'closed' => $status === $queue,
                    'alerts' => $monitor,
                    default => true,
                };
                $counts[$queue] += $yes ? $n : 0;
            }
        }

        return $counts;
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: bool, 4: bool, 5: bool, 6: int}> */
    protected static function rows(bool $active, string $stamp): array
    {
        return static::kept($active ? 'active' : 'done', $stamp, fn () => static::read($active));
    }

    /**
     * Each list counted by itself, by the query it is shown with, and the numbers kept.
     *
     * @param array<int, string> $queues
     * @param callable(string): int $count
     * @return array<string, int> queue => tickets
     */
    public static function each(array $queues, string $group, string $me, callable $count): array
    {
        $stamp = static::stamp();
        // the boxes say which tickets a group has
        $boxes = md5(strval(json_encode(Tickets::boxes())));
        $counts = [];
        foreach ($queues as $queue) {
            $what = implode(':', [$queue, $group, $queue === 'mine' ? $me : '', $boxes]);
            $counts[$queue] = intval(static::kept($what, $stamp, fn () => [$count($queue)])[0]);
        }

        return $counts;
    }

    /** Rows brought in many at once tell no event: another number of tickets, or a newer one. */
    protected static function stamp(): string
    {
        $now = Tickets::query()->toBase()->selectRaw('count(*) as n, max(id) as m')->first();

        return intval($now->n ?? 0) . ':' . intval($now->m ?? 0);
    }

    /**
     * @param callable(): array<int, mixed> $read
     * @return array<int, mixed>
     */
    protected static function kept(string $what, string $stamp, callable $read): array
    {
        $found = null;
        try {
            $key = implode(':', [static::name(), $what, Cache::get(static::name() . ':v', '0'), $stamp]);
            $found = Cache::get($key);
            if (is_array($found)) {
                return $found;
            }

            // several agents at the same moment: one reads, the others take what it found
            return Cache::lock(static::name() . ':lock:' . $what, 60)->block(15, function () use ($key, $read, &$found) {
                $found = Cache::get($key);
                if (!is_array($found)) {
                    $found = $read();
                    Cache::put($key, $found, static::KEEP);
                }

                return $found;
            });
        } catch (\Throwable $e) {
            // the other one takes too long, or the cache does not work: counted for this request alone
            return is_array($found) ? $found : $read();
        }
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: bool, 4: bool, 5: bool, 6: int}> */
    protected static function read(bool $active): array
    {
        $base = Tickets::query()->toBase();
        // each value is taken out of the row once, and of a ticket that is done only what is asked for: on MariaDB and
        // SQL Server that is most of the work
        $text = fn (string $column) => $base->getGrammar()->wrap(Its::key(Its::T_TICKET, $column));
        $columns = $active ? ['status', 'category', 'assignee', 'sla_state', 'channel'] : ['status', 'category'];
        $base->selectRaw(implode(', ', array_map(fn ($column) => $text($column) . ' as q_' . $column, $columns)));
        if ($active) {
            [$customer, $agent] = [$text('last_customer_at'), $text('last_agent_at')];
            // a null of JSON comes out as the word
            $isJson = str_contains(Its::key(Its::T_TICKET, 'last_customer_at'), '->');
            $base->selectRaw("case when $customer > $agent" . ($isJson ? " and $customer <> 'null'" : '') . ' then 1 else 0 end as q_replied');
        }
        $base->whereRaw(($active ? $text('status') : 'coalesce(' . $text('status') . ", '')") . ($active ? ' in (' : ' not in (') . implode(', ', array_fill(0, count(Its::ACTIVE_STATUSES), '?')) . ')', Its::ACTIVE_STATUSES);
        $base->whereRaw('coalesce(' . $text('merged_into') . ", '') in ('', 'null')");
        $names = array_merge(array_map(fn ($column) => 'q_' . $column, $columns), $active ? ['q_replied'] : []);
        // the names of a query around it: SQL Server does not group by an expression with a value in it
        $found = DB::query()->fromSub($base, 'sd_t')->select($names)->selectRaw('count(*) as q_n')->groupBy($names)->get();

        $none = fn ($value) => in_array(strval($value), ['', 'null'], true);

        // only what the lists tell apart is kept: with many agents the rows would be thousands
        $rows = [];
        foreach ($found as $r) {
            $row = [
                strval($r->q_status), $active && !$none($r->q_assignee) ? strval($r->q_assignee) : '', $none($r->q_category) ? '' : strval($r->q_category),
                $active && in_array($r->q_sla_state, ['warning', 'breached'], true), $active && $r->q_channel === 'monitor', $active && boolval($r->q_replied),
            ];
            $key = implode('|', array_map('strval', $row));
            $rows[$key] ??= array_merge($row, [0]);
            $rows[$key][count($row)] += intval($r->q_n);
        }

        return array_values($rows);
    }
}
