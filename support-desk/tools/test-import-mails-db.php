<?php
// ExmentSupportDesk: tickets that are brought in mail nobody by themselves, and every other ticket mails as it did; in
// an Exment with ExmentSupportDesk set up (install-smoke runs it after smoke.php), from the root of the Exment:
//   php /path/to/support-desk/tools/test-import-mails-db.php
// No mail is sent (each is stopped and read), the days are moved on by the clock of the test, and it is rolled back. On
// SQL Server the tickets are deleted at the end instead: the batch saves while it reads, which SQL Server refuses in a
// transaction around both (the batch itself runs in none).
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Carbon\Carbon;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\DataImportExport\Actions\Import\CustomTableAction;
use Exceedone\Exment\Services\Features;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

$ok = 0;
$bad = 0;
$check = function ($label, $cond, $detail = null) use (&$ok, &$bad) {
    echo($cond ? 'OK  ' : 'NG  '), $label, $cond || $detail === null ? '' : ' ' . json_encode($detail, JSON_UNESCAPED_UNICODE), "\n";
    $cond ? $ok++ : $bad++;
};

$plugin = Plugin::where('plugin_name', 'ExmentSupportDesk')->first();
if (!$plugin) {
    echo "ExmentSupportDesk is not installed here\n";
    exit(1);
}
$plugin->requirePlugin();
$N = 'App\Plugins\ExmentSupportDesk\\';
[$I, $T, $A] = [$N . 'Its', $N . 'Tickets', $N . 'Automation'];
if (!$I::isInstalled()) {
    echo "set up ExmentSupportDesk first\n";
    exit(1);
}
\Exment::setGuard('admin');
Auth::guard('admin')->setUser(LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first());

// who was written to, since it was asked last; false stops the mail
$mails = [];
Event::listen(MessageSending::class, function ($event) use (&$mails) {
    foreach ($event->message->getTo() as $to) {
        if (str_ends_with($to->getAddress(), '@import-test.example')) {
            $mails[] = strstr($to->getAddress(), '@', true) . (str_contains(strval($event->message->getTextBody()), '?rate=') ? ':rating' : ':other');
        }
    }

    return false;
});
$sent = function () use (&$mails): array {
    $now = $mails;
    $mails = [];
    sort($now);

    return $now;
};
$table = $T::table();
$import = function (array $rows) use ($table) {
    $names = ['id', 'suuid', 'value.subject', 'value.status', 'value.channel', 'value.requester_name', 'value.requester_email', 'value.customer_visible', 'value.last_agent_at'];
    $lines = array_map(fn ($r) => [$r[3] ?? '', '', $r[0], $r[1], 'mail', 'A', $r[0] . '@import-test.example', '1', $r[2] ?? ''], $rows);
    $result = (new CustomTableAction(['custom_table' => $table, 'primary_key' => 'id']))->import([$table->table_name => array_merge([$names, $names], $lines)]);
    if (($result['result'] ?? false) !== true) {
        throw new RuntimeException('the import refused the rows: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
    }
};
$find = fn (string $subject) => $T::query()->orderByDesc('id')->get()->first(fn ($t) => array_get($t->value, 'subject') === $subject);
$status = fn (string $subject, string $to) => $find($subject)->setValue(['status' => $to])->save();
$make = fn (string $subject) => $T::create(['subject' => $subject, 'requester_name' => 'A', 'requester_email' => $subject . '@import-test.example', 'channel' => 'mail']);
$before = Features::enabled('exment_support_desk.portal');
$portal = fn (bool $on) => Features::save(['exment_support_desk.portal' => ['enabled' => $on, 'role_groups' => null]]);

$around = DB::getDriverName() !== 'sqlsrv';
$clean = function () use ($T, $I) {
    foreach ($T::query()->withTrashed()->get()->filter(fn ($t) => str_ends_with(strval(array_get($t->value, 'requester_email')), '@import-test.example')) as $ticket) {
        $I::table($I::T_MESSAGE)->getValueModel()->query()->withoutGlobalScopes()->where('parent_id', $ticket->id)->get()->each(fn ($m) => $m->forceDelete());
        DB::table('sd_access_logs')->where('ticket_id', $ticket->id)->delete();
        $ticket->forceDelete();
    }
};
if ($around) {
    DB::beginTransaction();
}
try {
    $portal(true);
    $start = Carbon::now();
    Carbon::setTestNow($start);
    $ago = fn (int $days) => $start->copy()->subDays($days)->format('Y-m-d H:i:s');

    $import([['solved', 'resolved', $ago(30)], ['closed', 'closed'], ['long', 'pending', $ago(30)], ['short', 'pending', $ago(1)], ['back', 'pending', $ago(1)], ['moved', 'pending', $ago(1)], ['open', 'open']]);
    $check('brought in, solved or waiting or open: no mail', $sent() === [], $mails);
    $make('here');
    $sent();
    $import([['here', 'resolved', '', $find('here')->id]]);
    $check('a ticket of here that an import solves: no mail', array_get($find('here')->value, 'status') === 'resolved' && $sent() === []);
    $status('open', 'resolved');
    $check('a ticket that was brought in open, solved here: asked for a rating', $sent() === ['open:rating']);

    // one of here that waits, one that was answered from here since, one that somebody moved on by hand
    $make('own');
    $T::reply($find('own'), ['body' => 'Is it still so?', 'kind' => 'reply'], []);
    $status('own', 'pending');
    $T::reply($find('back'), ['body' => 'Is it still so?', 'kind' => 'reply'], []);
    $status('back', 'pending');
    $status('moved', 'open');
    $status('moved', 'pending');
    $sent();

    $A::chasePending();
    $check('the batch solves the one that waited too long, in silence', array_get($find('long')->value, 'status') === 'resolved' && $sent() === []);
    Carbon::setTestNow($start->copy()->addDays(4));
    $A::chasePending();
    $check('four days later: reminded are the ones of here', ($got = $sent()) === ['back:other', 'moved:other', 'own:other'], $got);
    $check('and not the one nobody touched since it was brought in', empty(array_get($find('short')->value, 'reminded_at')));
    Carbon::setTestNow($start->copy()->addDays(8));
    $A::chasePending();
    $check('eight days later: a rating for the ones of here, silence for the other', ($got = $sent()) === ['back:rating', 'moved:rating', 'own:rating'] && array_get($find('short')->value, 'status') === 'resolved', $got);
    $status('short', 'open');
    $status('short', 'resolved');
    $check('that one, opened again and solved here: a rating', $sent() === ['short:rating']);
    $check('the mark is not in the log of who opened the ticket', count(($N . 'Tokens')::accessLog(intval($find('long')->id))) === 0);
} finally {
    Carbon::setTestNow();
    $around ? DB::rollBack() : $clean();
    $portal($before);
    System::clearCache();
}

echo "\n$ok ok, $bad failed\n";
exit($bad === 0 ? 0 : 1);
