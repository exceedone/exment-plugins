<?php
// ExmentSupportDesk when the storage does not take a file (no room, no right, not reachable), in an Exment with
// ExmentSupportDesk set up (install-smoke runs it after smoke.php), from the root of the Exment:
//   php /path/to/support-desk/tools/test-file-not-stored-db.php
// A mail with such a file is fetched twice from an IMAP server made here (127.0.0.1): one ticket, with the text of the
// mail and a note that names the file, and the mail is read. Then an agent's reply with such a file: nothing is saved and
// nothing is mailed. Mails that Exment sends stay in the memory (mailer "array").
// What the test makes in the database is rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;

$ok = 0; $bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) { echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : "  $extra", "\n"; $cond ? $ok++ : $bad++; };

$plugin = Plugin::where('plugin_name', 'ExmentSupportDesk')->first();
if (!$plugin) { echo "ExmentSupportDesk is not installed here\n"; exit(1); }
$plugin->requirePlugin();
$I = 'App\Plugins\ExmentSupportDesk\Its';
$Inbox = 'App\Plugins\ExmentSupportDesk\Inbox';
$Tickets = 'App\Plugins\ExmentSupportDesk\Tickets';
$Feature = 'App\Plugins\ExmentSupportDesk\Feature';
Auth::guard('admin')->setUser(LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first());
if (!$I::isInstalled()) { echo "set up ExmentSupportDesk first\n"; exit(1); }
if (!$Feature::on($Feature::PORTAL)) { echo "the feature PORTAL of ExmentSupportDesk is off\n"; exit(1); }
config(['mail.default' => 'array', 'mail.from.address' => 'desk@example.invalid', 'queue.default' => 'sync', 'cache.default' => 'array']);

/** takes every file but the ones whose content has "refused" */
class RefusingAdapter extends LocalFilesystemAdapter
{
    public function write(string $path, string $contents, Config $config): void
    {
        if (str_contains($contents, 'refused')) {
            throw UnableToWriteFile::atLocation($path, 'no room');
        }
        parent::write($path, $contents, $config);
    }
}

// the IMAP server: the mails of a folder, and which are read (kept from one connection to the next); each server is another folder
$server = <<<'PHP'
<?php
$mails = array_map('file_get_contents', array_slice($argv, 1));
$seen = [];
$listen = stream_socket_server('tcp://127.0.0.1:0');
echo parse_url('tcp://' . stream_socket_get_name($listen, false), PHP_URL_PORT), "\n";
while ($c = @stream_socket_accept($listen, 300)) {
    fwrite($c, "* OK ready\r\n");
    while (($line = fgets($c)) !== false) {
        [$tag, $rest] = explode(' ', rtrim($line), 2) + [1 => ''];
        if (preg_match('/^SELECT/i', $rest)) {
            fwrite($c, '* ' . count($mails) . " EXISTS\r\n* OK [UIDVALIDITY " . getmypid() . "] ok\r\n");
        } elseif (preg_match('/^UID SEARCH(?: UID (\d+):)?/i', $rest, $m)) {
            fwrite($c, '* SEARCH ' . implode(' ', array_filter(range(1, count($mails)), fn ($uid) => !isset($seen[$uid]) && $uid >= intval($m[1] ?? 0))) . "\r\n");
        } elseif (preg_match('/^UID FETCH (\d+)/i', $rest, $m)) {
            $raw = $mails[$m[1] - 1];
            fwrite($c, "* {$m[1]} FETCH (UID {$m[1]} BODY[] {" . strlen($raw) . "}\r\n" . $raw . ")\r\n");
        } elseif (preg_match('/^UID STORE (\d+)/i', $rest, $m)) {
            $seen[$m[1]] = true;
        }
        fwrite($c, "$tag OK done\r\n");
        if (preg_match('/^LOGOUT/i', $rest)) {
            break;
        }
    }
    fclose($c);
}
PHP;

$mail = function (string $mark, string $n, array $files): string {
    $b = "b$mark";
    $raw = "From: Sender <$mark@example.invalid>\r\nTo: desk@example.invalid\r\nSubject: $mark-$n\r\nMessage-ID: <$mark-$n@example.invalid>\r\nDate: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"\r\n\r\n--$b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nThe text of $n.\r\n";
    foreach ($files as $name => $content) {
        $raw .= "--$b\r\nContent-Type: application/octet-stream; name=\"$name\"\r\nContent-Disposition: attachment; filename=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode($content) . "\r\n";
    }
    return $raw . "--$b--\r\n";
};

$disk = strval(config('admin.upload.disk'));
$dir = sys_get_temp_dir() . '/sd-file-' . bin2hex(random_bytes(4));
mkdir($dir);
file_put_contents("$dir/imap.php", $server);
foreach ([false, true] as $throw) {
    $how = $throw ? 'a disk that throws' : 'a disk that answers false';
    echo "$how\n";
    $adapter = new RefusingAdapter("$dir/files");
    $config = ['root' => "$dir/files", 'throw' => $throw];
    Storage::set($disk, new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config));
    $mark = 'file' . bin2hex(random_bytes(4));
    file_put_contents("$dir/1.eml", $mail($mark, 'one', ['good.txt' => 'taken', 'lost.txt' => 'refused']));
    file_put_contents("$dir/2.eml", $mail($mark, 'two', []));
    $process = proc_open([PHP_BINARY, "$dir/imap.php", "$dir/1.eml", "$dir/2.eml"], [1 => ['pipe', 'w']], $pipes);
    $port = intval(fgets($pipes[1]));
    DB::beginTransaction();
    try {
        $I::saveSettings(['imap_enabled' => '1', 'imap_host' => '127.0.0.1', 'imap_port' => $port, 'imap_security' => 'none', 'imap_user' => 'u', 'imap_password' => 'p', 'imap_folder' => 'INBOX']);
        $rounds = [];
        for ($i = 0; $i < 2; $i++) {
            $rounds[] = $Inbox::fetch();
        }
        $found = fn (string $n) => $I::table($I::T_TICKET)->getValueModel()->query()->get()->filter(fn ($t) => $t->getValue('subject') === "$mark-$n")->values();
        $check('the first fetch makes a ticket of each mail', $rounds[0]['ok'] === true && $rounds[0]['created'] === 2, json_encode($rounds[0], JSON_UNESCAPED_UNICODE));
        $check('the second fetch makes nothing', $rounds[1]['ok'] === true && $rounds[1]['created'] === 0, json_encode($rounds[1], JSON_UNESCAPED_UNICODE));
        $check('one ticket of each mail', count($found('one')) === 1 && count($found('two')) === 1, count($found('one')) . ' and ' . count($found('two')));
        $ticket = $found('one')->first();
        $messages = $ticket ? $Tickets::messages($ticket)->map(fn ($m) => array_map('strval', array_intersect_key((array) $m->value, ['kind' => 1, 'body' => 1, 'attachments' => 1])))->values()->all() : [];
        $of = fn (string $kind) => array_values(array_filter($messages, fn ($m) => ($m['kind'] ?? '') === $kind));
        $check('the text of the mail is there, with the file that was taken', count($of('customer')) === 1 && str_contains($of('customer')[0]['body'], 'The text of one.') && ($of('customer')[0]['attachments'] ?? '') === 'good.txt', json_encode($messages, JSON_UNESCAPED_UNICODE));
        $notes = array_values(array_filter($of('system'), fn ($m) => str_contains($m['body'], 'lost.txt')));
        $check('a note names the file that is missing, and only that one', count($notes) === 1 && !str_contains($notes[0]['body'], 'good.txt'), json_encode($of('system'), JSON_UNESCAPED_UNICODE));
        $check('the customer does not see the note', $ticket && $Tickets::messages($ticket, true)->every(fn ($m) => !str_contains(strval($m->getValue('body')), 'lost.txt')));
        $documents = $ticket ? $ticket->getDocuments(['count' => 100])->map(fn ($d) => $d->getValue('document_name'))->all() : [];
        $check('the attachments of the ticket: the file that was taken', $documents === ['good.txt'], json_encode($documents));
        $rows = \Exceedone\Exment\Model\File::query()->get()->filter(fn ($f) => $f->filename === 'lost.txt' && !Storage::disk($disk)->exists($f->path) && $f->parent_id == ($ticket->id ?? 0));
        $check('no file is named that is not there', count($rows) === 0);

        // the reply of an agent, as the desk sends it
        if ($ticket) {
            $sent = fn () => collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getTextBody() . $m->getOriginalMessage()->getHtmlBody());
            $state = fn () => [$Tickets::messages($ticket)->count(), $ticket->getDocuments(['count' => 100])->count(), \Exceedone\Exment\Model\File::query()->count(), count(Storage::disk($disk)->allFiles()), count($sent())];
            $desk = (new ReflectionClass('App\Plugins\ExmentSupportDesk\Desk'))->newInstanceWithoutConstructor();
            $reply = function (string $kind, string $text, array $files) use ($desk, $ticket, $app, $dir) {
                $uploads = [];
                foreach ($files as $name => $content) {
                    $path = "$dir/" . bin2hex(random_bytes(4));
                    file_put_contents($path, strval($content));
                    $uploads[] = new Illuminate\Http\UploadedFile($path, $name, null, $content === null ? UPLOAD_ERR_INI_SIZE : null, true);
                }
                $request = Illuminate\Http\Request::create('/', 'POST', ['body' => $text, 'kind' => $kind, 'status' => 'pending'], [], ['files' => $uploads], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);
                $app->instance('request', $request);
                $response = $desk->postReply($request, $ticket->id);
                return [$response->getStatusCode(), (array) json_decode(strval($response->getContent()), true)];
            };
            $before = $state();
            foreach (['reply', 'note'] as $kind) {
                foreach (['a file that is refused' => ['good2.txt' => 'taken', 'lost2.txt' => 'refused'], 'an empty file' => ['lost2.txt' => ''], 'a file that was not received' => ['good2.txt' => 'taken', 'lost2.txt' => null]] as $what => $files) {
                    [$status, $json] = $reply($kind, "see the file $mark", $files);
                    $check("$kind with $what: the agent is told which", $status === 422 && ($json['ok'] ?? null) === false && ($json['kept'] ?? null) === true && str_contains($json['message'] ?? '', 'lost2.txt'), $status . ' ' . json_encode($json, JSON_UNESCAPED_UNICODE));
                    $check("$kind with $what: no message, no attachment, no file, no mail", $state() === $before, json_encode([$before, $state()]));
                    $check("$kind with $what: the ticket is as it was", strval($Tickets::find($ticket->id)->getValue('status')) === 'new', strval($Tickets::find($ticket->id)->getValue('status')));
                }
            }
            [$status, $json] = $reply('reply', "with the file $mark", ['good2.txt' => 'taken', 'good3.txt' => 'taken too']);
            $last = $Tickets::messages($ticket)->last();
            $check('a reply with files that are stored is saved with them', $status === 200 && ($json['ok'] ?? null) === true && strval($last->getValue('attachments')) === 'good2.txt, good3.txt' && $state()[1] === $before[1] + 2, $status . ' ' . json_encode([$json, $last->value, $state()], JSON_UNESCAPED_UNICODE));
            $check('and it is mailed once', count($sent()) === $before[4] + 1 && str_contains($sent()->last(), "with the file $mark"), strval(count($sent())));
        }
    } finally {
        DB::rollBack();
        System::clearCache();
        proc_terminate($process);
        proc_close($process);
    }
}
(new Illuminate\Filesystem\Filesystem())->deleteDirectory($dir);
echo "\n$ok OK, $bad NG\n";
exit($bad > 0 ? 1 : 0);
