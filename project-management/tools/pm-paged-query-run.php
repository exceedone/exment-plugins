<?php
// The server's side of tools/test-pm-paged-query.js: the list's conditions (as the page works them out,
// list.js pagedQuery) applied to the rows by PortalIssueQuery, without Exment (the class is plain PHP).
//
//   php project-management/tools/pm-paged-query-run.php < {"rows": [...], "prefix": "PRJ", "queries": [...]}
//
// Writes {"intl": bool, "results": [[id, ...], ...]}: the ids that match each query, in the list's order
// (null for a query the server leaves to the page); with "summary": {done, me, today}, the numbers of a
// paged page (PortalIssueQuery::summary).
require __DIR__ . '/../ExmentPM/PortalIssueQuery.php';

$in = json_decode(strval(stream_get_contents(STDIN)), true);
if (!is_array($in)) {
    fwrite(STDERR, "no input\n");
    exit(1);
}
$results = [];
foreach ((array) $in['queries'] as $q) {
    if (!\App\Plugins\ExmentPM\PortalIssueQuery::supported((array) $q)) {
        $results[] = null;
        continue;
    }
    $results[] = array_map(function ($r) {
        return intval($r['id']);
    }, \App\Plugins\ExmentPM\PortalIssueQuery::run((array) $in['rows'], (array) $q, strval($in['prefix'])));
}
$summary = isset($in['summary']) ? \App\Plugins\ExmentPM\PortalIssueQuery::summary((array) $in['rows'], (array) $in['summary']['done'],
    strval($in['summary']['me']), strval($in['summary']['today'])) : null;
echo json_encode(['intl' => class_exists('\Collator'), 'mbstring' => function_exists('mb_strtolower'), 'results' => $results, 'summary' => $summary]);
