<?php
// ExmentPM: PortalQueryLimit::clear() takes the LIMIT and OFFSET off a query builder and off an
// Eloquent builder (on the query inside it), with no notice of PHP: "$eloquent->limit = null" made a
// property on the Eloquent builder (deprecated) and left the LIMIT and OFFSET in the SQL.
// No database: the SQL is only built.
//
//   php project-management/tools/test-pm-query-limit.php   (Exment from .github/ci/vendor; composer update there first)

require __DIR__ . '/../../.github/ci/bootstrap.php';
require_once __DIR__ . '/../ExmentPM/PortalQueryLimit.php';

use App\Plugins\ExmentPM\PortalQueryLimit;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Builder as QueryBuilder;

$failed = 0;
function pmQueryLimitCheck(string $name, bool $ok, string $detail = ''): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok || $detail === '' ? '' : '  -> ' . $detail) . "\n";
    $failed += $ok ? 0 : 1;
}

$notices = [];
set_error_handler(function (int $no, string $message) use (&$notices) {
    $notices[] = $message;

    return true;
});

// never connects: only toSql()
$connection = new MySqlConnection(function () {
    throw new \RuntimeException('no database in this test');
});
$paged = function () use ($connection): QueryBuilder {
    return (new QueryBuilder($connection))->from('issues')->where('parent_id', 1)->orderBy('id')->skip(40)->take(20);
};
$plain = 'select * from `issues` where `parent_id` = ? order by `id` asc';

// a query builder
$query = $paged();
pmQueryLimitCheck('the query has a limit and an offset first', $query->toSql() === $plain . ' limit 20 offset 40', $query->toSql());
$same = PortalQueryLimit::clear($query);
pmQueryLimitCheck('query builder: no limit and no offset', $query->toSql() === $plain, $query->toSql());
pmQueryLimitCheck('query builder: the same builder is returned', $same === $query);

// an Eloquent builder: cleared on the query inside
$eloquent = new EloquentBuilder($paged());
$same = PortalQueryLimit::clear($eloquent);
pmQueryLimitCheck('Eloquent builder: no limit and no offset', $eloquent->getQuery()->toSql() === $plain, $eloquent->getQuery()->toSql());
pmQueryLimitCheck('Eloquent builder: the same builder is returned', $same === $eloquent);
pmQueryLimitCheck('Eloquent builder: no property made on it', !property_exists($eloquent, 'limit') && !property_exists($eloquent, 'offset'));

// a clone is cleared, the one given keeps its page (as takeSorted() uses it)
$given = new EloquentBuilder($paged());
$copy = PortalQueryLimit::clear(clone $given);
pmQueryLimitCheck('a clone cleared: the one given keeps its page', $given->getQuery()->toSql() === $plain . ' limit 20 offset 40' && $copy->getQuery()->toSql() === $plain, $given->getQuery()->toSql());

restore_error_handler();
pmQueryLimitCheck('no notice of PHP from clear()', $notices === [], implode(' | ', $notices));

echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
