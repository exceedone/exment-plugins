<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The address of a punch, from the Geospatial Information Authority of Japan (国土地理院): its
 * reverse geocoder turns a point into the code of the municipality and the name of the town
 * (大字・町丁目). The name of the municipality comes from the table resources/muni.php, made from
 * the list the GSI publishes (maps.gsi.go.jp/js/muni.js). Only the latitude and longitude are
 * sent, nothing about the person. A point outside Japan, a slow answer or no network gives no
 * address, and the punch goes on without it.
 */
class Geocoder
{
    const URL = 'https://mreversegeocoder.gsi.go.jp/reverse-geocoder/LonLatToAddress';

    const TIMEOUT = 3;

    /** @var array<string, string>|null */
    protected static $muni = null;

    public static function address(float $lat, float $lng): string
    {
        try {
            $res = \Illuminate\Support\Facades\Http::timeout(static::TIMEOUT)->acceptJson()
                ->get(static::URL, ['lat' => number_format($lat, 6, '.', ''), 'lon' => number_format($lng, 6, '.', '')]);
            if (!$res->successful()) {
                return '';
            }
            $r = $res->json('results');
            if (!is_array($r)) {
                return '';
            }

            return static::format(strval($r['muniCd'] ?? ''), strval($r['lv01Nm'] ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** 13104 + 西新宿二丁目 → 東京都新宿区西新宿二丁目 ("－" is the GSI's "no town") */
    public static function format(string $code, string $town): string
    {
        $town = in_array($town, ['－', '-', ''], true) ? '' : $town;
        $code = ltrim($code, '0');
        $muni = static::muni()[$code] ?? '';

        return mb_substr($muni . $town, 0, 100);
    }

    /** @return array<string, string> code without the leading zero => 都道府県＋市区町村 */
    protected static function muni(): array
    {
        if (static::$muni === null) {
            $f = __DIR__ . '/resources/muni.php';
            static::$muni = is_file($f) ? (array) include $f : [];
        }

        return static::$muni;
    }
}
