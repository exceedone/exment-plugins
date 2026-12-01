<?php

namespace App\Plugins\ExmentPMBacklog;

use Illuminate\Support\Facades\DB;

/**
 * The table of the old and new addresses of a connection: each Backlog issue, Wiki page and shared
 * file taken, with its address in Backlog and its address in Exment. After a move to Exment, the
 * links written to Backlog (in mails, documents, chats, other systems) can be put right with it.
 *
 * - Issues: `https://<space>/view/<KEY>` -> the issue in its project (`#issue-<KEY>`).
 * - Wiki pages: `https://<space>/alias/wiki/<id>` and `https://<space>/wiki/<PROJECT>/<name>` -> the
 *   page in its project (`#wiki-<id>`).
 * - Shared files: `https://<space>/file/<PROJECT>/<path>` -> the file in the file server.
 *
 * One line per old address. A row deleted in Exment since, or a Wiki page or file taken before its
 * whole name was kept, has what can be told; the new address is empty when the row is gone.
 */
class UrlMap
{
    /** The kinds of links in the table, and the word in its first column. */
    const KINDS = ['issue' => 'issue', 'wiki' => 'wiki', 'file' => 'file'];

    /**
     * The lines of the table.
     *
     * @param \Closure(string, int): ?string $newUrl the address in Exment of a row (kind, Exment id)
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}> [kind, old address, new address, Backlog key or path]
     */
    public static function rows(object $conn, \Closure $newUrl): array
    {
        $base = rtrim(trim(strval($conn->space_url)), '/');
        $project = strtoupper(strval($conn->backlog_project_key));
        $links = DB::table(Links::TABLE)
            ->where('connection_id', intval($conn->id))
            ->whereIn('kind', array_keys(static::KINDS))
            ->orderBy('kind')->orderBy('backlog_id')
            ->get();

        $rows = [];
        foreach ($links as $link) {
            $new = strval($newUrl(strval($link->kind), intval($link->exment_id)) ?? '');
            foreach (static::oldUrls($base, $project, $link) as $old) {
                $rows[] = [static::KINDS[$link->kind], $old, $new, strval($link->backlog_path ?? '') !== '' ? strval($link->backlog_path) : strval($link->backlog_key ?? '')];
            }
        }

        return $rows;
    }

    /**
     * The addresses of a link in Backlog.
     *
     * @return array<int, string>
     */
    public static function oldUrls(string $base, string $project, object $link): array
    {
        $key = strval($link->backlog_key ?? '');
        $path = strval($link->backlog_path ?? '');
        switch (strval($link->kind)) {
            case 'issue':
                return $key !== '' ? [$base . '/view/' . rawurlencode($key)] : [];
            case 'wiki':
                $urls = [$base . '/alias/wiki/' . intval($link->backlog_id)];
                if ($path !== '') {
                    $urls[] = $base . '/wiki/' . rawurlencode($project) . '/' . static::encodePath($path);
                }
                return $urls;
            case 'file':
                return $path !== '' ? [$base . '/file/' . rawurlencode($project) . '/' . static::encodePath($path)] : [];
        }

        return [];
    }

    /** Each part of a path encoded, the "/" kept. */
    public static function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', trim($path, '/'))));
    }

    /**
     * The address in Exment of a row: ExmentPM's address of the issue or the Wiki page in its project,
     * and the file server's page of a file. Null when the row is gone.
     */
    public static function exmentUrl(string $kind, int $exmentId, ?int $workspaceId): ?string
    {
        if ($kind === 'file') {
            return $workspaceId ? admin_urls('file_server', $workspaceId, 'nodes', $exmentId) : null;
        }
        $table = Pm::table($kind === 'wiki' ? 'wiki_table' : 'issue_table');
        $row = $table ? $table->getValueModel()->newQueryWithoutScopes()->find($exmentId) : null;
        $def = 'App\\Plugins\\ExmentPM\\PortalDefinition';
        if (!$row || !class_exists($def)) {
            return null;
        }

        return $def::portalRecordUrl($row);
    }

    /**
     * The table as CSV (UTF-8 with its mark, so a spreadsheet reads the Japanese).
     *
     * @param array<int, array<int, string>> $rows
     */
    public static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['kind', 'backlog_url', 'exment_url', 'backlog_key_or_path'], ',', '"', '');
        foreach ($rows as $row) {
            // a cell that a spreadsheet would read as a formula is written as text (also after a tab
            // or a carriage return, which a spreadsheet may skip)
            $row = array_map(function ($cell) {
                return preg_match('/^[=+\-@\t\r]/', $cell) ? "'" . $cell : $cell;
            }, $row);
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);
        $csv = strval(stream_get_contents($out));
        fclose($out);

        return $csv;
    }
}
