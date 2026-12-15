<?php
// ExmentCRM: the box of a dashboard fits its 400px. The description, then one line with the note of
// the tiles ("tiles.linked_note") and the link to the app, then the tiles, and nothing under them;
// the tiles are lower there, by rules that only reach inside the box (.crm-dashboard). The home of
// the app keeps its tiles and the note under them. The views are read as text (the box needs a
// running Exment to be rendered).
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

// the order in the box
$lead = strpos($dashboard, "trans('dashboard.lead'");
$noteLine = strpos($dashboard, '<p class="text-muted crm-dashboard-note">');
$noteEnd = $noteLine === false ? false : strpos($dashboard, '</p>', $noteLine);
$link = strpos($dashboard, "trans('dashboard.open')");
$note = strpos($dashboard, "trans('tiles.linked_note')");
$include = strpos($dashboard, "@include(\$Crm::view('_tiles')");
$ok('dashboard: the description, the line of the note, the tiles, in this order', $lead !== false && $noteLine !== false && $include !== false && $lead < $noteLine && $noteLine < $include);
$ok('dashboard: the link to the app is on the line of the note', $link !== false && $noteEnd !== false && $noteLine < $link && $link < $noteEnd);
$ok('dashboard: the note is on that line too, once', $note !== false && $noteEnd !== false && $noteLine < $note && $note < $noteEnd && substr_count($dashboard, "trans('tiles.linked_note')") === 1);
$ok('dashboard: the link once, to the app, at the right', substr_count($dashboard, "trans('dashboard.open')") === 1 && strpos($dashboard, '<a class="crm-dashboard-open" href="{{ $Crm::url() }}">') !== false && preg_match('/\.crm-dashboard \.crm-dashboard-open\{[^}]*float:right/', $dashboard) === 1);
$ok('dashboard: the note only for a scope other than "all" (the link always)', preg_match('/<\/a>\s*@if\(\(\$home\[\'scope\'\] \?\? \'all\'\) !== \'all\'\)\s*\{\{ \$Crm::trans\(\'tiles\.linked_note\'\) \}\}\s*@endif\s*<\/p>/', $dashboard) === 1);
$ok('dashboard: the tiles without their own note', preg_match('/@include\(\$Crm::view\(\'_tiles\'\), \[[^\]]*\'note\' => false[^\]]*\]\)/', $dashboard) === 1);
$after = $include === false ? '' : substr($dashboard, intval(strpos($dashboard, "\n", $include)));
$ok('dashboard: nothing under the tiles', trim($after) === '</div>');

// the sizes of the box: every rule starts with .crm-dashboard, and the tiles fit at two columns
$style = preg_match('/<style>(.*?)<\/style>/s', $dashboard, $m) === 1 ? $m[1] : '';
$rules = array_values(array_filter(array_map('trim', explode("\n", $style)), function ($line) {
    return $line !== '';
}));
$scoped = count($rules) > 0;
foreach ($rules as $rule) {
    $scoped = $scoped && strpos($rule, '.crm-dashboard') === 0;
}
$ok('dashboard: its rules only reach inside .crm-dashboard', $scoped && strpos($dashboard, '<div class="crm-dashboard">') !== false);
$px = function (string $selector, string $property) use ($style): ?float {
    if (preg_match('/^' . preg_quote($selector, '/') . '\{([^}]*)\}/m', $style, $rule) !== 1) {
        return null;
    }
    if (preg_match('/(?:^|;)' . preg_quote($property, '/') . ':([^;]*)/', $rule[1], $value) !== 1) {
        return null;
    }
    // "5px 10px": the first is top and bottom; "0 0 4px": the last is the bottom
    $parts = preg_split('/\s+/', trim($value[1])) ?: [];

    return floatval($property === 'margin' ? end($parts) : $parts[0]);
};
$pad = $px('.crm-dashboard .crm-tile', 'padding');
$label = $px('.crm-dashboard .crm-tile .crm-label', 'line-height');
$value = $px('.crm-dashboard .crm-tile .crm-value', 'line-height');
$sub = $px('.crm-dashboard .crm-tile .crm-sub', 'line-height');
$gap = $px('.crm-dashboard .crm-tiles', 'gap');
$leadLine = $px('.crm-dashboard .crm-dashboard-lead', 'line-height');
$leadGap = $px('.crm-dashboard .crm-dashboard-lead', 'margin');
$noteLineHeight = $px('.crm-dashboard .crm-dashboard-note', 'line-height');
$noteGap = $px('.crm-dashboard .crm-dashboard-note', 'margin');
$box = $px('.crm-dashboard', 'padding');
$all = [$pad, $label, $value, $sub, $gap, $leadLine, $leadGap, $noteLineHeight, $noteGap, $box];
$known = !in_array(null, $all, true);
$ok('dashboard: the sizes are given in px', $known);
if ($known) {
    // eight tiles in two columns: three rows with a line under the number, the last row (quotes, contracts) without
    $tile = 2 + 2 * $pad + $label + $value + $sub;
    $last = 2 + 2 * $pad + $label + $value;
    $height = 2 * $box + $leadLine + $leadGap + 3 * $noteLineHeight + $noteGap + 3 * $tile + $last + 3 * $gap + floatval($px('.crm-dashboard .crm-tiles', 'margin-bottom'));
    echo '     the height at two columns, the note on three lines: ' . $height . "px\n";
    $ok('dashboard: at two columns of tiles the box is under 380px', $height <= 380);
}
$ok('tiles: eight of them', substr_count($tiles, '<a class="crm-tile') === 8);

// the home of the app: as before
$firstTile = strpos($tiles, 'class="crm-tile"');
$tilesNote = strpos($tiles, "trans('tiles.linked_note')");
$ok('tiles: their note is under them', $firstTile !== false && $tilesNote !== false && $firstTile < $tilesNote);
$ok('tiles: the note is left out with "note" => false, shown when nothing is passed', strpos($tiles, "@if((\$note ?? true) && (\$home['scope'] ?? 'all') !== 'all')") !== false);
$ok('tiles: no rule of the box in them', strpos($tiles, 'crm-dashboard') === false);
$ok('home: the tiles keep their note, and no class of the box', preg_match('/@include\(\$Crm::view\(\'_tiles\'\), \[\'home\' => \$home\]\)/', $home) === 1 && strpos($home, 'crm-dashboard') === false);

echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
