<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\PluginEventTrigger;
use Exceedone\Exment\Services\Plugin\PluginEventBase;
use Illuminate\Support\Facades\Log;

/**
 * The rules of a deal on every save, whoever saves (the pipeline, Exment's data screen, its
 * import, its REST API all go through CustomValue::save):
 *
 * - saving: a deal that becomes "won" without the date it was won gets today (so that it counts
 *   in the result of the month, Metrics)
 * - saved: a change of stage is written as a comment on the deal (「段階: 提案 → 受注」), which
 *   Exment shows on the deal and its timeline
 *
 * Target table: the plugin row's options.target_tables gets the deals from the setup (Exment
 * calls an event plugin only for the tables listed there).
 */
class PluginEvent extends PluginEventBase
{
    /** @var array<int, array{new: bool, stage: string}> the stage before the save, by model object */
    protected static $before = [];

    public function execute()
    {
        $model = $this->custom_value;
        if (!isset($model) || !isset($model->custom_table) || $model->custom_table->table_name !== Crm::T_DEAL) {
            return true;
        }
        if (!Feature::on()) {
            return true;
        }
        $event = optional($this->pluginOptions)->event_type;
        try {
            if ($event === PluginEventTrigger::SAVING) {
                // the value before this save (on Exment 8.0 also the typed columns of a table without the JSON copy)
                $original = $model->exists ? Crm::loadedValue($model) : [];
                static::$before[spl_object_id($model)] = ['new' => !$model->exists, 'stage' => $model->exists ? strval($original['stage'] ?? '') : ''];
                $values = static::onSaving((array) $model->value, $original, $model->exists, now()->format('Y-m-d'), $model->custom_table->custom_columns()->pluck('column_name')->all());
                if (count($values) > 0) {
                    $model->setValue($values);
                }
            } elseif ($event === PluginEventTrigger::SAVED) {
                static::afterSave($model);
            }
        } catch (\Throwable $e) {
            // a rule must never stop a person from saving a deal
            Log::error('ExmentCRM rules failed on deal ' . $model->id . ': ' . $e->getMessage(), ['exception' => $e]);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, mixed> $original
     * @param string[] $columns
     * @return array<string, mixed>
     */
    public static function onSaving(array $value, array $original, bool $exists, string $today, array $columns): array
    {
        return Pipeline::onSaving($value, $original, $exists, $today, $columns);
    }

    protected static function afterSave($model): void
    {
        $key = spl_object_id($model);
        if (!array_key_exists($key, static::$before)) {
            return;
        }
        $before = static::$before[$key];
        unset(static::$before[$key]);
        $stage = strval(array_get((array) $model->value, 'stage'));
        if ($before['new'] || $stage === $before['stage'] || !method_exists($model, 'addComment')) {
            return;
        }
        $text = Pipeline::changeText($before['stage'], $stage, PipelineData::labels('stage'), Crm::trans('pipeline.changed'));
        $model->addComment($text);
    }
}
