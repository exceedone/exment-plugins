<?php
// ExmentCRM: the page "target and actual" and its CSV, inside an Exment (not run by CI). On an
// Exment 7.3.x with the test data (php artisan exment:inittest), "Sales (CRM / SFA)" on, this
// plugin installed, its feature on and its setup done, run:
//   php artisan tinker path/to/check-actuals-e2e.php
// It adds a few rows of its own (marked "e2e-actuals") and removes them at the end. It checks:
// the numbers of the page against the home; only the rows the person may see (a user without a
// role on the sales tables gets nothing); a name that a spreadsheet would read as a formula gets
// a "'" in the CSV; the download of the CSV is written to the operation log.
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\OperationLog;
use Exceedone\Exment\Model\System;
use App\Plugins\ExmentCRM\ActualsData;
use App\Plugins\ExmentCRM\HomeData;
use App\Plugins\ExmentCRM\PluginPage;

foreach (glob(storage_path('app/plugins/ExmentCRM/*.php')) as $f) {
    require_once $f;
}
$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$ok) {
        $bad++;
    }
};
$login = function (LoginUser $login) {
    \Illuminate\Support\Facades\Auth::guard('admin')->logout();
    System::clearRequestSession();
    \Illuminate\Support\Facades\Auth::guard('admin')->login($login);
};
$userOf = function (string $code) {
    return CustomTable::getEloquent('user')->getValueModel()->query()->withoutGlobalScopes()->where(\App\Plugins\ExmentCRM\Crm::key('user', 'user_code'), $code)->first();
};
$admin = LoginUser::findOrFail(1);
$login($admin);
$me = strval(\Exment::user()->getUserId());
$other = $userOf('user2');
$made = [];
$make = function (string $table, array $values) use (&$made) {
    $row = CustomTable::getEloquent($table)->getValueModel();
    $row->setValue($values);
    $row->saveOrFail();
    $made[] = $row;

    return $row;
};
$month = now()->format('Y-m-01');
$day = now()->format('Y-m-d');
try {
    $customer = $make('sales_customer', ['customer_name' => 'e2e-actuals customer', 'customer_type' => 'corporation']);
    $org = $make('organization', ['organization_code' => 'e2e-actuals', 'organization_name' => '=HYPERLINK("http://example.com","e2e-actuals")']);
    $make('sales_deal', ['deal_name' => 'e2e-actuals won', 'customer' => $customer->id, 'stage' => 'won', 'expected_amount' => 300000, 'won_date' => $day, 'owner' => $me]);
    $make('sales_deal', ['deal_name' => 'e2e-actuals open', 'customer' => $customer->id, 'stage' => 'proposal', 'expected_amount' => 100000, 'expected_date' => now()->format('Y-m-t'), 'probability' => 'a', 'owner' => $me]);
    $make('sales_deal', ['deal_name' => 'e2e-actuals other', 'customer' => $customer->id, 'stage' => 'won', 'expected_amount' => 200000, 'won_date' => $day, 'owner' => $other->id]);
    $make('crm_target', ['target_month' => $month, 'owner' => $me, 'amount' => 400000]);
    $make('crm_target', ['target_month' => $month, 'organization' => $org->id, 'amount' => 1000000]);
    System::clearCache();

    // the numbers of the page and of the home agree
    $login($admin);
    $mine = ActualsData::load('mine', 'month');
    $home = HomeData::home('mine', 'month');
    $check('mine: the result and the target of the page are the home\'s', $mine['total']['won'] === $home['won'] && $mine['total']['target'] === $home['target'], [$mine['total'], $home['won'], $home['target']]);
    $check('mine: one person (the administrator), the forecast weighted (A 80%)', count($mine['people']) === 1 && $mine['people'][0]['id'] === $me && $mine['total']['weighted'] >= 80000.0, $mine['people']);
    $all = ActualsData::load('all', 'month');
    $ids = array_column($all['people'], 'id');
    $check('all: the administrator and user2 listed', in_array($me, $ids, true) && in_array(strval($other->id), $ids, true), $ids);
    $orgRow = array_values(array_filter($all['organizations'], function ($r) use ($org) {
        return $r['id'] === strval($org->id);
    }))[0] ?? null;
    $check('all: the organization with its own target listed', isset($orgRow) && $orgRow['target'] === 1000000.0, $orgRow);
    $check('all: the result of everyone is the home\'s', $all['total']['won'] === HomeData::home('all', 'month')['won']);

    // the CSV: the quote, the operation log
    $plugin = \Exceedone\Exment\Model\Plugin::where('plugin_name', 'ExmentCRM')->firstOrFail();
    $before = OperationLog::where('input', 'like', '%actuals_csv%')->count();
    request()->merge(['scope' => 'all', 'period' => 'month']);
    $response = (new PluginPage($plugin))->actualsCsv();
    $csv = method_exists($response, 'getContent') ? strval($response->getContent()) : '';
    $check('csv: a download (text/csv)', str_contains(strval($response->headers->get('Content-Type')), 'text/csv') && str_contains(strval($response->headers->get('Content-Disposition')), 'attachment'), $response->headers->all());
    $check('csv: the name read as a formula has a quote', str_contains($csv, "'=HYPERLINK") && !preg_match('/(^|,|")=HYPERLINK/m', $csv), substr($csv, 0, 400));
    $log = OperationLog::where('input', 'like', '%actuals_csv%')->orderByDesc('id')->first();
    $check('csv: written to the operation log (who, the scope, the period, the rows)', OperationLog::where('input', 'like', '%actuals_csv%')->count() === $before + 1
        && intval($log->user_id) === intval($admin->id) && str_contains(strval($log->input), '"scope":"all"') && str_contains(strval($log->path), 'actuals/csv'), $log ? $log->toArray() : null);

    // only the rows the person may see: a user without a role on the sales tables
    $base = $userOf('dev0-userB');
    $login(LoginUser::where('base_user_id', $base->id)->firstOrFail());
    $none = ActualsData::load('all', 'month');
    $check('a user without a role on the sales tables: no person, no result', $none['people'] === [] && $none['total']['won'] === 0.0, [$none['people'], $none['total']]);
    request()->merge(['scope' => 'all', 'period' => 'month']);
    $csv2 = strval((new PluginPage($plugin))->actualsCsv()->getContent());
    $check('... and the CSV has no deal of anyone (the header and the total only)', substr_count($csv2, "\r\n") === 2 && !str_contains($csv2, 'e2e-actuals'), $csv2);
} finally {
    $login($admin);
    foreach (array_reverse($made) as $row) {
        try {
            $row->forceDelete();
        } catch (\Throwable $e) {
            echo 'could not remove ' . get_class($row) . ' ' . $row->id . ': ' . $e->getMessage() . PHP_EOL;
        }
    }
    System::clearCache();
}
echo $bad === 0 ? "all passed\n" : "$bad failed\n";
