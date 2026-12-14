<?php

namespace App\Plugins\ExmentAssets;

/**
 * The rules of lending and returning, without Exment (tested by tools/test-lending.php):
 * which assets can be lent, what a lending writes, what a return writes, and which lendings are
 * late or due soon.
 *
 * The statuses are those of the asset pack (asset_item.status): in_use, stock, lending, repair,
 * disposed. An asset can be lent while it is in stock or in use; lending it sets "lending" and
 * the person who uses it; returning it sets "stock" and clears that person.
 */
class Lending
{
    const STATUS_IN_USE = 'in_use';
    const STATUS_STOCK = 'stock';
    const STATUS_LENDING = 'lending';
    const STATUS_REPAIR = 'repair';
    const STATUS_DISPOSED = 'disposed';

    /** The statuses an asset can be lent from. */
    const LENDABLE = [self::STATUS_STOCK, self::STATUS_IN_USE];

    /** Days before the due date that count as "due soon". */
    const SOON_DAYS = 7;

    /** The longest lending the screen accepts, in days. */
    const MAX_DAYS = 366;

    public static function lendable(?string $status): bool
    {
        return in_array(strval($status), static::LENDABLE, true);
    }

    /**
     * A date typed on the screen, as Y-m-d (null: not a date).
     *
     * @param mixed $value
     */
    public static function date($value): ?string
    {
        $value = trim(strval($value));
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $m) !== 1 || !checkdate(intval($m[2]), intval($m[3]), intval($m[1]))) {
            return null;
        }

        return $value;
    }

    /**
     * What a lending writes, or the error.
     *
     * @param array<string, mixed> $asset   the values of the asset (status)
     * @param array<string, mixed> $input   borrower (user id), due_date, note
     * @param string $today                 Y-m-d
     * @return array{ok: bool, error?: string, lending?: array<string, mixed>, asset?: array<string, mixed>}
     */
    public static function lend(array $asset, array $input, string $today): array
    {
        if (!static::lendable(isset($asset['status']) ? strval($asset['status']) : null)) {
            return ['ok' => false, 'error' => 'not_lendable'];
        }
        $borrower = trim(strval($input['borrower'] ?? ''));
        if (!ctype_digit($borrower) || intval($borrower) <= 0) {
            return ['ok' => false, 'error' => 'borrower'];
        }
        $due = static::date($input['due_date'] ?? '');
        if ($due === null || $due < $today || static::days($today, $due) > static::MAX_DAYS) {
            return ['ok' => false, 'error' => 'due_date'];
        }
        $note = mb_substr(trim(strval($input['note'] ?? '')), 0, 1000);

        return [
            'ok' => true,
            'lending' => [
                'borrower' => intval($borrower),
                'lend_date' => $today,
                'due_date' => $due,
                'note' => $note === '' ? null : $note,
            ],
            'asset' => ['status' => static::STATUS_LENDING, 'user' => intval($borrower)],
        ];
    }

    /**
     * What a return writes, or the error.
     *
     * @param array<string, mixed> $lending the values of the lending (return_date)
     * @param string $today                 Y-m-d
     * @return array{ok: bool, error?: string, lending?: array<string, mixed>, asset?: array<string, mixed>}
     */
    public static function giveBack(array $lending, string $today): array
    {
        if (!empty($lending['return_date'])) {
            return ['ok' => false, 'error' => 'returned'];
        }

        return [
            'ok' => true,
            'lending' => ['return_date' => $today],
            'asset' => ['status' => static::STATUS_STOCK, 'user' => null],
        ];
    }

    /**
     * Whether a lending is open (not returned), late, or due soon.
     *
     * @param array<string, mixed> $lending
     */
    public static function state(array $lending, string $today): string
    {
        if (!empty($lending['return_date'])) {
            return 'returned';
        }
        $due = static::date($lending['due_date'] ?? '');
        if ($due === null) {
            return 'open';
        }
        if ($due < $today) {
            return 'late';
        }

        return static::days($today, $due) <= static::SOON_DAYS ? 'soon' : 'open';
    }

    /** Days from one Y-m-d to another. */
    public static function days(string $from, string $to): int
    {
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($a === false || $b === false) {
            return 0;
        }

        return intval($a->diff($b)->format('%r%a'));
    }

    /**
     * The open lendings, the late ones first, then by due date.
     *
     * @param array<int, array<string, mixed>> $lendings
     * @return array<int, array<string, mixed>> each with 'state'
     */
    public static function open(array $lendings, string $today): array
    {
        $out = [];
        foreach ($lendings as $lending) {
            $state = static::state($lending, $today);
            if ($state !== 'returned') {
                $out[] = $lending + ['state' => $state];
            }
        }
        usort($out, function ($a, $b) {
            $rank = ['late' => 0, 'soon' => 1, 'open' => 2];
            $c = $rank[$a['state']] <=> $rank[$b['state']];

            return $c !== 0 ? $c : strcmp(strval($a['due_date'] ?? '9999'), strval($b['due_date'] ?? '9999'));
        });

        return $out;
    }

    /**
     * The numbers of the home: the assets by status (the disposed ones not in the total).
     *
     * @param array<int, string|null> $statuses the status of each asset
     * @return array{total: int, by_status: array<string, int>}
     */
    public static function counts(array $statuses): array
    {
        $by = [];
        $total = 0;
        foreach ($statuses as $status) {
            $status = strval($status);
            $by[$status] = ($by[$status] ?? 0) + 1;
            if ($status !== static::STATUS_DISPOSED) {
                $total++;
            }
        }

        return ['total' => $total, 'by_status' => $by];
    }
}
