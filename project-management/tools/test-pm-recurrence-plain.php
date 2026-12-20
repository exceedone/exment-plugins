<?php
// ExmentPM: a recurring issue's setting is taken off and put back through Exment's model, on a
// table that keeps its values in JSON only and on one with plain (typed) columns beside the JSON
// (Exment 7.4). Plain PHP, no database: the rows are stand-ins.
//
//   php project-management/tools/test-pm-recurrence-plain.php
require __DIR__ . '/../ExmentPM/PortalRecurrence.php';
require __DIR__ . '/../ExmentPM/PlainColumns.php';

use App\Plugins\ExmentPM\PortalRecurrence as R;

$fail = 0;
$pass = 0;
function ok($cond, $label, $extra = '')
{
    global $fail, $pass;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $extra === '' ? '' : '  ' . $extra) . "\n";
    $cond ? $pass++ : $fail++;
}

/**
 * A row of the issue table. plain: the table keeps a typed column beside the JSON, written from
 * the JSON at each save (as Exment's save does), and a save of a row whose JSON and typed column
 * disagree is refused (as Exment does for a row changed around it).
 */
class RecurPlainRow
{
    public $value;
    public $pcol = null;
    public $plain;
    public $saves = 0;
    public $flags = [];
    public $saving_users = true;
    public $timestamps = true;
    public $col;

    public function __construct(array $value, string $col, bool $plain)
    {
        $this->value = $value;
        $this->col = $col;
        $this->plain = $plain;
        if ($plain) {
            $this->pcol = $value[$col] ?? null;
        }
    }

    public function setValue($key, $val = null, $forgetIfNull = false)
    {
        if ($val === null && $forgetIfNull) {
            unset($this->value[$key]);
        } else {
            $this->value[$key] = $val;
        }

        return $this;
    }

    public function disable_saving_event($b)
    {
        $this->flags['disable_saving_event'] = $b;
    }

    public function disable_saved_event($b)
    {
        $this->flags['disable_saved_event'] = $b;
    }

    public function saved_notify($b)
    {
        $this->flags['saved_notify'] = $b;
    }

    /** What the screen shows: the typed column on a plain table. */
    public function shown()
    {
        return $this->plain ? $this->pcol : ($this->value[$this->col] ?? null);
    }

    /** The JSON changed with an SQL, as before: the typed column is not. */
    public function rawJsonRemove()
    {
        unset($this->value[$this->col]);
    }

    public function save()
    {
        if ($this->plain && $this->loadedJson !== null && ($this->loadedJson[$this->col] ?? null) !== $this->pcol) {
            throw new \RuntimeException('write refused: changed outside Exment');
        }
        $this->saves++;
        if ($this->plain) {
            $this->pcol = $this->value[$this->col] ?? null;
        }
        $this->loadedJson = $this->value;

        return true;
    }

    public $loadedJson = null;

    /** Read again from the database. */
    public function reload()
    {
        $this->loadedJson = $this->value;

        return $this;
    }
}

$col = 'recurrence';
foreach (['JSON' => false, 'plain columns' => true] as $mode => $plain) {
    $row = (new RecurPlainRow(['subject' => 'Weekly report', $col => 'weekdays'], $col, $plain))->reload();
    $kind = R::takeSetting($row, $col);
    ok($kind === 'weekdays', $mode . ': the setting is taken, its value returned', var_export($kind, true));
    ok(!array_key_exists($col, $row->value) && $row->shown() === null, $mode . ': gone from the JSON and from what the screen shows', json_encode([$row->value, $row->pcol]));
    ok($row->value['subject'] === 'Weekly report', $mode . ': the other values stay');
    ok($row->saves === 1, $mode . ': one save');
    ok($row->flags === ['disable_saving_event' => true, 'disable_saved_event' => true, 'saved_notify' => false]
        && $row->saving_users === false && $row->timestamps === false, $mode . ': a quiet save: no events, no revision, no notice, last change kept', json_encode($row->flags));

    $row->reload();
    ok(R::takeSetting($row, $col) === null && $row->saves === 1, $mode . ': taken already (another run): nothing, no save');
    ok(R::takeSetting(null, $col) === null, $mode . ': no row: nothing');

    R::putSetting($row, $col, 'weekdays');
    ok(($row->value[$col] ?? null) === 'weekdays' && $row->shown() === 'weekdays' && $row->saves === 2, $mode . ': put back after a failed copy: in the JSON and on the screen');

    $row->reload();
    $row->setValue('subject', 'edited');
    $saved = true;
    try {
        $row->save();
    } catch (\RuntimeException $e) {
        $saved = false;
    }
    ok($saved, $mode . ': the row can still be saved afterwards');
}

// what the SQL on the JSON did on a plain table: the screen kept the setting and a save was refused
$row = (new RecurPlainRow([$col => 'weekdays'], $col, true))->reload();
$row->rawJsonRemove();
$row->reload();
$refused = false;
try {
    $row->setValue('subject', 'x')->save();
} catch (\RuntimeException $e) {
    $refused = true;
}
ok($row->shown() === 'weekdays' && $refused, 'the stand-in reproduces the old fault (JSON only edited on a plain table)');

// a row with the setting null in its JSON is not taken
$row = (new RecurPlainRow([$col => null], $col, false))->reload();
ok(R::takeSetting($row, $col) === null && $row->saves === 0, 'a null setting: nothing taken');

// the source: no SQL on the JSON any more, the claim under a lock
$src = file_get_contents(__DIR__ . '/../ExmentPM/PortalRecurrence.php');
ok(strpos($src, 'JSON_REMOVE') === false && strpos($src, 'JSON_SET') === false && strpos($src, 'DB::raw(') === false, 'PortalRecurrence writes no JSON with SQL');
$copy = substr($src, strpos($src, 'protected static function copy('), 4000);
ok(strpos($copy, 'DB::transaction(function () use ($issue_table, $issue, $col) {') !== false
    && strpos($copy, '->lockForUpdate()->find($issue->id);') !== false
    && strpos($copy, 'return static::takeSetting($row, $col);') !== false, 'copy(): the row read again under a lock, in a transaction, before the setting is taken');
ok(strpos($copy, 'static::putSetting($row, $col, $claimed);') !== false, 'copy(): a failed copy puts the setting back through the model');

// the dashboard's trimmed read is left out on a table with plain columns
ok(\App\Plugins\ExmentPM\PlainColumns::has(['id', 'value', 'pcol_ab12cd34', 'value_original']), 'plain columns: found');
ok(\App\Plugins\ExmentPM\PlainColumns::has(['id', 'value', 'value_original']), 'value_original alone: found');
ok(!\App\Plugins\ExmentPM\PlainColumns::has(['id', 'value', 'column_ab12cd34', 'parent_id']), 'a JSON table with index columns: not');
$dash = file_get_contents(__DIR__ . '/../ExmentPM/PortalDashboardTrait.php');
$lean = substr($dash, strpos($dash, 'protected function dashboardLean('), 2500);
ok(strpos($lean, '$mode = $this->dashboardLeanMode($query, $stored);') !== false && strpos($lean, 'if ($mode === null) {') !== false
    && strpos($lean, 'dashboardLeanMode') < strpos($lean, 'JSON_REMOVE('), 'dashboardLean: a table Exment reads in another way is read whole, before any JSON_REMOVE');
$mode = substr($dash, strpos($dash, 'protected function dashboardLeanMode('), 4000);
ok(strpos($mode, '!$state->readsPhysical() || $state->hasCompleteShadow()') !== false
    && strpos($mode, "return (\$mode === 'stored' && !\$stored) ? null : \$mode;") !== false,
    'dashboardLeanMode: the JSON copy where Exment reads the row from it; a table without the copy only for rows put together as Exment does');

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
