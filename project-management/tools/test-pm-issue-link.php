<?php

/**
 * ExmentPM: the address of an issue for a mail, a notice, a chat message or a link of
 * another record - <project>?issue=<key>#issue-<key>, so the issue still opens when the
 * reader signs in first (the browser never sends the part after the #). Without Exment.
 *
 *   php project-management/tools/test-pm-issue-link.php
 */

require __DIR__ . '/../ExmentPM/PortalDefinition.php';

use App\Plugins\ExmentPM\PortalDefinition as P;

$failed = 0;
$check = function ($name, $cond, $extra = '') use (&$failed) {
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond ? '' : '  ' . var_export($extra, true)) . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
};

$page = 'https://pm.example.invalid/admin/plugins/exment_pm/EXMENT_CLOUD';

// the issue
$u = P::issueLinkUrl($page, 'TK03120');
$check('the key in the query and after the #', $u === $page . '?issue=TK03120#issue-TK03120', $u);
$check('an id when the issue has no key', P::issueLinkUrl($page, '42') === $page . '?issue=42#issue-42');
$check('a page that has a query already: &issue=', P::issueLinkUrl($page . '?x=1', 'A-1') === $page . '?x=1&issue=A-1#issue-A-1');
$check('a # of the page is not kept twice', P::issueLinkUrl($page . '#home', 'A-1') === $page . '?issue=A-1#issue-A-1');
$odd = P::issueLinkUrl($page, 'a b<"&#');
$check('anything else is encoded (no markup, no second query or #)', $odd === $page . '?issue=a%20b%3C%22%26%23#issue-a%20b%3C%22%26%23', $odd);

// a comment of the issue
$c = P::issueLinkUrl($page, 'TK03120', 12);
$check('a comment: c in the query and on the #', $c === $page . '?issue=TK03120&c=12#issue-TK03120?c=12', $c);
$check('commentLinkUrl on an issue\'s address', P::commentLinkUrl($u, 12) === $c, P::commentLinkUrl($u, 12));
$check('commentLinkUrl on an address with only a #', P::commentLinkUrl($page . '#issue-A-1', '7') === $page . '?c=7#issue-A-1?c=7');
$check('commentLinkUrl on an address with no #', P::commentLinkUrl($page, 7) === $page . '?c=7');
$check('the comment id is encoded', P::commentLinkUrl($u, '1&x=<') === $page . '?issue=TK03120&c=1%26x%3D%3C#issue-TK03120?c=1%26x%3D%3C');

// every place that writes an issue's address goes through issueLinkUrl()
$dir = __DIR__ . '/../ExmentPM/';
$src = function ($file) use ($dir) {
    return (string) file_get_contents($dir . $file);
};
$def = $src('PortalDefinition.php');
$check('issuePageUrl() uses issueLinkUrl()', strpos($def, 'return static::issueLinkUrl(static::projectUrl($project), static::issueAnchor($issue));') !== false);
$check('portalRecordUrl() uses issueLinkUrl()', strpos($def, 'return static::issueLinkUrl(static::projectUrlById($custom_value->parent_id), static::issueAnchor($custom_value));') !== false);
$ctl = $src('PmPortalController.php');
$check('issueUrl() uses issuePageUrl()', strpos($ctl, 'return PortalDefinition::issuePageUrl($project, $issue);') !== false);
$check('commentUrl() uses commentLinkUrl()', strpos($ctl, 'return PortalDefinition::commentLinkUrl($issue_url, $comment_id);') !== false);
$check('the short link with ?c= keeps the comment both ways', strpos($ctl, '$url = static::commentUrl($url, $comment);') !== false);
foreach (['PmIssueService.php', 'PortalChannels.php', 'PortalReminder.php', 'PortalRecordLinks.php', 'PluginRecordUrl.php', 'PortalTodayTrait.php', 'PmPortalController.php'] as $file) {
    $check($file . ': no address of an issue made by hand (#issue- without ?issue=)', !preg_match('/(projectUrl|projectUrlById)\([^;]*\)\s*\.\s*\'#issue-\'/', $src($file)));
}

echo $failed === 0 ? 'all passed' . PHP_EOL : $failed . ' failed' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
