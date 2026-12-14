<?php

namespace App\Plugins\ExmentGroupware;

if (!class_exists('App\\Plugins\\ExmentGroupware\\IbisOffice', false)) {
    require_once __DIR__ . '/IbisOffice.php';
}

/**
 * A Word, Excel or PowerPoint file attached to a record, as the Office editor
 * reads it.
 *
 * The editor reads the bytes of the file with fetch(). Exment's own address
 * of an attachment (files/{uuid}) answers, on a storage with temporary URLs
 * (Amazon S3), with a redirect to the storage: the browser then asks the
 * storage itself, which does not allow the site (CORS), and the file never
 * opens. The plugin's address file/{uuid} sends the bytes from the site
 * itself, read from the storage piece by piece, the same for a local disk and
 * for S3.
 *
 * Who may read it is decided as Exment decides it for files/{uuid}
 * (FileController::downloadFile: File::getData and the record's
 * hasPermissionData), only stricter: a file attached to a record of a table
 * that still exists, which this user may read, and that the editor opens.
 * The file is found by its uuid only; its path is the one Exment stored.
 */
class OfficeAttachment
{
    public const CONTENT_TYPES = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /**
     * The attachment and the record it hangs on, or null when there is none
     * this user may read in the editor.
     *
     * @param mixed $uuid
     * @return array{0: \Exceedone\Exment\Model\File, 1: \Exceedone\Exment\Model\CustomValue}|null
     */
    public static function find($uuid): ?array
    {
        $uuid = strval($uuid);
        // a uuid, with or without the extension Exment's links may add
        if (!preg_match('/\A[0-9A-Za-z\-]{1,64}(\.[0-9A-Za-z]{1,10})?\z/', $uuid)) {
            return null;
        }
        $file = \Exceedone\Exment\Model\File::getData([$uuid, pathinfo($uuid, PATHINFO_FILENAME)]);
        if (!$file || !isset($file->parent_id) || !isset($file->parent_type)) {
            return null;
        }
        $custom_table = \Exceedone\Exment\Model\CustomTable::getEloquent($file->parent_type);
        if (!isset($custom_table) || !$custom_table->hasPermissionData($file->parent_id)) {
            return null;
        }
        $record = $custom_table->getValueModel($file->parent_id);
        if (!isset($record) || !IbisOffice::opens(strval($file->filename))) {
            return null;
        }

        return [$file, $record];
    }

    /**
     * The headers of the file sent to the editor: a download (never shown in
     * the page), not guessed from the bytes, not kept by the browser (a save
     * changes it under the same address).
     *
     * @return array<string, string>
     */
    public static function headers(string $filename, ?int $size): array
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $fallback = preg_replace('/[^\x20-\x7E]|[\\\\"%\/;]/', '_', $filename) ?: 'file';
        $headers = [
            'Content-Type' => static::CONTENT_TYPES[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ];
        if (isset($size) && $size >= 0) {
            $headers['Content-Length'] = strval($size);
        }

        return $headers;
    }

    /**
     * The size of the file on the disk, or null when the disk cannot tell.
     *
     * @param mixed $disk \Illuminate\Contracts\Filesystem\Filesystem
     */
    public static function size($disk, string $path): ?int
    {
        try {
            $size = $disk->size($path);
            return is_numeric($size) ? intval($size) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Write the file to the output piece by piece: the whole file is never
     * in memory (an output buffer would keep it there again, so they are
     * closed first).
     *
     * @param mixed $disk \Illuminate\Contracts\Filesystem\Filesystem
     */
    public static function send($disk, string $path, bool $closeBuffers = true): void
    {
        $stream = $disk->readStream($path);
        if (!is_resource($stream)) {
            return;
        }
        if ($closeBuffers) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
        }
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    break;
                }
                echo $chunk;
                flush();
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * The SHA-256 of the file, read piece by piece (the version the editor
     * starts from; a save made from another one is refused).
     *
     * @param mixed $disk \Illuminate\Contracts\Filesystem\Filesystem
     */
    public static function hash($disk, string $path): string
    {
        $stream = $disk->readStream($path);
        if (!is_resource($stream)) {
            return hash('sha256', strval($disk->get($path)));
        }
        try {
            $ctx = hash_init('sha256');
            hash_update_stream($ctx, $stream);

            return hash_final($ctx);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
