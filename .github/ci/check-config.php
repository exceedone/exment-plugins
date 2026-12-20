<?php
/**
 * Check every plugin folder (a folder with Plugin.php) in this repository.
 * - config.json exists next to Plugin.php and is valid JSON
 * - plugin_name, uuid, version, plugin_type are set
 * - uuid looks like a UUID and is unique in the repository
 * - version looks like 1.2.3
 * - plugin_name is unique in the repository
 * - a plugin that creates custom tables (its code uses TemplateImporter, or "templates" is true) says
 *   "storage_column_ready": true: Exment 8.0 then gives its tables the storage of the site (typed
 *   columns), which needs every write of the plugin to go through Exment (no JSON "value" written
 *   straight into a table without its typed columns). "storage_column_ready" is a boolean when given.
 * - "storage_physical_only_ready" is a boolean when given, and true only with "storage_column_ready": true
 * Exit code 1 when something is wrong.
 */
$root = realpath(__DIR__ . '/../..');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$errors = [];
$uuids = [];
$names = [];
$count = 0;
foreach ($it as $file) {
    $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
    if (strpos($path, '/.git/') !== false || strpos($path, '/.github/') !== false || strpos($path, '/vendor/') !== false) {
        continue;
    }
    if ($file->getFilename() !== 'Plugin.php') {
        continue;
    }
    $dir = dirname($path);
    $rel = ltrim(substr($dir, strlen(str_replace(DIRECTORY_SEPARATOR, '/', $root))), '/');
    $count++;
    $configPath = $dir . '/config.json';
    if (!is_file($configPath)) {
        $errors[] = "$rel: config.json is missing";
        continue;
    }
    $config = json_decode(file_get_contents($configPath), true);
    if (!is_array($config)) {
        $errors[] = "$rel/config.json: invalid JSON (" . json_last_error_msg() . ")";
        continue;
    }
    foreach (['plugin_name', 'uuid', 'version', 'plugin_type'] as $key) {
        if (empty($config[$key]) || !is_string($config[$key])) {
            $errors[] = "$rel/config.json: \"$key\" is missing";
        }
    }
    $uuid = $config['uuid'] ?? '';
    if ($uuid !== '' && !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $uuid)) {
        $errors[] = "$rel/config.json: \"uuid\" is not a UUID ($uuid)";
    }
    if ($uuid !== '' && isset($uuids[strtolower($uuid)])) {
        $errors[] = "$rel/config.json: \"uuid\" is the same as " . $uuids[strtolower($uuid)];
    }
    $uuids[strtolower($uuid)] = $rel;
    $version = $config['version'] ?? '';
    if ($version !== '' && !preg_match('/\A\d+\.\d+\.\d+\z/', $version)) {
        $errors[] = "$rel/config.json: \"version\" must look like 1.2.3 ($version)";
    }
    $name = $config['plugin_name'] ?? '';
    if ($name !== '' && isset($names[strtolower($name)])) {
        $errors[] = "$rel/config.json: \"plugin_name\" is the same as " . $names[strtolower($name)];
    }
    $names[strtolower($name)] = $rel;
    if (array_key_exists('storage_column_ready', $config) && !is_bool($config['storage_column_ready'])) {
        $errors[] = "$rel/config.json: \"storage_column_ready\" must be true or false";
    }
    // "storage_physical_only_ready": true (Exment 8.0): the plugin reads and writes the single values only through
    // Exment, so its tables may keep no JSON copy of them (physical only); it needs "storage_column_ready"
    if (array_key_exists('storage_physical_only_ready', $config)) {
        if (!is_bool($config['storage_physical_only_ready'])) {
            $errors[] = "$rel/config.json: \"storage_physical_only_ready\" must be true or false";
        } elseif ($config['storage_physical_only_ready'] && ($config['storage_column_ready'] ?? null) !== true) {
            $errors[] = "$rel/config.json: \"storage_physical_only_ready\" needs \"storage_column_ready\": true";
        }
    }
    if (plugin_creates_tables($dir, $config) && ($config['storage_column_ready'] ?? null) !== true) {
        $errors[] = "$rel/config.json: the plugin creates tables: \"storage_column_ready\": true is missing (check that it writes its tables only through Exment, then add it)";
    }
    echo "ok: $rel ($name $version)\n";
}
/**
 * Whether a plugin creates custom tables: templates in its zip, or its code imports a template.
 */
function plugin_creates_tables(string $dir, array $config): bool
{
    if (!empty($config['templates'])) {
        return true;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
        if (substr($path, -4) !== '.php' || strpos($path, '/vendor/') !== false) {
            continue;
        }
        if (strpos((string) file_get_contents($path), 'TemplateImporter') !== false) {
            return true;
        }
    }

    return false;
}

if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo "checked $count plugin(s)\n";
