<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A project made from a won deal of the sales pack (the first step of linking deals, projects
 * and timesheets): on the page of a deal
 * whose stage is 「受注」, 「プロジェクトを作る」 makes a project of the portal (its name, the deal in
 * its note, the person as its manager, the defaults of the columns, a code of its own) and keeps
 * the link; the deal then shows 「プロジェクトを開く」. Only with the sales pack and the portal both
 * there, for those who may read the deal and add projects, and only while the feature is on (off
 * at first). Exment 7.4 and later (the hook data_show.tools); nothing on an older Exment.
 */
class PortalDealProject
{
    const FEATURE = 'pm_deal_project';
    const FEATURES = 'Exceedone\Exment\Services\Features';
    const EXTENSIONS = 'Exceedone\Exment\Services\ScreenExtensions';
    const TABLE = 'pm_portal_deal_links';
    const DEAL_TABLE = 'sales_deal';
    const WON = 'won';

    /** @var bool */
    protected static $hooked = false;

    public static function registerFeature(): void
    {
        if (!class_exists(static::FEATURES)) {
            return;
        }
        try {
            call_user_func([static::FEATURES, 'register'], static::FEATURE, [
                'label' => PortalDefinition::featureWord('deal_project.feature'),
                'description' => PortalDefinition::featureWord('deal_project.feature_help'),
                'who' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('ExmentPM could not register the feature of the projects from deals: ' . $e->getMessage());
        }
    }

    /** The button on the page of a deal (once a process; an Exment without the hook: nothing). */
    public static function registerHooks(): void
    {
        if (static::$hooked || !class_exists(static::EXTENSIONS)) {
            return;
        }
        static::$hooked = true;
        try {
            call_user_func([static::EXTENSIONS, 'add'], 'data_show.tools', function ($tools, $table, $row) {
                try {
                    $button = static::button($table, $row);
                    if (isset($button)) {
                        $tools->append($button);
                    }
                } catch (\Throwable $e) {
                    Log::warning('ExmentPM: the button of the project of a deal: ' . $e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            Log::warning('ExmentPM could not add the button of the projects from deals: ' . $e->getMessage());
        }
    }

    /** Whether it is used here: the feature, the table of the links, the portal and the deals. */
    public static function enabled(): bool
    {
        if (!class_exists(static::FEATURES) || !PortalTables::hasTable(static::TABLE)) {
            return false;
        }
        try {
            if (!boolval(call_user_func([static::FEATURES, 'enabled'], static::FEATURE))) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return PortalSetup::isInstalled() && CustomTable::getEloquent(static::DEAL_TABLE) instanceof CustomTable && static::projectTable() instanceof CustomTable;
    }

    public static function projectTable(): ?CustomTable
    {
        $table = CustomTable::getEloquent(strval(array_get(PortalDefinition::config(), 'project_table', 'project')));

        return $table instanceof CustomTable ? $table : null;
    }

    /** The project made from a deal, or null. */
    public static function projectOf(int $dealId): ?CustomValue
    {
        if (!PortalTables::hasTable(static::TABLE)) {
            return null;
        }
        $projectId = DB::table(static::TABLE)->where('deal_id', $dealId)->value('project_id');
        $table = static::projectTable();
        if (!isset($projectId) || !$table) {
            return null;
        }
        $project = $table->getValueModel()->query()->find(intval($projectId));

        return $project instanceof CustomValue ? $project : null;
    }

    /** Whether the person may make a project of the deal. */
    public static function mayCreate(CustomValue $deal): bool
    {
        $projects = static::projectTable();

        return $projects !== null
            && $deal->enableAccess() === true
            && $projects->hasPermission(Permission::AVAILABLE_EDIT_CUSTOM_VALUE)
            && strval(array_get((array) $deal->value, 'stage')) === static::WON;
    }

    /**
     * The button of the page of a deal: 「プロジェクトを開く」 when it has a project, else
     * 「プロジェクトを作る」 for a won deal; null otherwise.
     *
     * @param mixed $table
     * @param mixed $row
     */
    public static function button($table, $row): ?string
    {
        if (!$table instanceof CustomTable || $table->table_name !== static::DEAL_TABLE || !$row instanceof CustomValue || !static::enabled()) {
            return null;
        }
        $project = static::projectOf(intval($row->id));
        if ($project && $project->enableAccess() === true) {
            $url = PortalDefinition::url(PortalDefinition::projectSegment($project));

            return '<a class="btn btn-sm btn-default" href="' . esc_html($url) . '" data-pm-deal-project="open"><i class="fa fa-folder-open"></i> '
                . esc_html(strval(PortalDefinition::trans('deal_project.open'))) . '</a>'
                . static::figuresHtml(static::figures($row, $project));
        }
        if ($project || !static::mayCreate($row)) {
            return null;
        }
        $action = PortalDefinition::url('deal-project', strval($row->id));

        return '<form method="post" action="' . esc_html($action) . '" style="display:inline" onsubmit="return confirm(this.dataset.confirm);" data-confirm="'
            . esc_html(strval(PortalDefinition::trans('deal_project.confirm'))) . '">'
            . '<input type="hidden" name="_token" value="' . esc_html(csrf_token()) . '">'
            . '<button type="submit" class="btn btn-sm btn-primary" data-pm-deal-project="create"><i class="fa fa-plus"></i> '
            . esc_html(strval(PortalDefinition::trans('deal_project.create'))) . '</button></form>';
    }

    /**
     * The figures of the project of a deal: the hours of its issues (estimated, actual), and with
     * the hourly rate of the settings, the cost (actual hours × rate) and the margin (the expected
     * amount of the deal − the cost).
     *
     * @return array{estimate: float, actual: float, amount: float|null, rate: float|null, cost: float|null, margin: float|null}
     */
    public static function figures(CustomValue $deal, CustomValue $project): array
    {
        $def = PortalDefinition::config();
        $out = ['estimate' => 0.0, 'actual' => 0.0, 'amount' => null, 'rate' => null, 'cost' => null, 'margin' => null];
        $issues = CustomTable::getEloquent(strval(array_get($def, 'issue_table', 'pm_issue')));
        if ($issues instanceof CustomTable) {
            $estimate = strval(array_get($def, 'issue.estimate', 'estimate_h'));
            $actual = strval(array_get($def, 'issue.actual', 'actual_h'));
            // every issue of the project (the person may open the project: its figures are its own)
            $rows = $issues->getValueModel()->newQueryWithoutScopes()->whereNull('deleted_at')
                ->where('parent_type', $project->custom_table->table_name)->where('parent_id', $project->id)->get();
            foreach ($rows as $row) {
                $value = (array) $row->value;
                $out['estimate'] += is_numeric($value[$estimate] ?? null) ? floatval($value[$estimate]) : 0.0;
                $out['actual'] += is_numeric($value[$actual] ?? null) ? floatval($value[$actual]) : 0.0;
            }
        }
        $amount = array_get((array) $deal->value, 'expected_amount');
        $out['amount'] = is_numeric($amount) ? floatval($amount) : null;
        $rate = IssueAutofill::option('deal_hourly_rate', '');
        if (is_numeric($rate) && floatval($rate) > 0) {
            $out['rate'] = floatval($rate);
            $out['cost'] = round($out['actual'] * $out['rate']);
            $out['margin'] = isset($out['amount']) ? $out['amount'] - $out['cost'] : null;
        }

        return $out;
    }

    /**
     * The figures beside the button: the hours, then the cost and the margin when there is a rate.
     *
     * @param array{estimate: float, actual: float, amount: float|null, rate: float|null, cost: float|null, margin: float|null} $figures
     */
    protected static function figuresHtml(array $figures): string
    {
        $hours = function (float $h): string {
            return rtrim(rtrim(number_format($h, 1), '0'), '.');
        };
        $parts = [strval(PortalDefinition::trans('deal_project.figures_hours', ['actual' => $hours($figures['actual']), 'estimate' => $hours($figures['estimate'])]))];
        if (isset($figures['cost'])) {
            $parts[] = strval(PortalDefinition::trans('deal_project.figures_cost', ['cost' => number_format($figures['cost'])]));
        }
        if (isset($figures['margin'])) {
            $parts[] = strval(PortalDefinition::trans('deal_project.figures_margin', ['margin' => number_format($figures['margin'])]));
        }

        return ' <span class="text-muted" style="margin-left:6px" data-pm-deal-figures>' . esc_html(implode(' / ', $parts)) . '</span>';
    }

    /**
     * Make the project of a deal and keep the link.
     *
     * @return array{ok: bool, project?: CustomValue, message: string}
     */
    public static function create(int $dealId): array
    {
        $dealTable = CustomTable::getEloquent(static::DEAL_TABLE);
        $projects = static::projectTable();
        if (!static::enabled() || !$dealTable || !$projects) {
            return ['ok' => false, 'message' => strval(PortalDefinition::trans('deal_project.not_used'))];
        }
        $deal = $dealTable->getValueModel()->query()->find($dealId);
        if (!$deal instanceof CustomValue || !static::mayCreate($deal)) {
            return ['ok' => false, 'message' => strval(PortalDefinition::trans('deal_project.not_allowed'))];
        }
        $made = static::projectOf($dealId);
        if ($made) {
            return ['ok' => true, 'project' => $made, 'message' => strval(PortalDefinition::trans('deal_project.already'))];
        }

        $pj = (array) array_get(PortalDefinition::config(), 'project', []);
        $values = static::defaults($projects);
        $name = trim(strval(array_get((array) $deal->value, 'deal_name'))) ?: ('#' . $deal->id);
        $values[strval(array_get($pj, 'name', 'name'))] = mb_substr($name, 0, 250);
        $values[strval(array_get($pj, 'key', 'project_code'))] = static::code($projects, strval(array_get($pj, 'key', 'project_code')), intval($deal->id));
        $me = \Exment::getUserId();
        foreach (['manager' => strval($me), 'start' => now()->toDateString(), 'note' => static::note($deal)] as $role => $value) {
            $column = strval(array_get($pj, $role, ''));
            if ($column !== '' && CustomColumn::getEloquent($column, $projects) !== null && !is_nullorempty($value)) {
                $values[$column] = $value;
            }
        }
        $members = strval(array_get($pj, 'members', ''));
        if ($members !== '' && CustomColumn::getEloquent($members, $projects) !== null && !is_nullorempty($me)) {
            $values[$members] = [strval($me)];
        }

        try {
            $project = DB::transaction(function () use ($projects, $values, $deal, $me) {
                $project = $projects->getValueModel();
                $project->setValue($values);
                $project->save();
                DB::table(static::TABLE)->insert([
                    'deal_id' => intval($deal->id), 'project_id' => intval($project->id), 'created_user_id' => $me,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                return $project;
            });
        } catch (\Throwable $e) {
            Log::warning('ExmentPM: the project of the deal ' . $dealId . ': ' . $e->getMessage());

            return ['ok' => false, 'message' => strval(PortalDefinition::trans('deal_project.failed'))];
        }

        return ['ok' => true, 'project' => $project, 'message' => strval(PortalDefinition::trans('deal_project.created'))];
    }

    /**
     * The defaults of the columns of the projects (as the add-project screen gives a project
     * made outside a form; the name, the code and the parent are asked).
     *
     * @return array<string, mixed>
     */
    protected static function defaults(CustomTable $projects): array
    {
        $pj = (array) array_get(PortalDefinition::config(), 'project', []);
        $asked = [array_get($pj, 'name'), array_get($pj, 'key'), 'parent_project'];
        $out = [];
        foreach ($projects->custom_columns as $column) {
            if (in_array($column->column_name, $asked, true)) {
                continue;
            }
            $default = array_get($column->options, 'default');
            if (!is_nullorempty($default)) {
                $out[$column->column_name] = strval($default);
            }
        }

        return $out;
    }

    /** A code no project has: DEAL<id>, then DEAL<id>_2 ... */
    protected static function code(CustomTable $projects, string $column, int $dealId): string
    {
        $base = 'DEAL' . $dealId;
        $code = $base;
        for ($i = 2; $i < 100; $i++) {
            // every project, deleted ones too (without the scopes: the permission and the trash)
            $taken = $projects->getValueModel()->newQueryWithoutScopes()
                ->where(PortalValueKey::key($projects, $column), $code)->exists();
            if (!$taken) {
                return $code;
            }
            $code = $base . '_' . $i;
        }

        return $base . '_' . substr(md5(uniqid('', true)), 0, 6);
    }

    /** The note of the project: the deal, its customer, its amount and its address. */
    protected static function note(CustomValue $deal): string
    {
        $lines = [strval(PortalDefinition::trans('deal_project.note_deal', ['name' => strval(array_get((array) $deal->value, 'deal_name'))]))];
        $customer = $deal->getValue('customer');
        if ($customer instanceof CustomValue) {
            $lines[] = strval(PortalDefinition::trans('deal_project.note_customer', ['name' => strval($customer->getLabel())]));
        }
        $amount = array_get((array) $deal->value, 'expected_amount');
        if (is_numeric($amount)) {
            $lines[] = strval(PortalDefinition::trans('deal_project.note_amount', ['amount' => number_format(floatval($amount))]));
        }
        $lines[] = admin_urls('data', static::DEAL_TABLE, $deal->id);

        return implode("\n", $lines);
    }
}
