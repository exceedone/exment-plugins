<?php

// Support Desk: the plugin's own notes (when the batch last ran, the last mail read) are written
// into its row without telling Exment "the plugin was updated".
//
//   php support-desk/tools/test-state-write.php
//
// Its::patchState() runs every few minutes (the batch, the mailbox). It used to save the row as
// any change of the plugin - moving its updated_at and emptying Exment's cache. Exment takes the
// time a plugin's row was written for an update of the plugin: a site that keeps its plugins
// elsewhere copied the files in again, whatever was kept by that time was dropped, and the next
// request of everybody started cold.

$fail = 0;
$check = function ($cond, $label) use (&$fail) {
    echo($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) {
        $fail++;
    }
};
$src = str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../ExmentSupportDesk/Its.php'));
$patch = substr($src, strpos($src, 'public static function patchState(array $values): void'));
$patch = substr($patch, 0, strpos($patch, "\n    }\n"));
$check(strpos($patch, 'if ($after == $before) {') !== false && strpos($patch, 'if ($after == $before) {') < strpos($patch, '$plugin->options = $options;'), 'nothing changed: nothing is written');
$check(strpos($patch, '$plugin->timestamps = false;') !== false && strpos($patch, '$plugin->timestamps = false;') < strpos($patch, 'saveQuietly()'), 'written without moving the row\'s updated_at');
$check(strpos($patch, '$plugin->timestamps = $stamps;') > strpos($patch, 'finally {'), 'and the model is as it was after, whatever happens');
$check(strpos($patch, '$plugin->saveQuietly();') !== false, 'quietly: nothing that listens to a change of a plugin is told');
$check(strpos($patch, 'static::forget()') === false && strpos($patch, 'System::clearCache()') === false, 'Exment\'s cache is not emptied for a note');
$check(strpos($patch, 'static::$plugin = false;') !== false && strpos($patch, 'static::$settings = null;') !== false, 'the plugin\'s own memory of its row is');
// the state is read from the row itself
$plugin = substr($src, strpos($src, 'public static function plugin(): ?Plugin'));
$plugin = substr($plugin, 0, strpos($plugin, "\n    }\n"));
$check(strpos($plugin, "Plugin::where('plugin_name', static::PLUGIN_NAME)->first()") !== false, 'the state is read from the row, not from Exment\'s cache');
// the settings are a change of the plugin: saved as before
$settings = substr($src, strpos($src, 'public static function saveSettings(array $values): void'));
$settings = substr($settings, 0, strpos($settings, "\n    }\n"));
$check(strpos($settings, '$plugin->save();') !== false && strpos($settings, 'static::forget();') !== false && strpos($settings, 'timestamps') === false, 'the settings are saved as a change of the plugin, as before');

echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
