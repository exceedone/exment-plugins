<?php

namespace App\Plugins\ExmentSupportDesk;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How many tickets each list of the desk has. All of them come from one reading of the tickets, grouped by what the
 * lists ask for (Desk::queueQuery()), and it is kept until a ticket changes: every list counted by itself read the
 * whole table once more, 13 times for one page.
 *
 * The counts are the same for every agent: the lists do not look at the rights on a row. Only "mine" asks who.
 */
class QueueCounts
{
    /** Another name when what is kept changes its form: just after an update, the numbers of the version before are still there. */
    const KEY = 'sd_queue_counts';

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
        foreach (static::rows() as [$status, $assignee, $category, $sla, $channel, $noOne, $noBox, $replied, $n]) {
            $in = $group === '' || in_array($category, $inGroup, true) || ($group === 'it' && $noBox);
            $active = in_array($status, Its::ACTIVE_STATUSES, true);
            $waiting = in_array($status, ['new', 'open'], true);
            foreach ($queues as $queue) {
                $yes = $in && match ($queue) {
                    'todo' => $waiting,
                    'mine' => $active && $assignee === $me,
                    'unassigned' => $active && $noOne,
                    'replied' => $waiting && $replied,
                    'sla' => $active && in_array($sla, ['warning', 'breached'], true),
                    'pending', 'on_hold', 'resolved', 'closed' => $status === $queue,
                    'alerts' => $active && $channel === 'monitor',
                    default => true,
                };
                $counts[$queue] += $yes ? $n : 0;
            }
        }

        return $counts;
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: bool, 6: bool, 7: bool, 8: int}> */
    protected static function rows(): array
    {
        // rows brought in many at once tell no event: another number of tickets, or a newer one
        $now = Tickets::query()->toBase()->selectRaw('count(*) as n, max(id) as m')->first();
        $rows = null;
        try {
            $key = implode(':', [static::name(), Cache::get(static::name() . ':v', '0'), intval($now->n ?? 0), intval($now->m ?? 0)]);
            $rows = Cache::get($key);
            if (is_array($rows)) {
                return $rows;
            }

            // several agents at the same moment: one reads, the others take what it found
            return Cache::lock(static::name() . ':lock', 60)->block(15, function () use ($key, &$rows) {
                $rows = Cache::get($key);
                if (!is_array($rows)) {
                    $rows = static::read();
                    Cache::put($key, $rows, static::KEEP);
                }

                return $rows;
            });
        } catch (\Throwable $e) {
            // the other one takes too long, or the cache does not work: counted for this request alone
            return is_array($rows) ? $rows : static::read();
        }
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: bool, 6: bool, 7: bool, 8: int}> */
    protected static function read(): array
    {
        $base = Tickets::query()->toBase();
        // each value is taken out of the row once: on MariaDB and SQL Server that is most of the work
        $text = fn (string $column) => $base->getGrammar()->wrap(Its::key(Its::T_TICKET, $column));
        [$customer, $agent, $merged] = [$text('last_customer_at'), $text('last_agent_at'), $text('merged_into')];
        // a null of JSON comes out as the word
        $isJson = str_contains(Its::key(Its::T_TICKET, 'last_customer_at'), '->');
        $columns = [];
        foreach (['status', 'assignee', 'category', 'sla_state', 'channel'] as $column) {
            $columns[] = $text($column) . ' as q_' . $column;
        }
        $base->selectRaw(implode(', ', $columns) . ', ' . "case when $customer > $agent" . ($isJson ? " and $customer <> 'null'" : '') . ' then 1 else 0 end as q_replied');
        $base->whereRaw("coalesce($merged, '') in ('', 'null')");
        $names = ['q_status', 'q_assignee', 'q_category', 'q_sla_state', 'q_channel', 'q_replied'];
        // the names of a query around it: SQL Server does not group by an expression with a value in it
        $found = DB::query()->fromSub($base, 'sd_t')->select($names)->selectRaw('count(*) as q_n')->groupBy($names)->get();

        $none = fn ($value) => in_array(strval($value), ['', 'null'], true);

        return $found->map(fn ($r) => [
            strval($r->q_status), strval($r->q_assignee), strval($r->q_category), strval($r->q_sla_state), strval($r->q_channel),
            $none($r->q_assignee), $none($r->q_category), boolval($r->q_replied), intval($r->q_n),
        ])->all();
    }
}
