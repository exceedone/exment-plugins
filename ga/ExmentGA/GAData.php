<?php

namespace App\Plugins\ExmentGA;

/**
 * The home of general affairs, read through Exment's scope of the data as the person: each part
 * only when its table is there and the person may see it.
 */
class GAData
{
    const LIMIT = 500;

    /** Days before a date that count as soon. */
    const CONTRACT_DAYS = 90;
    const INSPECTION_DAYS = 30;
    const MAINTENANCE_DAYS = 30;

    /**
     * @return array<string, mixed>
     */
    public static function home(): array
    {
        $today = GA::today();
        $sections = [];
        // contracts and documents: the end date (not ended ones)
        $sections['contracts'] = static::section(GA::T_CONTRACT, 'end_date', ['title', 'counterparty'], static::CONTRACT_DAYS, $today, function ($v) {
            return strval($v['status'] ?? '') !== 'ended';
        });
        $sections['inspections'] = static::section(GA::T_INSPECTION, 'next_date', ['title', 'target'], static::INSPECTION_DAYS, $today);
        $sections['maintenance'] = static::section(GA::T_ASSET, GA::ASSET_MAINTENANCE, ['asset_name', 'asset_no'], static::MAINTENANCE_DAYS, $today, function ($v) {
            return strval($v['status'] ?? '') !== 'disposed';
        });

        $links = [];
        foreach ([GA::T_CONTRACT => 'fa-file-text-o', GA::T_INSPECTION => 'fa-wrench', GA::T_ASSET => 'fa-archive'] as $name => $icon) {
            $table = GA::table($name);
            if (isset($table) && $table->hasPermission()) {
                $links[] = ['label' => strval($table->table_view_name), 'url' => admin_url('data/' . $name), 'icon' => $icon];
            }
        }
        $apps = [];
        $known = [
            ['ExmentAssets', 'exment_assets', 'fa-archive', GA::trans('apps.assets')],
            ['ExmentSupportDesk', 'exment_support_desk', 'fa-life-ring', GA::trans('apps.support_desk')],
            ['ExmentGroupware', 'exment_groupware', 'fa-briefcase', GA::trans('apps.groupware')],
        ];
        foreach ($known as [$plugin, $uri, $icon, $label]) {
            if (GA::pluginActive($plugin)) {
                $apps[] = ['label' => $label, 'url' => admin_url('plugins/' . $uri), 'icon' => $icon];
            }
        }

        return ['sections' => $sections, 'links' => $links, 'apps' => $apps, 'pack' => GA::table(GA::T_CONTRACT) !== null, 'today' => $today];
    }

    /**
     * The rows of a table whose date is late or soon, or null when the table or the column is not
     * there or the person may not see the table.
     *
     * @param string[] $labels the column of the name, and of a second line
     * @return array<string, mixed>|null
     */
    protected static function section(string $tableName, string $dateColumn, array $labels, int $days, string $today, ?callable $keep = null): ?array
    {
        $table = GA::table($tableName);
        $date = GA::column($tableName, $dateColumn);
        if (!isset($table, $date) || !$table->hasPermission()) {
            return null;
        }
        $until = date('Y-m-d', strtotime($today . ' +' . $days . ' days'));
        $rows = [];
        foreach ($table->getValueModel()->query()->whereNotNull($date->getQueryKey())->where($date->getQueryKey(), '<=', $until)->limit(static::LIMIT)->get() as $row) {
            $v = (array) $row->value;
            if (isset($keep) && !$keep($v)) {
                continue;
            }
            $rows[] = ['id' => intval($row->id), 'name' => strval($v[$labels[0]] ?? ''), 'sub' => strval($v[$labels[1]] ?? ''), 'date' => $v[$dateColumn] ?? null, 'url' => strval($row->getUrl())];
        }
        $due = Deadlines::due($rows, $today, $days);

        return ['label' => strval($table->table_view_name), 'days' => $days, 'rows' => $due, 'late' => count(array_filter($due, function ($r) {
            return $r['state'] === 'late';
        })), 'list_url' => admin_url('data/' . $tableName)];
    }
}
