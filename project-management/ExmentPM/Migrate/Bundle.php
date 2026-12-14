<?php

namespace App\Plugins\ExmentPM\Migrate;

use App\Plugins\ExmentPM\PortalDefinition;

/**
 * Data migration, originally written by TTM as the separate PmMigrate plugin
 * and folded into PmPortal in 1.2.0.
 *
 * The folder a migration bundle is built in and read from.
 *
 *   manifest.json        what was exported, from where, with which users
 *   data/<name>.ndjson   one JSON row per line
 *   files/<uuid>         the bytes of one row of the files table
 *
 * Rows are kept as the database returned them (value columns stay JSON text),
 * so nothing is re-encoded on the way and a round trip is byte-stable.
 */
class Bundle
{
    const MANIFEST = 'manifest.json';
    const DATA_DIR = 'data';
    const FILE_DIR = 'files';

    /** @var string */
    protected $dir;

    /** @var array<string, resource> */
    protected $handles = [];

    /** @var array<string, int> */
    protected $counts = [];

    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, '/\\');
    }

    public function dir(): string
    {
        return $this->dir;
    }

    public function dataPath(string $name): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . static::DATA_DIR . DIRECTORY_SEPARATOR . $name . '.ndjson';
    }

    // ---- writing --------------------------------------------------------

    /**
     * @param string $name dataset name, a-z 0-9 _ only
     * @param array<string, mixed> $row
     * @return void
     */
    public function append(string $name, array $row): void
    {
        if (!isset($this->handles[$name])) {
            if (!is_dir($this->dir . DIRECTORY_SEPARATOR . static::DATA_DIR)) {
                mkdir($this->dir . DIRECTORY_SEPARATOR . static::DATA_DIR, 0700, true);
            }
            $handle = fopen($this->dataPath($name), 'wb');
            if ($handle === false) {
                throw new MigrateException(PortalDefinition::trans('migrate.msg.work_create'));
            }
            $this->handles[$name] = $handle;
            $this->counts[$name] = 0;
        }

        fwrite($this->handles[$name], json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        $this->counts[$name]++;
    }

    /**
     * @return array<string, int> dataset name => rows written
     */
    public function counts(): array
    {
        return $this->counts;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return void
     */
    public function writeManifest(array $manifest): void
    {
        $this->close();
        file_put_contents(
            $this->dir . DIRECTORY_SEPARATOR . static::MANIFEST,
            json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );
    }

    public function close(): void
    {
        foreach ($this->handles as $handle) {
            fclose($handle);
        }
        $this->handles = [];
    }

    // ---- reading --------------------------------------------------------

    /**
     * @return array<string, mixed>
     * @throws MigrateException
     */
    public function manifest(): array
    {
        $path = $this->dir . DIRECTORY_SEPARATOR . static::MANIFEST;
        $manifest = is_file($path) ? json_decode(strval(file_get_contents($path)), true) : null;
        if (!is_array($manifest)) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.no_manifest'));
        }

        return $manifest;
    }

    public function has(string $name): bool
    {
        return is_file($this->dataPath($name));
    }

    /**
     * @param string $name
     * @return \Generator<int, array<string, mixed>>
     */
    public function rows(string $name): \Generator
    {
        if (!$this->has($name)) {
            return;
        }

        $handle = fopen($this->dataPath($name), 'rb');
        if ($handle === false) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.work_open'));
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($row)) {
                    yield $row;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @throws MigrateException the uuid is not one
     */
    public function filePath(string $uuid): string
    {
        if (!static::validUuid($uuid)) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.bad_file_rows', ['count' => '1']));
        }

        return $this->dir . DIRECTORY_SEPARATOR . static::FILE_DIR . DIRECTORY_SEPARATOR . $uuid;
    }

    /**
     * The bytes of a file row in the bundle: a regular file inside the bundle's files folder,
     * or null when there is none.
     *
     * @throws MigrateException the uuid is not one
     */
    public function fileSource(string $uuid): ?string
    {
        $path = $this->filePath($uuid);
        if (!is_file($path) || is_link($path)) {
            return null;
        }

        return static::inside($this->dir . DIRECTORY_SEPARATOR . static::FILE_DIR, $path) ? $path : null;
    }

    /** A uuid as Exment makes them (8-4-4-4-12 hex). */
    public static function validUuid($uuid): bool
    {
        return is_string($uuid) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    /**
     * The path of a file row on the upload disk (local_dirname/local_filename), or null when
     * a part is not a plain relative name: empty, "." or "..", a drive, a backslash or a
     * control character; the file name without any separator.
     *
     * @param array<string, mixed> $row
     */
    public static function diskPath(array $row): ?string
    {
        $dir = $row['local_dirname'] ?? null;
        $name = $row['local_filename'] ?? null;
        if (!is_string($dir) || !is_string($name) || !static::validUuid($row['uuid'] ?? null)) {
            return null;
        }
        if (!static::plainName($name)) {
            return null;
        }
        $dir = trim($dir, '/');
        if ($dir === '') {
            return $name;
        }
        foreach (explode('/', $dir) as $part) {
            if (!static::plainName($part)) {
                return null;
            }
        }

        return $dir . '/' . $name;
    }

    protected static function plainName(string $part): bool
    {
        return $part !== '' && $part !== '.' && $part !== '..' && strlen($part) <= 255
            && preg_match('/[\/\\\\:\x00-\x1f\x7f]/', $part) !== 1;
    }

    /**
     * Whether $path (when it exists, else its nearest folder that exists) is inside $root
     * after the links are resolved.
     */
    public static function inside(string $root, string $path): bool
    {
        $base = realpath($root);
        if ($base === false) {
            return false;
        }
        $probe = $path;
        while (!file_exists($probe)) {
            $parent = dirname($probe);
            if ($parent === $probe) {
                return false;
            }
            $probe = $parent;
        }
        $real = realpath($probe);
        if ($real === false) {
            return false;
        }
        $base = rtrim($base, '/\\');

        return $real === $base || strpos($real, $base . DIRECTORY_SEPARATOR) === 0;
    }

    // ---- housekeeping ---------------------------------------------------

    public static function makeTempDir(): string
    {
        $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pm-migrate-' . bin2hex(random_bytes(8));
        mkdir($base, 0700, true);

        return $base;
    }

    public static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
