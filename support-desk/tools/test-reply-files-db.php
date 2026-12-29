<?php
// ExmentSupportDesk: the files of a reply in its mail, in an Exment with ExmentSupportDesk set up (install-smoke
// runs it after smoke.php), from the root of the Exment:
//   php /path/to/support-desk/tools/test-reply-files-db.php
// No mail is sent (each is stopped and read). The rows are rolled back, the stored files deleted.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\Features;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

$ok = 0;
$bad = 0;
$check = function ($label, $cond) use (&$ok, &$bad) {
    echo($cond ? 'OK  ' : 'NG  '), $label, "\n";
    $cond ? $ok++ : $bad++;
};

$plugin = Plugin::where('plugin_name', 'ExmentSupportDesk')->first();
if (!$plugin) {
    echo "ExmentSupportDesk is not installed here\n";
    exit(1);
}
$plugin->requirePlugin();
$I = 'App\Plugins\ExmentSupportDesk\Its';
$T = 'App\Plugins\ExmentSupportDesk\Tickets';
$C = 'App\Plugins\ExmentSupportDesk\GuestChat';
if (!$I::isInstalled()) {
    echo "set up ExmentSupportDesk first\n";
    exit(1);
}
\Exment::setGuard('admin');
Auth::guard('admin')->setUser(LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first());

// [names of the files in the mail, its text], for each mail; false stops the mail, as sent
$mails = [];
$refuse = false;
Event::listen(MessageSending::class, function ($event) use (&$mails, &$refuse) {
    $files = array_map(fn ($part) => $part->getFilename(), $event->message->getAttachments());
    if ($refuse && $files !== []) {
        throw new RuntimeException('552 the mail is too large (a test)');
    }
    $mails[] = [$files, strval($event->message->getTextBody())];

    return false;
});
$before = Features::enabled('exment_support_desk.portal');
$portal = fn (bool $on) => Features::save(['exment_support_desk.portal' => ['enabled' => $on, 'role_groups' => null]]);
$disk = Storage::disk(config('admin.upload.disk'));
$stored = array_flip($disk->allFiles($I::T_TICKET));
$pdf = ['name' => '見積.pdf', 'content' => 'a quote'];
$reply = function (array $values, array $files) use ($T, &$mails) {
    $mails = [];
    $ticket = $T::create($values + ['subject' => 'files', 'requester_name' => 'A', 'requester_email' => 'a@files-test.example', 'channel' => 'mail']);
    $result = $T::reply($ticket, ['body' => 'the words', 'kind' => 'reply'], $files);

    return [$ticket, $result, $mails[count($mails) - 1] ?? [[], '']];
};

DB::beginTransaction();
try {
    $portal(true);
    [, $result, [$files, $text]] = $reply([], [$pdf]);
    $check('with the page: the mail says the name and has the link, not the file', $files === [] && str_contains($text, '見積.pdf') && str_contains($text, $I::publicUrl('t')) && $result['left'] === []);
    [, , [, $text]] = $reply(['require_otp' => '1'], []);
    $check('without files the mail says nothing of them', !str_contains($text, '添付ファイル'));

    [, $result, [$files, $text]] = $reply(['customer_visible' => '0'], [$pdf]);
    $check('a ticket the customer may not open: the file is in the mail', $files === ['見積.pdf'] && str_contains($text, 'the words') && $result['left'] === []);
    $portal(false);
    [, $result, [$files]] = $reply([], [$pdf]);
    $check('without the page too', $files === ['見積.pdf'] && $result['mailed'] === true && $result['left'] === []);
    [, $result, [$files]] = $reply([], [['name' => 'a.bin', 'content' => str_repeat('A', 5 << 20)], ['name' => 'b.bin', 'content' => str_repeat('A', 3 << 20)]]);
    $check('up to 7 MB, the agent is told the others', $files === ['a.bin'] && $result['left'] === ['b.bin']);
    [, $result, [$files, $text]] = $reply(['require_otp' => '1'], [$pdf]);
    $check('a ticket that asks for a code: no file in a mail', $files === [] && !str_contains($text, '見積.pdf') && $result['left'] === ['見積.pdf']);
    $refuse = true;
    [, $result, [$files, $text]] = $reply([], [$pdf]);
    $refuse = false;
    $check('the server refuses the size: the words arrive', $files === [] && str_contains($text, 'the words') && $result['mailed'] === true && $result['left'] === ['見積.pdf']);

    // a reply that waited in the window of the chat, mailed later by the batch
    [$ticket, $result] = $reply(['require_otp' => '1', 'channel' => 'chat'], [$pdf]);
    $message = $result['message'];
    $message->setValue(['mail_status' => 'window'])->save();
    DB::table($message->getTable())->where('id', $message->id)->update(['created_at' => now()->subMinutes(5)]);
    $C::mailUnread();
    $kinds = $T::messages($ticket)->map(fn ($m) => strval(array_get($m->value, 'kind')))->all();
    $check('mailed by the batch: the ticket says which file did not go, the customer does not read that', in_array('system', $kinds, true) && !in_array('system', $T::messages($ticket, true)->map(fn ($m) => strval(array_get($m->value, 'kind')))->all(), true));
} finally {
    DB::rollBack();
    $portal($before);
    foreach ($disk->allFiles($I::T_TICKET) as $file) {
        if (!isset($stored[$file])) {
            $disk->delete($file);
        }
    }
    System::clearCache();
}

echo "\n$ok ok, $bad failed\n";
exit($bad === 0 ? 0 : 1);
