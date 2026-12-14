<?php
// ExmentAssets: the rules of stocktakes and maintenance dates (Stocktake). Plain PHP, no Exment:
//   php assets/tools/test-stocktake.php
$dir = dirname(__DIR__) . '/ExmentAssets';
require $dir . '/Lending.php';
require $dir . '/Stocktake.php';

use App\Plugins\ExmentAssets\Stocktake;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};
$today = '2026-12-05';

// what was read
$check('an asset number', Stocktake::parseCode(' PC-0001 ') === ['no' => 'PC-0001']);
$check('the address of an asset page', Stocktake::parseCode('https://example.com/admin/plugins/exment_assets/asset/42') === ['id' => 42]);
$check('the address with a query or a slash', Stocktake::parseCode('http://localhost:8110/plugins/exment_assets/asset/7?x=1') === ['id' => 7]
    && Stocktake::parseCode('/plugins/exment_assets/asset/7/') === ['id' => 7]);
$check('another address is not an asset', Stocktake::parseCode('https://example.com/other/42') === null
    && Stocktake::parseCode('https://example.com/plugins/exment_assets/asset/42abc') === null);
$check('empty, too long or control characters', Stocktake::parseCode('') === null && Stocktake::parseCode(str_repeat('a', 101)) === null
    && Stocktake::parseCode("P\x00C") === null && Stocktake::parseCode("a\nb") === null);

// a line
$check('found by default', Stocktake::line([]) === ['ok' => true, 'values' => ['result' => 'found', 'location_found' => null, 'note' => null]]);
$r = Stocktake::line(['result' => 'damaged', 'location_found' => ' 2F 倉庫 ', 'note' => str_repeat('x', 300)]);
$check('damaged with a place, the note cut', $r['ok'] && $r['values']['result'] === 'damaged' && $r['values']['location_found'] === '2F 倉庫' && strlen($r['values']['note']) === 200, $r);
$check('a result not known', Stocktake::line(['result' => 'lost']) === ['ok' => false, 'error' => 'result']);

// progress
$assets = [['id' => 1, 'status' => 'stock'], ['id' => 2, 'status' => 'in_use'], ['id' => 3, 'status' => 'lending'], ['id' => 4, 'status' => 'disposed'], ['id' => 5, 'status' => 'repair']];
$lines = [['asset' => 1, 'result' => 'found'], ['asset' => 3, 'result' => 'damaged'], ['asset' => 4, 'result' => 'found'], ['asset' => 1, 'result' => 'missing']];
$p = Stocktake::progress($assets, $lines);
$check('progress: disposed not counted, the last line of an asset counts, the rest left', $p['total'] === 4 && $p['done'] === 2
    && $p['by_result'] === ['found' => 0, 'missing' => 1, 'damaged' => 1] && $p['left'] === [2, 5] && $p['rate'] === 50, $p);
$check('progress of nothing', Stocktake::progress([], [])['rate'] === 0);

// a new stocktake
$check('a new stocktake', Stocktake::create(['stocktake_name' => ' 2026 年 12 月 ', 'stocktake_date' => '2026-12-10'], $today) === ['ok' => true, 'values' => ['stocktake_name' => '2026 年 12 月', 'stocktake_date' => '2026-12-10']]);
$check('today when no date is given', Stocktake::create(['stocktake_name' => 'x'], $today)['values']['stocktake_date'] === $today);
$check('no name', Stocktake::create(['stocktake_name' => ' '], $today)['error'] === 'stocktake_name');
$check('a date not a date or far', Stocktake::create(['stocktake_name' => 'x', 'stocktake_date' => '2026-13-01'], $today)['error'] === 'stocktake_date'
    && Stocktake::create(['stocktake_name' => 'x', 'stocktake_date' => '2029-01-01'], $today)['error'] === 'stocktake_date');

// maintenance dates
$check('maintenance late', Stocktake::maintenance('2026-12-04', $today) === 'late');
$check('maintenance soon (today to 30 days)', Stocktake::maintenance($today, $today) === 'soon' && Stocktake::maintenance('2027-01-04', $today) === 'soon');
$check('maintenance later', Stocktake::maintenance('2027-01-05', $today) === 'later');
$check('maintenance with a time, none', Stocktake::maintenance('2026-12-01 00:00:00', $today) === 'late' && Stocktake::maintenance(null, $today) === 'none' && Stocktake::maintenance('x', $today) === 'none');

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
