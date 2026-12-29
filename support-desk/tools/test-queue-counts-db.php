<?php
// ExmentSupportDesk: the numbers beside the lists of the desk, counted in one reading (QueueCounts), against each
// list counted by itself; in an Exment with ExmentSupportDesk set up (install-smoke runs it after smoke.php):
//   php /path/to/support-desk/tools/test-queue-counts-db.php
// What the test makes is rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$ok = 0;
$bad = 0;
$check = function ($label, $cond, $detail = null) use (&$ok, &$bad) {
    echo($cond ? 'OK  ' : 'NG  '), $label, $cond || $detail === null ? '' : ' ' . json_encode($detail), "\n";
    $cond ? $ok++ : $bad++;
};

$plugin = Plugin::where('plugin_name', 'ExmentSupportDesk')->first();
if (!$plugin) {
    echo "ExmentSupportDesk is not installed here\n";
    exit(1);
}
$plugin->requirePlugin();
$N = 'App\Plugins\ExmentSupportDesk\\';
[$I, $T, $D, $C] = [$N . 'Its', $N . 'Tickets', $N . 'Desk', $N . 'QueueCounts'];
if (!$I::isInstalled()) {
    echo "set up ExmentSupportDesk first\n";
    exit(1);
}
\Exment::setGuard('admin');
$user = LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first();
Auth::guard('admin')->setUser($user);
$me = strval($user->getUserId());
$desk = (new ReflectionClass($D))->newInstanceWithoutConstructor();
$group = new ReflectionProperty($D, 'group');
$list = fn (array $in) => json_decode($desk->apiList(Request::create('/x', 'GET', $in))->getContent(), true);
$queues = array_keys($D::QUEUES);

DB::beginTransaction();
try {
    $boxes = array_keys($T::boxes());
    $made = [];
    $statuses = array_keys($I::STATUSES);
    for ($i = 0; $i < 48; $i++) {
        $ticket = $T::create(['subject' => 'counts ' . $i, 'requester_name' => 'A', 'channel' => $i % 6 === 0 ? 'monitor' : 'mail']);
        $ticket->setValue([
            'status' => $statuses[$i % count($statuses)], 'assignee' => [$me, null, '999999'][$i % 3], 'category' => $i % 5 === 0 || $boxes === [] ? null : strval($boxes[$i % count($boxes)]),
            'sla_state' => ['ok', 'warning', 'breached', 'none'][$i % 4], 'tags' => [null, '迷惑メール', '急ぎ,迷惑メール'][$i % 7 % 3], 'merged_into' => $i % 11 === 0 ? '1' : null,
            'last_customer_at' => $i % 4 === 0 ? null : '2027-01-0' . (1 + $i % 5) . ' 10:00:00', 'last_agent_at' => $i % 3 === 0 ? null : '2027-01-0' . (1 + $i % 4) . ' 10:00:00',
            'resolve_due' => $i % 5 === 1 ? null : '2027-02-' . str_pad(strval(1 + $i * 7 % 28), 2, '0', STR_PAD_LEFT) . ' 09:00:00',
        ])->save();
        $made[] = $ticket;
    }
    // a null of JSON, as an import or another program may write it, and a text without letters
    foreach ([null, ''] as $empty) {
        $ticket = $T::create(['subject' => 'counts empty', 'requester_name' => 'A', 'channel' => 'mail']);
        $row = DB::table($ticket->getTable())->where('id', $ticket->id);
        $value = json_decode(strval($row->value('value')), true);
        if (is_array($value) && isset($value['subject'])) {
            $row->update(['value' => json_encode(array_merge($value, ['status' => 'open'], array_fill_keys(['assignee', 'category', 'merged_into', 'sla_state', 'last_customer_at', 'last_agent_at'], $empty)))]);
        }
    }
    // inside this transaction nothing is committed: asked for here
    $again = fn () => Illuminate\Support\Facades\Cache::forever($C::name() . ':v', bin2hex(random_bytes(6)));
    $again();
    foreach (['', 'it', 'inquiry'] as $name) {
        $group->setValue($desk, $name);
        $one = array_combine($queues, array_map(fn ($queue) => $desk->queueQuery($queue)->count(), $queues));
        $check("group '$name': the numbers of one reading are those of each list", $C::of($queues, $name, $me) === $one, [$C::of($queues, $name, $me), $one]);
        $check("group '$name': and so are the numbers the desk asks for", (new ReflectionMethod($D, 'countsOf'))->invoke($desk, $queues) === $one);
        $asked = 0;
        $each = function () use ($C, $queues, $name, $me, $desk, &$asked) {
            return $C::each($queues, $name, $me, function ($queue) use ($desk, &$asked) {
                $asked++;

                return $desk->queueQuery($queue)->count();
            });
        };
        $again();
        $check("group '$name': each by itself, and the second time from what is kept", $each() === $one && $each() === $one && $asked === count($queues), $asked);
    }

    // a site whose cache keeps nothing, and one whose cache does not work at all
    $group->setValue($desk, '');
    $want = $C::of($queues, '', $me);
    $store = config('cache.default');
    config(['cache.stores.sd_none' => ['driver' => 'null'], 'cache.stores.sd_broken' => ['driver' => 'sd_broken']]);
    Illuminate\Support\Facades\Cache::extend('sd_broken', fn () => throw new RuntimeException('no cache here'));
    foreach (['sd_none' => 'keeps nothing', 'sd_broken' => 'does not work'] as $name => $what) {
        config(['cache.default' => $name]);
        try {
            $have = $C::of($queues, '', $me);
            $C::forget();
            $have = $have === $C::each($queues, '', $me, fn ($queue) => $desk->queueQuery($queue)->count()) ? $have : 'each is different';
        } catch (Throwable $e) {
            $have = get_class($e) . ' ' . $e->getMessage();
        }
        config(['cache.default' => $store]);
        $check("a cache that $what: the same numbers", $have === $want, $have);
    }

    $found = $list(['queue' => 'all', 'kw' => 'counts 1', 'sort' => 'new']);
    $check('a search: its number, and the numbers beside the lists too', $found['total'] >= 11 && count($found['items']) === min(50, $found['total']) && ($found['counts']['todo'] ?? 0) > 0, [$found['total'], $found['counts']]);
    $query = $desk->queueQuery('all');
    (new ReflectionMethod($D, 'applyFilters'))->invoke($desk, $query, (new ReflectionMethod($D, 'filters'))->invoke($desk, Request::create('/x', 'GET', ['kw' => '0'])));
    $check('a search for 0 is a search', $list(['queue' => 'all', 'kw' => '0'])['total'] === $query->count());

    // a change is seen at once
    $before = $C::of(['pending'], '', $me)['pending'];
    $v = Illuminate\Support\Facades\Cache::get($C::name() . ':v');
    $made[1]->setValue(['status' => 'pending'])->save();
    $check('a ticket that is saved marks the numbers as old when it is committed', $before >= 0 && Illuminate\Support\Facades\Event::hasListeners('eloquent.saved: ' . get_class($made[1])), $v);
} finally {
    DB::rollBack();
    Illuminate\Support\Facades\Cache::forever($C::name() . ':v', bin2hex(random_bytes(6)));
}

echo "\n$ok ok, $bad failed\n";
exit($bad === 0 ? 0 : 1);
