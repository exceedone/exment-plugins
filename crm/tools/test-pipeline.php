<?php
// ExmentCRM: the pipeline (Pipeline). Plain PHP, no Exment needed (CI):
//   php crm/tools/test-pipeline.php
// The columns by stage with their counts and totals, the filters, what a move writes (the won
// date and amount, the lost reason) and refuses, the won date a save adds, the note of a change.
$dir = dirname(__DIR__) . '/ExmentCRM';
require $dir . '/Metrics.php';
require $dir . '/Pipeline.php';
require $dir . '/Crm.php';
require $dir . '/Schema.php';

use App\Plugins\ExmentCRM\Pipeline;
use App\Plugins\ExmentCRM\Schema;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

$deal = function (array $v) {
    return $v + ['name' => 'Example deal', 'stage' => 'lead', 'amount' => '0', 'expected_date' => null, 'won_date' => null, 'probability' => null, 'next_action_date' => null, 'owner' => '1', 'lost_on' => null];
};
$deals = [
    $deal(['id' => 1, 'stage' => 'lead', 'amount' => '100', 'probability' => 'c', 'expected_date' => '2025-01-31']),   // old, still open: shown
    $deal(['id' => 2, 'stage' => 'proposal', 'amount' => '200', 'probability' => 'a', 'next_action_date' => '2026-11-30']),
    $deal(['id' => 3, 'stage' => 'proposal', 'amount' => '1,000', 'probability' => 'b', 'next_action_date' => '2026-11-20']),
    $deal(['id' => 4, 'stage' => 'won', 'amount' => '500', 'won_date' => '2026-11-03', 'probability' => 'a']),
    $deal(['id' => 5, 'stage' => 'won', 'amount' => '700', 'won_date' => '2026-10-31', 'probability' => 'a']),         // last month
    $deal(['id' => 6, 'stage' => 'lost', 'amount' => '900', 'lost_on' => '2026-11-10']),
    $deal(['id' => 7, 'stage' => 'lost', 'amount' => '800', 'lost_on' => '2026-09-10']),
    $deal(['id' => 8, 'stage' => 'negotiation', 'amount' => '50']),                                                   // a stage the site added
];
$month = ['kind' => 'month', 'from' => '2026-11-01', 'to' => '2026-11-30'];
$board = Pipeline::board($deals, $month);
$by = array_column($board, null, 'stage');
$check('the stages in their order', array_column($board, 'stage') === Pipeline::STAGES);
$check('open stages: every open deal (an old one too, an unknown stage with the first)', array_column($by['lead']['cards'], 'id') === [1, 8] && $by['lead']['count'] === 2);
$check('totals with commas', $by['proposal']['sum'] === 1200.0 && $by['proposal']['count'] === 2, $by['proposal']['sum']);
$check('the nearest next action first', array_column($by['proposal']['cards'], 'id') === [3, 2]);
$check('won: only won_date in the period', array_column($by['won']['cards'], 'id') === [4] && $by['won']['sum'] === 500.0);
$check('lost: only those changed in the period', array_column($by['lost']['cards'], 'id') === [6]);
$all = array_column(Pipeline::board($deals, null), null, 'stage');
$check('period all: every closed deal', $all['won']['count'] === 2 && $all['lost']['count'] === 2);
$a = array_column(Pipeline::board($deals, $month, 'A'), null, 'stage');
$check('probability A only', $a['proposal']['count'] === 1 && $a['won']['count'] === 1 && $a['lead']['count'] === 0 && $a['lost']['count'] === 0);

// moves
$today = '2026-11-29';
$open = $deal(['id' => 2, 'stage' => 'proposal', 'amount' => '200']);
$check('a stage that does not exist', Pipeline::move($open, 'closed', [], $today) === ['ok' => false, 'error' => 'stage']);
$check('the same stage', Pipeline::move($open, 'proposal', [], $today) === ['ok' => false, 'error' => 'same']);
$check('to quote: only the stage', Pipeline::move($open, 'quote', ['won_date' => '2026-01-01', 'lost_reason' => 'price'], $today) === ['ok' => true, 'values' => ['stage' => 'quote']]);
$check('to won: today by default, the amount kept', Pipeline::move($open, 'won', [], $today) === ['ok' => true, 'values' => ['stage' => 'won', 'won_date' => '2026-11-29']]);
$won = Pipeline::move($open, 'won', ['won_date' => '2026-11-15', 'amount' => '1,500'], $today);
$check('to won: the date and the amount given', $won['ok'] && $won['values']['won_date'] === '2026-11-15' && $won['values']['expected_amount'] == 1500, $won);
$check('to won: a wrong date', Pipeline::move($open, 'won', ['won_date' => '2026-02-30'], $today) === ['ok' => false, 'error' => 'won_date']);
$check('to won: a wrong amount', Pipeline::move($open, 'won', ['amount' => '-1'], $today)['error'] === 'amount' && Pipeline::move($open, 'won', ['amount' => 'abc'], $today)['error'] === 'amount');
$check('to lost: a reason', Pipeline::move($open, 'lost', ['lost_reason' => 'competitor'], $today) === ['ok' => true, 'values' => ['stage' => 'lost', 'lost_reason' => 'competitor']]);
$check('to lost: no reason', Pipeline::move($open, 'lost', ['lost_reason' => ''], $today) === ['ok' => true, 'values' => ['stage' => 'lost']]);
$check('to lost: a reason that does not exist', Pipeline::move($open, 'lost', ['lost_reason' => 'weather'], $today) === ['ok' => false, 'error' => 'lost_reason']);
$check('the reasons are those of the sales pack', Pipeline::LOST_REASONS === array_keys(Schema::LOST_REASONS));

// a save (whatever screen): the won date of a deal that becomes won without one
$columns = ['deal_name', 'stage', 'won_date'];
$check('becomes won without a date: today', Pipeline::onSaving(['stage' => 'won'], ['stage' => 'quote'], true, $today, $columns) === ['won_date' => $today]);
$check('made as won: today', Pipeline::onSaving(['stage' => 'won'], [], false, $today, $columns) === ['won_date' => $today]);
$check('becomes won with a date: kept', Pipeline::onSaving(['stage' => 'won', 'won_date' => '2026-11-01'], ['stage' => 'quote'], true, $today, $columns) === []);
$check('already won: nothing', Pipeline::onSaving(['stage' => 'won'], ['stage' => 'won'], true, $today, $columns) === []);
$check('not won: nothing', Pipeline::onSaving(['stage' => 'lost'], ['stage' => 'quote'], true, $today, $columns) === []);
$check('no column won_date (a pack of 7.3.0 before the setup): nothing', Pipeline::onSaving(['stage' => 'won'], ['stage' => 'quote'], true, $today, ['stage']) === []);

// the note of a change, the labels
$labels = Pipeline::labelsOf("lead,問い合わせ\nproposal,提案\r\nwon,受注\n\n");
$check('labels of a select column', $labels === ['lead' => '問い合わせ', 'proposal' => '提案', 'won' => '受注'], $labels);
$check('the note of a change', Pipeline::changeText('proposal', 'won', $labels, '段階: :from → :to') === '段階: 提案 → 受注');
$check('the note: a stage without a label, none before', Pipeline::changeText('', 'negotiation', $labels, ':from → :to') === '— → negotiation');
$check('dates', Pipeline::validDate('2028-02-29') && !Pipeline::validDate('2026-13-01') && !Pipeline::validDate('2026-1-1'));

// the event plugin on the plugin row: the deals added, what was there kept
$check('target tables: the deals added, the others kept', Schema::withValues(['other_table'], ['sales_deal']) === ['other_table', 'sales_deal']
    && Schema::withValues('saving, created', ['saving', 'saved']) === ['saving', 'created', 'saved'] && Schema::withValues(null, ['saved']) === ['saved']);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
