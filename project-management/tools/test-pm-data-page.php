<?php
// ExmentPM: Exment's data page of an issue (/data/pm_issue/3004) opens the portal - when it
// does, and when Exment's own page stays (PortalDataPage::stays). Without Exment.
//   php project-management/tools/test-pm-data-page.php
require __DIR__ . '/../ExmentPM/PortalDataPage.php';
use App\Plugins\ExmentPM\PortalDataPage as D;

$ok = 0; $bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) { echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n"; $cond ? $ok++ : $bad++; };

foreach (['/admin', ''] as $prefix) {
    $site = 'https://pm.example.invalid';
    $base = [
        'page_type' => 'show',
        'modal' => false,
        'method' => 'GET',
        'raw' => null,
        'ajax' => false,
        'json' => false,
        'dest' => 'document',
        'referer' => $site . $prefix . '/search?table_name=pm_issue&value_id=3004',
        'data_path' => $prefix . '/data/pm_issue',
        'host' => 'pm.example.invalid',
    ];
    $go = function (array $over) use ($base) { return !D::stays(array_merge($base, $over)); };
    $p = ($prefix === '' ? '(no prefix) ' : '');

    // sent to the portal
    $check($p . 'from the search results', $go([]));
    $check($p . 'opened directly (no referer)', $go(['referer' => '', 'dest' => '']));
    $check($p . 'a browser that sends no Sec-Fetch-Dest', $go(['dest' => '']));
    $check($p . 'Exment\'s page loading (pjax) is sent too', $go(['ajax' => false]));
    $check($p . 'from the portal itself (an issue of another project)', $go(['referer' => $site . $prefix . '/plugins/exment_pm/EXMENT_AI#issue-ISS03004']));
    $check($p . 'from the data page of another table', $go(['referer' => $site . $prefix . '/data/pm_issue_x/1']));
    $check($p . 'from a page of the same path on another site', $go(['referer' => 'https://other.example.invalid' . $prefix . '/data/pm_issue/3004/edit']));
    $check($p . '?raw=0 is not raw', $go(['raw' => '0']));

    // Exment's page stays
    $check($p . '?raw=1 keeps the data page', !$go(['raw' => '1']));
    $check($p . '?raw (empty) does not', $go(['raw' => '']));
    $check($p . 'a popup (modal)', !$go(['modal' => true]));
    $check($p . 'in a frame (the portal\'s edit form)', !$go(['dest' => 'iframe']));
    $check($p . 'an ajax request', !$go(['ajax' => true]));
    $check($p . 'json asked for', !$go(['json' => true]));
    $check($p . 'not GET', !$go(['method' => 'POST']));
    $check($p . 'the edit page', !$go(['page_type' => 'edit']));
    $check($p . 'the list', !$go(['page_type' => 'grid']));
    $check($p . 'after a save in Exment\'s form (from the edit page)', !$go(['referer' => $site . $prefix . '/data/pm_issue/3004/edit']));
    $check($p . 'after creating in Exment\'s form', !$go(['referer' => $site . $prefix . '/data/pm_issue/create?select_parent=1']));
    $check($p . 'from the table\'s list', !$go(['referer' => $site . $prefix . '/data/pm_issue?view=abc']));
    $check($p . 'from the history', !$go(['referer' => $site . $prefix . '/data/pm_issue/3004/compare']));
}

// fromOwnPages
$check('a port on the site is compared', D::fromOwnPages('http://localhost:8080/admin/data/pm_issue', '/admin/data/pm_issue', 'localhost:8080'));
$check('another port is another site', !D::fromOwnPages('http://localhost:9090/admin/data/pm_issue', '/admin/data/pm_issue', 'localhost:8080'));
$check('a path given with a / at the end', D::fromOwnPages('https://a.invalid/admin/data/pm_issue/', '/admin/data/pm_issue/', 'a.invalid'));
$check('no path to compare: not own', !D::fromOwnPages('https://a.invalid/admin/data/pm_issue', '', 'a.invalid'));
$check('a broken referer: not own', !D::fromOwnPages('http:///x', '/admin/data/pm_issue', 'a.invalid'));

echo "\n", $bad === 0 ? "all passed ($ok)" : "$bad failed, $ok passed", "\n";
exit($bad === 0 ? 0 : 1);
