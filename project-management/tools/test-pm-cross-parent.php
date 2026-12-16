<?php
// ExmentPM: a parent issue in another project - the rule, the switch of the project, the parent
// picker and the issue screen. Plain PHP, no database (the saves: test-pm-cross-parent-db.php).
//
//   php project-management/tools/test-pm-cross-parent.php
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
$rules = file_get_contents($dir . 'PortalRules.php');
$fn = substr($rules, strpos($rules, 'protected static function parentIssue('));
$fn = substr($fn, 0, strpos($fn, "\n    }\n") + 6);
ok(strpos($fn, "if (!static::crossParentEnabled(\$def, \$project)) {\n                return PortalDefinition::trans('rules.parent_other_project');") !== false, 'another project: refused only where the switch is off');
ok(strpos($fn, "if (!static::projectReadable(\$def, \$parent->parent_id)) {\n                return PortalDefinition::trans('rules.parent_no_access');") !== false, 'and where the user may not open the parent\'s project');
$loop = strpos($fn, 'static::wouldLoop(');
$cross = strpos($fn, 'crossParentEnabled');
ok($loop !== false && $cross !== false && $cross < $loop, 'the loop and the levels are still checked after');
ok(strpos($rules, "\$raw = array_get((array) \$project->value, static::column(\$def, 'project_extra.cross_parent', 'cross_parent'));\n        if (\$raw === null || \$raw === '') {\n            return true;") !== false, 'empty or missing is on');
ok(strpos($rules, 'return $table->hasPermissionData($project);') !== false, 'readable by the permission of the data');
$schema = file_get_contents($dir . 'PortalSchema.php');
ok(preg_match('/const VERSION = (\d+);/', $schema, $m) === 1 && intval($m[1]) >= 32, 'schema 32');
ok(strpos($schema, "static::column(\$pc['cross_parent'], 'project.cross_parent', 'yesno', ['default' => '1'], 42)") !== false, 'the switch: yes/no, on, no index');
$proj = file_get_contents($dir . 'PortalProjectTrait.php');
ok(strpos($proj, "'subtasking', 'cross_parent', 'use_attributes'] as \$name") !== false, 'in the features of the project settings');
$light = file_get_contents($dir . 'LightApiController.php');
ok(strpos($light, "&& PortalRules::crossParentEnabled(PortalDefinition::config(), \$parentId)) {\n                unset(\$params['parent_id']);") !== false, 'the parent picker offers the other projects where the switch is on');
ok(strpos($light, '$this->whereReadableProject($model, $table);') !== false, 'the picker reads readable projects only');
$ctl = file_get_contents($dir . 'PmPortalController.php');
ok(strpos($ctl, "\$detail['xrel'] = \$this->crossProjectRelatives(\$project, \$issue);") !== false, 'the issue screen gets the relatives of other projects');
$rel = substr($ctl, strpos($ctl, 'protected function crossProjectRelatives('));
ok(strpos($rel, "return ['hidden' => true];") !== false, 'one the user may not open: hidden, nothing else');
ok(strpos($rel, '$cards = $this->topbarCards();') !== false, 'by the projects the user may open');
ok(strpos($rel, "'done' => in_array(") !== false && strpos($rel, '$done = PortalReminder::doneStatusIds($this->def);') !== false, 'a child of another project says whether it is done');
$anc = substr($ctl, strpos($ctl, 'protected function ancestorsOf('));
$anc = substr($anc, 0, strpos($anc, 'protected function detailsFor('));
ok(strpos($anc, '$ok = isset($readable[$parent]) && (!$other || isset($card));') !== false, 'the trail: a parent in a project the user may not open is hidden');
ok(strpos($anc, "\$step['u'] = \$card['url'] . '#issue-' . rawurlencode(PortalDefinition::issueAnchor(\$row));") !== false && strpos($anc, "\$step['key'] = (\$card['key'] !== '' ? \$card['key'] : '#') . '-' . \$parent;") !== false, 'the trail: a parent in another project has the key and the address of its own');
ok(strpos($anc, '$this->payloadOthers[] = intval($row->parent_id);') !== false, 'the trail: the kept data knows of the project of that parent');
$det = file_get_contents($dir . 'resources/js/src/issue-detail.js');
ok(strpos($det, ": xrelHtml(res.xrel && res.xrel.parent)],") !== false && strpos($det, 'crossChildRows(xc)') !== false, 'the screen shows the parent and the children of other projects');
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $lang) {
    $l = file_get_contents($dir . "resources/lang/$lang/pmportal.php");
    ok(strpos($l, "'cross_parent' =>") !== false && strpos($l, "'feat_cross_parent' =>") !== false && strpos($l, "'parent_no_access' =>") !== false && strpos($l, "'xrel_hidden' =>") !== false, "the words in $lang");
}
// (2) the roll-up and the mark in the list
ok(strpos($ctl, "'xkids' => (object) \$this->crossProjectChildren(\$project, \$light !== null ? \$issue_ids : null),") !== false, 'the page carries the children in other projects');
$xk = substr($ctl, strpos($ctl, 'protected function crossProjectChildren('));
$xk = substr($xk, 0, strpos($xk, 'protected function crossProjectRelatives('));
ok(strpos($xk, "\$out[\$pid][] = ['hidden' => 1];") !== false, 'one the user may not open: only that it is there');
ok(strpos($xk, '$this->crossChildrenOf($project, $key, $chunk)') !== false && strpos($xk, "->where('parent_id', '<>', \$project->id)") !== false && strpos($xk, '->whereIn($key, $parentIds)') !== false, 'the children of this project\'s issues, in other projects, by the index of the parent column');
$err = file_get_contents($dir . 'resources/js/src/errors.js');
ok(strpos($err, "if (x.hidden) { return; }\n                (kids['i' + pid] = kids['i' + pid] || []).push({ id: 'x' + x.id, xdone: !!x.done, pg: x.pg });") !== false, 'the roll-up counts them, not the hidden ones');
ok(strpos($err, "if (i.xdone) { return 100; }") !== false, 'a done child of another project is 100%');
ok(strpos($err, "esc(L.rollup || '') + ' ' + r.pg + '%</small></div>' : '') + xkidsBadge(id);") !== false, 'the mark under the progress');
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $lang) {
    ok(strpos(file_get_contents($dir . "resources/lang/$lang/pmportal.php"), "'xkids_n' =>") !== false, "the mark in $lang");
}
ok(strpos($view = file_get_contents($dir . 'resources/views/index.blade.php'), "'xrel_hidden', 'xkids_n',") !== false, 'its words go to the script');
$script = file_get_contents($dir . 'resources/js/script.js');
ok(strpos($script, 'function xrelHtml(') !== false && strpos($script, 'function xkidsBadge(') !== false, 'the built script.js has them');
echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
