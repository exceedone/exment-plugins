<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\ConditionItems\ConditionItemBase;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Enums\WorkflowNextType;
use Exceedone\Exment\Enums\WorkflowWorkTargetType;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\WorkflowAction;
use Exceedone\Exment\Services\BoardQuery;
use Illuminate\Database\Eloquent\Builder as ModelBuilder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * The list of the claims, the sums and the claims of 前月から複写: sorted, counted and added up by the
 * database, for a site has thousands of claims after some years. Every query starts from the models of Exment, so it
 * holds what the login user may see and nothing else: the claims by the rights on 経費精算, the number of the lines and
 * the amounts by item by the rights on 経費明細 too.
 */
class Totals
{
    public const PER_PAGE = 50;

    /** The headings the list is sorted by. */
    public const SORTS = ['month', 'user', 'lines', 'receipts', 'total', 'status', 'updated'];

    // ---- the parts of the queries ------------------------------------------------------------

    protected static function c(string $column): string
    {
        return getDBTableName(Claims::claims()) . '.' . $column;
    }

    /** The claims the login user may see. */
    protected static function claims(bool $mine = false): ModelBuilder
    {
        return Claims::claims()->getValueModel()->query()->when($mine, fn ($query) => $query->where(static::c('created_user_id'), \Exment::getUserId()));
    }

    /** The lines the login user may see, to be joined to the claims: claim_id, item (the id of its record), amount, receipt. */
    protected static function lines(): Builder
    {
        $table = getDBTableName(Claims::details());
        return Claims::details()->getValueModel()->query()->toBase()->where($table . '.parent_type', Claims::CLAIM)
            ->select($table . '.parent_id as claim_id')
            ->selectRaw(static::text(Claims::details(), 'account_item') . ' as item')
            ->selectRaw(BoardQuery::number(Claims::details(), 'amount') . ' as amount')
            ->selectRaw('CASE WHEN ' . static::text(Claims::details(), Claims::RECEIPT) . ' IS NULL THEN 0 ELSE 1 END as receipt');
    }

    /**
     * The lines of these claims, counted and added up by claim: claim_id, n, s, r (with a receipt).
     *
     * @param array<int, int> $claims their ids
     */
    protected static function linesByClaim(array $claims): Builder
    {
        return \DB::query()->fromSub(static::lines()->whereIn(getDBTableName(Claims::details()) . '.parent_id', $claims), 'epx')->groupBy('claim_id')
            ->select('claim_id')->selectRaw('count(*) as n, sum(amount) as s, sum(receipt) as r');
    }

    /** A value in SQL; empty, or the null of JSON: null. */
    protected static function text(CustomTable $table, string $column): string
    {
        return 'NULLIF(NULLIF(' . BoardQuery::column($table, $column) . ", ''), 'null')";
    }

    /** 対象月 of a claim as YYYY-MM. A claim made before the plugin has none: the month of its date (as Claims::month). */
    public static function month(): string
    {
        $month = fn (string $column) => 'SUBSTRING(CAST(' . BoardQuery::column(Claims::claims(), $column) . ' AS CHAR(10)), 1, 7)';
        return 'CASE' . implode('', array_map(fn ($column) => ' WHEN ' . $month($column) . " LIKE '____-__' THEN " . $month($column), ['target_month', 'apply_date'])) . ' END';
    }

    /** The state each claim is in: claim_id, status. A claim that is not applied yet has none. */
    protected static function states(): Builder
    {
        return \DB::table('workflow_values')->where('morph_type', Claims::CLAIM)->where('latest_flg', 1)->groupBy('morph_id')
            ->selectRaw('morph_id as claim_id, max(workflow_status_to_id) as status');
    }

    // ---- 一覧 ---------------------------------------------------------------------------------

    /**
     * One page of the claims the login user may see.
     *
     * @param array<string, mixed> $input page, sort (SORTS), down, mine, as an address has them
     * @return array{claims: array<int, array<string, mixed>>, page: int, pages: int, count: int, sort: string, down: bool, mine: bool}
     */
    public static function page(array $input): array
    {
        $is = fn (string $key, bool $default) => filter_var($input[$key] ?? $default, FILTER_VALIDATE_BOOLEAN);
        $sort = in_array($input['sort'] ?? null, static::SORTS, true) ? $input['sort'] : 'month';
        $down = $is('down', true);
        $mine = $is('mine', false);
        $count = static::claims($mine)->count();
        $pages = max(1, intval(ceil($count / static::PER_PAGE)));
        $page = min(max(1, intval($input['page'] ?? 1)), $pages);
        [$order, $values] = static::order($sort);
        $claims = static::claims($mine)->with('workflow_value')
            // empty values stay at the end (a number of lines or a state is never empty)
            ->when(in_array($sort, ['month', 'user', 'total'], true), fn ($query) => $query->orderByRaw("CASE WHEN $order IS NULL THEN 1 ELSE 0 END", $values))
            ->orderByRaw($order . ($down ? ' DESC' : ' ASC'), $values)
            ->orderByDesc(static::c('id'))
            ->forPage($page, static::PER_PAGE)->get();
        return ['claims' => static::rows($claims), 'page' => $page, 'pages' => $pages, 'count' => $count, 'sort' => $sort, 'down' => $down, 'mine' => $mine];
    }

    /**
     * What a heading sorts by.
     *
     * @return array{0: string, 1: array<int, mixed>} in SQL, and the values to bind
     */
    protected static function order(string $sort): array
    {
        $sub = fn (Builder $query) => ['(' . $query->toSql() . ')', $query->getBindings()];
        $lines = fn (string $what) => $sub(\DB::query()->fromSub(static::lines(), 'epx')->whereColumn('epx.claim_id', static::c('id'))->selectRaw($what));
        switch ($sort) {
            case 'user':
                $users = CustomTable::getEloquent(SystemTableName::USER);
                return $sub($users->getValueModel()->query()->toBase()->whereColumn(getDBTableName($users) . '.id', static::c('created_user_id'))->selectRaw(static::text($users, 'user_name')));
            case 'lines':
                return $lines('count(*)');
            case 'receipts':
                return $lines('coalesce(sum(epx.receipt), 0)');
            case 'total':
                return [BoardQuery::number(Claims::claims(), 'total'), []];
            case 'status':
                // in the order of the workflow: the drafts, then its states
                return $sub(\DB::query()->fromSub(static::states(), 'epw')->whereColumn('epw.claim_id', static::c('id'))->selectRaw('coalesce(max(epw.status), 0)'));
            case 'updated':
                return [\DB::getQueryGrammar()->wrap(static::c('updated_at')), []];
        }
        return [static::month(), []];
    }

    /**
     * @param Collection<int, CustomValue> $claims with their workflow_value
     * @return array<int, array<string, mixed>>
     */
    protected static function rows(Collection $claims): array
    {
        if ($claims->isEmpty()) {
            return [];
        }
        $lines = static::linesByClaim($claims->pluck('id')->all())->get()->keyBy('claim_id');
        // the names of all of them at once
        CustomTable::getEloquent(SystemTableName::USER)->setCustomValueModels($claims->pluck('created_user_id')->unique()->all());
        $todo = static::toDo($claims);
        return $claims->map(function ($claim) use ($lines, $todo) {
            $sum = $lines->get($claim->id);
            return [
                'id' => $claim->id,
                'title' => strval(array_get($claim->value, 'title')),
                'month' => Claims::month($claim),
                'user' => Claims::userName($claim->created_user_id),
                'total' => floatval(array_get($claim->value, 'total')),
                'lines' => intval($sum->n ?? 0),
                'receipts' => intval($sum->r ?? 0),
                'status' => Claims::status($claim),
                'todo' => in_array($claim->id, $todo),
                'updated' => optional($claim->updated_at)->format('Y/m/d H:i'),
            ];
        })->values()->all();
    }

    /**
     * Which of these claims wait for the login user: getWorkflowActions(true, true, true) of each has a step, but that takes
     * some queries a claim. The people chosen at 申請 are read for all of them at once here, and only a claim with a step
     * that has a condition of its own, or that several people approve, is asked so. (The view 未処理の申請 of Exment is made
     * of would do in one query too, but it joins every step of every claim there is.)
     *
     * @param Collection<int, CustomValue> $claims with their workflow_value
     * @return array<int, int> their ids
     */
    protected static function toDo(Collection $claims): array
    {
        $waiting = $claims->filter(fn ($claim) => Claims::status($claim)['kind'] === 'waiting');
        Models::make($waiting->pluck('workflow_value')->all())->load('workflow_value_authorities');
        return $waiting->filter(function ($claim) {
            $actions = $claim->getWorkflowActions(false, true);
            return $actions->every(fn ($action) => static::isPlain($action))
                ? Claims::waitingFor($claim, $actions)->contains(fn ($action) => static::isAsked($action, $claim))
                : Claims::waitingFor($claim, $claim->getWorkflowActions(true, true, true))->isNotEmpty();
        })->pluck('id')->all();
    }

    /** The login user is one of the people of a step: WorkflowAction::hasAuthority(), which reads the claim again each time. */
    protected static function isAsked(WorkflowAction $action, CustomValue $claim): bool
    {
        $people = $action->getOption('work_target_type') == WorkflowWorkTargetType::ACTION_SELECT
            ? $claim->workflow_value->getWorkflowValueAutorities() : $action->workflow_authorities_cache;
        return collect($people)->contains(function ($authority) use ($claim) {
            $item = ConditionItemBase::getDetailItemByAuthority($claim->custom_table, $authority);
            return !is_nullorempty($item) && $item->hasAuthority($authority, $claim, \Exment::user()->base_user);
        });
    }

    /** A step whoever is asked can run: no 実行条件, and the first of them ends it. */
    protected static function isPlain(WorkflowAction $action): bool
    {
        return $action->flow_next_type == WorkflowNextType::SOME && intval($action->getOption('flow_next_count', 1)) === 1
            && collect($action->workflow_condition_headers_cache)->contains(fn ($header) => count($header->workflow_conditions) === 0
                && $header->condition_join !== 'or' && !boolval($header->condition_reverse));
    }

    /**
     * The claims of the login user for a month that are not applied yet: where a receipt can go (領収書を撮る・読み取る).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function open(string $month): array
    {
        return static::rows(static::claims(true)->with('workflow_value')->whereRaw(static::month() . ' = ?', [$month])->orderByDesc(static::c('id'))->get()
            ->filter(fn ($claim) => in_array(Claims::status($claim)['kind'], ['draft', 'back'], true))->values());
    }

    // ---- 合計 ---------------------------------------------------------------------------

    /** @return array<int, string> the months that have a claim, the newest first */
    public static function months(): array
    {
        return static::claims()->toBase()->selectRaw(static::month() . ' as m')->distinct()->pluck('m')
            ->filter()->map(fn ($month) => strval($month))->sortDesc()->values()->all();
    }

    /**
     * 科目ごとの金額 of a month.
     *
     * @return array{month: string, count: int, total: float, accounts: object, names: object} accounts: number of the item (0: none)
     *     => amount. names: as in number()
     */
    public static function ofMonth(string $month, bool $mine = false): array
    {
        $claims = fn () => static::claims($mine)->toBase()->whereRaw(static::month() . ' = ?', [$month]);
        $sum = $claims()->selectRaw('count(*) as n, sum(' . BoardQuery::number(Claims::claims(), 'total') . ') as s')->first();
        $accounts = $names = [];
        foreach ($claims()->joinSub(static::lines(), 'epl', 'epl.claim_id', '=', static::c('id'))
            ->select('epl.item')->selectRaw('sum(epl.amount) as s')->groupBy('epl.item')->get() as $row) {
            $no = static::number($row->item, $names);
            $accounts[$no] = ($accounts[$no] ?? 0) + floatval($row->s);
        }
        return ['month' => $month, 'count' => intval($sum->n ?? 0), 'total' => floatval($sum->s ?? 0), 'accounts' => (object)$accounts, 'names' => (object)$names];
    }

    /**
     * The number of an item; one that was taken away since keeps its own. When another item has that number now, the two are not
     * counted as one: the one that was taken away goes by its id, below 0.
     *
     * @param mixed $id of its record
     * @param array<int, string> $names gets the name of such an item (with its number, for the one below 0)
     */
    protected static function number($id, array &$names): int
    {
        $no = Items::noOf($id);
        $gone = is_null($no) ? Items::gone($id) : null;
        if (is_null($gone)) {
            return $no ?? 0;
        }
        if (!isset(Items::all()[$gone['no']])) {
            $names[$gone['no']] = $gone['name'];
            return $gone['no'];
        }
        $names[-intval($gone['id'])] = $gone['no'] . ' ' . $gone['name'] . Pack::trans('js.paren', ['text' => Pack::trans('js.deleted')]);
        return -intval($gone['id']);
    }

    // ---- 集計 ---------------------------------------------------------------------------

    /** @return array<int, string> the newest first */
    public static function years(): array
    {
        return array_values(array_unique(array_map(fn ($month) => substr($month, 0, 4), static::months())));
    }

    /**
     * The claims and the amounts of a year by month and by state (the screen chooses the states), by 部署 and by item.
     *
     * @return array{year: string, claims: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>, departments: object, names: object}
     *     departments: the names of 部署 by their id, which is what the claims have. names: as in number()
     */
    public static function ofYear(string $year): array
    {
        $month = static::month();
        $claims = fn () => static::claims()->toBase()->leftJoinSub(static::states(), 'epw', 'epw.claim_id', '=', static::c('id'))->whereRaw("$month LIKE ?", [$year . '-%'])
            ->selectRaw("$month as m")->addSelect('epw.status')->groupByRaw($month)->groupBy('epw.status');
        $department = static::text(Claims::claims(), 'department');
        $sums = $claims()->selectRaw("$department as department, count(*) as n, sum(" . BoardQuery::number(Claims::claims(), 'total') . ') as s')->groupByRaw($department)->get();
        $names = [];
        $items = $claims()->joinSub(static::lines(), 'epl', 'epl.claim_id', '=', static::c('id'))->addSelect('epl.item')->selectRaw('sum(epl.amount) as s')->groupBy('epl.item')->get()
            ->map(function ($row) use (&$names) {
                return ['month' => $row->m, 'kind' => Claims::kindOf($row->status), 'no' => static::number($row->item, $names), 'amount' => floatval($row->s)];
            })->all();
        return [
            'year' => $year,
            'claims' => $sums->map(fn ($row) => ['month' => $row->m, 'kind' => Claims::kindOf($row->status), 'department' => intval($row->department),
                'count' => intval($row->n), 'total' => floatval($row->s)])->all(),
            'items' => $items,
            'departments' => (object)Claims::organizationNames($sums->pluck('department')->map(fn ($id) => intval($id))->all()),
            'names' => (object)$names,
        ];
    }

    // ---- 前月から複写 ----------------------------------------------------------------------

    /**
     * The claims of a person that have lines, the newest month first. The lines of the chosen one are read apart.
     *
     * @return array<int, array{id: int, title: string, month: string, status: string, lines: int, total: float}>
     */
    public static function sources(int $userId, ?int $exceptId = null): array
    {
        $month = static::month();
        $claims = static::claims()->toBase()->where(static::c('created_user_id'), $userId)->when($exceptId, fn ($query) => $query->where(static::c('id'), '<>', $exceptId))
            ->leftJoinSub(static::states(), 'epw', 'epw.claim_id', '=', static::c('id'))->select([static::c('id'), 'epw.status'])
            ->selectRaw(static::text(Claims::claims(), 'title') . " as title, $month as m")
            ->orderByRaw("$month DESC")->orderByDesc(static::c('id'))->get();
        $lines = static::linesByClaim($claims->pluck('id')->all())->get()->keyBy('claim_id');
        return $claims->filter(fn ($row) => $lines->has($row->id))
            ->map(fn ($row) => ['id' => intval($row->id), 'title' => strval($row->title), 'month' => strval($row->m), 'status' => Claims::statusName($row->status),
                'lines' => intval($lines[$row->id]->n), 'total' => floatval($lines[$row->id]->s)])->values()->all();
    }

    /** @return array<int, string> the names of the claims of a person that begin so */
    public static function titles($userId, string $begin): array
    {
        $title = static::text(Claims::claims(), 'title');
        return static::claims()->toBase()->where(static::c('created_user_id'), $userId)->whereRaw("$title LIKE ?", [$begin . '%'])
            ->selectRaw("$title as t")->pluck('t')->map(fn ($text) => strval($text))->all();
    }
}
