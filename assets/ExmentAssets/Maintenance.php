<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomForm;
use Exceedone\Exment\Model\CustomFormBlock;
use Exceedone\Exment\Model\CustomFormColumn;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;

/**
 * The maintenance date of the assets: a date column "maintenance_date" of the assets of the
 * asset pack, which the pack does not have. An administrator adds it once from the home of the
 * app; it is made only when the table has no column of that name (a column that is there, made
 * by the site, is used as it is and never changed), and put at the end of the default form.
 */
class Maintenance
{
    const COLUMN = 'maintenance_date';
    const LOCALES = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    public static function columnThere(): bool
    {
        return Assets::column(Assets::T_ITEM, static::COLUMN) !== null;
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
        $table = Assets::table(Assets::T_ITEM);
        if (!isset($table)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if (static::columnThere()) {
            return ['ok' => true];
        }
        try {
            (new TemplateImporter())->import(['custom_tables' => [[
                'table_name' => Assets::T_ITEM,
                'custom_columns' => [static::definition(\Exceedone\Exment\Services\UserLocale::siteDefault())],
            ]]], false, true);
            System::clearCache();
            static::addToForm();
        } catch (\Throwable $e) {
            \Log::error('ExmentAssets could not add the maintenance date: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'setup'];
        }

        return static::columnThere() ? ['ok' => true] : ['ok' => false, 'error' => 'setup'];
    }

    /**
     * The column as a template: its name in the language of the site, which an administrator may change, and beside it the
     * names in the other languages (never the one of the site), so each user reads it in their own.
     *
     * @param string $site the language of the site, not the one of the user who presses the button
     * @return array<string, mixed>
     */
    public static function definition(string $site): array
    {
        $site = in_array($site, static::LOCALES, true) ? $site : 'en';
        $options = ['index_enabled' => '1'];
        foreach (array_diff(static::LOCALES, [$site]) as $locale) {
            $options['name_locale_' . $locale] = Assets::trans('maintenance.column', [], $locale);
        }

        return [
            'column_name' => static::COLUMN,
            'column_view_name' => Assets::trans('maintenance.column', [], $site),
            'column_type' => 'date',
            'description' => Assets::trans('maintenance.column_help', [], $site),
            'system_flg' => '0',
            'order' => '50',
            'options' => $options,
        ];
    }

    /** The column at the end of the block of the table in its default form (or its first one). */
    protected static function addToForm(): void
    {
        $table = Assets::table(Assets::T_ITEM);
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
