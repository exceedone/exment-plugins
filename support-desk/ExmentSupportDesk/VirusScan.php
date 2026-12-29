<?php

namespace App\Plugins\ExmentSupportDesk;

use Symfony\Component\Process\Process;

/**
 * Files from outside are scanned on this server before they are kept: by Microsoft Defender
 * (Windows) or by ClamAV's clamd. Nothing is sent to an outside service. A file that could not
 * be scanned is refused as one with a virus is: never kept unscanned while the setting is on.
 */
class VirusScan
{
    const CLEAN = 'clean';
    const INFECTED = 'infected';
    const ERROR = 'error';

    const ENGINES = ['', 'defender', 'clamd'];
    const SECONDS = 60;

    /** @var array<string, string> what was found in this request: hash => result */
    protected static $seen = [];

    public static function on(): bool
    {
        return in_array(static::engine(), ['defender', 'clamd'], true);
    }

    protected static function engine(): string
    {
        return strval(Its::setting('av_engine', ''));
    }

    /**
     * The files that may be kept, and the names of the others with the reason.
     *
     * @param array<int, array{name: string, content: string|false|null}> $files
     * @return array{0: array<int, array{name: string, content: string}>, 1: array<string, string>}
     */
    public static function filter(array $files): array
    {
        if (empty($files) || !static::on()) {
            return [$files, []];
        }
        $new = [];
        foreach ($files as $f) {
            // the server's own guard took the file away before it could be read
            if (!is_string($f['content'])) {
                continue;
            }
            $hash = hash('sha256', $f['content']);
            if ($f['content'] !== '' && !isset(static::$seen[$hash])) {
                $new[$hash] = $f;
            }
        }
        if (!empty($new)) {
            try {
                static::$seen += static::engine() === 'clamd' ? static::clamd($new, strval(Its::setting('av_clamd', ''))) : static::defender($new);
            } catch (\Throwable $e) {
                \Log::error('ExmentSupportDesk virus scan failed: ' . $e->getMessage());
            }
        }
        $keep = $refused = [];
        foreach ($files as $f) {
            $result = $f['content'] === '' ? static::CLEAN : (is_string($f['content']) ? (static::$seen[hash('sha256', $f['content'])] ?? static::ERROR) : static::ERROR);
            if ($result === static::CLEAN) {
                $keep[] = $f;
            } else {
                $refused[strval($f['name'])] = $result;
                \Log::warning('ExmentSupportDesk refused a file (' . $result . '): ' . $f['name']);
            }
        }

        return [$keep, $refused];
    }

    /**
     * The files of a form, scanned.
     *
     * @param mixed $uploads
     * @return array{0: array<int, array{name: string, content: string}>, 1: array<string, string>}
     */
    public static function uploads($uploads, int $max): array
    {
        $files = [];
        foreach ((array) $uploads as $file) {
            if ($file && $file->isValid() && count($files) < $max) {
                $content = @file_get_contents(strval($file->getRealPath()));
                if ($content === false && !static::on()) {
                    continue;
                }
                $files[] = ['name' => $file->getClientOriginalName(), 'content' => $content];
            }
        }

        return static::filter($files);
    }

    /** As uploads(), for the pages of the customers: a refused file stops the form. */
    public static function customerUploads($uploads, int $max): array
    {
        [$files, $refused] = static::uploads($uploads, $max);
        if (!empty($refused)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['files' => static::words($refused)]);
        }

        return $files;
    }

    /** @param array<string, string> $refused @return array<int, string> */
    public static function words(array $refused): array
    {
        $out = [];
        foreach ($refused as $name => $result) {
            $out[] = Lang::t($result === static::INFECTED ? 'guard.file_infected' : 'guard.file_not_scanned', ['name' => $name]);
        }

        return $out;
    }

    /** Whether the engine of the setting answers (shown on the settings page). */
    public static function ready(): bool
    {
        if (static::engine() === 'defender') {
            return static::defenderPath() !== null;
        }
        try {
            $socket = static::connect(strval(Its::setting('av_clamd', '')), 2);
            fwrite($socket, "zPING\0");
            $answer = trim(strval(fread($socket, 64)), "\0\n ");
            fclose($socket);

            return $answer === 'PONG';
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ---- ClamAV ----------------------------------------------------------

    /** tcp://127.0.0.1:3310 or unix:///run/clamav/clamd.ctl */
    public static function isAddress(string $address): bool
    {
        return preg_match('#^(tcp://[A-Za-z0-9.\-]+:\d{1,5}|unix:///[A-Za-z0-9._/\-]+)$#', $address) === 1;
    }

    /** @return resource */
    protected static function connect(string $address, int $seconds)
    {
        if (!static::isAddress($address)) {
            throw new \RuntimeException('the address of clamd is not right');
        }
        $socket = @stream_socket_client($address, $no, $error, $seconds);
        if ($socket === false) {
            throw new \RuntimeException('clamd does not answer: ' . $error);
        }
        stream_set_timeout($socket, $seconds);

        return $socket;
    }

    /**
     * @param array<string, array{name: string, content: string}> $files
     * @return array<string, string>
     */
    public static function clamd(array $files, string $address): array
    {
        $out = [];
        foreach ($files as $hash => $f) {
            $socket = static::connect($address, static::SECONDS);
            @fwrite($socket, "zINSTREAM\0");
            foreach (str_split($f['content'], 65536) as $part) {
                if (@fwrite($socket, pack('N', strlen($part)) . $part) === false) {
                    break;
                }
            }
            @fwrite($socket, pack('N', 0));
            $out[$hash] = static::clamdResult(strval(stream_get_contents($socket)));
            fclose($socket);
        }

        return $out;
    }

    public static function clamdResult(string $answer): string
    {
        $answer = trim($answer, "\0\r\n ");
        if ($answer === 'stream: OK') {
            return static::CLEAN;
        }

        return preg_match('/^stream: .+ FOUND$/', $answer) === 1 ? static::INFECTED : static::ERROR;
    }

    // ---- Microsoft Defender ----------------------------------------------

    protected static function defenderPath(): ?string
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return null;
        }
        $found = glob(str_replace('\\', '/', getenv('ProgramData') ?: 'C:/ProgramData') . '/Microsoft/Windows Defender/Platform/*/MpCmdRun.exe') ?: [];
        natsort($found);
        $found[] = str_replace('\\', '/', getenv('ProgramFiles') ?: 'C:/Program Files') . '/Windows Defender/MpCmdRun.exe';
        // the newest platform, else the one Windows came with
        $newest = count($found) > 1 ? array_values($found)[count($found) - 2] : $found[0];

        return is_file($newest) ? $newest : null;
    }

    /**
     * All the files at once, and one by one only when that finds something.
     *
     * @param array<string, array{name: string, content: string}> $files
     * @return array<string, string>
     */
    protected static function defender(array $files): array
    {
        $exe = static::defenderPath();
        if ($exe === null) {
            throw new \RuntimeException('Microsoft Defender is not on this server');
        }
        $dir = storage_path('app' . DIRECTORY_SEPARATOR . 'sd-scan-' . bin2hex(random_bytes(8)));
        if (!@mkdir($dir, 0700)) {
            throw new \RuntimeException('no folder to scan in');
        }
        $paths = $out = [];
        try {
            foreach ($files as $hash => $f) {
                $extension = strtolower(pathinfo(strval($f['name']), PATHINFO_EXTENSION));
                $path = $dir . DIRECTORY_SEPARATOR . count($paths) . (preg_match('/^[a-z0-9]{1,8}$/', $extension) ? '.' . $extension : '.bin');
                $paths[$hash] = $path;
                @file_put_contents($path, $f['content']);
            }
            $all = static::defenderRun($exe, $dir);
            foreach ($paths as $hash => $path) {
                clearstatcache(true, $path);
                if (@filesize($path) !== strlen($files[$hash]['content'])) {
                    // the real-time protection took it
                    $out[$hash] = static::INFECTED;
                } else {
                    $out[$hash] = $all === static::CLEAN || count($paths) === 1 ? $all : static::defenderRun($exe, $path);
                }
            }
        } finally {
            foreach ($paths as $path) {
                @unlink($path);
            }
            @rmdir($dir);
        }

        return $out;
    }

    protected static function defenderRun(string $exe, string $path): string
    {
        $process = new Process([$exe, '-Scan', '-ScanType', '3', '-File', $path, '-DisableRemediation'], null, null, null, static::SECONDS);
        $process->run();

        return static::defenderResult(intval($process->getExitCode()), $process->getOutput());
    }

    /** 0: nothing found. 2: found, or the scan failed: the text tells which. */
    public static function defenderResult(int $code, string $text): string
    {
        if ($code === 0) {
            return static::CLEAN;
        }

        return $code === 2 && preg_match('/found [1-9]\d* threat|LIST OF DETECTED THREATS/i', $text) === 1 ? static::INFECTED : static::ERROR;
    }
}
