<?php
// ExmentPM: a comment sent twice is one comment, and the delete of a comment can be asked twice
// in its menu (ISS03016). Plain PHP, no database.
//
//   php project-management/tools/test-pm-comment-twice.php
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
$ctl = file_get_contents($dir . 'PmPortalController.php');

// the server: the same author, issue and text within a while make no second comment
$post = substr($ctl, strpos($ctl, 'public function postComment('));
$post = substr($post, 0, strpos($post, "\n    public function ", 10));
$check = strpos($post, '$this->recentSameComment($issue, $issue_name, $comment)');
$create = strpos($post, "\$model->setValue(['comment_detail' => \$comment]);");
ok($check !== false, 'postComment asks whether the same comment was just posted');
ok($check !== false && $create !== false && $check < $create, '...before a comment is made');
ok(strpos($post, "if (\$comment !== '' && !\$changed && \$this->recentSameComment(") !== false, 'only for a comment, not a change of the status');
ok(strpos($post, "return \$this->issueDetailResponse(\$project, \$issue->id);\n        }") !== false, 'the issue is answered as it stands (the screen shows the comment)');
ok(preg_match('/const DUPLICATE_SECONDS = (\d+);/', $ctl, $m) === 1 && intval($m[1]) >= 30 && intval($m[1]) <= 600, 'a while of 30 seconds to 10 minutes');
$same = substr($ctl, strpos($ctl, 'protected function recentSameComment('));
$same = substr($same, 0, strpos($same, "\n    }\n") + 6);
foreach (["->where('parent_id', \$issue->id)", "->where('parent_type', \$issue_name)", "->where('created_user_id', \\Exment::getUserId())", "->where('created_at', '>=', now()->subSeconds(static::DUPLICATE_SECONDS))"] as $cond) {
    ok(strpos($same, $cond) !== false, 'the same comment: ' . $cond);
}
ok(strpos($same, "trim(strval(array_get(\$row->value, 'comment_detail', ''))) === \$comment") !== false, 'the same text (trimmed, as posted)');

// the screen: the button stops while it sends; a post with no answer reads the issue again
$writes = file_get_contents($dir . 'resources/js/src/writes.js');
ok(strpos($writes, 'if (cmtBusy || currentIssue === null || cmtPending[currentIssue]) { return; }') !== false, 'a second press while it sends does nothing');
ok(strpos($writes, 'cmtSetBusy(true);') !== false, 'the button is stopped while it sends');
ok(strpos($writes, 'if (!xhr || xhr.status === 0 || xhr.status >= 500) { reloadIssue(issueId, epoch, false); }') !== false, 'no answer: the issue is read again, so a comment that was posted shows');

// the menu of a comment: the delete asks again in place, and its first click keeps the menu open
$events = file_get_contents($dir . 'resources/js/src/events.js');
$keep = strpos($events, "var cdelInMenu = ev.target.closest('#pp-d-timeline .cmenu .pp-cdel');");
$close = strpos($events, "document.querySelectorAll('#pp-d-timeline .cmenu .m').forEach(function (m) {");
ok($keep !== false && $close !== false && $keep < $close, 'the menu of the delete is kept before the others close');
ok(strpos($events, "if (cdelInMenu) { wanted = cdelInMenu.closest('.m'); }") !== false, '...the very menu it is in');
$move = file_get_contents($dir . 'resources/js/src/issue-move.js');
ok(strpos($move, "url: D.urls.base + '/comment/' + link.dataset.cid, type: 'DELETE',") !== false, 'the second click sends the delete');

// the built script has them (resources/js/script.js is what the page reads)
$script = file_get_contents($dir . 'resources/js/script.js');
ok(strpos($script, 'cdelInMenu') !== false && strpos($script, 'reloadIssue(issueId, epoch, false); }') !== false, 'the built script.js has both');

echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
