<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\PublicRoutes;
use App\Plugins\ExmentSupportDesk\Tokens;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The links of the public pages to a document. Only a hash is kept, and the row is
 * deleted when its time is over (on the next use, and by the batch): the document is drawn
 * when it is downloaded, so no file is left behind either.
 */
class Links
{
    const TABLE = 'sd_portal_links';

    /** downloads the document: lives 5 minutes, made when a code was right, for that browser only */
    const DOWNLOAD = 'download';
    const DOWNLOAD_MINUTES = 5;
    /** a page mailed by an agent, with a button that mails a code */
    const CLAIM = 'claim';
    const CLAIM_MINUTES = 1440;
    /** the page that asks for the code */
    const VERIFY = 'verify';
    const VERIFY_MINUTES = 60;

    const MINUTES = [self::DOWNLOAD => self::DOWNLOAD_MINUTES, self::CLAIM => self::CLAIM_MINUTES, self::VERIFY => self::VERIFY_MINUTES];

    /**
     * @param int|null $tokenId the row of sd_tokens the one-time codes belong to
     * @param array<string, mixed> $extra a quote and trial keys asked for together. verify: rows (the applications),
     *     quote (its id), docs, notes; download: docs ([document, table, id]), notes ([word, product])
     */
    public static function issue(string $kind, string $doc, string $table, int $id, ?int $tokenId = null, array $extra = []): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table(static::TABLE)->insert([
            'kind' => $kind,
            'token_hash' => Tokens::hash($token),
            'token_id' => $tokenId,
            'doc' => $doc,
            'target_table' => $table,
            'target_id' => $id,
            'extra' => $extra === [] ? null : json_encode($extra, JSON_UNESCAPED_UNICODE),
            'expires_at' => Carbon::now()->addMinutes(static::MINUTES[$kind]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    /** The row while it lives; a row whose time is over is deleted here. */
    public static function find(string $token, string $kind): ?object
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $row = DB::table(static::TABLE)->where('token_hash', Tokens::hash($token))->where('kind', $kind)->first();
        if (!isset($row)) {
            return null;
        }
        if (Carbon::parse($row->expires_at)->lte(Carbon::now())) {
            static::delete($row);

            return null;
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public static function extra(object $row): array
    {
        return (array) json_decode(strval($row->extra ?? ''), true);
    }

    public static function delete(object $row): void
    {
        DB::table(static::TABLE)->where('id', $row->id)->delete();
    }

    public static function purge(): int
    {
        return hasTable(static::TABLE) ? DB::table(static::TABLE)->where('expires_at', '<=', Carbon::now())->delete() : 0;
    }

    public static function url(string $kind, string $token): string
    {
        return PublicRoutes::url([static::DOWNLOAD => 'get', static::CLAIM => 'document', static::VERIFY => 'trial/verify'][$kind], $token);
    }
}
