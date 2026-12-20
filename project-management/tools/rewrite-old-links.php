<?php

/**
 * Optional: rewrite links to the old address of Exment PM that are stored in
 * the text of issues, comments and wiki pages.
 *
 * Since 1.4.0 the portal lives at {admin}/plugins/exment_pm (it was
 * {admin}/plugins/pm_portal). Exment does not redirect the old address, so a
 * link written into an issue body, a comment or a wiki page before the update
 * ends in "404 not found". This script replaces those links in the stored
 * text. Nothing needs it to run: skip it if broken old links are acceptable.
 *
 * It is a plain PHP script (PDO), it does not boot Exment. Run it on a machine
 * that can reach the database, after a database backup.
 *
 *   # 1. count only (changes nothing)
 *   DB_HOST=... DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... \
 *     php rewrite-old-links.php --base=https://example.com/admin
 *
 *   # 2. rewrite; the old values are saved to the backup file first
 *   ... php rewrite-old-links.php --base=https://example.com/admin --apply --backup=old-links-backup.json
 *
 *   # 3. undo: put the saved values back
 *   ... php rewrite-old-links.php --rollback=old-links-backup.json
 *
 * --base is the address of the Exment admin, without a slash at the end: the
 * part before "/plugins/pm_portal" (on Exment SaaS there is no "/admin").
 * Only links of this Exment are rewritten, as an absolute URL
 * ({base}/plugins/pm_portal...) or as a path that starts with its path part
 * (/admin/plugins/pm_portal...). Links to another Exment are left alone.
 *
 * Other options:
 *   --from=pm_portal --to=exment_pm   the old and the new uri (these defaults)
 *   --tables=pm_issue,pm_wiki,comment the Exment tables to look in. By default
 *                                     the issue and wiki tables named in the
 *                                     plugin's settings, and "comment"
 *   --bells                           also the text of bell notifications
 *                                     (notify_navbars.notify_body)
 * Environment: DB_HOST, DB_PORT (3306), DB_DATABASE, DB_USERNAME, DB_PASSWORD,
 * DB_SSL_CA (path of a CA file; setting it turns TLS on).
 *
 * What it touches: the "value" JSON of the rows that contain an old link, one
 * key at a time (JSON_SET), and nothing else. updated_at, the revisions (edit
 * history) and the operation log stay as they are.
 *
 * Tables on typed columns (Exment 8.0): such a table keeps each value also in a
 * typed column, which a JSON_SET alone would leave with the old text. For them
 * the script must run inside Exment:
 *
 *   php rewrite-old-links.php --exment=/path/to/exment --base=... [--apply --backup=... | --rollback=...]
 *
 * It then uses Exment's database connection (no DB_* needed), takes the storage
 * lock of each such table as every write of Exment does, and after each JSON_SET
 * writes the typed column from the JSON with Exment's own projection
 * (StorageBulkWrite::projectKey), in the same transaction. Without --exment, a
 * count still works and says which tables need it; --apply and --rollback stop.
 * Tables in JSON are written as before.
 *
 * Tables without the JSON copy (Exment 8.0, physical-only: the single-valued columns only in their typed
 * columns): their texts are read and written only with --exment. The rows are read with their typed columns
 * (ShadowFreeRows), and a text of a single-valued column is written into its typed column by Exment
 * (StorageBulkWrite::writeKey); a key that stays in the JSON is written with JSON_SET as before.
 */

const PM_UUID = '00da3e93-1a24-4f44-b993-d61367e43649';

/**
 * @param array<int, string> $argv
 * @return array<string, string|bool>
 */
function pm_links_options(array $argv): array
{
    $options = ['from' => 'pm_portal', 'to' => 'exment_pm', 'apply' => false, 'bells' => false];
    foreach (array_slice($argv, 1) as $arg) {
        if (!preg_match('/\A--([a-z]+)(?:=(.*))?\z/s', $arg, $m)) {
            fwrite(STDERR, "Unknown argument: $arg\n");
            exit(2);
        }
        $options[$m[1]] = isset($m[2]) ? $m[2] : true;
    }

    return $options;
}

/**
 * Boot the Exment at $root and use its database connection (tables on typed columns).
 */
function pm_links_boot(string $root): PDO
{
    $root = rtrim($root, '/\\');
    if (!is_file($root . '/vendor/autoload.php') || !is_file($root . '/bootstrap/app.php')) {
        fwrite(STDERR, "--exment: $root is not the folder of an Exment (vendor/autoload.php, bootstrap/app.php).\n");
        exit(2);
    }
    chdir($root);
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
    // rows as arrays, as the connection of the script gives them (Laravel sets the mode of its own statements)
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    return $pdo;
}

/**
 * Whether the values of an Exment table are kept in typed columns too (Exment 8.0: its storage is not plain
 * JSON). False on an Exment without them.
 */
function pm_links_typed(PDO $db, string $name): bool
{
    static $hasStorage = null;
    static $known = [];
    if ($hasStorage === null) {
        $hasStorage = (bool) $db->query("SHOW COLUMNS FROM custom_tables LIKE 'storage_mode'")->fetch();
    }
    if (!$hasStorage || $name === 'notify_navbars') {
        return false;
    }
    if (!isset($known[$name])) {
        $statement = $db->prepare('SELECT storage_mode, storage_state FROM custom_tables WHERE table_name = ?');
        $statement->execute([$name]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $known[$name] = is_array($row) && !($row['storage_mode'] === 'json' && $row['storage_state'] === 'json');
    }

    return $known[$name];
}

function pm_links_connect(): PDO
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_DATABASE') ?: '';
    if ($name === '') {
        fwrite(STDERR, "Set DB_HOST, DB_DATABASE, DB_USERNAME and DB_PASSWORD.\n");
        exit(2);
    }
    $attributes = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $ca = getenv('DB_SSL_CA');
    if (is_string($ca) && $ca !== '') {
        $attributes[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    }

    // utf8mb4, or Japanese text comes back (and is written) broken.
    return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", getenv('DB_USERNAME') ?: '', getenv('DB_PASSWORD') ?: '', $attributes);
}

/**
 * The pattern for a link of this Exment to the old address: the absolute URL,
 * or the bare path when it is not the tail of some other host's URL. The uri
 * must end there ("pm_portal_git_repos" is a table name, not a link).
 */
function pm_links_pattern(string $base, string $from): string
{
    $path = strval(parse_url($base, PHP_URL_PATH));
    $absolute = preg_quote($base, '~');
    $relative = '(?<![A-Za-z0-9_.:/\-])' . preg_quote($path, '~');

    return '~(' . $absolute . '|' . $relative . ')/plugins/' . preg_quote($from, '~') . '(?![A-Za-z0-9_\-])~';
}

/**
 * Whether the rows of an Exment table keep no JSON copy of their single-valued columns (Exment 8.0: storage
 * cleaning or cleaned). Read from custom_tables, so a count without --exment can say so.
 */
function pm_links_shadow_free(PDO $db, string $name): bool
{
    static $known = [];
    if (!pm_links_typed($db, $name)) {
        return false;
    }
    if (!isset($known[$name])) {
        $statement = $db->prepare('SELECT storage_mode, storage_state FROM custom_tables WHERE table_name = ?');
        $statement->execute([$name]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $known[$name] = is_array($row) && $row['storage_mode'] === 'physical' && in_array($row['storage_state'], ['cleaning', 'cleaned'], true);
    }

    return $known[$name];
}

/**
 * The rows of a table without the JSON copy, each with its whole value (the typed columns put back into the JSON
 * by Exment, in their stored form). Inside Exment only.
 *
 * @return \Generator<int, array{id: int, value: array<string, mixed>}>
 */
function pm_links_shadow_free_rows(string $name, string $physical): \Generator
{
    $custom = \Exceedone\Exment\Model\CustomTable::getEloquent($name);
    // by name: the class is not there before Exment 8.0
    $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';
    $columns = array_merge(['id'], $rows::valueColumns($custom, $physical));
    $last = 0;
    do {
        $chunk = \Illuminate\Support\Facades\DB::table($physical)->where('id', '>', $last)->orderBy('id')->limit(500)->get($columns);
        foreach ($chunk as $row) {
            $last = intval($row->id);
            yield ['id' => $last, 'value' => (array) $rows::storedValue($custom, $row)];
        }
    } while (count($chunk) === 500);
}

/**
 * The physical tables (exm__...) to look in, keyed by Exment table name.
 *
 * @param array<string, string|bool> $options
 * @return array<string, string>
 */
function pm_links_tables(PDO $db, array $options): array
{
    if (isset($options['tables']) && is_string($options['tables'])) {
        $names = array_filter(array_map('trim', explode(',', $options['tables'])));
    } else {
        $names = ['comment'];
        $statement = $db->prepare('SELECT options FROM plugins WHERE uuid = ?');
        $statement->execute([PM_UUID]);
        $row = $statement->fetch();
        $plugin = is_array($row) ? json_decode(strval($row['options']), true) : null;
        $tables = is_array($plugin) && isset($plugin['portal_setup']['tables']) ? (array) $plugin['portal_setup']['tables'] : [];
        foreach (['issue_table' => 'pm_issue', 'wiki_table' => 'pm_wiki'] as $key => $default) {
            $names[] = isset($tables[$key]) && is_string($tables[$key]) && $tables[$key] !== '' ? $tables[$key] : $default;
        }
    }

    $found = [];
    $statement = $db->prepare('SELECT suuid FROM custom_tables WHERE table_name = ?');
    foreach ($names as $name) {
        $statement->execute([$name]);
        $suuid = $statement->fetchColumn();
        if (!is_string($suuid) || !preg_match('/\A[0-9a-f]+\z/', $suuid)) {
            fwrite(STDERR, "Exment table \"$name\" was not found; skipped.\n");
            continue;
        }
        $found[$name] = 'exm__' . $suuid;
    }

    return $found;
}

/**
 * @param array<string, string|bool> $options
 * @return array<int, array<string, mixed>> one entry per changed key
 */
function pm_links_find(PDO $db, array $options, string $pattern): array
{
    $from = strval($options['from']);
    $to = strval($options['to']);
    $like = '%/plugins/' . addcslashes($from, '%_\\') . '%';
    $changes = [];

    foreach (pm_links_tables($db, $options) as $name => $physical) {
        if (pm_links_shadow_free($db, $name)) {
            // no JSON copy (Exment 8.0): the texts are in the typed columns, read through Exment
            if (empty($options['booted'])) {
                fwrite(STDERR, "The table \"$name\" keeps no JSON copy of its values: run with --exment=<path of Exment> to look in it; skipped.\n");
                continue;
            }
            $rows = pm_links_shadow_free_rows($name, $physical);
        } else {
            $statement = $db->prepare("SELECT id, value FROM `$physical` WHERE value LIKE ?");
            $statement->execute([$like]);
            $rows = $statement;
        }
        foreach ($rows as $row) {
            $value = is_array($row['value']) ? $row['value'] : json_decode(strval($row['value']), true);
            foreach (is_array($value) ? $value : [] as $key => $text) {
                if (!is_string($text) || !preg_match('/\A[A-Za-z0-9_]+\z/', strval($key))) {
                    continue;
                }
                $new = preg_replace($pattern, '$1/plugins/' . $to, $text);
                if (is_string($new) && $new !== $text) {
                    $changes[] = ['table' => $physical, 'name' => $name, 'id' => intval($row['id']), 'key' => strval($key), 'old' => $text, 'new' => $new];
                }
            }
        }
    }

    if (!empty($options['bells'])) {
        $statement = $db->prepare('SELECT id, notify_body FROM notify_navbars WHERE notify_body LIKE ?');
        $statement->execute([$like]);
        foreach ($statement as $row) {
            $text = strval($row['notify_body']);
            $new = preg_replace($pattern, '$1/plugins/' . $to, $text);
            if (is_string($new) && $new !== $text) {
                $changes[] = ['table' => 'notify_navbars', 'name' => 'notify_navbars', 'id' => intval($row['id']), 'key' => 'notify_body', 'old' => $text, 'new' => $new];
            }
        }
    }

    return $changes;
}

/**
 * Write one text back. $current guards against a row somebody changed in the
 * meantime: such a row is left alone and reported.
 *
 * @param array<string, mixed> $change
 */
function pm_links_write(PDO $db, array $change, string $text, string $current, bool $typed = false): bool
{
    $table = strval($change['table']);
    if (!preg_match('/\A(exm__[0-9a-f]+|notify_navbars)\z/', $table)) {
        throw new RuntimeException("Unexpected table $table");
    }
    if ($table !== 'notify_navbars' && $typed && pm_links_shadow_free($db, strval($change['name']))) {
        // no JSON copy (Exment 8.0): the text as the row holds it now (its typed column), then written by Exment
        $custom = \Exceedone\Exment\Model\CustomTable::getEloquent(strval($change['name']));
        $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';
        $bulk = '\\Exceedone\\Exment\\Services\\Storage\\StorageBulkWrite';
        $row = \Illuminate\Support\Facades\DB::table($table)->where('id', $change['id'])->lockForUpdate()
            ->first(array_merge(['id'], $rows::valueColumns($custom, $table)));
        $stored = $row ? (array) $rows::storedValue($custom, $row) : [];
        if (!array_key_exists(strval($change['key']), $stored) || strval($stored[$change['key']]) !== $current) {
            return false;
        }
        $path = '$.' . strval($change['key']);
        return $bulk::writeKey($custom, $table, $change['id'], strval($change['key']), $text, function () use ($table, $path, $text, $change) {
            return \Illuminate\Support\Facades\DB::update("UPDATE `$table` SET value = JSON_SET(value, '$path', ?) WHERE id = ?", [$text, $change['id']]);
        }) === 1;
    }
    if ($table === 'notify_navbars') {
        $statement = $db->prepare('UPDATE notify_navbars SET notify_body = ? WHERE id = ? AND notify_body = ?');
        $statement->execute([$text, $change['id'], $current]);
    } else {
        $path = '$.' . strval($change['key']);
        $statement = $db->prepare("UPDATE `$table` SET value = JSON_SET(value, '$path', ?) WHERE id = ? AND JSON_UNQUOTE(JSON_EXTRACT(value, '$path')) = ?");
        $statement->execute([$text, $change['id'], $current]);
        if ($typed && $statement->rowCount() === 1) {
            // the typed column of the key, from the JSON just written (Exment's projection, as its own set-based writes)
            $custom = \Exceedone\Exment\Model\CustomTable::getEloquent(strval($change['name']));
            // by name: the class is not there before Exment 8.0 (no table is on typed columns there)
            $bulk = '\\Exceedone\\Exment\\Services\\Storage\\StorageBulkWrite';
            $bulk::projectKey($custom, $table, $change['id'], strval($change['key']));

            return true;
        }
    }

    return $statement->rowCount() === 1;
}

/**
 * @param array<int, array<string, mixed>> $changes
 * @param string $to 'new' to rewrite, 'old' to roll back
 */
function pm_links_run(PDO $db, array $changes, string $to, bool $booted = false): int
{
    $from = $to === 'new' ? 'old' : 'new';
    $done = 0;
    // inside Exment: its transaction (the storage lock needs it), on the same connection
    $booted ? \Illuminate\Support\Facades\DB::beginTransaction() : $db->beginTransaction();
    try {
        $typed = [];
        foreach ($changes as $change) {
            $name = strval($change['name']);
            if (!isset($typed[$name])) {
                $typed[$name] = pm_links_typed($db, $name);
                if ($typed[$name]) {
                    if (!$booted) {
                        throw new RuntimeException("The table \"$name\" is on typed columns: run with --exment=<path of Exment>.");
                    }
                    // the storage lock of the table, as every write of Exment takes it; refused while it is converted
                    $custom = \Exceedone\Exment\Model\CustomTable::getEloquent($name);
                    $gate = '\\Exceedone\\Exment\\Services\\Storage\\StorageWriteGate';
                    $gate::classify($gate::lock($custom), $custom);
                }
            }
            if (pm_links_write($db, $change, strval($change[$to]), strval($change[$from]), $typed[$name])) {
                $done++;
            } else {
                echo "  skipped (changed since): {$change['name']} id {$change['id']} {$change['key']}\n";
            }
        }
        $booted ? \Illuminate\Support\Facades\DB::commit() : $db->commit();
    } catch (Throwable $e) {
        $booted ? \Illuminate\Support\Facades\DB::rollBack() : $db->rollBack();
        throw $e;
    }

    return $done;
}

/**
 * The tables of the changes that are on typed columns (they need --exment).
 *
 * @param array<int, array<string, mixed>> $changes
 * @return array<int, string>
 */
function pm_links_typed_names(PDO $db, array $changes): array
{
    $names = [];
    foreach ($changes as $change) {
        $name = strval($change['name']);
        if (!isset($names[$name]) && pm_links_typed($db, $name)) {
            $names[$name] = $name;
        }
    }

    return array_values($names);
}

// the arguments of the command line (set by PHP on the command line; said so for PHPStan)
$argv = $_SERVER['argv'] ?? [];
$options = pm_links_options($argv);
$booted = isset($options['exment']) && is_string($options['exment']) && $options['exment'] !== '';
$db = $booted ? pm_links_boot(strval($options['exment'])) : pm_links_connect();
$options['booted'] = $booted;

if (isset($options['rollback']) && is_string($options['rollback'])) {
    $changes = json_decode(strval(file_get_contents($options['rollback'])), true);
    if (!is_array($changes)) {
        fwrite(STDERR, "Cannot read the backup file.\n");
        exit(1);
    }
    $typedNames = pm_links_typed_names($db, $changes);
    if (!$booted && !empty($typedNames)) {
        fwrite(STDERR, 'On typed columns: ' . implode(', ', $typedNames) . ". Run with --exment=<path of Exment>; nothing was changed.\n");
        exit(2);
    }
    echo 'restored ' . pm_links_run($db, $changes, 'old', $booted) . ' of ' . count($changes) . " text(s)\n";
    exit(0);
}

$base = isset($options['base']) && is_string($options['base']) ? rtrim($options['base'], '/') : '';
if (!preg_match('~\Ahttps?://[^/\s]+(/[^\s?#]*)?\z~', $base)) {
    fwrite(STDERR, "Give the address of the Exment admin: --base=https://example.com/admin\n");
    exit(2);
}

$changes = pm_links_find($db, $options, pm_links_pattern($base, strval($options['from'])));
$summary = [];
foreach ($changes as $change) {
    $label = $change['name'] . '.' . $change['key'];
    $summary[$label] = ($summary[$label] ?? 0) + 1;
}
foreach ($summary as $label => $count) {
    echo "$label: $count text(s) with an old link\n";
}
echo 'total: ' . count($changes) . " text(s)\n";
$typedNames = pm_links_typed_names($db, $changes);
if (!empty($typedNames)) {
    echo 'on typed columns (Exment writes them too' . ($booted ? '' : '; needs --exment=<path of Exment>') . '): ' . implode(', ', $typedNames) . "\n";
}

if (empty($options['apply'])) {
    echo "Nothing was changed. Add --apply --backup=<file> to rewrite.\n";
    exit(0);
}
if (!$booted && !empty($typedNames)) {
    fwrite(STDERR, "Run with --exment=<path of Exment> to rewrite tables on typed columns; nothing was changed.\n");
    exit(2);
}
if (!isset($options['backup']) || !is_string($options['backup']) || $options['backup'] === '') {
    fwrite(STDERR, "--apply needs --backup=<file> (the old values are saved there for --rollback).\n");
    exit(2);
}
if (file_exists($options['backup'])) {
    fwrite(STDERR, "The backup file already exists; choose another name.\n");
    exit(2);
}
if (file_put_contents($options['backup'], json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) === false) {
    fwrite(STDERR, "Cannot write the backup file.\n");
    exit(1);
}
echo 'rewrote ' . pm_links_run($db, $changes, 'new', $booted) . ' of ' . count($changes) . " text(s); backup: {$options['backup']}\n";
