<?php
// ExmentGroupware: a save from the Office editor when the storage does not take the file (no room, no right, not
// reachable), in an Exment with ExmentGroupware (install-smoke runs it after smoke.php), from the root of the Exment:
//   php /path/to/groupware/tools/test-gw-office-not-stored-db.php
// The request of the editor (edit/{uuid}/save) is made here, on a storage that answers "false" and on one that throws.
// What the test makes in the database is rolled back.
$_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';
$_SERVER['APP_RUNNING_IN_CONSOLE'] = 'false';
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use Exceedone\Exment\Enums\FileType;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\File as ExmentFile;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;

$ok = 0; $bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) { echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : "  $extra", "\n"; $cond ? $ok++ : $bad++; };

$plugin = Plugin::where('plugin_name', 'ExmentGroupware')->first();
if (!$plugin) { echo "ExmentGroupware is not installed here\n"; exit(1); }
$plugin->requirePlugin();
Auth::guard('admin')->setUser(LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first());
Auth::shouldUse('admin');
config(['mail.default' => 'array', 'queue.default' => 'sync', 'cache.default' => 'array']);
$text = fn (string $key) => call_user_func(['App\Plugins\ExmentGroupware\GwText', 'get'], 'office_err.' . $key);

/**
 * what the next writes do: "take", "refuse", or "half" (a part is written, then it fails); then it takes all.
 * "other take" and "other refuse": another person's save of the file comes in just before (the lock ended)
 */
class ScriptedAdapter extends LocalFilesystemAdapter
{
    /** @var array<int, string> */
    public array $next = [];
    public string $path = '';
    public string $other = '';

    public function write(string $path, string $contents, Config $config): void
    {
        $how = array_shift($this->next) ?? 'take';
        if (str_starts_with($how, 'other ')) {
            parent::write($this->path, $this->other, $config);
            $how = substr($how, 6);
        }
        if ($how !== 'refuse') {
            parent::write($path, $how === 'half' ? substr($contents, 0, 6) : $contents, $config);
        }
        if ($how !== 'take') {
            throw UnableToWriteFile::atLocation($path, 'no room');
        }
    }
}

$disk = strval(config('admin.upload.disk'));
$dir = sys_get_temp_dir() . '/gw-file-' . bin2hex(random_bytes(4));
mkdir($dir);
$old = "PK\x03\x04 the content before";
$new = "PK\x03\x04 the content of the editor";
file_put_contents("$dir/new.xlsx", $new);

// what happens to: the copy of the content before, the new content, the content before written back
$other = "PK\x03\x04 the content of another person";
$cases = [
    'the storage takes everything' => [[], 200, null],
    'the copy of the content before is refused' => [['refuse'], 500, 'not_stored'],
    'the new content is refused' => [['take', 'refuse'], 500, 'not_stored'],
    'the new content is written half' => [['take', 'half'], 500, 'not_stored'],
    'the new content is written half, and the content before cannot be written back' => [['take', 'half', 'refuse'], 500, 'not_restored'],
    'another person saves while the copy is stored' => [['other take'], 409, 'changed'],
    'another person saves while the new content is refused' => [['take', 'other refuse'], 409, 'changed'],
];
foreach ([false, true] as $throw) {
    foreach ($cases as $case => [$writes, $status, $message]) {
        echo ($throw ? 'a disk that throws: ' : 'a disk that answers false: ') . $case . "\n";
        $adapter = new ScriptedAdapter("$dir/files");
        $config = ['root' => "$dir/files", 'throw' => $throw];
        Storage::set($disk, new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config));
        DB::beginTransaction();
        try {
            $table = CustomTable::getEloquent('information');
            $record = $table->getValueModel();
            $record->setValue(['title' => 'office', 'priority' => '3']);
            $record->save();
            $file = ExmentFile::storeAs(FileType::CUSTOM_VALUE_DOCUMENT, $old, $table->table_name, 'book.xlsx')->saveCustomValue($record->id, null, $table);
            $document = $file->saveDocumentModel($record, 'book.xlsx');
            $others = fn () => ExmentFile::query()->where('parent_type', $table->table_name)->where('parent_id', $record->id)->where('uuid', '<>', $file->uuid)->get();
            $all = ExmentFile::query()->count();
            $versions = fn () => Schema::hasTable('document_versions') ? DB::table('document_versions')->where('document_id', $document->id)->count() : null;
            $comments = fn () => getModelName('comment')::where('parent_type', $table->table_name)->where('parent_id', $record->id)->count();
            $save = function () use ($app, $kernel, $plugin, $file, $dir, $old) {
                $request = Illuminate\Http\Request::create(admin_url('plugins/' . $plugin->getOption('uri') . "/edit/{$file->uuid}/save"), 'POST', ['base_version' => hash('sha256', $old)], [], ['file' => new UploadedFile("$dir/new.xlsx", 'book.xlsx', null, null, true)], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
                // the login and the token of the form are not what is looked at here
                $app->instance('middleware.disable', true);
                $app->instance('request', $request);
                $response = $kernel->handle($request);
                return [$response->getStatusCode(), json_decode(strval($response->getContent()), true) ?: [substr(strval($response->getContent()), 0, 200)]];
            };
            $content = fn () => strval(Storage::disk($disk)->get($file->path));

            $adapter->next = $writes;
            $adapter->path = strval($file->path);
            $adapter->other = $other;
            [$got, $json] = $save();
            $adapter->next = [];
            $check("the answer is $status", $got === $status, $got . ' ' . json_encode($json, JSON_UNESCAPED_UNICODE));
            if ($status === 200) {
                $check('the version of the new content', ($json['version'] ?? '') === hash('sha256', $new));
                $check('the file has the new content', $content() === $new);
            } else {
                $check('the editor is told what happened', ($json['result'] ?? null) === false && ($json['message'] ?? '') === $text($message) && $text($message) !== '', json_encode($json, JSON_UNESCAPED_UNICODE));
            }
            if ($message === 'not_stored') {
                $check('the file has the content before', $content() === $old, $content());
                $check('no copy of it is left over', count($others()) === 0 && count(Storage::disk($disk)->allFiles($table->table_name)) === 1, count($others()) . ' rows, ' . count(Storage::disk($disk)->allFiles($table->table_name)) . ' files');
                if ($writes === ['refuse'] && $throw && !class_exists('Exceedone\Exment\Exceptions\FileNotStoredException')) {
                    echo "skip: the row of the copy (this Exment leaves it itself when the storage throws)\n";
                } else {
                    $check('no row of a file that is not there', ExmentFile::query()->count() === $all, strval(ExmentFile::query()->count() - $all));
                }
                $check('no version and no comment of a save that did not happen', in_array($versions(), [0, null], true) && $comments() === 0, $versions() . ' and ' . $comments());
                [$again, $json] = $save();
                $check('the same save again is taken, when the storage takes files again', $again === 200 && $content() === $new, $again . ' ' . json_encode($json, JSON_UNESCAPED_UNICODE));
            }
            if ($message === 'changed') {
                $check('the content of the other person stays', $content() === $other, $content());
                $check('no copy, no version, no comment of the save that did not happen', count($others()) === 0 && count(Storage::disk($disk)->allFiles($table->table_name)) === 1 && in_array($versions(), [0, null], true) && $comments() === 0, count($others()) . ' ' . $versions() . ' ' . $comments());
                continue;
            }
            // now once saved, or the content before kept because the file is damaged
            $check('the content before is kept once', count($others()) === 1 && strval(Storage::disk($disk)->get($others()->first()->path)) === $old, strval(count($others())));
            $check('it is one older version of the attachment', in_array($versions(), [1, null], true), strval($versions()));
            $check('a comment only of a save that happened', $comments() === ($message === 'not_restored' ? 0 : 1), strval($comments()));
        } finally {
            DB::rollBack();
            System::clearCache();
            (new Illuminate\Filesystem\Filesystem())->deleteDirectory("$dir/files");
        }
    }
}
(new Illuminate\Filesystem\Filesystem())->deleteDirectory($dir);
echo "\n$ok OK, $bad NG\n";
exit($bad > 0 ? 1 : 0);
