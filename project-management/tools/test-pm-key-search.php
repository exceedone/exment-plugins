<?php
// ExmentPM: an issue is found by its issue key ("ABC01234"), by PROJECTKEY-id and by its number,
// in the list of a project and in the bar's search; the search box of a project also tells of the
// matches in the other projects the user may open. Plain PHP, no database.
//
//   php project-management/tools/test-pm-key-search.php
$fail = 0;
function ok($cond, $label)
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
}
$dir = __DIR__ . '/../ExmentPM/';
$top = file_get_contents($dir . 'PortalTopbarTrait.php');
$fn = substr($top, strpos($top, 'public function searchIssues('));
ok(strpos($fn, "\$key_word = preg_match('/^[A-Za-z0-9_\-]{2,64}\$/', \$q) ? strtoupper(\$q) : null;") !== false, 'a word shaped like a key is read as one');
ok(strpos($fn, "\$query->orWhere(\$key_query, \$key_word);") !== false, 'the issue key column is matched exactly');
ok(strpos($fn, "preg_match('/-(\d+)\$/', \$q, \$m) || preg_match('/^(\d+)\$/', \$q, \$m)") !== false, 'PROJECTKEY-id and the bare number still match the id');
ok(strpos($fn, 'return intval($key) !== $skip;') !== false, '?exclude= takes the asking project out');
$cards = strpos($fn, '$cards = $this->topbarCards() + $this->ownInboxCards();');
$where = strpos($fn, "->whereIn('parent_id', array_map('intval', array_keys(\$cards)))");
ok($cards !== false && $where !== false && $cards < $where, 'only the projects the user may open (topbarCards), in the query');
ok(strpos($fn, '$bare = $id_hit !== null && ctype_digit($q) && intval($issue->id) === $id_hit;') !== false, 'the bare number is the issue asked for too');
ok(strpos($fn, "\$item['x'] = 1;\n                array_unshift(\$items, \$item);") !== false, 'the exact issue comes first, marked');
$list = file_get_contents($dir . 'resources/js/src/list.js');
ok(strpos($list, "(i.key + ' ' + (i.ik || '') + ' ' + i.subject") !== false, 'the keyword of the list also matches the issue key');
ok(strpos($list, "'&exclude=' + encodeURIComponent(D.project.id)") !== false, 'the box of a project asks the other projects');
ok(strpos($list, 'xpjHint(FILTER.kw, matched.length);') !== false, 'asked on every render of the list');
$view = file_get_contents($dir . 'resources/views/index.blade.php');
ok(strpos($view, 'id="pp-xpj"') !== false, 'the place of the hint');
ok(strpos($view, "'xpj_other', 'xpj_exact',") !== false, 'its words go to the script');
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $lang) {
    $l = file_get_contents($dir . "resources/lang/$lang/pmportal.php");
    ok(strpos($l, "'xpj_other' =>") !== false && strpos($l, "'xpj_exact' =>") !== false && strpos($l, ':n') !== false, "the words in $lang");
}
$script = file_get_contents($dir . 'resources/js/script.js');
ok(strpos($script, 'function xpjHint(') !== false && strpos($script, "(i.ik || '')") !== false, 'the built script.js has them');
echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
