<?php

namespace App\Plugins\ExmentPM;

/**
 * The "v" of an asset's address: the first 12 characters of the md5 of the file's content.
 *
 * The version in config.json does not change with each change of a file (it is raised only at a
 * release), so an address made from it stays the same after an update and the browser keeps the
 * old copy. The content does change: a new file is a new address, the same file the same one -
 * also on another server, or after a copy that gives the file another time (plugins kept on S3
 * are copied to the local disk of each server).
 *
 * Cheap: the hash is kept for the request, and in Laravel's cache under the file's path, time and
 * size, so the file is read once after it changes, not on every page.
 */
class AssetVersion
{
    /** @var array<string, string> path|mtime|size => hash, for this request */
    protected static $memo = [];

    /**
     * The hash of the file's content, or '0' when it cannot be read.
     */
    public static function of(string $file): string
    {
        if (!is_file($file)) {
            return '0';
        }
        $mtime = @filemtime($file);
        $size = @filesize($file);
        if ($mtime === false || $size === false) {
            return '0';
        }
        $key = $file . '|' . $mtime . '|' . $size;
        if (isset(static::$memo[$key])) {
            return static::$memo[$key];
        }

        $cacheKey = 'exment_pm_asset_v:' . md5($key);
        $hash = null;
        try {
            $hit = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_string($hit) && preg_match('/\A[0-9a-f]{12}\z/', $hit) === 1) {
                $hash = $hit;
            }
        } catch (\Throwable $e) {
            // no cache (a plain PHP test, or no working store): read the file
        }
        if ($hash === null) {
            $hash = static::hash($file);
            if ($hash === null) {
                return '0';
            }
            try {
                \Illuminate\Support\Facades\Cache::put($cacheKey, $hash, 60 * 60 * 24 * 30);
            } catch (\Throwable $e) {
                // kept for this request only
            }
        }

        return static::$memo[$key] = $hash;
    }

    /**
     * One hash of the content of several files (the plugin's code): 12 hex characters, '0' when
     * none can be read. Kept like of(): for the request, and in Laravel's cache under the files'
     * paths, times and sizes - so the files are read once after one of them changes; on the
     * other requests only their times and sizes are looked at.
     *
     * @param array<int, string> $files
     */
    public static function ofFiles(array $files): string
    {
        sort($files);
        $stats = [];
        foreach ($files as $file) {
            $mtime = is_file($file) ? @filemtime($file) : false;
            $size = $mtime !== false ? @filesize($file) : false;
            $stats[] = $file . '|' . ($mtime === false ? '-' : $mtime) . '|' . ($size === false ? '-' : $size);
        }
        $key = 'files:' . md5(implode("\n", $stats));
        if (isset(static::$memo[$key])) {
            return static::$memo[$key];
        }

        $cacheKey = 'exment_pm_code_v:' . md5($key);
        $hash = null;
        try {
            $hit = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_string($hit) && preg_match('/\A[0-9a-f]{12}\z/', $hit) === 1) {
                $hash = $hit;
            }
        } catch (\Throwable $e) {
            // no cache: read the files
        }
        if ($hash === null) {
            $each = [];
            foreach ($files as $file) {
                $one = is_file($file) ? @md5_file($file) : false;
                if (is_string($one) && $one !== '') {
                    // the name inside the plugin and the content: not where the plugin is
                    $each[] = basename(dirname($file)) . '/' . basename($file) . '=' . $one;
                }
            }
            if (empty($each)) {
                return '0';
            }
            $hash = substr(md5(implode("\n", $each)), 0, 12);
            try {
                \Illuminate\Support\Facades\Cache::put($cacheKey, $hash, 60 * 60 * 24 * 30);
            } catch (\Throwable $e) {
                // kept for this request only
            }
        }

        return static::$memo[$key] = $hash;
    }

    /**
     * The hash of the file's content, read now (no cache).
     */
    public static function hash(string $file): ?string
    {
        $md5 = @md5_file($file);

        return is_string($md5) && $md5 !== '' ? substr($md5, 0, 12) : null;
    }
}
