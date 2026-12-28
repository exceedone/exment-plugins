<?php
// ExmentCRM: the page of a deal (Deal). Plain PHP, no Exment needed (CI):
//   php crm/tools/test-deal.php
// The timeline (activities, comments, the changes of stage the event plugin wrote, quotes and
// contracts; newest first) and what an activity added on the page writes or refuses.
$dir = dirname(__DIR__) . '/ExmentCRM';
require $dir . '/Metrics.php';
require $dir . '/Pipeline.php';
require $dir . '/Deal.php';

use App\Plugins\ExmentCRM\Deal;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the words of a change of stage in the languages of the plugin
$ja = (require $dir . '/resources/lang/ja/crm.php')['pipeline']['changed'];
$en = (require $dir . '/resources/lang/en/crm.php')['pipeline']['changed'];
$templates = [$ja, $en];
$check('a change of stage (ja)', Deal::stageChange('段階: 提案 → 受注', $templates) === ['from' => '提案', 'to' => '受注']);
$check('a change of stage (en)', Deal::stageChange('Stage: Proposal → Won', $templates) === ['from' => 'Proposal', 'to' => 'Won']);
$check('a change of stage in a paragraph of the editor', Deal::stageChange('<p>段階: — → 問い合わせ</p>', $templates) === ['from' => '—', 'to' => '問い合わせ']);
$check('another comment is a comment', Deal::stageChange('段階: 来週また相談', $templates) === null && Deal::stageChange('Called them back', $templates) === null);

$every = array_map(function ($file) { return (require $file)['pipeline']['changed']; }, glob($dir . '/resources/lang/*/crm.php'));
$check('seven languages', count($every) === 7, $every);
foreach ($every as $template) {
    $text = str_replace([':from', ':to'], ['A', 'B'], $template);
    $check('a change of stage: ' . $text, Deal::stageChange($text, $every) === ['from' => 'A', 'to' => 'B']);
}

// moments
$check('moments', Deal::moment('2026-11-29') === '2026-11-29 00:00:00' && Deal::moment('2026-11-29 10:15:30') === '2026-11-29 10:15:30'
    && Deal::moment('2026-11-29T10:15') === '2026-11-29 10:15:00' && Deal::moment('') === null);

// the timeline
$items = Deal::timeline(
    [
        ['id' => 1, 'type' => 'visit', 'subject' => 'Visit', 'activity_at' => '2026-11-20 10:00:00'],
        ['id' => 2, 'type' => 'next', 'subject' => 'Next', 'activity_at' => '2026-12-05 15:00:00'],
    ],
    [
        ['id' => 10, 'text' => '段階: 問い合わせ → 提案', 'at' => '2026-11-21 09:00:00'],
        ['id' => 11, 'text' => 'Sent the documents', 'at' => '2026-11-22 12:00:00'],
    ],
    [['id' => 20, 'title' => 'Quote', 'quote_date' => '2026-11-22', 'total' => '1000']],
    [
        ['id' => 30, 'name' => 'Contract', 'contract_date' => null, 'start_date' => '2026-12-01'],
        ['id' => 31, 'name' => 'Draft', 'contract_date' => null, 'start_date' => null],
    ],
    $templates
);
$order = array_map(function ($i) {
    return $i['kind'] . ':' . $i['row']['id'];
}, $items);
$check('newest first, the same moment by kind, no date last', $order === ['activity:2', 'contract:30', 'comment:11', 'quote:20', 'stage:10', 'activity:1', 'contract:31'], $order);
$stage = array_values(array_filter($items, function ($i) {
    return $i['kind'] === 'stage';
}))[0];
$check('a change of stage keeps its stages', $stage['row']['change'] === ['from' => '問い合わせ', 'to' => '提案']);
$check('a contract without a contract date: its start', $items[1]['at'] === '2026-12-01 00:00:00');

// an activity added on the page
$deal = ['id' => 7, 'customer' => 3, 'owner' => '1'];
$types = ['visit', 'call', 'email', 'next'];
$now = '2026-11-29 12:00:00';
$ok = Deal::activityValues(['type' => 'call', 'subject' => ' Called ', 'activity_at' => '2026-11-29T10:30', 'note' => 'Line 1'], $types, $deal, 5, true, $now);
$check('an activity: the deal, its customer, the person, done (in the past)', $ok['ok'] && $ok['values'] === [
    'activity_type' => 'call', 'subject' => 'Called', 'activity_at' => '2026-11-29 10:30:00', 'deal' => 7, 'customer' => 3, 'owner' => 5, 'note' => 'Line 1', 'status' => 'done',
], $ok);
$later = Deal::activityValues(['type' => 'next', 'subject' => 'Next visit', 'activity_at' => '2026-12-03T09:00'], $types, $deal, 5, true, $now);
$check('a moment to come: planned', $later['values']['status'] === 'planned' && !isset($later['values']['note']));
$check('a status given', Deal::activityValues(['type' => 'next', 'subject' => 'x', 'activity_at' => '2026-12-03T09:00', 'status' => 'done'], $types, $deal, 5, true, $now)['values']['status'] === 'done');
$check('no date: now', Deal::activityValues(['type' => 'visit', 'subject' => 'x'], $types, $deal, 5, true, $now)['values']['activity_at'] === $now);
$check('no column status (a pack of 7.3.0 before the setup): no status', !isset(Deal::activityValues(['type' => 'visit', 'subject' => 'x'], $types, $deal, 5, false, $now)['values']['status']));
$error = function (array $input) use ($types, $deal, $now) {
    return Deal::activityValues($input, $types, $deal, 5, true, $now)['error'] ?? null;
};
$check('a type that does not exist', $error(['type' => 'party', 'subject' => 'x']) === 'type');
$check('no subject, a subject too long', $error(['type' => 'visit', 'subject' => '  ']) === 'subject' && $error(['type' => 'visit', 'subject' => str_repeat('あ', 201)]) === 'subject');
$check('a wrong date or time', $error(['type' => 'visit', 'subject' => 'x', 'activity_at' => '2026-02-30T10:00']) === 'activity_at'
    && $error(['type' => 'visit', 'subject' => 'x', 'activity_at' => '2026-11-29T25:00']) === 'activity_at' && $error(['type' => 'visit', 'subject' => 'x', 'activity_at' => 'tomorrow']) === 'activity_at');
$check('a note too long', $error(['type' => 'visit', 'subject' => 'x', 'note' => str_repeat('a', 5001)]) === 'note');
$check('a status that does not exist', $error(['type' => 'visit', 'subject' => 'x', 'status' => 'maybe']) === 'status');
$noCustomer = Deal::activityValues(['type' => 'visit', 'subject' => 'x'], $types, ['id' => 8, 'customer' => null], 5, true, $now);
$check('a deal without customer: no customer', !array_key_exists('customer', $noCustomer['values']));

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
