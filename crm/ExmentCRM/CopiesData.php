<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomCopy;
use Exceedone\Exment\Model\CustomCopyColumn;

/**
 * The copy settings of Copies in Exment: made by the setup, read by the page of a deal.
 */
class CopiesData
{
    /**
     * Make the settings deal → quote and deal → contract that are not there (by their suuid).
     * A setting is made only when the deal table and the table it makes have every column of it.
     *
     * @return int the settings made
     */
    public static function ensure(): int
    {
        if (!class_exists(CustomCopy::class) || !class_exists(CustomCopyColumn::class)) {
            return 0;
        }
        $deal = Crm::table(Crm::T_DEAL);
        if (!isset($deal)) {
            return 0;
        }
        $made = 0;
        foreach (Copies::definitions() as $kind => $definition) {
            $to = Crm::table($definition['to']);
            if (!isset($to) || CustomCopy::query()->where('suuid', Copies::suuid($kind))->exists()) {
                continue;
            }
            $pairs = [];
            foreach ($definition['columns'] as [[$type, $from], $toName]) {
                $fromId = $type === 'system' ? 1 : optional(CustomColumn::getEloquent($from, $deal))->id;
                $toColumn = CustomColumn::getEloquent($toName, $to);
                if (!isset($fromId, $toColumn)) {
                    continue 2;
                }
                $pairs[] = [$type === 'system' ? '1' : '0', $fromId, $toColumn->id];
            }
            \ExmentDB::transaction(function () use ($kind, $deal, $to, $pairs) {
                $copy = new CustomCopy();
                $copy->suuid = Copies::suuid($kind);
                $copy->from_custom_table_id = $deal->id;
                $copy->to_custom_table_id = $to->id;
                $copy->options = [
                    'label' => Crm::trans('copies.' . $kind),
                    'icon' => $kind === 'quote' ? 'fa-file-text-o' : 'fa-file-o',
                    'use_on_create' => '1',
                ];
                $copy->save();
                foreach ($pairs as [$fromType, $fromId, $toId]) {
                    $column = new CustomCopyColumn();
                    $column->custom_copy_id = $copy->id;
                    $column->from_column_type = $fromType;
                    $column->from_column_table_id = $deal->id;
                    $column->from_column_target_id = $fromId;
                    $column->to_column_type = '0';
                    $column->to_column_table_id = $to->id;
                    $column->to_column_target_id = $toId;
                    $column->copy_column_type = 0;
                    $column->save();
                }
            });
            $made++;
        }

        return $made;
    }

    /**
     * The address of Exment's new-record form of a kind for a deal: with the deal's values when
     * the setting is there and on for the form, else the empty form.
     */
    public static function url(string $kind, $dealId): string
    {
        $definition = Copies::definitions()[$kind] ?? null;
        if (!isset($definition)) {
            return admin_url('');
        }
        $base = admin_url('data/' . $definition['to'] . '/create');
        if (!class_exists(CustomCopy::class)) {
            return $base;
        }
        $copy = CustomCopy::query()->where('suuid', Copies::suuid($kind))->first();
        if (!isset($copy) || !boolval($copy->getOption('use_on_create'))) {
            return $base;
        }

        return $base . '?' . http_build_query(Copies::query($kind, $dealId));
    }
}
