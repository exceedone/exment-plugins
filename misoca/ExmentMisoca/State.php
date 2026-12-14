<?php

namespace App\Plugins\ExmentMisoca;

use Exceedone\Exment\Model\Plugin;

/**
 * What the plugin keeps in the options of its row: for each connection, the contacts of Misoca
 * waiting for a person (a customer there might be the same one: "is it this customer?"), and what
 * the person chose (that customer, or a new one).
 *
 * No secret here: the secrets of a connection are kept encrypted by Exment's data sync.
 */
class State
{
    const PLUGIN_NAME = 'ExmentMisoca';
    const KEY = 'misoca_state';

    public static function plugin(): ?Plugin
    {
        $plugin = Plugin::where('plugin_name', self::PLUGIN_NAME)->first();

        return $plugin instanceof Plugin ? $plugin : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $plugin = static::plugin();
        $state = isset($plugin) ? array_get((array) $plugin->options, self::KEY, []) : [];

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $state
     */
    protected static function save(array $state): void
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return;
        }
        $options = (array) $plugin->options;
        $options[self::KEY] = $state;
        $plugin->options = $options;
        $plugin->save();
    }

    /**
     * The contacts of a connection waiting for a person: contact id => [name, candidates [[id, name]], at].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function pending(int $connectionId): array
    {
        $pending = array_get(static::all(), "pending.$connectionId", []);

        return is_array($pending) ? $pending : [];
    }

    /**
     * @param array<int, array{id: int, name: string}> $candidates
     */
    public static function addPending(int $connectionId, string $contactId, string $name, array $candidates): void
    {
        $state = static::all();
        $state['pending'][$connectionId][$contactId] = ['name' => $name, 'candidates' => $candidates, 'at' => date('Y-m-d H:i:s')];
        static::save($state);
    }

    /**
     * What a person chose for a contact: the id of a customer, "new", or null (not yet).
     */
    public static function decision(int $connectionId, string $contactId): ?string
    {
        $decision = array_get(static::all(), "decisions.$connectionId.$contactId");

        return is_scalar($decision) ? strval($decision) : null;
    }

    public static function decide(int $connectionId, string $contactId, string $decision): void
    {
        $state = static::all();
        $state['decisions'][$connectionId][$contactId] = $decision;
        unset($state['pending'][$connectionId][$contactId]);
        static::save($state);
    }

    /** The contact is written: no longer waiting. */
    public static function done(int $connectionId, string $contactId): void
    {
        $state = static::all();
        if (isset($state['pending'][$connectionId][$contactId])) {
            unset($state['pending'][$connectionId][$contactId]);
            static::save($state);
        }
    }
}
