<?php
// ExmentPMBacklog: the limit of a download is counted while reading, whatever Backlog says the size is
// (Backlog::readAtMost). Plain PHP: the body is a fake stream.
//
//   php project-management/tools/test-pmbl-download.php
require __DIR__ . '/../ExmentPMBacklog/BacklogException.php';
require __DIR__ . '/../ExmentPMBacklog/Backlog.php';
use App\Plugins\ExmentPMBacklog\Backlog;
use App\Plugins\ExmentPMBacklog\BacklogException;

$fail = 0;
$pass = 0;
function ok($cond, $label, $extra = '')
{
    global $fail, $pass;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $extra === '' ? '' : '  ' . $extra) . "\n";
    $cond ? $pass++ : $fail++;
}

/** A body of a response: its bytes, read in pieces; the size it says (null: says nothing). */
class DownloadFakeStream
{
    public $bytes;
    public $size;
    public $pos = 0;
    public $read = 0;
    public $closed = false;
    public function __construct(string $bytes, ?int $size) { $this->bytes = $bytes; $this->size = $size; }
    public function getSize() { return $this->size; }
    public function eof() { return $this->pos >= strlen($this->bytes); }
    public function read($n) { $piece = substr($this->bytes, $this->pos, $n); $this->pos += strlen($piece); $this->read += strlen($piece); return $piece; }
    public function close() { $this->closed = true; }
}
function too_big(DownloadFakeStream $s, int $max): bool
{
    try {
        Backlog::readAtMost($s, $max, 'issues/1/attachments/2');
        return false;
    } catch (BacklogException $e) {
        return $e->getCode() === Backlog::TOO_BIG;
    }
}

ok(Backlog::readAtMost(new DownloadFakeStream('hello', 5), 10, 'p') === 'hello', 'a small file is read whole');
ok(Backlog::readAtMost(new DownloadFakeStream('hello', null), 5, 'p') === 'hello', 'exactly the limit, no size said: read');
$s = new DownloadFakeStream(str_repeat('x', 100), 100);
ok(too_big($s, 10) && $s->read === 0 && $s->closed, 'the size said is bigger: stopped before reading');
$s = new DownloadFakeStream(str_repeat('x', 3 * 1024 * 1024), null);
ok(too_big($s, 1024 * 1024) && $s->read <= 2 * 1024 * 1024 && $s->closed, 'no size said: stopped soon after the limit, not read whole', strval($s->read));
$s = new DownloadFakeStream(str_repeat('x', 3 * 1024 * 1024), 10);
ok(too_big($s, 1024 * 1024) && $s->closed, 'a size that lies (smaller): still stopped by counting');

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
