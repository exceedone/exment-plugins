<?php

namespace App\Plugins\ExmentSns;

use Exceedone\Exment\Enums\PluginEventTrigger;
use Exceedone\Exment\Services\Plugin\PluginEventBase;
use Illuminate\Support\Facades\Log;

/**
 * A friend saved by a person (Exment's data screen, its import, its API): a tag added starts the
 * scenarios of that tag; an opt-out turned on, or a friend marked blocked, stops the scenarios.
 *
 * A friend or a broadcast saved by a person also gets the provider of its account (the column
 * "provider", copied so that a list of one SNS needs no join).
 *
 * The plugin's own saves (the webhook, the steps) say so (DbStore::$saving) and are skipped here:
 * they start the scenarios themselves. Target tables: the setup puts sns_friend and sns_broadcast
 * in the plugin row's options.target_tables.
 */
class PluginEvent extends PluginEventBase
{
    /** @var array<int, array{tags: int[], opted_out: bool, state: string}> before the save, by model object */
    protected static $before = [];

    public function execute()
    {
        $model = $this->custom_value;
        $table = isset($model) && isset($model->custom_table) ? strval($model->custom_table->table_name) : '';
        if (DbStore::$saving || !in_array($table, [Sns::T_FRIEND, Sns::T_BROADCAST], true)) {
            return true;
        }
        if (!Sns::coreReady() || !Feature::on(Feature::APP)) {
            return true;
        }
        $event = optional($this->pluginOptions)->event_type;
        try {
            if ($event === PluginEventTrigger::SAVING) {
                static::copyProvider($model);
            }
            if ($table !== Sns::T_FRIEND) {
                return true;
            }
            if ($event === PluginEventTrigger::SAVING) {
                // the value before this save (on Exment 8.0 also the typed columns of a table without the JSON copy)
                $original = $model->exists ? Sns::loadedValue($model) : [];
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
            Log::error('ExmentSns: ' . $table . ' ' . $model->id . ' on a save: ' . get_class($e) . ': ' . $e->getMessage());
        }

        return true;
    }

    /** The provider of the account on the friend or the broadcast (before it is saved). */
    protected static function copyProvider($model): void
    {
        $store = Sns::context()->store;
        $accountId = intval(array_get((array) $model->value, 'account'));
        if (!$store instanceof DbStore || $accountId <= 0) {
            return;
        }
        $provider = $store->providerOf($accountId);
        if (strval(array_get((array) $model->value, 'provider')) !== $provider) {
            $model->setValue('provider', $provider);
        }
    }

    /**
     * @param array{tags: int[], opted_out: bool, state: string} $before
     */
    protected static function afterSave($model, array $before): void
    {
        $ctx = Sns::context();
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
