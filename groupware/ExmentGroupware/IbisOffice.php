<?php

namespace App\Plugins\ExmentGroupware;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

if (!class_exists('App\\Plugins\\ExmentGroupware\\GwText', false)) {
    require_once __DIR__ . '/GwText.php';
}

/**
 * ibisOffice (ibis inc., AGPL-3.0-only / commercial): the browser Office the
 * Groupware opens the Word, Excel and PowerPoint files in.
 *
 * It is a set of static files. The plugin does not carry them (they are
 * about 120 MB): a system administrator installs the pinned version from the
 * release of ibisOffice on GitHub, checked by its SHA-256, into the public
 * folder of the site, so that the editor is served from the same origin as
 * Exment. Or the address of an ibisOffice served elsewhere is set in the
 * settings of the plugin. ibisOffice is used as it is released (not modified)
 * and runs in its own iframe; it talks to Exment only through the functions
 * the page hands it.
 *
 * https://github.com/ibisjp/ibis-office/blob/main/docs/web-embedding.md
 */
class IbisOffice
{
    public const VERSION = '0.8.9';
    public const SHA256 = 'fcffb71b0ffaf9f4273de8c430258e8441c5ec79d8c79c321d1358a342a4fc4c';
    public const RELEASE_URL = 'https://github.com/ibisjp/ibis-office/releases/download/v%1$s/ibisOffice-%1$s-Web.zip';
    public const PROJECT_URL = 'https://github.com/ibisjp/ibis-office';
    public const PUBLIC_DIR = 'vendor/exment_groupware/ibisoffice';

    /** @var string[] the extensions it opens */
    public const EXTENSIONS = ['docx', 'xlsx', 'pptx'];

    /** @var \Exceedone\Exment\Model\Plugin|null */
    protected $plugin;

    /**
     * @param \Exceedone\Exment\Model\Plugin|null $plugin
     */
    public function __construct($plugin = null)
    {
        $this->plugin = $plugin;
    }

    public function installDir(): string
    {
        return public_path(static::PUBLIC_DIR . '/' . static::VERSION);
    }

    /** Whether the version this plugin asks for (VERSION) is installed on this site. */
    public function isInstalled(): bool
    {
        return static::isEditorDir($this->installDir());
    }

    protected static function isEditorDir(string $dir): bool
    {
        return is_file($dir . '/ibisoffice-host.js') && is_file($dir . '/index.html');
    }

    /**
     * The versions installed on this site (the folders of public/vendor/exment_groupware/
     * ibisoffice), oldest first.
     *
     * @return string[]
     */
    public function installedVersions(): array
    {
        $versions = [];
        foreach (glob(public_path(static::PUBLIC_DIR) . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $version = basename($dir);
            if (preg_match('/^\d+(\.\d+)*$/', $version) === 1 && static::isEditorDir($dir)) {
                $versions[] = $version;
            }
        }
        usort($versions, 'version_compare');
        return $versions;
    }

    /**
     * The version this site serves: the one this plugin asks for, or, until it is
     * installed, the newest one already installed (a new version of the plugin asks for a newer
     * ibisOffice: Office keeps working with the old one until a system administrator updates).
     */
    public function activeVersion(): ?string
    {
        if ($this->isInstalled()) {
            return static::VERSION;
        }
        $versions = $this->installedVersions();
        return empty($versions) ? null : end($versions);
    }

    /** An older ibisOffice is installed and this plugin asks for a newer one. */
    public function updateAvailable(): bool
    {
        $active = $this->activeVersion();
        return $active !== null && version_compare($active, static::VERSION, '<');
    }

    /**
     * The address set in the settings (an ibisOffice served elsewhere), or null.
     */
    public function customUrl(): ?string
    {
        if (!isset($this->plugin)) {
            return null;
        }
        $url = trim(strval($this->plugin->getCustomOption('ibisoffice_url')));
        if ($url === '' || preg_match('#\Ahttps?://#i', $url) !== 1) {
            return null;
        }
        return rtrim($url, '/') . '/';
    }

    /**
     * The address of ibisoffice-host.js. This script runs in Exment's own
     * page (it can do what the user can do), so the copy installed on this
     * site is used whenever there is one, and one from elsewhere only over
     * https.
     */
    public function hostModuleUrl(): ?string
    {
        $active = $this->activeVersion();
        if ($active !== null) {
            return rtrim(asset(static::PUBLIC_DIR . '/' . $active), '/') . '/ibisoffice-host.js';
        }
        $custom = $this->customUrl();
        if ($custom === null || stripos($custom, 'https://') !== 0) {
            return null;
        }

        return $custom . 'ibisoffice-host.js';
    }

    public function isAvailable(): bool
    {
        return $this->customUrl() !== null || $this->activeVersion() !== null;
    }

    /**
     * The address of the folder of the editor (ends with "/").
     */
    public function baseUrl(): string
    {
        return $this->customUrl() ?? rtrim(asset(static::PUBLIC_DIR . '/' . ($this->activeVersion() ?? static::VERSION)), '/') . '/';
    }

    /**
     * The origin of the editor when it is served from another origin than
     * Exment (then the page talks to it through messages), or null.
     */
    public function officeOrigin(): ?string
    {
        $custom = $this->customUrl();
        if ($custom === null) {
            return null;
        }
        $parts = parse_url($custom);
        if (!isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $own = request()->getSchemeAndHttpHost();
        return strtolower($origin) === strtolower($own) ? null : $origin;
    }

    public static function opens(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), static::EXTENSIONS, true);
    }

    /** Free space needed in public/ to install (the release unpacks to ~125MB, plus its .gz copies). */
    public const NEEDED_BYTES = 180 * 1024 * 1024;

    /**
     * What would stop an install here, in words for the administrator; empty when
     * nothing is known to. Cheap (no network): shown on every page that offers the
     * install. Whether GitHub can be reached is only known when the install tries.
     *
     * @return string[]
     */
    public function problems(): array
    {
        $problems = [];
        if (!class_exists(\ZipArchive::class)) {
            $problems[] = GwText::get('office_err.no_zip');
        }
        // the folder it goes into, or the nearest one that is there
        $dir = dirname($this->installDir());
        while (!is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }
        if (!is_writable($dir)) {
            $problems[] = GwText::get('office_err.not_writable', ['dir' => $dir]);
        } else {
            $free = @disk_free_space($dir);
            if (is_float($free) && $free < static::NEEDED_BYTES) {
                $problems[] = GwText::get('office_err.no_space', ['mb' => intval($free / 1048576)]);
            }
        }
        return $problems;
    }

    /** The way round when it cannot be installed here. */
    public const ELSEWHERE = 'インストールできないときは、展開した ibisOffice をほかの場所（https）に配置し、プラグインの設定の「ibisOffice の場所（URL）」にその URL を入力しても使えます。';

    /** The files a .gz copy is written for: what the browser fetches and compresses well. */
    public const GZIP_EXTENSIONS = ['wasm', 'js', 'mjs', 'css', 'json', 'html', 'svg', 'txt', 'map'];

    /** Smaller files are not worth a copy. */
    public const GZIP_MIN_BYTES = 1024;

    /**
     * Write file.gz beside each file worth compressing, streamed so the ~90MB
     * .wasm does not have to fit in PHP's memory. A copy that cannot be
     * written is left out: the server then compresses on the fly, or not.
     */
    public static function writeGzipCopies(string $dir): int
    {
        $count = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $path = $file->getPathname();
            if (!$file->isFile() || !in_array(strtolower($file->getExtension()), static::GZIP_EXTENSIONS, true) || $file->getSize() < static::GZIP_MIN_BYTES) {
                continue;
            }
            $in = @fopen($path, 'rb');
            $gz = @gzopen($path . '.gz', 'wb9');
            if ($in === false || $gz === false) {
                if ($in !== false) {
                    fclose($in);
                }
                continue;
            }
            $ok = true;
            while (!feof($in)) {
                $chunk = fread($in, 1048576);
                if ($chunk === false || ($chunk !== '' && gzwrite($gz, $chunk) === false)) {
                    $ok = false;
                    break;
                }
            }
            fclose($in);
            gzclose($gz);
            if ($ok) {
                @touch($path . '.gz', intval(filemtime($path)));
                $count++;
            } else {
                @unlink($path . '.gz');
            }
        }
        return $count;
    }

    /**
     * The .htaccess for Apache (rental servers such as XServer): the .wasm type,
     * a year's cache (each version has its own folder), and the .gz copies
     * sent to browsers that take gzip - or mod_deflate when they are missing.
     * Every rule sits in an IfModule, so a server without that module simply
     * skips it. nginx does not read it; see the README for nginx.
     *
     * The .gz copies are only served with mod_headers: without it there is no
     * Content-Encoding header, and the browser would get gzip bytes it takes
     * for the file itself (the editor does not load). Then the plain files are
     * served.
     */
    public static function htaccess(): string
    {
        return <<<'HTACCESS'
# Written by Exment Plugin Groupware when it installed ibisOffice.
# The editor is large (the .wasm is ~90MB): send it compressed and let the browser keep it.
# Each version has its own folder, so a year's cache is safe.

<IfModule mod_mime.c>
    AddType application/wasm .wasm
    AddType text/javascript .js .mjs
</IfModule>

<IfModule mod_headers.c>
    Header set Cache-Control "public, max-age=31536000, immutable"
</IfModule>

# The .gz copies written at install, to browsers that accept gzip.
# Only with mod_headers (the Content-Encoding header): without it the plain files are served.
<IfModule mod_headers.c>
    <IfModule mod_rewrite.c>
        RewriteEngine On
        RewriteCond %{HTTP:Accept-Encoding} gzip
        RewriteCond %{REQUEST_FILENAME}.gz -f
        RewriteRule ^(.+\.(wasm|js|mjs|css|json|html|svg|txt|map))$ $1.gz [L]
        # never compress a .gz again
        RewriteRule \.gz$ - [E=no-gzip:1,E=dont-vary:1]
    </IfModule>
    <FilesMatch "\.gz$">
        Header set Content-Encoding gzip
    </FilesMatch>
    # the answer depends on Accept-Encoding (the .gz copy or the plain file)
    <FilesMatch "\.(wasm|m?js|css|json|html|svg|txt|map)(\.gz)?$">
        Header append Vary Accept-Encoding
    </FilesMatch>
    # the type of the file itself, not of the .gz
    <FilesMatch "\.wasm\.gz$">
        ForceType application/wasm
    </FilesMatch>
    <FilesMatch "\.m?js\.gz$">
        ForceType text/javascript
    </FilesMatch>
    <FilesMatch "\.css\.gz$">
        ForceType text/css
    </FilesMatch>
    <FilesMatch "\.(json|map)\.gz$">
        ForceType application/json
    </FilesMatch>
    <FilesMatch "\.html\.gz$">
        ForceType "text/html; charset=utf-8"
    </FilesMatch>
    <FilesMatch "\.svg\.gz$">
        ForceType image/svg+xml
    </FilesMatch>
    <FilesMatch "\.txt\.gz$">
        ForceType "text/plain; charset=utf-8"
    </FilesMatch>
</IfModule>

# Without the copies (or without mod_rewrite or mod_headers): compress on the fly.
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE application/wasm text/javascript application/javascript text/css application/json text/html image/svg+xml text/plain
</IfModule>

HTACCESS;
    }

    /**
     * Write the .htaccess into $dir when it is missing or differs (an older plugin wrote
     * another one). Returns whether it was written.
     */
    public static function writeHtaccess(string $dir): bool
    {
        $path = $dir . '/.htaccess';
        $rules = static::htaccess();
        if (is_file($path) && @file_get_contents($path) === $rules) {
            return false;
        }
        return @file_put_contents($path, $rules) !== false;
    }

    /** The file the loader of ibisOffice asks for beside index.html (docs/web-embedding.md). */
    public const MANIFEST_NAME = 'loader-manifest.json';

    /**
     * The loader-manifest.json of a copy served as released: the .wasm as the one file it is
     * (no parts) and no blocks of fonts. The loader of ibisOffice asks for this file every
     * time the editor starts; without it the server answers 404, which the loader takes as
     * "no parts" but the browser shows as an error in the console. With this manifest the
     * loader does the same as without one (chunked-fetch.js: a manifest without the wasm and
     * with "subsets" fetches the wasm as one file). "app" must be the version of the copy: a
     * manifest of another version stops the start.
     */
    public static function loaderManifest(string $version): string
    {
        return json_encode([
            'schema' => 1,
            'app' => $version,
            'files' => [],
            'subsets' => ['schema' => 1, 'fonts' => []],
        ], JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Write loader-manifest.json into the folder of a version when it has none. One that is
     * there (shipped in the release, or one with parts made by web-loader-setup.mjs) is kept.
     * Returns whether it was written.
     */
    public static function writeLoaderManifest(string $dir, string $version): bool
    {
        $path = $dir . '/' . static::MANIFEST_NAME;
        if (!is_dir($dir) || file_exists($path)) {
            return false;
        }
        return @file_put_contents($path, static::loaderManifest($version)) !== false;
    }

    /**
     * The .htaccess and the loader-manifest.json of the installed copies brought up to date (a
     * site installed by an older plugin keeps its .htaccess and has no manifest otherwise).
     * Nothing when no version is installed here.
     */
    public function refreshHtaccess(): void
    {
        $versions = $this->installedVersions();
        if (empty($versions)) {
            return;
        }
        try {
            static::writeHtaccess(public_path(static::PUBLIC_DIR));
            foreach ($versions as $version) {
                static::writeLoaderManifest(public_path(static::PUBLIC_DIR . '/' . $version), $version);
            }
        } catch (\Throwable $e) {
            // the page works without them
        }
    }

    /**
     * The installed versions an install of $current removes: the older ones only. A newer one
     * (put there by a newer plugin on a site that shares the folder) is kept.
     *
     * @param string[] $installed
     * @return string[]
     */
    public static function versionsToRemove(array $installed, string $current): array
    {
        return array_values(array_filter($installed, function ($v) use ($current) {
            return preg_match('/^\d+(\.\d+)*$/', $v) === 1 && version_compare($v, $current, '<');
        }));
    }

    /**
     * Download the pinned version, check its SHA-256 and put it into the public folder.
     *
     * One install at a time (a lock file). A complete copy of the version already there is kept
     * as it is (never removed and written again), and the new copy is moved into place in one
     * step, so a page never reads a half-written folder.
     *
     * @throws \RuntimeException
     */
    public function install(): void
    {
        $problems = $this->problems();
        if (!empty($problems)) {
            throw new \RuntimeException(implode(' ', $problems));
        }
        $lockDir = storage_path('app/exment_groupware_tmp');
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0777, true);
        }
        $lock = @fopen($lockDir . '/ibisoffice-install.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }
            throw new \RuntimeException(GwText::get('office_err.install_running'));
        }
        try {
            if ($this->isInstalled()) {
                static::writeHtaccess(dirname($this->installDir()));
                static::writeLoaderManifest($this->installDir(), static::VERSION);
                $this->removeOlder();
                return;
            }
            $this->download();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** The older versions are not served any more: their space is freed (~125MB each). */
    protected function removeOlder(): void
    {
        foreach (static::versionsToRemove($this->installedVersions(), static::VERSION) as $version) {
            File::deleteDirectory(public_path(static::PUBLIC_DIR . '/' . $version));
        }
    }

    /** @throws \RuntimeException */
    protected function download(): void
    {
        $work = storage_path('app/exment_groupware_tmp/' . Str::random(16));
        if (!@mkdir($work, 0777, true) && !is_dir($work)) {
            throw new \RuntimeException('Cannot make ' . $work);
        }
        try {
            $zipPath = $work . '/ibisoffice.zip';
            try {
                $response = Http::timeout(600)->connectTimeout(15)->withOptions(['sink' => $zipPath])->get(sprintf(static::RELEASE_URL, static::VERSION));
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                throw new \RuntimeException(GwText::get('office_err.no_github') . GwText::get('office_err.elsewhere'));
            }
            if (!$response->successful() || !is_file($zipPath)) {
                throw new \RuntimeException(GwText::get('office_err.download_failed', ['status' => $response->status()]) . GwText::get('office_err.elsewhere'));
            }
            if (!hash_equals(static::SHA256, strval(hash_file('sha256', $zipPath)))) {
                throw new \RuntimeException('The SHA-256 of the download does not match. It was not installed.');
            }

            $out = $work . '/app';
            $zip = new \ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Cannot open the zip.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = strval($zip->getNameIndex($i));
                // nothing outside the folder
                if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('#(^|/)\.\.(/|$)#', $name) === 1) {
                    $zip->close();
                    throw new \RuntimeException('The zip has a bad path: ' . $name);
                }
            }
            $zip->extractTo($out);
            $zip->close();
            if (!is_file($out . '/ibisoffice-host.js')) {
                throw new \RuntimeException('The zip has no ibisoffice-host.js.');
            }
            // the manifest the loader asks for (no 404 in the browser's console)
            static::writeLoaderManifest($out, static::VERSION);

            $dest = $this->installDir();
            if (!@mkdir(dirname($dest), 0777, true) && !is_dir(dirname($dest))) {
                throw new \RuntimeException('Cannot make ' . dirname($dest));
            }
            // compressed copies, for a web server that serves them as they are
            // (nginx gzip_static, the .htaccess below): the .wasm is ~90MB, ~24MB gzipped
            static::writeGzipCopies($out);
            // into the public folder beside the version's folder, then moved into place in one step
            $stage = dirname($dest) . '/.install-' . Str::random(12);
            if (!@rename($out, $stage) && !File::copyDirectory($out, $stage)) {
                File::deleteDirectory($stage);
                throw new \RuntimeException('Cannot write ' . $stage);
            }
            if (is_dir($dest)) {
                // an incomplete folder of this version (a complete one is kept: see install())
                $old = dirname($dest) . '/.old-' . Str::random(12);
                @rename($dest, $old);
                File::deleteDirectory($old);
            }
            if (!@rename($stage, $dest)) {
                File::deleteDirectory($stage);
                throw new \RuntimeException('Cannot write ' . $dest);
            }
            static::writeHtaccess(dirname($dest));
            $this->removeOlder();
        } finally {
            File::deleteDirectory($work);
        }
    }
}
