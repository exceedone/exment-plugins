<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The places where people may clock (screen 16): a name, a point and a radius in metres. A punch
 * with a place from the phone is matched to them when it is made, and what was found is kept on
 * the day (the name of the place, or 範囲外 with the nearest place), so a place moved or removed
 * later does not change the days before. With no place registered nothing is judged.
 */
class Places
{
    const LIMIT = 200;

    const OUTSIDE = '範囲外';

    /** kept for a punch from the phone page that came without a place (refused, no GPS): not outside, nobody knows */
    const NO_POINT = '位置なし';

    /** what an earlier version kept for it */
    const NO_POINT_BEFORE = '範囲外（位置を取れず）';

    /** @return array<int, array{id: int, name: string, lat: float, lng: float, radius: int, note: string}> */
    public static function all(): array
    {
        $table = Att::table(Att::T_PLACE);
        if (!isset($table)) {
            return [];
        }
        $result = [];
        foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->limit(static::LIMIT)->get() as $row) {
            $v = (array) $row->value;
            $result[] = [
                'id' => intval($row->id),
                'name' => strval($v['place_name'] ?? ''),
                'lat' => floatval($v['latitude'] ?? 0),
                'lng' => floatval($v['longitude'] ?? 0),
                'radius' => intval($v['radius_m'] ?? 0),
                'note' => strval($v['note'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Add a place (id null) or change one.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function save(?int $id, array $in): array
    {
        $name = trim(Att::text($in['name'] ?? ''));
        $p = Calc::place($in['lat'] ?? null, $in['lng'] ?? null, 0);
        $radius = is_numeric($in['radius'] ?? null) ? intval($in['radius']) : 0;
        if ($name === '' || mb_strlen($name) > 50) {
            return ['ok' => false, 'error' => 'place_name'];
        }
        if (!isset($p)) {
            return ['ok' => false, 'error' => 'place_point'];
        }
        if ($radius < 10 || $radius > 10000) {
            return ['ok' => false, 'error' => 'place_radius'];
        }
        $table = Att::table(Att::T_PLACE);
        $row = isset($id) ? $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->first() : $table->getValueModel();
        if (!isset($row)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $row->setValue(['place_name' => $name, 'latitude' => $p['lat'], 'longitude' => $p['lng'], 'radius_m' => $radius, 'note' => mb_substr(trim(Att::text($in['note'] ?? '')), 0, 200)]);
        $row->save();

        return ['ok' => true];
    }

    public static function delete(int $id): bool
    {
        $row = Att::table(Att::T_PLACE)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->first();
        if (!isset($row)) {
            return false;
        }
        $row->delete();

        return true;
    }

    /**
     * What a punch at this point is: the name of the place it is in (the nearest when in more than
     * one), 範囲外（<nearest> まで <distance>） outside all, or, with no place registered, the point
     * itself (位置 35.68124, 139.76712（誤差 約 20 m）): the place is kept for everyone, a
     * salesperson on the move too, and a place is registered only to be judged against.
     * The accuracy of the phone counts in its favour, up to 100 m.
     */
    public static function judge(float $lat, float $lng, int $accuracy, ?array $places = null): string
    {
        $places = $places ?? static::all();
        if (count($places) === 0) {
            return '位置 ' . number_format($lat, 5, '.', '') . ', ' . number_format($lng, 5, '.', '') . '（誤差 約 ' . Calc::meters(max(0, $accuracy)) . '）';
        }
        $best = null;
        foreach ($places as $pl) {
            $d = Calc::distance($lat, $lng, $pl['lat'], $pl['lng']);
            $gap = $d - $pl['radius'];
            if ($best === null || $gap < $best['gap']) {
                $best = ['name' => $pl['name'], 'd' => $d, 'gap' => $gap];
            }
        }
        if ($best['gap'] <= min(100, max(0, $accuracy))) {
            return $best['name'];
        }

        return static::OUTSIDE . '（' . $best['name'] . ' まで ' . Calc::meters($best['d']) . '）';
    }

    /**
     * What is kept by judge(), in the language of the user: the row keeps it in Japanese. The name
     * of a place stays as it is.
     */
    public static function label(string $area): string
    {
        if (preg_match('/^' . static::OUTSIDE . '（(.*) まで ([^）]+)）$/us', $area, $m)) {
            return Att::trans('area_outside', ['name' => $m[1], 'far' => $m[2]]);
        }
        if (preg_match('/^位置 (-?[0-9.]+, -?[0-9.]+)（誤差 約 ([^）]+)）$/u', $area, $m)) {
            return Att::trans('area_point', ['point' => $m[1], 'within' => $m[2]]);
        }

        return $area;
    }

    public static function isOutside(string $area): bool
    {
        return str_starts_with($area, static::OUTSIDE) && $area !== static::NO_POINT_BEFORE;
    }

    public static function hasNoPoint(string $area): bool
    {
        return in_array($area, [static::NO_POINT, static::NO_POINT_BEFORE], true);
    }
}
