<?php

namespace App\Plugins\ExmentHR;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomForm;
use Exceedone\Exment\Model\CustomFormBlock;
use Exceedone\Exment\Model\CustomFormColumn;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;

/**
 * The manager of an employee: a user column "manager" of the staff list of the HR pack, which
 * the pack does not have. An administrator adds it once from the home of the app; it is made only
 * when the table has no column of that name (a column that is there, made by the site, is used as
 * it is and never changed), and put at the end of the default form. Only HR can edit the staff
 * list (the pack gives the staff no edit permission), so nobody makes themselves a manager.
 */
class Manager
{
    const COLUMN = 'manager';

    public static function columnThere(): bool
    {
        return HR::table(HR::T_EMPLOYEE) !== null && CustomColumn::getEloquent(static::COLUMN, HR::table(HR::T_EMPLOYEE)) !== null;
    }

    /**
     * Add the column (an administrator only).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function ensure(): array
    {
        $user = \Exment::user();
        if (!isset($user) || !$user->isAdministrator()) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $table = HR::table(HR::T_EMPLOYEE);
        if (!isset($table)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (static::columnThere()) {
            return ['ok' => true];
        }
        try {
            (new TemplateImporter())->import(['custom_tables' => [[
                'table_name' => HR::T_EMPLOYEE,
                'custom_columns' => [[
                    'column_name' => static::COLUMN,
                    'column_view_name' => HR::trans('manager.column'),
                    'column_type' => 'user',
                    'description' => HR::trans('manager.column_help'),
                    'system_flg' => '0',
                    'order' => '50',
                    'options' => ['index_enabled' => '1'],
                ]],
            ]]], false, true);
            System::clearCache();
            static::addToForm();
        } catch (\Throwable $e) {
            \Log::error('ExmentHR could not add the manager: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'setup'];
        }

        return static::columnThere() ? ['ok' => true] : ['ok' => false, 'error' => 'setup'];
    }

    /** The column at the end of the block of the table in its default form (or its first one). */
    protected static function addToForm(): void
    {
        $table = HR::table(HR::T_EMPLOYEE);
        $column = isset($table) ? CustomColumn::query()->where('custom_table_id', $table->id)->where('column_name', static::COLUMN)->first() : null;
        if (!isset($table, $column)) {
            return;
        }
        $form = CustomForm::query()->where('custom_table_id', $table->id)->orderByDesc('default_flg')->orderBy('id')->first();
        $block = isset($form) ? CustomFormBlock::query()->where('custom_form_id', $form->id)->where('form_block_target_table_id', $table->id)->orderBy('id')->first() : null;
        if (!isset($block) || CustomFormColumn::query()->where('custom_form_block_id', $block->id)
            ->where('form_column_type', '0')->where('form_column_target_id', $column->id)->exists()) {
            return;
        }
        $maxOrder = CustomFormColumn::query()->where('custom_form_block_id', $block->id)->max('order');
        $last = isset($maxOrder) ? CustomFormColumn::query()->where('custom_form_block_id', $block->id)->where('order', $maxOrder)->orderByDesc('id')->first() : null;
        $formColumn = new CustomFormColumn();
        $formColumn->custom_form_block_id = $block->id;
        $formColumn->form_column_type = '0';
        $formColumn->form_column_target_id = $column->id;
        $formColumn->row_no = isset($last) ? $last->row_no : 1;
        $formColumn->column_no = isset($last) ? $last->column_no : 1;
        $formColumn->width = isset($last) ? $last->width : 2;
        $formColumn->order = isset($last) ? intval($last->order) + 1 : 1;
        $formColumn->save();
        System::clearCache();
    }
}
