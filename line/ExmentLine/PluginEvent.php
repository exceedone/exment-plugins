<?php

namespace App\Plugins\ExmentLine;

use Exceedone\Exment\Enums\PluginEventTrigger;
use Exceedone\Exment\Services\Plugin\PluginEventBase;
use Illuminate\Support\Facades\Log;

/**
 * A friend saved by a person (Exment's data screen, its import, its API): a tag added starts the
 * scenarios of that tag; an opt-out turned on, or a friend marked blocked, stops the scenarios.
 *
 * The plugin's own saves (the webhook, the steps) say so (DbStore::$saving) and are skipped here:
 * they start the scenarios themselves. Target table: the setup puts line_friend in the plugin
 * row's options.target_tables.
 */
class PluginEvent extends PluginEventBase
{
    /** @var array<int, array{tags: int[], opted_out: bool, state: string}> before the save, by model object */
    protected static $before = [];

    public function execute()
    {
        $model = $this->custom_value;
        if (DbStore::$saving || !isset($model) || !isset($model->custom_table) || $model->custom_table->table_name !== Line::T_FRIEND) {
            return true;
        }
        if (!Line::coreReady() || !Feature::on(Feature::APP)) {
            return true;
        }
        $event = optional($this->pluginOptions)->event_type;
        try {
            if ($event === PluginEventTrigger::SAVING) {
                $original = $model->getOriginal('value');
                $original = is_string($original) ? (array) json_decode($original, true) : (array) $original;
                static::$before[spl_object_id($model)] = [
                    'tags' => $model->exists ? array_map('intval', (array) ($original['tags'] ?? [])) : [],
                    'opted_out' => $model->exists && !empty($original['opted_out']),
                    'state' => $model->exists ? strval($original['state'] ?? 'friend') : 'friend',
                ];
            } elseif ($event === PluginEventTrigger::SAVED) {
                $key = spl_object_id($model);
                $before = static::$before[$key] ?? null;
                unset(static::$before[$key]);
                if ($before !== null) {
                    static::afterSave($model, $before);
                }
            }
        } catch (\Throwable $e) {
            // a person's save is never stopped by the plugin
            Log::error('ExmentLine: friend ' . $model->id . ' after a save: ' . get_class($e) . ': ' . $e->getMessage());
        }

        return true;
    }

    /**
     * @param array{tags: int[], opted_out: bool, state: string} $before
     */
    protected static function afterSave($model, array $before): void
    {
        $ctx = Line::context();
        $store = $ctx->store;
        if (!$store instanceof DbStore) {
            return;
        }
        $friend = $store->toFriend($model);
        if (($friend['state'] !== 'friend' && $before['state'] === 'friend') || ($friend['opted_out'] && !$before['opted_out'])) {
            Steps::stopFriend($ctx, $friend);

            return;
        }
        foreach (array_diff($friend['tags'], $before['tags']) as $tagId) {
            Steps::onTagAdded($ctx, $friend, intval($tagId));
        }
    }
}
