<?php

namespace App\Plugins\ExmentExpense;

use Carbon\Carbon;
use Exceedone\Exment\Enums\ConditionTypeDetail;
use Exceedone\Exment\Enums\FileType;
use Exceedone\Exment\Enums\JoinedOrgFilterType;
use Exceedone\Exment\Enums\NotifySavedType;
use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\RoleType;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Enums\WorkflowGetAuthorityType;
use Exceedone\Exment\Enums\WorkflowTargetSystem;
use Exceedone\Exment\Enums\WorkflowWorkTargetType;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\CustomValueAuthoritable;
use Exceedone\Exment\Model\Define;
use Exceedone\Exment\Model\File as ExmentFile;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\RoleGroupPermission;
use Exceedone\Exment\Model\RoleGroupUserOrganization;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Model\Workflow;
use Exceedone\Exment\Model\WorkflowAction;
use Exceedone\Exment\Model\WorkflowStatus;
use Exceedone\Exment\Model\WorkflowValue;
use Exceedone\Exment\Services\Calc\CalcEvaluator;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The claims (経費精算) and their lines (経費明細), in the tables of the request pack of Exment. Who may
 * read or change them is decided by Exment (role groups, the lock of the workflow).
 */
class Claims
{
    public const CLAIM = 'request_expense';
    public const DETAIL = 'request_expense_detail';

    public const FILE_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];
    public const FILE_MAX = 20 * 1024 * 1024;

    /** 税率. Its names, as the ones of REASONS and NEEDS, are in resources/lang. */
    public const TAX = ['10', '8', 'exempt'];

    /** 領収書が無い理由. */
    public const REASONS = ['lost', 'not_issued', 'other'];

    /** What a line may be saved without, but not applied. 税率 is not one of them: the screens say that it is empty, no more. */
    public const NEEDS = ['use_date', 'account_no', 'amount'];

    /** What a person types in the head of a claim. */
    protected const HEAD = ['title', 'target_month', 'apply_date', 'department', 'note'];

    /** The files a line has: 領収書 and 代わりの証跡. */
    public const RECEIPT = 'receipt';
    public const EVIDENCE = 'alt_evidence';

    /** Kept for a day: the version of a claim as a screen has left it (knows). */
    protected const LEFT = 'exment_expense_left_';

    /** A year a claim can be of. A date field takes 26 for the year 0026, which Excel shows as another year. */
    protected const YEAR = 'regex:/^20/';

    /** @var array<int, array<int, int>> the lines that went to the trash in this request, by their claim (afterDelete) */
    protected static array $went = [];

    /** @var array<int, array{deleted_at: string, deleted_user_id: mixed}> the lines that stay in the trash when their claim comes back, by id */
    protected static array $removed = [];

    /** @var array<int, int> the claims whose lines were changed by another screen than the ones of the plugin, for recount() */
    protected static array $touched = [];

    /** While the plugin itself saves lines: it holds the claim and has looked at its state (checkNewLine). */
    protected static bool $saving = false;

    /**
     * The step of the workflow that is running: the claim, and what it was like when the step was asked for and looked at (checkState).
     *
     * @var array{id: int, state: string}|null
     */
    protected static ?array $step = null;

    /** While the plugin itself runs a step: it has looked at the claim with the screen of the person beside it. */
    protected static bool $running = false;

    /**
     * The names of TAX, REASONS or NEEDS, by their value.
     *
     * @param array<int, string> $values
     * @return array<string, string>
     */
    public static function names(string $group, array $values): array
    {
        $names = [];
        foreach ($values as $value) {
            $names[strval($value)] = Pack::trans($group . '.' . $value);
        }
        return $names;
    }

    public static function claims(): CustomTable
    {
        return CustomTable::getEloquent(static::CLAIM);
    }

    public static function details(): CustomTable
    {
        return CustomTable::getEloquent(static::DETAIL);
    }

    /** A claim the login user may see (404 for the others: the scope of Exment leaves them out). */
    public static function find($id): CustomValue
    {
        $claim = is_scalar($id) && ctype_digit(strval($id)) ? static::claims()->getValueModel()->query()->find(intval($id)) : null;
        abort_if(is_null($claim), 404);
        return $claim;
    }

    /**
     * The lines of a claim in their one order, the one of every screen and of the Excel: the oldest date
     * first, the same date as they were registered, the lines without a date at the end.
     */
    public static function rowsOf(CustomValue $claim): Collection
    {
        return static::sorted(static::details()->getValueModel()->query()
            ->where('parent_id', $claim->id)->where('parent_type', static::CLAIM)->get());
    }

    /** @param Collection<int, CustomValue> $rows @return Collection<int, CustomValue> */
    protected static function sorted(Collection $rows): Collection
    {
        return $rows->sortBy(fn ($row) => [static::date(array_get($row->value, 'use_date')) ?? '9999-12-31', $row->id])->values();
    }

    public static function findRow(CustomValue $claim, $id): CustomValue
    {
        $row = static::rowsOf($claim)->first(fn ($row) => intval($row->id) === intval($id));
        abort_if(is_null($row), 404);
        return $row;
    }

    /** The claims of the same person and month that the login user may see, as they were made. */
    public static function ofMonth(CustomValue $claim): Collection
    {
        return static::claims()->getValueModel()->query()->where('created_user_id', $claim->created_user_id)
            ->whereRaw('COALESCE(' . Totals::month() . ", '') = ?", [static::month($claim)])->orderBy('id')->get();
    }

    /**
     * What a person typed in a claim, as one short text: another one means that it was saved from another
     * screen meanwhile. The files are not in it (they are put on and taken off one by one).
     *
     * @param Collection<int, CustomValue>|null $rows the lines, when they are read already: what is shown and its version are one
     */
    public static function version(CustomValue $claim, ?Collection $rows = null): string
    {
        return sha1(strval(json_encode([
            static::texts($claim, static::HEAD),
            ($rows ?? static::rowsOf($claim))->map(fn ($row) => static::lineTexts($row))->all(),
        ])));
    }

    /**
     * @param array<int, string> $keys
     * @return array<int, string> values of a record, as texts
     */
    protected static function texts(CustomValue $record, array $keys): array
    {
        $value = (array)$record->value;
        return array_map(fn ($key) => is_scalar($value[$key] ?? null) ? strval($value[$key]) : '', $keys);
    }

    /** @return array{0: int, 1: array<int, string>} what a person typed in a line */
    protected static function lineTexts(CustomValue $row): array
    {
        return [intval($row->id), static::texts($row, ['use_date', 'account_item', 'account', 'project', 'content', 'payee', 'amount', 'tax_rate', 'invoice_no', 'no_receipt_reason', 'no_receipt_note'])];
    }

    /**
     * What a person has before them when they run a step: the values, the files of each line, and how often it was applied or
     * given back. 承認 means this, and nothing that came after it: a receipt that was exchanged while the claim was open.
     *
     * @param Collection<int, CustomValue>|null $rows as in version()
     * @param int|null $round the last step that took it on (rounds), when it is read already
     */
    public static function seen(CustomValue $claim, ?Collection $rows = null, ?int $round = null): string
    {
        $rows = $rows ?? static::rowsOf($claim);
        $round = $round ?? (static::rounds([$claim->id])[$claim->id] ?? 0);
        return sha1(strval(json_encode([static::version($claim, $rows), $rows->map(fn ($row) => static::texts($row, [static::RECEIPT, static::EVIDENCE]))->all(), intval($round)])));
    }

    /**
     * The last step of each claim that took it on. One approval of a step that waits for several leaves the claim where it is.
     *
     * @param array<int, int> $ids
     * @return array<int, int> claim => step, without the claims that have none
     */
    protected static function rounds(array $ids): array
    {
        return \DB::table('workflow_values')->where('morph_type', static::CLAIM)->whereIn('morph_id', $ids)->where('action_executed_flg', 0)
            ->groupBy('morph_id')->selectRaw('morph_id, MAX(id) AS last_id')->pluck('last_id', 'morph_id')->map(fn ($id) => intval($id))->all();
    }

    /** The steps of the workflow a claim has gone. */
    protected static function steps($id): \Illuminate\Database\Query\Builder
    {
        return \DB::table('workflow_values')->where('morph_type', static::CLAIM)->where('morph_id', $id);
    }

    /**
     * Whether a screen has the claim as it is now. It was drawn with this version; or this is the one its own last saving has
     * left, whose answer was lost on the way (a phone out of reach): nobody else has changed the claim since.
     *
     * @param array<string, mixed> $screen version: the one it was drawn with, screen: the key of the screen
     */
    public static function knows(CustomValue $claim, array $screen): bool
    {
        $now = static::version($claim);
        return ($screen['version'] ?? null) === $now
            || (static::isKey($screen['screen'] ?? null) && in_array($now, (array)\Cache::get(static::LEFT . $screen['screen'] . '_' . $claim->id), true));
    }

    /**
     * Keeps the version of a claim as a screen leaves it (knows), and gives it back. The same saving may be sent twice at the
     * same moment: the second one goes on as soon as this one is committed, so the version is there before. The one of the
     * last saving stays beside it until then, for this one may still be given up.
     */
    public static function left(CustomValue $claim, array $screen): string
    {
        $version = static::version($claim);
        if (static::isKey($screen['screen'] ?? null)) {
            $key = static::LEFT . $screen['screen'] . '_' . $claim->id;
            \Cache::put($key, array_merge((array)\Cache::get($key), [$version]), now()->addDay());
            \DB::afterCommit(fn () => \Cache::put($key, [$version], now()->addDay()));
        }
        return $version;
    }

    /** The key a screen gives itself, and each line it adds: 20 figures, as a suuid of Exment. */
    protected static function isKey($key): bool
    {
        return is_string($key) && preg_match('/^[0-9a-f]{20}$/D', $key) === 1;
    }

    // ---- reading ---------------------------------------------------------------------------

    /** One claim with its lines, as the screens take it. */
    public static function toArray(CustomValue $claim, ?string $baseUrl = null): array
    {
        return static::toArrays(collect([$claim]), $baseUrl)[0];
    }

    /**
     * Claims with their lines, as the screens take them. What they have in the database is read once for all of them (a month
     * edited at once has dozens).
     *
     * @param Collection<int, CustomValue> $claims
     * @return array<int, array<string, mixed>>
     */
    public static function toArrays(Collection $claims, ?string $baseUrl = null): array
    {
        $ids = $claims->pluck('id')->all();
        if (count($ids) === 0) {
            return [];
        }
        $rows = static::details()->getValueModel()->query()->whereIn('parent_id', $ids)->where('parent_type', static::CLAIM)->get()
            ->groupBy(fn ($row) => intval($row->parent_id))->map(fn ($rows) => static::sorted($rows));
        static::prefetch($rows->flatten(1));
        // several of them: the step each is at. One claim has it, or Exment reads it when it is asked for
        if (count($ids) > 1) {
            (new EloquentCollection($claims->all()))->load(['workflow_value']);
        }
        // the order of CustomValue::getWorkflowHistories()
        $steps = WorkflowValue::where('morph_type', static::CLAIM)->whereIn('morph_id', $ids)->orderBy('created_at', 'desc')->get()
            ->groupBy(fn ($step) => intval($step->morph_id));
        $rounds = static::rounds($ids);
        $departments = static::organizationNames($claims->map(fn ($claim) => intval(array_get($claim->value, 'department')))->all());
        return $claims->map(fn ($claim) => static::asArray(
            $claim,
            $rows->get(intval($claim->id)) ?? collect(),
            $steps->get(intval($claim->id)) ?? collect(),
            $rounds[$claim->id] ?? 0,
            $departments,
            $baseUrl
        ))->values()->all();
    }

    /**
     * @param Collection<int, CustomValue> $rows
     * @param Collection<int, WorkflowValue> $histories the steps of the workflow it has gone, the last one first
     * @param array<int, string> $departments the names of 部署 by their id
     * @return array<string, mixed>
     */
    protected static function asArray(CustomValue $claim, Collection $rows, Collection $histories, int $round, array $departments, ?string $baseUrl): array
    {
        $value = $claim->value;
        $steps = $claim->getWorkflowActions(true, false, true);
        return [
            'id' => $claim->id,
            'title' => strval(array_get($value, 'title')),
            'month' => static::month($claim),
            'apply_date' => static::date(array_get($value, 'apply_date')),
            'department' => strval(array_get($value, 'department')),
            'department_name' => $departments[intval(array_get($value, 'department'))] ?? '',
            'note' => strval(array_get($value, 'note')),
            'user' => static::userName($claim->created_user_id),
            'user_id' => $claim->created_user_id,
            // the sum: 合計 of the record is worked out by a saving here and by a step (refreshTotal), a line changed by the API waits for them
            'total' => floatval($rows->sum(fn ($row) => floatval(array_get($row->value, 'amount')))),
            'can_edit' => $claim->enableEdit() === true,
            'status' => static::status($claim),
            'approver' => static::approver($claim, $histories),
            'actions' => static::actions($claim, $steps),
            // they are asked to approve it, but it is their own: the screen says so
            'own_approval' => $steps->contains(fn ($action) => static::isOwnApproval($claim, $action)),
            'comment' => static::lastComment($histories),
            'version' => static::version($claim, $rows),
            'seen' => static::seen($claim, $rows, $round),
            'rows' => static::rowsToArray($claim, $rows, $baseUrl),
        ];
    }

    /**
     * The lines of a claim, as the screens take them.
     *
     * @param Collection<int, CustomValue>|null $rows when they are read already
     * @return array<int, array<string, mixed>>
     */
    public static function rowsToArray(CustomValue $claim, ?Collection $rows = null, ?string $baseUrl = null): array
    {
        $rows = $rows ?? static::rowsOf($claim);
        static::prefetch($rows);
        return $rows->map(fn ($row) => static::rowToArray($claim, $row, $baseUrl))->all();
    }

    /** The files of all these lines at once. @param Collection<int, CustomValue> $rows */
    protected static function prefetch(Collection $rows): void
    {
        ExmentFile::prefetch($rows->flatMap(fn ($row) => [array_get($row->value, static::RECEIPT), array_get($row->value, static::EVIDENCE)]));
    }

    public static function rowToArray(CustomValue $claim, CustomValue $row, ?string $baseUrl): array
    {
        $value = $row->value;
        $data = [
            'id' => $row->id,
            'use_date' => static::date(array_get($value, 'use_date')),
            'account_no' => Items::noOf(array_get($value, 'account_item')),
            'account_by' => strval(array_get($value, 'account_by')),
            'account_reason' => strval(array_get($value, 'account_reason')),
            'account' => static::oldAccount($row),
            'old_account' => static::oldAccountName($row),
            // its item is taken away: the line keeps it, and asks for another one before 申請
            'gone' => is_null($gone = Items::gone(array_get($value, 'account_item'))) ? null : array_intersect_key($gone, ['id' => 1, 'no' => 1, 'name' => 1]),
            'project' => strval(array_get($value, 'project')),
            'content' => strval(array_get($value, 'content')),
            'payee' => strval(array_get($value, 'payee')),
            'amount' => is_nullorempty(array_get($value, 'amount')) ? null : floatval(array_get($value, 'amount')),
            'tax_rate' => strval(array_get($value, 'tax_rate')),
            'invoice_no' => strval(array_get($value, 'invoice_no')),
            'source' => strval(array_get($value, 'source')) ?: 'manual',
            'no_receipt_reason' => strval(array_get($value, 'no_receipt_reason')),
            'no_receipt_note' => strval(array_get($value, 'no_receipt_note')),
            'receipt' => static::fileOf($claim, $row, static::RECEIPT, $baseUrl),
            'evidence' => static::fileOf($claim, $row, static::EVIDENCE, $baseUrl),
        ];
        return $data + ['no_receipt' => static::withoutReceipt($data)];
    }

    /**
     * 科目 of a line made before the plugin (or on the standard form), or whose item is taken away: the choice of the column
     * "account" of the pack. It stays until the line gets a number. '' for a line with a number.
     */
    protected static function oldAccount(?CustomValue $row): string
    {
        return is_null($row) || !is_null(Items::noOf(array_get($row->value, 'account_item'))) ? '' : strval(array_get($row->value, 'account'));
    }

    protected static function oldAccountName(CustomValue $row): string
    {
        $gone = Items::gone(array_get($row->value, 'account_item'));
        if (!is_null($gone)) {
            return $gone['no'] . ' ' . $gone['name'];
        }
        $account = static::oldAccount($row);
        return $account === '' ? '' : strval(static::accounts()[$account] ?? $account);
    }

    protected static function isAccount(string $account): bool
    {
        return $account !== '' && array_key_exists($account, static::accounts());
    }

    /** @return array<string, string> the choices of the column "account" of the pack */
    protected static function accounts(): array
    {
        $column = CustomColumn::getEloquent('account', static::DETAIL);
        return $column ? $column->createSelectOptions() : [];
    }

    /** @return array{name: string, type: string, url: string|null}|null */
    protected static function fileOf(CustomValue $claim, CustomValue $row, string $column, ?string $baseUrl): ?array
    {
        $path = array_get($row->value, $column);
        $file = is_nullorempty($path) ? null : ExmentFile::getData($path);
        return is_null($file) ? null : [
            'name' => strval($file->filename),
            'type' => static::FILE_TYPES[strtolower(pathinfo(strval($file->filename), PATHINFO_EXTENSION))] ?? '',
            'url' => $baseUrl === null ? null : url_join($baseUrl, 'claim', $claim->id, $column === static::RECEIPT ? 'file' : 'evidence', $row->id),
        ];
    }

    /**
     * 領収書なし: a line with neither a receipt nor an invoice number, except the fares under
     * 30,000 yen. It needs 領収書が無い理由 before the claim can be applied.
     */
    protected static function withoutReceipt(array $row): bool
    {
        // a line without its number or its amount: those are asked for first
        if (!is_null($row['receipt']) || static::isInvoiceNo($row['invoice_no']) || !$row['amount'] || (is_null($row['account_no']) && is_null($row['gone']))) {
            return false;
        }
        return !static::isFree($row);
    }

    /** No invoice needed: インボイス不要 of the item, under 30,000 yen, and none of the words that need one all the same. */
    public static function isFree(array $row): bool
    {
        $item = is_null($row['account_no']) ? Items::gone($row['gone']['id'] ?? null) : (Items::all()[$row['account_no']] ?? null);
        return ($item['no_invoice'] ?? false) && $row['amount'] < Items::FREE_UNDER
            && !\Illuminate\Support\Str::contains(Items::plain($row['content'] . ' ' . $row['payee']), Items::NEEDS_INVOICE);
    }

    /** T and 13 figures. Anything else typed there (「なし」) is not an invoice number. */
    public static function isInvoiceNo(string $text): bool
    {
        return preg_match('/^T\d{13}$/D', $text) === 1;
    }

    /** プロジェクト名等: the name the site gives that column (each company has its own: 案件名, 部署名). */
    public static function projectLabel(): string
    {
        return strval(optional(CustomColumn::getEloquent('project', static::DETAIL))->column_view_name) ?: Pack::trans('field.project');
    }

    /**
     * 件名: 「2026年11月分」, and 「2026年11月分（2）」 from the second claim of the month (a person may make
     * any number of them). A claim keeps its name as long as its month stays, and a name of another
     * form (given on the standard form) always.
     */
    protected static function title(?CustomValue $claim, Carbon $month): string
    {
        $name = $month->format('Y年n月分');
        $now = is_null($claim) ? '' : strval(array_get($claim->value, 'title'));
        if ($now !== '' && (preg_match('/^' . $name . '(（\d+）)?$/u', $now) || !preg_match('/^\d{4}年\d{1,2}月分(（\d+）)?$/u', $now))) {
            return $now;
        }
        $used = Totals::titles($claim ? $claim->created_user_id : \Exment::getUserId(), $name);
        for ($title = $name, $n = 2; in_array($title, $used, true); $n++) {
            $title = $name . '（' . $n . '）';
        }
        return $title;
    }

    public static function month(CustomValue $claim): string
    {
        // a claim made before the plugin has no 対象月: the month of its date
        $date = static::date(array_get($claim->value, 'target_month')) ?: static::date(array_get($claim->value, 'apply_date'));
        return substr(strval($date), 0, 7);
    }

    public static function date($value): ?string
    {
        if (is_nullorempty($value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function userName($id): string
    {
        return strval(getUserName($id));
    }

    public static function organization($id): ?CustomValue
    {
        return is_nullorempty($id) ? null : CustomTable::getEloquent(SystemTableName::ORGANIZATION)->getValueModel($id);
    }

    /** @return array<int, array{id: int, name: string}> the 部署 to choose from */
    public static function organizations(): array
    {
        $ids = CustomTable::getEloquent(SystemTableName::ORGANIZATION)->getValueModel()->query()->pluck('id')->all();
        $names = static::organizationNames($ids);
        return array_map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? ''], $ids);
    }

    /**
     * The names of 部署 by their id, whoever asks and the ones that are taken away too: a claim says the one it is of. Two of the same name
     * are told apart by the one above them, else by their code.
     *
     * @param array<int, int> $ids
     * @return array<int, string>
     */
    public static function organizationNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $read = fn (array $ids) => count($ids) === 0 ? collect() : CustomTable::getEloquent(SystemTableName::ORGANIZATION)->getValueModel()->query()
            ->withoutGlobalScopes()->whereIn('id', $ids)->get()->keyBy('id');
        $text = fn ($organization, string $column) => strval(array_get(optional($organization)->value, $column));
        $all = $read($ids);
        $same = $all->groupBy(fn ($organization) => $text($organization, 'organization_name'))->filter(fn ($group) => $group->count() > 1);
        $above = $read($same->flatten(1)->map(fn ($organization) => intval($text($organization, 'parent_organization')))->filter()->unique()->values()->all());
        $names = [];
        foreach ($ids as $id) {
            $name = $text($all->get($id), 'organization_name');
            $notes = $all->has($id) ? [] : ['ID ' . $id];
            if ($same->has($name)) {
                $of = fn ($organization) => $text($above->get(intval($text($organization, 'parent_organization'))), 'organization_name') ?: $text($organization, 'organization_code');
                $told = $same->get($name)->countBy($of)->get($of($all->get($id))) === 1;
                $notes[] = $told ? $of($all->get($id)) : $text($all->get($id), 'organization_code');
            }
            if (!$all->has($id) || $all->get($id)->trashed()) {
                $notes[] = Pack::trans('js.deleted');
            }
            $names[$id] = $name . (count($notes) === 0 ? '' : Pack::trans('js.paren', ['text' => implode(Pack::trans('js.and'), $notes)]));
        }
        return $names;
    }

    // ---- workflow --------------------------------------------------------------------------

    /** @return array{name: string, kind: string} kind: draft, waiting, back, done */
    public static function status(CustomValue $claim): array
    {
        return ['name' => strval($claim->workflow_status_name), 'kind' => static::kindOf($claim->workflow_status)];
    }

    /** @param WorkflowStatus|int|string|null $status a state of the workflow or its id, null: not applied yet */
    public static function kindOf($status): string
    {
        $status = $status instanceof WorkflowStatus || is_nullorempty($status) ? $status : WorkflowStatus::getEloquent($status);
        if (!($status instanceof WorkflowStatus)) {
            return 'draft';
        }
        return boolval($status->completed_flg) ? 'done' : (boolval($status->datalock_flg) ? 'waiting' : 'back');
    }

    /** @param int|string|null $id a state of the workflow, null: not applied yet */
    public static function statusName($id): string
    {
        $status = is_nullorempty($id) ? null : WorkflowStatus::getEloquent($id);
        return strval($status instanceof WorkflowStatus ? $status->status_name : optional(Workflow::getWorkflowByTable(static::claims()))->start_status_name);
    }

    /** Not applied yet, or given back: the steps of the applicant. */
    protected static function isOpen(CustomValue $claim): bool
    {
        return in_array(static::status($claim)['kind'], ['draft', 'back'], true);
    }

    /** The claim of the login user. */
    protected static function isMine(CustomValue $claim): bool
    {
        return intval($claim->created_user_id) === intval(\Exment::getUserId());
    }

    /** The kind of the state a step leads to, also while it waits for more people to run it. */
    protected static function leadsTo(CustomValue $claim, WorkflowAction $action): string
    {
        return static::kindOf(optional($action->getMatchedCondtionHeader($claim))->status_to);
    }

    /** A step the workflow gives to 作成者 by name: 取り下げ, or 承認 itself in a company of one person. */
    protected static function isForApplicant(WorkflowAction $action): bool
    {
        return $action->getOption('work_target_type') != WorkflowWorkTargetType::ACTION_SELECT
            && collect($action->workflow_authorities_cache)->contains(fn ($people) => isMatchString($people->related_type, ConditionTypeDetail::SYSTEM()->lowerKey())
                && isMatchString($people->related_id, WorkflowTargetSystem::CREATED_USER));
    }

    /** 承認: a step that takes an applied claim on. Not 差し戻し, and not what comes after the approval. */
    protected static function isApproval(CustomValue $claim, WorkflowAction $action): bool
    {
        $to = static::leadsTo($claim, $action);
        // from "back": a site that does not lock 申請中
        return ['waiting' => in_array($to, ['waiting', 'done'], true), 'back' => $to === 'done' || ($to === 'waiting' && static::isAppliedUnlocked($claim->workflow_status))]
            [static::status($claim)['kind']] ?? false;
    }

    /** 差し戻し, 取り下げ: a step to a state where the claim is open again. Not 申請 of a site that does not lock 申請中. */
    protected static function givesBack(CustomValue $claim, WorkflowAction $action): bool
    {
        $header = $action->getMatchedCondtionHeader($claim);
        if (is_null($header)) {
            return false;
        }
        $to = $header->status_to;
        return static::kindOf($to) === 'draft' || (static::kindOf($to) === 'back' && !static::isAppliedUnlocked(WorkflowStatus::getEloquent($to)));
    }

    /** 申請中 of a site that does not lock it: the state 申請 leads to. 差し戻し, which is not locked either, is another one. */
    protected static function isAppliedUnlocked(?WorkflowStatus $status): bool
    {
        return !is_null($status) && static::kindOf($status) === 'back' && collect(optional(Workflow::getWorkflowByTable(static::claims()))->workflow_actions)
            ->filter(fn ($action) => $action->status_from == Define::WORKFLOW_START_KEYNAME)
            ->contains(fn ($action) => $action->workflow_condition_headers->contains(fn ($header) => intval($header->status_to) === intval($status->id)));
    }

    /**
     * 承認 of one's own claim is not taken: somebody else approves it, though their 組織 is asked or they picked themselves. Only
     * where a step needs everybody who is asked theirs is one of them, or it could never end: the others have to approve it too.
     */
    protected static function isOwnApproval(CustomValue $claim, WorkflowAction $action): bool
    {
        if (!static::isMine($claim) || static::isForApplicant($action) || !static::isApproval($claim, $action)) {
            return false;
        }
        [, $needed] = $action->getActionNextParams($claim);
        return intval($needed) < 2 || $action->getAuthorityTargets($claim, WorkflowGetAuthorityType::CALC_NEXT_USER_COUNT)->count() > $needed;
    }

    /**
     * Of the steps of a claim the ones that wait for the login user: their own claim waits for somebody else.
     *
     * @param Collection<int, WorkflowAction> $steps
     * @return Collection<int, WorkflowAction>
     */
    public static function waitingFor(CustomValue $claim, Collection $steps): Collection
    {
        return !static::isMine($claim) ? $steps : $steps->filter(fn ($action) => static::isForApplicant($action)
            || (static::isApproval($claim, $action) && !static::isOwnApproval($claim, $action)));
    }

    /**
     * Who approved it and when, or who is asked to.
     *
     * @param Collection<int, WorkflowValue> $histories
     */
    protected static function approver(CustomValue $claim, Collection $histories): array
    {
        $kind = static::status($claim)['kind'];
        if ($kind === 'done') {
            $last = $histories->first(fn ($history) => boolval($history->latest_flg));
            if ($last) {
                return ['name' => static::userName($last->created_user_id), 'date' => optional($last->created_at)->format('Y-m-d')];
            }
        }
        if ($kind === 'waiting') {
            $names = collect($claim->workflow_work_users)->map(fn ($user) => is_string($user) ? $user : strval($user->getLabel()))->implode('、');
            return ['name' => $names, 'date' => null];
        }
        return ['name' => '', 'date' => null];
    }

    /** @param Collection<int, WorkflowValue> $histories */
    protected static function lastComment(Collection $histories): ?array
    {
        $last = $histories->first(fn ($history) => boolval($history->latest_flg));
        return $last && !is_nullorempty($last->comment)
            ? ['user' => static::userName($last->created_user_id), 'text' => strval($last->comment)] : null;
    }

    /**
     * The steps of the workflow the login user can run now.
     *
     * @param Collection<int, WorkflowAction>|null $steps what Exment lets them run, when it is asked already
     */
    public static function actions(CustomValue $claim, ?Collection $steps = null): array
    {
        return ($steps ?? $claim->getWorkflowActions(true, false, true))->reject(fn ($action) => static::isOwnApproval($claim, $action))->map(fn ($action) => [
            'id' => $action->id,
            'name' => $action->action_name,
            'comment' => $action->comment_type,
            'select_users' => $action->getNextWorkUsersRequirement($claim)['select'],
            // from the draft or after 差し戻し: the applicant's own step
            'apply' => static::isOpen($claim),
            'back' => $action->comment_type === 'required',
        ])->values()->all();
    }

    /** @return array<string, string> "user_1" => name */
    public static function approvers(): array
    {
        [$options] = CustomValueAuthoritable::getUserOrgSelectOptions(static::claims(), null, true, null, true);
        return array_diff_key($options, static::viewersOnly());
    }

    /**
     * 社労士・税理士 only look. Exment offers everybody who sees 経費精算 as the next worker, and the one who is
     * picked can approve. Members of another role group for 経費精算 (承認者 and so on) and the administrators stay.
     *
     * @return array<string, bool> the keys as in approvers()
     */
    protected static function viewersOnly(): array
    {
        $viewers = RoleGroup::where('role_group_name', Setup::VIEWERS)->value('id');
        if (is_null($viewers)) {
            return [];
        }
        $others = RoleGroupPermission::where('role_group_id', '<>', $viewers)->get()->filter(function ($row) {
            $type = strval($row->role_group_permission_type);
            return ($type === RoleType::SYSTEM || ($type === RoleType::TABLE && intval($row->role_group_target_id) === intval(static::claims()->id)))
                && count(array_intersect(toArray($row->permissions), Permission::AVAILABLE_ACCESS_CUSTOM_VALUE)) > 0;
        })->pluck('role_group_id')->all();
        $admins = array_fill_keys(array_map(fn ($id) => 'user_' . $id, toArray(System::system_admin_users())), true);
        return array_diff_key(static::membersOf([$viewers]), static::membersOf($others), $admins);
    }

    /** The users and organizations in role groups, and the users of those organizations. */
    protected static function membersOf(array $groups): array
    {
        $members = $ids = [];
        foreach (RoleGroupUserOrganization::whereIn('role_group_id', $groups)->get() as $row) {
            $type = strval($row->role_group_user_org_type);
            $members[$type . '_' . $row->role_group_target_id] = true;
            if ($type === SystemTableName::ORGANIZATION) {
                $ids[] = intval($row->role_group_target_id);
            }
        }
        if (count($ids) === 0 || !System::organization_available()) {
            return $members;
        }
        // the organizations of all the groups, and then the people of all of them: read once each
        $organizations = CustomTable::getEloquent(SystemTableName::ORGANIZATION)->getValueModel();
        $joined = JoinedOrgFilterType::getEnum(System::org_joined_type_role_group(), JoinedOrgFilterType::ONLY_JOIN);
        $all = $organizations->query()->whereIn('id', array_unique($ids))->get()
            ->flatMap(fn ($organization) => $organization->getOrganizationIdsForQuery($joined))->unique()->values()->all();
        foreach ($organizations->with('users')->whereIn('id', $all)->get() as $each) {
            foreach ($each->users as $user) {
                $members['user_' . $user->getUserId()] = true;
            }
        }
        return $members;
    }

    /**
     * The next workers, picked on any screen (PluginEvent): nobody who only looks, and when they are to approve it somebody else than the applicant.
     *
     * @param array<int, string> $picked the keys as in approvers()
     */
    public static function checkApprovers(CustomValue $claim, WorkflowAction $action, array $picked): void
    {
        $wrong = array_keys(array_intersect_key(static::viewersOnly(), array_fill_keys($picked, true)));
        if (count($wrong) > 0) {
            [$options] = CustomValueAuthoritable::getUserOrgSelectOptions(static::claims(), null, false, null, true);
            static::fail(Pack::trans('error.viewer_picked', ['names' => implode(Pack::trans('js.comma'), array_map(fn ($key) => $options[$key] ?? $key, $wrong))]));
        }
        $to = optional($action->getMatchedCondtionHeader($claim))->status_to;
        $asks = static::kindOf($to) === 'waiting' || (!is_nullorempty($to) && static::isAppliedUnlocked(WorkflowStatus::getEloquent($to)));
        if (count($picked) > 0 && $action->getNextWorkUsersRequirement($claim)['select'] && $asks
            && !collect($picked)->contains(fn ($key) => static::hasOthers($key, intval($claim->created_user_id)))) {
            static::fail(Pack::trans('error.only_applicant'));
        }
    }

    /** @param string $key as in approvers(): an organization counts by its own members, as in the workflow of Exment */
    protected static function hasOthers(string $key, int $applicant): bool
    {
        [$type, $id] = explode('_', $key);
        $users = getDBTableName(SystemTableName::USER);
        if ($type !== SystemTableName::ORGANIZATION) {
            // somebody who is there: a number of nobody would leave the claim without anyone to approve it
            return intval($id) !== $applicant && \DB::table($users)->where('id', $id)->whereNull('deleted_at')->exists();
        }
        return \DB::table(CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER) . ' as epm')->where('epm.parent_id', $id)
            ->join($users . ' as epu', 'epu.id', '=', 'epm.child_id')->whereNull('epu.deleted_at')->where('epu.id', '<>', $applicant)->exists();
    }

    /** Before a step of the workflow, whatever screen runs it (PluginEvent). */
    public static function checkApproval(CustomValue $claim, WorkflowAction $action): void
    {
        // nobody knows whose claim it is: it may be the one of whoever approves it
        if (is_nullorempty($claim->created_user_id) && static::isApproval($claim, $action)) {
            static::fail(Pack::trans('error.no_applicant'));
        }
        if (static::isOwnApproval($claim, $action)) {
            static::fail(Pack::trans('error.own_approval'));
        }
    }

    /**
     * 申請・承認・差し戻し: a step of the workflow of Exment, with the checks of its screen.
     *
     * @param string|null $seen what the person has before them (seen); null: not asked
     * @param bool $again the second try, see below
     */
    public static function runAction(CustomValue $claim, $actionId, ?string $comment, array $users, ?string $seen = null, bool $again = false): void
    {
        // another tab may be saving it: its end is waited for. The step itself runs outside, Exment sends its mails in it; what is
        // changed between here and there is found by checkState()
        [$claim, $state] = \DB::transaction(function () use ($claim, $seen) {
            $claim = static::hold($claim->id, null);
            abort_if(!is_null($seen) && $seen !== static::seen($claim), 409, Pack::trans('error.old_step'));
            return [$claim, static::state($claim)];
        });
        $find = function (CustomValue $claim) use ($actionId): WorkflowAction {
            $action = $claim->getWorkflowActions(true, false, true)->first(fn ($action) => intval($action->id) === intval($actionId));
            if (!($action instanceof WorkflowAction)) {
                static::fail(Pack::trans('error.state_changed'));
            }
            return $action;
        };
        // whether it is a step of this person comes first: the check may write 合計. And once more after it, for a workflow may go by the amount
        static::checkStep($claim, $find($claim));
        $action = $find($claim);
        static::checkApproval($claim, $action);
        $comment = trim(strval($comment));
        if ($action->comment_type === 'required' && $comment === '') {
            static::fail(Pack::trans('error.comment'));
        }
        $users = array_values(array_intersect($users, array_keys(static::approvers())));
        if ($action->getNextWorkUsersRequirement($claim)['select'] && count($users) === 0) {
            static::fail(Pack::trans('error.approver'));
        }
        static::checkApprovers($claim, $action, $users);
        static::$step = ['id' => intval($claim->id), 'state' => $state];
        static::$running = true;
        $stopped = false;
        try {
            $action->executeAction($claim, ['comment' => $comment === '' ? null : $comment, 'next_work_users' => $users]);
        } catch (\PDOException $e) {
            // two steps at the same moment, of this claim or of another one: the database lets one of them through
            if (!(new ConcurrencyErrorDetector())->causedByConcurrencyError($e)) {
                throw $e;
            }
            $stopped = true;
        } finally {
            static::$step = null;
            static::$running = false;
        }
        if ($stopped) {
            // nothing of the step is written and no mail is sent yet. Once more, with all that is asked before a step: when somebody
            // else has changed this claim it says so
            $again ? static::fail(Pack::trans('error.busy')) : static::runAction($claim, $actionId, $comment, $users, $seen, true);
        }
    }

    /** Whether the plugin itself runs a step now (and not another screen of Exment). */
    public static function isRunning(): bool
    {
        return static::$running;
    }

    /** Before a step on another screen of Exment is looked at (PluginEvent): the claim as it is now. */
    public static function expect(CustomValue $claim): void
    {
        if (!static::$running) {
            static::$step = ['id' => intval($claim->id), 'state' => static::state($claim)];
        }
    }

    /**
     * What a step is about: the head of the claim, the lines with their files, and the last step there was. Another one means that
     * another tab has saved the claim, or run a step of it.
     */
    protected static function state(CustomValue $claim): string
    {
        // the one this step goes on from. There is another one already: read again it would not be the same step any more
        $from = optional($claim->workflow_value)->id;
        $last = static::steps($claim->id)->where('latest_flg', 1)->pluck('id');
        if (is_null($from) ? $last->isNotEmpty() : !$last->contains($from)) {
            static::fail(Pack::trans('error.state_changed'));
        }
        return static::stateNow(intval($claim->id));
    }

    /** @param bool $lock what is there now, whatever this transaction has read before, and held until its end */
    protected static function stateNow(int $id, bool $lock = false): string
    {
        $locked = fn ($query) => $query->lockForUpdate();
        $claim = static::claims()->getValueModel()->query()->withoutGlobalScopes()->where('id', $id)->when($lock, $locked)->first();
        $rows = static::details()->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('parent_type', static::CLAIM)->where('parent_id', $id)->orderBy('id')->when($lock, $locked)->get();
        return sha1(strval(json_encode([
            intval(static::steps($id)->when($lock, $locked)->max('id')),
            $claim instanceof CustomValue ? static::texts($claim, static::HEAD) : null,
            $rows->map(fn ($row) => [static::lineTexts($row), static::texts($row, [static::RECEIPT, static::EVIDENCE])])->all(),
        ])));
    }

    /**
     * In the moment Exment writes a step (PluginEvent), inside its transaction: the claim is still the one that was looked at. From here to
     * the end of the transaction it is held, so a saving of another tab comes before, and is seen here, or after, and is refused.
     */
    public static function checkState(int $id): void
    {
        if (is_null(static::$step) || static::$step['id'] !== $id) {
            return;
        }
        $state = static::$step['state'];
        static::$step = null;
        static::lock(static::CLAIM, [$id]);
        if (static::stateNow($id, true) !== $state) {
            static::fail(Pack::trans('error.old_step'));
        }
    }

    /**
     * Before a step of the workflow, whatever screen runs it (PluginEvent): the applicant's own step needs a complete claim. Giving a
     * claim back needs nothing: it goes back because something is missing (a site that does not lock 申請中).
     */
    public static function checkStep(CustomValue $claim, ?WorkflowAction $action = null): void
    {
        if (static::isOpen($claim) && !($action && static::givesBack($claim, $action))) {
            static::checkBeforeApply($claim);
            static::refreshTotal($claim);
        }
    }

    /**
     * 合計 is the sum of the lines when a claim goes to its approver. The API and the standard page of a line change the line alone,
     * and 合計 can be written as any other value there. $claim gets it too: Exment looks up the next step on that one, and a
     * workflow may ask another approver from an amount on.
     */
    protected static function refreshTotal(CustomValue $claim): void
    {
        $now = static::saving(fn () => \DB::transaction(fn () => static::recalculate(static::hold($claim->id, null)->id)));
        if (strval(array_get($now->value, 'total')) !== strval(array_get($claim->value, 'total'))) {
            $claim->refresh();
        }
    }

    /**
     * What a claim needs to be applied, and not to be saved: lines with their values, a reason for each 領収書なし,
     * and no more lines than the form has (after the approval nobody could take them out again).
     */
    protected static function checkBeforeApply(CustomValue $claim): void
    {
        if (!Setup::ready()) {
            static::checkWithoutSetup($claim);
            return;
        }
        $rows = collect(static::rowsToArray($claim));
        if ($rows->isEmpty()) {
            static::fail(Pack::trans('error.no_lines'));
        }
        static::checkRowsMax($rows->count());
        $no = fn ($index) => Pack::trans('js.no', ['n' => $index + 1]);
        $empty = $rows->map(function ($row, $index) use ($no) {
            $words = array_map(fn ($key) => Pack::trans('needs.' . $key), array_filter(static::NEEDS, fn ($key) => is_null($row[$key])));
            if (!is_null($row['amount']) && floor($row['amount']) !== $row['amount']) {
                // the screens of the plugin take no such amount, the API does
                $words[] = Pack::trans('error.amount');
            }
            return count($words) === 0 ? null : $no($index) . Pack::trans('js.colon') . implode(Pack::trans('js.and'), $words);
        })->filter();
        if ($empty->isNotEmpty()) {
            static::fail(Pack::trans('error.not_applied') . $empty->implode(Pack::trans('js.gap')));
        }
        $missing = $rows->filter(fn ($row) => $row['no_receipt'] && $row['no_receipt_reason'] === '')->keys()->map($no);
        if ($missing->isNotEmpty()) {
            static::fail(Pack::trans('error.reason', ['lines' => $missing->implode(Pack::trans('js.comma'))]));
        }
    }

    /**
     * The same while a part of the setup is missing: only what the columns of the request pack say. A claim is not stopped for a value
     * nobody can enter, or one column that is deleted would stop every claim of the company.
     */
    protected static function checkWithoutSetup(CustomValue $claim): void
    {
        $rows = static::rowsOf($claim);
        if ($rows->isEmpty()) {
            static::fail(Pack::trans('error.no_lines'));
        }
        static::checkRowsMax($rows->count());
        $keys = array_filter(['use_date', 'amount'], fn ($key) => !is_null(CustomColumn::getEloquent($key, static::DETAIL)));
        $empty = $rows->map(function ($row, $index) use ($keys) {
            $words = array_map(fn ($key) => Pack::trans('needs.' . $key), array_filter($keys, fn ($key) => is_nullorempty(array_get($row->value, $key))));
            return count($words) === 0 ? null : Pack::trans('js.no', ['n' => $index + 1]) . Pack::trans('js.colon') . implode(Pack::trans('js.and'), $words);
        })->filter();
        if ($empty->isNotEmpty()) {
            static::fail(Pack::trans('error.not_applied') . $empty->implode(Pack::trans('js.gap')));
        }
    }

    /**
     * A claim with more lines than the Excel form has can be saved, but neither applied nor exported.
     *
     * @throws ValidationException
     */
    public static function checkRowsMax(int $rows): void
    {
        $max = Excel::form()['lines'];
        if ($rows > $max) {
            static::fail(Pack::trans('error.too_many_lines', ['max' => $max, 'n' => $rows, 'over' => $rows - $max]));
        }
    }

    /**
     * Before a line comes into a claim, whatever screen brings it (PluginEvent): a new line, one of another claim, or one that comes
     * back from the trash. Not into a claim that is applied or approved: its amount would be in the Excel and in the totals, and
     * nobody approved it. Nor into the claim of somebody else, by a person who only looks at it.
     * The parent is given as the table and the id are written, and in no other way.
     *
     * @param bool $restored out of the trash, where Exment shows the message as HTML
     */
    public static function checkNewLine(CustomValue $row, bool $restored = false): void
    {
        if (static::$saving || $row->custom_table->table_name !== static::DETAIL) {
            return;
        }
        $type = strval($row->parent_type);
        if ($type !== '' && optional(CustomTable::getEloquent($type))->table_name !== $type) {
            static::refuseLine('error.wrong_parent');
        }
        if (!$restored && $row->exists) {
            static::checkLine($row);
        }
        if ($type !== static::CLAIM || is_nullorempty($row->parent_id) || (!$restored && $row->exists && !$row->isDirty(['parent_id', 'parent_type']))) {
            return;
        }
        static::lock(static::CLAIM, [$row->parent_id]);
        $claim = ctype_digit(strval($row->parent_id)) ? static::claims()->getValueModel()->query()->withoutGlobalScopes()->find(intval($row->parent_id)) : null;
        if (!($claim instanceof CustomValue)) {
            // not there: whoever makes a claim next would get the line
            $restored || static::refuseLine('error.wrong_parent');
            return;
        }
        $user = \Exment::getUserId();
        // a command (an import) has no user. One's own claim: it may have been made in this very request, with its lines
        $others = !is_nullorempty($user) && intval($claim->created_user_id) !== intval($user) && !$claim->trashed() && $claim->enableEdit() !== true;
        $wrong = static::isLocked(intval($claim->id)) ? 'error.locked_claim' : ($others ? 'error.other_claim' : null);
        if (!is_null($wrong)) {
            $title = strval(array_get($claim->value, 'title'));
            static::refuseLine($wrong, ['title' => $restored ? e($title) : $title]);
        }
    }

    /**
     * Before a line that is there is changed or deleted by itself (PluginEvent), on its standard page, by the API or an import:
     * the claim is held while the line is written, so a step of another tab comes before, or finds the line changed (checkState).
     */
    public static function checkLine(CustomValue $row): void
    {
        $id = $row->getOriginal('parent_id');
        if (static::$saving || $row->custom_table->table_name !== static::DETAIL || $row->getOriginal('parent_type') !== static::CLAIM || is_nullorempty($id)) {
            return;
        }
        static::lock(static::CLAIM, [$id]);
        if (static::isLocked(intval($id))) {
            static::refuseLine('error.line_locked');
        }
    }

    /** Whether Exment locks a claim: as it is now, whatever this transaction has read before. */
    protected static function isLocked(int $id): bool
    {
        $status = is_null(Workflow::getWorkflowByTable(static::claims())) ? null : static::steps($id)->where('latest_flg', 1)->lockForUpdate()->value('workflow_status_to_id');
        return boolval(optional(is_nullorempty($status) ? null : WorkflowStatus::getEloquent($status))->datalock_flg);
    }

    /**
     * After a claim or a line went to the trash (PluginEvent). Exment deletes the lines first, one by one, and the claim after them:
     * the lines that went with it get its time, for beforeRestore() to know them.
     */
    public static function afterDelete(CustomValue $row): void
    {
        $table = $row->custom_table->table_name;
        if (!$row->trashed()) {
            // deleted for good
            if ($table === static::CLAIM) {
                unset(static::$went[intval($row->id)]);
            }
            return;
        }
        // a line taken out by a saving of the plugin has not gone with its claim
        if ($table === static::DETAIL && $row->parent_type === static::CLAIM && !static::$saving) {
            static::$went[intval($row->parent_id)][] = intval($row->id);
        }
        if ($table !== static::CLAIM) {
            return;
        }
        $id = intval($row->id);
        $went = static::$went[$id] ?? [];
        unset(static::$went[$id]);
        foreach (Trash::times(strval($row->deleted_at), static::trashed($id)->pluck('deleted_at', 'id')->map(fn ($at) => strval($at))->all(), $went) as $time => $lines) {
            foreach (array_chunk($lines, 500) as $some) {
                \DB::table(getDBTableName(static::DETAIL))->whereIn('id', $some)->update(['deleted_at' => $time]);
            }
        }
    }

    /** @return Collection<int, \stdClass> the lines of a claim that are in the trash */
    protected static function trashed(int $id): Collection
    {
        return \DB::table(getDBTableName(static::DETAIL))->where('parent_type', static::CLAIM)->where('parent_id', $id)
            ->whereNotNull('deleted_at')->get(['id', 'deleted_at', 'deleted_user_id']);
    }

    /**
     * Before a claim comes back from the trash (PluginEvent): Exment brings all its lines back, also the ones that had been taken out of it
     * before. Which these are is looked up now. They went one by one, the others in one go with the claim.
     */
    public static function beforeRestore(CustomValue $claim): void
    {
        if ($claim->custom_table->table_name !== static::CLAIM) {
            return;
        }
        $lines = static::trashed(intval($claim->id))->keyBy('id');
        static::$removed = [];
        foreach (Trash::stay(strval($claim->deleted_at), $lines->map(fn ($line) => strval($line->deleted_at))->all()) as $id) {
            static::$removed[$id] = ['deleted_at' => $lines[$id]->deleted_at, 'deleted_user_id' => $lines[$id]->deleted_user_id];
        }
    }

    /** After it: those lines stay in the trash, where each can be brought back by itself. */
    public static function afterRestore(CustomValue $claim): void
    {
        if ($claim->custom_table->table_name !== static::CLAIM) {
            return;
        }
        foreach (static::$removed as $id => $was) {
            \DB::table(getDBTableName(static::DETAIL))->where('id', $id)->where('parent_id', $claim->id)->update($was);
        }
        static::$removed = [];
    }

    /**
     * After a line was saved, deleted or brought back, whatever screen did it (PluginEvent): 合計 of its claim is to be worked out again.
     * Not for the savings of the plugin, which do so themselves. A claim (one that comes back from the trash) stands for itself.
     */
    public static function touch(CustomValue $row): void
    {
        if (static::$saving) {
            return;
        }
        $table = $row->custom_table->table_name;
        if ($table === static::CLAIM) {
            static::$touched[intval($row->id)] = intval($row->id);
        } elseif ($table === static::DETAIL) {
            // a line that moved: the claim it came from too (known only before it is written)
            foreach ([[$row->parent_type, $row->parent_id], [$row->getOriginal('parent_type'), $row->getOriginal('parent_id')]] as [$type, $id]) {
                if ($type === static::CLAIM && ctype_digit(strval($id))) {
                    static::$touched[intval($id)] = intval($id);
                }
            }
        }
    }

    /**
     * 合計 of those claims, once for each at the end of the request (an import may bring hundreds of lines of one claim). It is the
     * amount of the list, of the totals by month and of the standard screens. Nothing else of the claim changes, and nobody is told.
     * Left as it is: a claim in the trash or a locked one, and one of which the person does not see all the lines (their sum would
     * be too small). A step of the workflow works it out again in any case (refreshTotal).
     */
    public static function recount(): void
    {
        $ids = static::$touched;
        static::$touched = [];
        foreach ($ids as $id) {
            try {
                static::saving(fn () => \DB::transaction(function () use ($id) {
                    static::lock(static::CLAIM, [$id]);
                    $lines = fn () => static::details()->getValueModel()->query()->where('parent_type', static::CLAIM)->where('parent_id', $id);
                    if (is_null(static::claims()->getValueModel()->query()->find($id)) || static::isLocked($id)
                        || $lines()->count() !== $lines()->withoutGlobalScopes()->whereNull('deleted_at')->count()) {
                        return;
                    }
                    static::recalculate($id, false);
                }));
            } catch (\Throwable $e) {
                // the line itself is saved
                \Log::warning("ExmentExpense could not work out the total of the claim $id again: " . $e->getMessage());
            }
        }
    }

    /**
     * @param array<string, string> $replace
     * @return never
     * @throws ValidationException where the page of a line shows it, and the API gives it
     */
    protected static function refuseLine(string $word, array $replace = []): void
    {
        $validator = \Validator::make([], []);
        $hint = static::isRunning() || \Exment::isApiEndpoint() ? '' : Pack::lacking();
        $validator->errors()->add('value.use_date', Pack::trans($word, $replace) . $hint);
        throw new ValidationException($validator);
    }

    /**
     * @template T
     * @param \Closure(): T $do
     * @return T
     */
    protected static function saving(\Closure $do)
    {
        $before = static::$saving;
        static::$saving = true;
        try {
            return $do();
        } finally {
            static::$saving = $before;
        }
    }

    // ---- writing ---------------------------------------------------------------------------

    /**
     * Save a claim and its lines as the screen gives them (all lines: the ones left out are deleted). A draft
     * is never stopped by an empty date, number or amount: those are asked for when it is applied.
     *
     * @param CustomValue|null $claim null: a new one, see create()
     * @param array<string, mixed> $input with version and screen as in knows(). The key of a line: the one its screen gave it
     * @param array<int, int>|null $ids the ids of the lines, in the order they were given (they are read by date)
     * @param string $oldScreen the word when another screen has changed the claim meanwhile
     * @throws ValidationException
     */
    public static function save(?CustomValue $claim, array $input, ?array &$ids = null, string $oldScreen = 'error.old_screen'): CustomValue
    {
        abort_if(is_null($claim) && static::claims()->enableCreate() !== true, 403, Pack::trans('error.not_saved'));

        [$claim, $ids] = static::saving(fn () => \DB::transaction(function () use ($claim, $input, $oldScreen) {
            $claim = is_null($claim) ? null : static::hold($claim->id, 'error.not_saved', $input, $oldScreen);
            [$data, $old] = static::checked($claim, $input);
            $month = Carbon::createFromFormat('!Y-m', $data['month']);
            $title = static::title($claim, $month);
            if (is_null($claim)) {
                $claim = static::claims()->getValueModel();
                $claim->suuid = $input['screen'] ?? null; // null: Exment gives one
            }
            $claim->setValue([
                'title' => $title,
                'target_month' => $month->format('Y-m-d'),
                'apply_date' => $data['apply_date'],
                'department' => $data['department'],
                'note' => $data['note'],
            ]);
            // Exment tells of the saving (its notifications) at the end: once, with 合計 as it is then
            $claim->saved_notify(false)->save();
            $new = $claim->wasRecentlyCreated;
            $changed = $claim->wasChanged();

            $ids = [];
            foreach ($data['rows'] as $row) {
                $detail = is_null($row['id']) ? static::newLine($claim, $row['key']) : $old->get($row['id']);
                $detail->setValue(static::rowValues($row));
                $detail->save();
                $ids[] = intval($detail->id);
            }
            foreach ($old as $detail) {
                if (!in_array(intval($detail->id), $ids, true)) {
                    $detail->delete();
                }
            }
            $claim = static::recalculate($claim->id, false);
            if ($new || $changed || $claim->wasChanged()) {
                $claim->notify($new ? NotifySavedType::CREATE : NotifySavedType::UPDATE);
            }
            static::left($claim, $input);
            return [$claim, $ids];
        }));
        return $claim;
    }

    /**
     * What a screen gives, looked at before anything is written.
     *
     * @return array{0: array<string, mixed>, 1: Collection<int|string, CustomValue>} the values, and the lines as they are by id
     * @throws ValidationException
     */
    protected static function checked(?CustomValue $claim, array $input): array
    {
        $old = is_null($claim) ? collect() : static::rowsOf($claim)->keyBy('id');
        $data = static::validate($input, $old, $claim);
        foreach ($data['rows'] as $row) {
            abort_if(!is_null($row['id']) && !$old->has($row['id']), 422, Pack::trans('error.no_line'));
        }
        return [$data, $old];
    }

    /**
     * 「保存」 of a new claim. The answer may be lost on its way (a phone out of reach, 「戻る」 while it is being saved): the screen
     * does not know then that the claim is there, and saves it again. So the key of the screen becomes the suuid of the
     * claim: the same key is the same claim, and never a second one.
     *
     * @param array<int, int>|null $ids as in save()
     * @throws ValidationException
     */
    public static function create(array $input, ?array &$ids = null): CustomValue
    {
        $screen = $input['screen'] ?? null;
        abort_if(!is_null($screen) && !static::isKey($screen), 422);
        if (!is_null($screen) && !is_null(static::madeWith(static::CLAIM, $screen))) {
            return static::saveAgain($input, $ids);
        }
        $claim = \DB::transaction(function () use ($input, &$ids, $screen) {
            // one new claim of a person after the other: the first saving may still be running (and 件名 counts them)
            static::lock(SystemTableName::USER, [\Exment::getUserId()]);
            return !is_null($screen) && !is_null(static::madeWith(static::CLAIM, $screen)) ? null : static::save(null, $input, $ids);
        });
        return $claim ?? static::saveAgain($input, $ids);
    }

    /** A new claim that is there already: it gets what is on its screen now, unless another screen has changed it since. */
    protected static function saveAgain(array $input, ?array &$ids): CustomValue
    {
        $made = static::madeWith(static::CLAIM, $input['screen']);
        abort_if(intval($made->created_user_id) !== intval(\Exment::getUserId()), 403, Pack::trans('error.not_saved'));
        return static::save(static::find($made->id), ['version' => 'none'] + $input, $ids, 'error.saved_before');
    }

    /** The claim or the line a screen has made with a key, whoever may see it (the deleted ones too). */
    protected static function madeWith(string $table, string $key): ?\stdClass
    {
        return \DB::table(getDBTableName($table))->where('suuid', $key)->first(['id', 'created_user_id']);
    }

    /** A line to add. The key its screen has given it becomes its suuid: sent again, it is the same line (validate). */
    protected static function newLine(CustomValue $claim, $key): CustomValue
    {
        $row = static::details()->getValueModel();
        $row->parent_id = $claim->id;
        $row->parent_type = static::CLAIM;
        if (static::isKey($key) && is_null(static::madeWith(static::DETAIL, $key))) {
            $row->suuid = $key;
        }
        return $row;
    }

    /**
     * Records held until the end of the transaction, for the savings of two tabs to go one after the other. It is the first
     * thing a transaction does, before any reading: MySQL shows it to its end what there was at the first one, and not what
     * the other tab has saved meanwhile. The permissions Exment adds to its queries are such a reading.
     */
    protected static function lock(string $table, array $ids): void
    {
        \DB::table(getDBTableName($table))->whereIn('id', array_map('intval', array_filter($ids, 'is_scalar')))->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * The claim as it is now, held until the end of the transaction.
     *
     * @param string|null $refused the word when it cannot be changed (any more); null: not asked
     * @param array<string, mixed> $screen as in knows(); without a version it is not asked
     * @param string $oldScreen the word when the screen does not have the claim as it is
     */
    protected static function hold($id, ?string $refused, array $screen = [], string $oldScreen = 'error.old_screen'): CustomValue
    {
        static::lock(static::CLAIM, [$id]);
        $claim = static::find($id);
        if (!is_null($refused)) {
            // the word for the state only when it is the state
            abort_if($claim->enableEdit() !== true, 403, Pack::trans($claim->lockedWorkflow() ? $refused : 'error.not_yours'));
        }
        abort_if(!is_nullorempty($screen['version'] ?? null) && !static::knows($claim, $screen), 409, Pack::trans($oldScreen));
        return $claim;
    }

    /**
     * Something done to a claim while it is held.
     *
     * @template T
     * @param \Closure(CustomValue): T $do gets the claim as it is now
     * @param array<string, mixed> $screen as in hold()
     * @return T
     */
    public static function change(CustomValue $claim, string $refused, \Closure $do, array $screen = [])
    {
        return static::saving(fn () => \DB::transaction(fn () => $do(static::hold($claim->id, $refused, $screen))));
    }

    /**
     * 月の明細をまとめて編集: the claims of a month, saved once: all of them, or none.
     *
     * @param array<int, mixed> $inputs what save() takes, with the id of the claim
     * @throws ValidationException the fields as claims.0.rows.1.amount
     */
    public static function saveMonth(array $inputs): void
    {
        $inputs = array_map(fn ($input) => (array)$input, array_values($inputs));
        \DB::transaction(function () use ($inputs) {
            static::lock(static::CLAIM, array_column($inputs, 'id'));
            $errors = [];
            // all of them are looked at before the first one is saved: Exment sends its mails with the saving
            $claims = [];
            foreach ($inputs as $index => $input) {
                $claims[] = $claim = static::hold($input['id'] ?? null, 'error.not_saved', $input);
                try {
                    static::checked($claim, $input);
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $field => $messages) {
                        $errors["claims.$index.$field"] = $messages;
                    }
                }
            }
            if (count($errors) > 0) {
                throw ValidationException::withMessages($errors);
            }
            foreach ($inputs as $index => $input) {
                static::save($claims[$index], $input);
            }
        });
    }

    /** Change one line from 領収書の参照. */
    public static function saveRow(CustomValue $claim, CustomValue $row, array $input): CustomValue
    {
        return static::change($claim, 'error.not_changed', function ($claim) use ($row, $input) {
            $row = static::findRow($claim, $row->id);
            $data = static::validateRow(array_merge(static::rowToArray($claim, $row, null), $input), $row);
            $row->setValue(static::rowValues($data));
            $row->save();
            $claim = static::recalculate($claim->id);
            static::left($claim, $input);
            return $claim;
        }, $input);
    }

    /** @return array<string, mixed> the values of a line by column; $row as validateRow() gives it */
    protected static function rowValues(array $row): array
    {
        $no = $row['account_no'];
        // the column "account" of the pack follows the number, so that the standard form and 経費のページ of Exment go on
        // working. A line that never had a number keeps the 科目 it was given there
        $account = is_null($no) ? $row['account'] : Items::packAccount($no);
        return [
            'use_date' => $row['use_date'],
            'account_item' => is_null($no) ? $row['item'] : Items::all()[$no]['id'],
            'account' => $account,
            'account_by' => $row['account_by'],
            'account_reason' => $row['account_reason'],
            'project' => $row['project'],
            'content' => $row['content'],
            'payee' => $row['payee'],
            'amount' => $row['amount'],
            'tax_rate' => $row['tax_rate'],
            'invoice_no' => $row['invoice_no'],
            'source' => $row['source'],
            'no_receipt_reason' => $row['no_receipt_reason'],
            'no_receipt_note' => $row['no_receipt_note'],
        ];
    }

    /**
     * The total of the claim again, by the formula of the pack (the sum of the lines).
     *
     * @param bool $tells whether Exment sends its notifications about it
     */
    protected static function recalculate($id, bool $tells = true): CustomValue
    {
        $claim = static::claims()->getValueModel()->query()->findOrFail($id);
        CalcEvaluator::recalculate($claim);
        if ($claim->isDirty()) {
            $claim->saved_notify($tells)->save();
            $claim->saved_notify(true);
        }
        return $claim;
    }

    /**
     * @param Collection<int|string, CustomValue> $lines the lines of the claim as they are, by id
     * @param CustomValue|null $claim the claim as it is (null: a new one)
     */
    protected static function validate(array $input, Collection $lines, ?CustomValue $claim): array
    {
        // 部署: one the screen offers, or the one the claim is of (it may be deleted)
        $departments = array_merge(array_column(static::organizations(), 'id'), [array_get(optional($claim)->value, 'department')]);
        $validator = \Validator::make($input, [
            'month' => ['required', 'date_format:Y-m', static::YEAR],
            'apply_date' => ['required', 'date_format:Y-m-d', static::YEAR],
            'department' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(array_filter($departments))],
            'note' => 'nullable|string|max:2000',
            'rows' => 'array|max:500',
        ], [
            'month.date_format' => Pack::trans('error.month'),
            'month.regex' => Pack::trans('error.month'),
            'apply_date.date_format' => Pack::trans('error.apply_date'),
            'apply_date.regex' => Pack::trans('error.apply_date'),
        ], static::names('field', ['month', 'apply_date', 'department', 'note', 'rows']));
        $data = $validator->validate();

        $rows = [];
        $errors = [];
        $given = array_values($input['rows'] ?? []);
        // the lines that are saved already and whose id the screen does not know (the answer was lost): by their key
        $saved = $lines->except(array_filter(array_column($given, 'id'), 'is_scalar'))->keyBy('suuid');
        foreach ($given as $index => $row) {
            try {
                $row = (array)$row;
                if (is_nullorempty($row['id'] ?? null) && static::isKey($row['key'] ?? null)) {
                    $row['id'] = optional($saved->pull($row['key']))->id;
                }
                $id = $row['id'] ?? null;
                $rows[] = static::validateRow($row, is_scalar($id) ? $lines->get(intval($id)) : null);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $errors["rows.$index.$field"] = $messages;
                }
            }
        }
        if (count($errors) > 0) {
            throw ValidationException::withMessages($errors);
        }
        return [
            'month' => $data['month'],
            'apply_date' => $data['apply_date'],
            'department' => $data['department'] ?? null,
            'note' => $data['note'] ?? null,
            'rows' => $rows,
        ];
    }

    /** @param CustomValue|null $line the line as it is (null: a new one) */
    protected static function validateRow(array $row, ?CustomValue $line): array
    {
        $text = fn (string $key) => is_string($row[$key] ?? null) ? $row[$key] : '';
        // 科目 of a line made before the plugin, which has no number. A copy of the line brings it along
        $account = is_null($line) ? (static::isAccount($text('account')) ? $text('account') : null) : (static::oldAccount($line) ?: null);
        // an item that is taken away stays on its line until a person chooses another one: it may come back from the trash
        $gone = is_null($line) ? null : Items::gone(array_get($line->value, 'account_item'));
        // 科目番号の自動: only when it is empty, by the words of 経路・内容など and 支払先 (no AI). With such a 科目 it is a number of
        // that 科目, or none
        if (is_nullorempty($row['account_no'] ?? null) && is_null($gone)) {
            $guess = Items::guess($text('content') . ' ' . $text('payee'), $account);
            if (!is_null($guess)) {
                $row['account_no'] = $guess['no'];
                $row['account_by'] = 'word';
                $row['account_reason'] = '「' . implode('」「', $guess['words']) . '」';
            }
        }
        // the number means the item the screen shows for it. Meanwhile it may be the one of another item
        $item = is_scalar($row['account_no'] ?? null) ? Items::all()[intval($row['account_no'])] ?? null : null;
        if (!is_null($item) && is_scalar($row['item'] ?? null) && intval($row['item']) !== intval($item['id'])) {
            throw ValidationException::withMessages(['account_no' => Pack::trans('error.item_changed')]);
        }
        // 税率の自動: an empty one is the one of the item
        if (is_nullorempty($row['tax_rate'] ?? null) && is_scalar($row['account_no'] ?? null)) {
            $row['tax_rate'] = array_intersect([Items::all()[intval($row['account_no'])]['tax'] ?? ''], static::TAX)[0] ?? null;
        }
        $validator = \Validator::make($row, [
            'id' => 'nullable|integer',
            'use_date' => ['nullable', 'date_format:Y-m-d', static::YEAR],
            'account_no' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(Items::all()))],
            'account_by' => 'nullable|in:receipt,word,manual',
            'account_reason' => 'nullable|string|max:200',
            'project' => 'nullable|string|max:200',
            'content' => 'nullable|string|max:1000',
            'payee' => 'nullable|string|max:200',
            'amount' => 'nullable|integer|between:-999999999,999999999',
            'tax_rate' => ['nullable', \Illuminate\Validation\Rule::in(static::TAX)],
            'invoice_no' => 'nullable|string|max:50',
            'source' => 'nullable|in:manual,ocr,copy',
            'no_receipt_reason' => ['nullable', \Illuminate\Validation\Rule::in(static::REASONS)],
            'no_receipt_note' => 'nullable|string|max:200',
        ], [
            'use_date.date_format' => Pack::trans('error.date'),
            'use_date.regex' => Pack::trans('error.date'),
            'account_no.in' => Pack::trans('needs.account_no'),
            'amount.integer' => Pack::trans('error.amount'),
        ], array_filter((array)trans(Pack::LANG . 'field'), 'is_string'));
        $data = $validator->validate();
        $text = fn ($key) => is_nullorempty($data[$key] ?? null) ? null : trim(strval($data[$key]));
        return [
            'id' => is_nullorempty($data['id'] ?? null) ? null : intval($data['id']),
            'key' => $row['key'] ?? null,
            'use_date' => $text('use_date'),
            'account_no' => is_null($text('account_no')) ? null : intval($data['account_no']),
            'item' => $gone['id'] ?? null,
            'account' => $account,
            'account_by' => is_null($text('account_no')) ? null : ($text('account_by') ?? 'manual'),
            'account_reason' => $text('account_reason'),
            'project' => $text('project'),
            'content' => $text('content'),
            'payee' => $text('payee'),
            'amount' => is_null($text('amount')) ? null : intval($data['amount']),
            'tax_rate' => $text('tax_rate'),
            'invoice_no' => $text('invoice_no'),
            'source' => $text('source') ?? 'manual',
            'no_receipt_reason' => $text('no_receipt_reason'),
            'no_receipt_note' => $text('no_receipt_note'),
        ];
    }

    // ---- receipts --------------------------------------------------------------------------

    /** How large a file may be here, in bytes: FILE_MAX, or less where the server takes less (php.ini). */
    public static function fileMax(): int
    {
        return intval(min(static::FILE_MAX, UploadedFile::getMaxFilesize()));
    }

    /** The word for a file that is not taken: another type, or too large. */
    public static function fileError(): string
    {
        return Pack::trans('error.file_type', ['size' => strval(floor(static::fileMax() / 1024 / 1024 * 10) / 10)]);
    }

    /** The type of a receipt (its extension and its contents say the same), or null. */
    public static function fileType(?UploadedFile $file): ?string
    {
        if (is_null($file) || !$file->isValid() || $file->getSize() > static::FILE_MAX) {
            return null;
        }
        $type = static::FILE_TYPES[strtolower($file->getClientOriginalExtension())] ?? null;
        return $type !== null && $file->getMimeType() === $type ? $type : null;
    }

    /** Put a file on a line: the receipt, or 代わりの証跡 of a line without one. */
    public static function attach(CustomValue $claim, CustomValue $row, UploadedFile $upload, string $column = self::RECEIPT): void
    {
        static::change($claim, 'error.file_locked', function ($claim) use ($row, $upload, $column) {
            $row = static::findRow($claim, $row->id);
            $old = array_get($row->value, $column);
            $name = mb_substr(basename(str_replace('\\', '/', $upload->getClientOriginalName())), -150);
            $file = ExmentFile::storeAs(FileType::CUSTOM_VALUE_COLUMN, $upload, static::DETAIL, $name);
            // the old one is not taken away by Exment (it would go before the end of the transaction), but by forget()
            \Exment::setFileRequestSession($file, $column, static::details(), false);
            $row->setValue($column, path_join($file->local_dirname, $file->local_filename));
            if ($column === static::RECEIPT) {
                // there is a receipt now
                $row->setValue(['no_receipt_reason' => null, 'no_receipt_note' => null]);
            }
            $row->save();
            static::forget($row, $old);
        });
    }

    /**
     * A file the line has no more: it goes when the change is really saved. Only its own: a line copied by a copy setting of Exment has
     * the file of the line it was copied from, and that one goes on having it.
     */
    protected static function forget(CustomValue $row, $path): void
    {
        $file = is_nullorempty($path) ? null : ExmentFile::getData(strval($path));
        if (!is_null($file) && $file->parent_type === static::DETAIL && intval($file->parent_id) === intval($row->id)) {
            \DB::afterCommit(fn () => ExmentFile::deleteFileInfo($file));
        }
    }

    /**
     * Whether a file may be deleted on the standard page of this record (PluginEvent): a file of a claim or of a line goes by the
     * page of its own record only. (An import and a copy setting give a new line the file of another one.)
     *
     * @param mixed $table
     * @param mixed $id
     * @param mixed $key as Exment takes it: the uuid of the file, or its path
     * @param mixed $column
     */
    public static function mayDeleteFile($table, $id, $key, $column): bool
    {
        $table = CustomTable::getEloquent($table);
        $ours = $table && in_array($table->table_name, [static::CLAIM, static::DETAIL], true);
        if ($ours && !ctype_digit(strval($id))) {
            // no id of a record
            return false;
        }
        $record = $ours
            ? $table->getValueModel()->query()->withoutGlobalScopes()->find(intval($id)) : null;
        $column = $record && is_scalar($column) ? CustomColumn::getEloquent($column, $table) : null;
        $has = $column ? array_get($record->value, $column->column_name) : null;
        return collect([$key])->merge(is_array($has) ? $has : [$has])->filter(fn ($each) => is_string($each) && $each !== '')
            ->map(fn ($each) => ExmentFile::getData($each))->filter()
            ->every(fn ($file) => !in_array($file->parent_type, [static::CLAIM, static::DETAIL], true)
                || (optional($table)->table_name === $file->parent_type && intval($id) === intval($file->parent_id)));
    }

    /**
     * 「使う」 of カメラで撮る: the picture is kept at once, on a new line without values yet.
     *
     * @param mixed $key the key of the line, as in save(): sent again, the picture goes on the line it has made
     */
    public static function addPhoto(CustomValue $claim, UploadedFile $upload, $key = null): CustomValue
    {
        return static::change($claim, 'error.photo_locked', function ($claim) use ($upload, $key) {
            $row = static::isKey($key) ? static::rowsOf($claim)->firstWhere('suuid', $key) : null;
            if (is_null($row)) {
                $row = static::newLine($claim, $key);
                $row->setValue(['source' => 'manual']);
                $row->save();
            }
            static::attach($claim, $row, $upload);
            return $row;
        });
    }

    public static function detach(CustomValue $claim, CustomValue $row, string $column = self::RECEIPT): void
    {
        static::change($claim, 'error.file_locked', function ($claim) use ($row, $column) {
            $row = static::findRow($claim, $row->id);
            $old = array_get($row->value, $column);
            if (is_nullorempty($old)) {
                return;
            }
            $row->setValue($column, null);
            $row->save();
            static::forget($row, $old);
        });
    }

    /**
     * @return never
     * @throws ValidationException
     */
    public static function fail(string $message): void
    {
        throw ValidationException::withMessages(['message' => [$message]]);
    }
}
