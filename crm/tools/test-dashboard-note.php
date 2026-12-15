<?php
// ExmentCRM: in the box of a dashboard the note of the tiles ("tiles.linked_note") is above the
// tiles, once; on the home of the app it stays under them. The views are read as text (the box
// needs a running Exment to be rendered).
// Plain PHP, no Exment needed (CI):
//   php crm/tools/test-dashboard-note.php

$failed = 0;
$ok = function (string $name, bool $cond) use (&$failed): void {
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $cond ? 0 : 1;
};
$views = __DIR__ . '/../ExmentCRM/resources/views/';
$dashboard = strval(file_get_contents($views . 'dashboard.blade.php'));
$tiles = strval(file_get_contents($views . '_tiles.blade.php'));
$home = strval(file_get_contents($views . 'home.blade.php'));

$lead = strpos($dashboard, "trans('dashboard.lead'");
$note = strpos($dashboard, "trans('tiles.linked_note')");
$include = strpos($dashboard, "@include(\$Crm::view('_tiles')");
$link = strpos($dashboard, "trans('dashboard.open')");
$ok('dashboard: the description, the note, the tiles, the link, in this order', $lead !== false && $note !== false && $include !== false && $link !== false && $lead < $note && $note < $include && $include < $link);
$ok('dashboard: the note once', substr_count($dashboard, "trans('tiles.linked_note')") === 1);
$ok('dashboard: the note only for a scope other than "all"', preg_match('/@if\(\(\$home\[\'scope\'\] \?\? \'all\'\) !== \'all\'\)\s*<p[^>]*>\{\{ \$Crm::trans\(\'tiles\.linked_note\'\) \}\}<\/p>\s*@endif/', $dashboard) === 1);
$ok('dashboard: the tiles without their own note', preg_match('/@include\(\$Crm::view\(\'_tiles\'\), \[[^\]]*\'note\' => false[^\]]*\]\)/', $dashboard) === 1);

$firstTile = strpos($tiles, 'class="crm-tile"');
$tilesNote = strpos($tiles, "trans('tiles.linked_note')");
$ok('tiles: their note is under them', $firstTile !== false && $tilesNote !== false && $firstTile < $tilesNote);
$ok('tiles: the note is left out with "note" => false, shown when nothing is passed', strpos($tiles, "@if((\$note ?? true) && (\$home['scope'] ?? 'all') !== 'all')") !== false);
$ok('home: the tiles keep their note', preg_match('/@include\(\$Crm::view\(\'_tiles\'\), \[\'home\' => \$home\]\)/', $home) === 1);

echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
