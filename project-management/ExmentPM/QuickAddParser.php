<?php

namespace App\Plugins\ExmentPM;

/**
 * Quick add in plain words: one line such as
 *
 *   明日 15時 見積を送る #営業案件 @山田 !1
 *   send the quote tomorrow 3pm #sales @yamada p1
 *
 * read into a due date and time, a project (#name), assignees (@name), a priority (!1 to !4,
 * p1 to p4) and the title (whatever is left). Plain PHP: no Exment, no Laravel, no database, so
 * tools/test-pm-quick-add.php runs it as it is. The names are matched by match(), against the
 * lists the caller gives (the projects the user may add to, the people who may be assigned);
 * two names that fit as well as each other are given back as a question, never guessed.
 *
 * The words are separated by spaces. A date word may carry its time (明日15時, 来週月曜10:00) and
 * a particle after it (明日まで, 金曜までに). Japanese written without spaces is cut where a date,
 * a time or a repeat meets the other words (明日15時見積を送る: 明日15時 / 見積を送る; also at the
 * end: 見積を送る明日); the pieces go back together, with no space, when a part is taken off.
 * The dates are the user's: $now is the user's clock in the user's time zone, and "today" is
 * the date of $now there.
 *
 * A repeat (毎週月曜, 毎月第2火曜, every 3 days: QuickAddRepeat) is a part of its own (repeat).
 * The due date is then its first date from today on (or from the date written with it), and a
 * rule that the schedules cannot say is a part with an error, never a nearby rule.
 */
class QuickAddParser
{
    /** The kinds of the parts read, in the order the preview shows them. */
    const KINDS = ['repeat', 'due', 'time', 'project', 'assignee', 'priority'];

    /** The most people one line may name. */
    const MAX_ASSIGNEES = 10;

    /** A name is matched only up to this length (a longer word is nobody's name). */
    const MAX_NAME = 100;

    const WEEKDAYS_JA = ['月' => 1, '火' => 2, '水' => 3, '木' => 4, '金' => 5, '土' => 6, '日' => 7];

    const WEEKDAYS_EN = [
        'mon' => 1, 'monday' => 1,
        'tue' => 2, 'tues' => 2, 'tuesday' => 2,
        'wed' => 3, 'weds' => 3, 'wednesday' => 3,
        'thu' => 4, 'thur' => 4, 'thurs' => 4, 'thursday' => 4,
        'fri' => 5, 'friday' => 5,
        'sat' => 6, 'saturday' => 6,
        'sun' => 7, 'sunday' => 7,
    ];

    const MONTHS_EN = [
        'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3,
        'apr' => 4, 'april' => 4, 'may' => 5, 'jun' => 6, 'june' => 6, 'jul' => 7, 'july' => 7,
        'aug' => 8, 'august' => 8, 'sep' => 9, 'sept' => 9, 'september' => 9,
        'oct' => 10, 'october' => 10, 'nov' => 11, 'november' => 11, 'dec' => 12, 'december' => 12,
    ];

    /**
     * Read one line.
     *
     * @param string $text what the user typed
     * @param \DateTimeImmutable $now the user's clock, in the user's time zone
     * @param array<int, string> $drop the parts the user took off the preview, as "kind:text"
     *        (chipId()): their words stay in the title
     * @return array{title: string, parts: array<int, array<string, mixed>>, repeat: bool}
     *         parts: kind, text (as typed), value (due Y-m-d, time H:i, project / assignee the
     *         name, priority 1-9: the n-th of the list, one past it is an error; repeat: the
     *         form of the schedule and its plan, QuickAddRepeat::plan), id (chipId)
     */
    public static function parse(string $text, \DateTimeImmutable $now, array $drop = []): array
    {
        $drop = array_flip(array_map('strval', $drop));
        [$words, $glued] = static::pieces($text, $now);
        $n = count($words);
        // the title: [word, glued to the word before it]
        $title = [];
        $parts = [];
        $have = ['due' => false, 'time' => false, 'project' => false, 'priority' => false, 'repeat' => false];
        $assignees = 0;
        $repeat = false;
        $lastInTitle = -2;
        $toTitle = function (int $from, int $to) use (&$title, &$lastInTitle, $words, $glued) {
            for ($k = $from; $k <= $to; $k++) {
                // glued again only to the piece it was cut from
                $title[] = [$words[$k], !empty($glued[$k]) && $lastInTitle === $k - 1];
                $lastInTitle = $k;
            }
        };

        $take = function (string $kind, string $typed, $value) use (&$parts, $drop): bool {
            $id = static::chipId($kind, $typed);
            if (isset($drop[$id])) {
                return false;
            }
            $parts[] = ['kind' => $kind, 'text' => $typed, 'value' => $value, 'id' => $id];

            return true;
        };

        for ($i = 0; $i < $n; $i++) {
            $w = $words[$i];
            $plain = static::plain($w);

            // a repeat (毎週 金曜 is one, every 2nd tuesday is one)
            $rep = static::repeatAt($words, $i, $now);
            if ($rep !== null) {
                [$used, $form, $time] = $rep;
                $typed = implode(' ', array_slice($words, $i, $used));
                $repeat = true;
                if (!$have['repeat'] && !isset($drop[static::chipId('repeat', $typed)])
                    && ($time === null || (!$have['time'] && !isset($drop[static::chipId('time', $typed)])))) {
                    $take('repeat', $typed, $form);
                    $have['repeat'] = true;
                    if ($time !== null) {
                        // one word with both (毎週月曜10時) is one chip of each, dropped together
                        $take('time', $typed, $time);
                        $have['time'] = true;
                    }
                } else {
                    // taken off, or a second one: the words stay in the title, not read as a date
                    $toTitle($i, $i + $used - 1);
                }
                $i += $used - 1;
                continue;
            }

            // #project, #"two words"
            if (!$have['project'] && preg_match('/^[#＃](.+)$/u', $w, $m)) {
                [$name, $used] = static::quoted($m[1], $words, $i);
                $typed = implode(' ', array_slice($words, $i, $used + 1));
                if ($name !== '' && mb_strlen($name) <= self::MAX_NAME && $take('project', $typed, $name)) {
                    $have['project'] = true;
                    $i += $used;
                    continue;
                }
            }

            // @person, @"two words"
            if ($assignees < self::MAX_ASSIGNEES && preg_match('/^[@＠](.+)$/u', $w, $m)) {
                [$name, $used] = static::quoted($m[1], $words, $i);
                $typed = implode(' ', array_slice($words, $i, $used + 1));
                if ($name !== '' && mb_strlen($name) <= self::MAX_NAME && $take('assignee', $typed, $name)) {
                    $assignees++;
                    $i += $used;
                    continue;
                }
            }

            // !1 - !4, p1 - p4 (up to 9: one past the list is told, not left in the title)
            if (!$have['priority'] && preg_match('/^(?:!|p)([1-9])$/i', $plain, $m)) {
                if ($take('priority', $w, intval($m[1]))) {
                    $have['priority'] = true;
                    continue;
                }
            }

            // a date, a time, or both, over one word or a few (next monday, dec 3, 3 pm)
            if (!$have['due'] || !$have['time']) {
                $hit = static::dateAt($words, $i, $now);
                if ($hit !== null) {
                    [$used, $date, $time] = $hit;
                    $typed = implode(' ', array_slice($words, $i, $used));
                    // a part already taken: the words stay in the title
                    $wantDate = $date !== null && !$have['due'];
                    $wantTime = $time !== null && !$have['time'];
                    if (($date === null || $wantDate) && ($time === null || $wantTime)) {
                        $ok = false;
                        if ($wantDate && $wantTime) {
                            // one word with both (明日15時) is one chip of each, dropped together
                            if (!isset($drop[static::chipId('due', $typed)]) && !isset($drop[static::chipId('time', $typed)])) {
                                $take('due', $typed, $date);
                                $take('time', $typed, $time);
                                $have['due'] = $have['time'] = true;
                                $ok = true;
                            }
                        } elseif ($wantDate) {
                            $ok = $take('due', $typed, $date);
                            $have['due'] = $have['due'] || $ok;
                        } elseif ($wantTime) {
                            $ok = $take('time', $typed, $time);
                            $have['time'] = $have['time'] || $ok;
                        }
                        if ($ok) {
                            $i += $used - 1;
                            continue;
                        }
                    }
                }
            }

            $toTitle($i, $i);
        }

        // a repeat: the due date is its first date from today on, or from the date written with it
        foreach ($parts as $k => $p) {
            if ($p['kind'] !== 'repeat') {
                continue;
            }
            $start = $now->format('Y-m-d');
            foreach ($parts as $q) {
                if ($q['kind'] === 'due') {
                    $start = strval($q['value']);
                }
            }
            $plan = QuickAddRepeat::plan((array) $p['value'], $start);
            $parts[$k]['value'] = ['form' => (array) $p['value']] + $plan;
            if (isset($plan['first'])) {
                $found = false;
                foreach ($parts as $j => $q) {
                    if ($q['kind'] === 'due') {
                        $parts[$j]['value'] = $plan['first'];
                        $found = true;
                    }
                }
                if (!$found) {
                    $parts[] = ['kind' => 'due', 'text' => '', 'value' => $plan['first'], 'id' => static::chipId('due', ''), 'implied' => true];
                    $have['due'] = true;
                }
            }
        }

        // a time with no date is today's
        if ($have['time'] && !$have['due']) {
            foreach ($parts as $p) {
                if ($p['kind'] === 'time') {
                    $parts[] = ['kind' => 'due', 'text' => '', 'value' => $now->format('Y-m-d'), 'id' => static::chipId('due', ''), 'implied' => true];
                    break;
                }
            }
        }

        usort($parts, function ($a, $b) {
            return array_search($a['kind'], self::KINDS, true) <=> array_search($b['kind'], self::KINDS, true);
        });

        $joined = '';
        foreach ($title as [$word, $glue]) {
            $joined .= ($joined === '' || $glue ? '' : ' ') . $word;
        }

        return ['title' => trim($joined), 'parts' => array_values($parts), 'repeat' => $repeat];
    }

    /** The id of a part in the preview: its kind and the words it was read from. */
    public static function chipId(string $kind, string $typed): string
    {
        return $kind . ':' . $typed;
    }

    /**
     * The user's clock: now in the time zone (an unknown zone: the server's).
     *
     * @param int|null $timestamp for the tests
     */
    public static function nowIn(string $zone, ?int $timestamp = null): \DateTimeImmutable
    {
        try {
            $tz = new \DateTimeZone($zone !== '' ? $zone : date_default_timezone_get());
        } catch (\Throwable $e) {
            $tz = new \DateTimeZone(date_default_timezone_get());
        }
        $at = new \DateTimeImmutable('@' . ($timestamp ?? time()));

        return $at->setTimezone($tz);
    }

    /**
     * Who or which project a name means.
     *
     * Each candidate is ['id' => ..., 'names' => [the name, the code, ...]]. The best fit wins:
     * the whole name, then the start of a name, then a part of it, then its letters in order
     * (hi → 東京本社 no, ywd → yamada). Two or more candidates with the same best fit are a
     * question (many), never a guess.
     *
     * @param array<int, array{id: mixed, names: array<int, string>}> $candidates
     * @return array{state: string, id?: mixed, ids?: array<int, mixed>}
     *         state one (id), many (ids, the best first, at most 8) or none
     */
    public static function match(string $needle, array $candidates): array
    {
        $q = static::key($needle);
        if ($q === '') {
            return ['state' => 'none'];
        }
        $best = 0;
        $found = [];
        foreach ($candidates as $c) {
            $score = 0;
            foreach ((array) ($c['names'] ?? []) as $name) {
                $k = static::key(strval($name));
                if ($k === '') {
                    continue;
                }
                if ($k === $q) {
                    $s = 4;
                } elseif (strpos($k, $q) === 0) {
                    $s = 3;
                } elseif (strpos($k, $q) !== false) {
                    $s = 2;
                } elseif (mb_strlen($q) >= 2 && static::inOrder($q, $k)) {
                    $s = 1;
                } else {
                    $s = 0;
                }
                $score = max($score, $s);
            }
            if ($score === 0) {
                continue;
            }
            if ($score > $best) {
                $best = $score;
                $found = [];
            }
            if ($score === $best) {
                $found[] = $c['id'];
            }
        }
        $found = array_values(array_unique($found, SORT_REGULAR));
        if (count($found) === 1) {
            return ['state' => 'one', 'id' => $found[0]];
        }
        if (empty($found)) {
            return ['state' => 'none'];
        }

        return ['state' => 'many', 'ids' => array_slice($found, 0, 8)];
    }

    /** A name as it is compared: half-width letters and digits, lower case, no spaces or dots. */
    public static function key(string $s): string
    {
        if (function_exists('mb_convert_kana')) {
            $s = mb_convert_kana($s, 'asKV', 'UTF-8');
        }
        $s = mb_strtolower($s, 'UTF-8');

        return strval(preg_replace('/[\s_\-・．.　]+/u', '', $s));
    }

    // ---- the words -------------------------------------------------------------------------

    /** @return array<int, string> */
    protected static function words(string $text): array
    {
        $text = trim(strval(preg_replace('/[\s\x{3000}]+/u', ' ', $text)));

        return $text === '' ? [] : explode(' ', $text);
    }

    /** A date, a time and the particle after them, at the start or the end of Japanese words. */
    const JA_DATE = '(?:今日|本日|明後日|明日|(?:今週|来週|再来週)の?[月火水木金土日](?:曜日|曜)?|再来週|来週|[月火水木金土日](?:曜日|曜)'
        . '|(?:今|来)?月末|(?:今月|来月)\d{1,2}日|\d{4}年\d{1,2}月\d{1,2}日|\d{1,2}月\d{1,2}日|\d{4}[\/\-]\d{1,2}[\/\-]\d{1,2}'
        . '|\d{1,2}\/\d{1,2}(?![\d\/])|\d{1,3}日後|\d{1,2}週間後)';
    const JA_TIME = '(?:(?:午前|午後)?\d{1,2}時(?:半|\d{1,2}分)?|\d{1,2}:\d{2})';
    const JA_PARTICLE = '(?:までに|まで|迄に|迄|には|に|は|から)?';

    /**
     * The words, and Japanese words cut where a date, a time or a repeat meets the rest
     * (明日15時見積を送る: 明日15時 + 見積を送る).
     *
     * @return array{0: array<int, string>, 1: array<int, bool>} the pieces, and whether each is
     *         glued to the one before it (no space between them as typed)
     */
    protected static function pieces(string $text, \DateTimeImmutable $now): array
    {
        $out = [];
        $glued = [];
        foreach (static::words($text) as $w) {
            foreach (static::splitJa($w, $now) as $k => $piece) {
                $out[] = $piece;
                $glued[] = $k > 0;
            }
        }

        return [$out, $glued];
    }

    /** @return array<int, string> one word, or its pieces */
    protected static function splitJa(string $w, \DateTimeImmutable $now, int $depth = 0): array
    {
        if ($depth > 4 || mb_strlen($w) < 3 || preg_match('/^[#＃@＠!！]/u', $w) || !preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $w)) {
            return [$w];
        }
        $p = static::plain($w);
        $len = mb_strlen($p);
        // a whole word that is a date, a time or a repeat is not cut (毎週月曜, 来週月曜10:00)
        $today = new \DateTimeImmutable('2026-01-05');
        if (QuickAddRepeat::ja($p, $today) !== null || static::oneWord($p, $today) !== null) {
            return [$w];
        }
        $n = static::leadJa($p, $now);
        if ($n > 0 && $n < $len) {
            return array_merge([mb_substr($w, 0, $n)], static::splitJa(mb_substr($w, $n), $now, $depth + 1));
        }
        $m = static::tailJa($p, $now);
        if ($m > 0 && $m < $len) {
            return array_merge(static::splitJa(mb_substr($w, 0, $len - $m), $now, $depth + 1), [mb_substr($w, $len - $m)]);
        }

        return [$w];
    }

    /** Whether $s starts (or, $end, ends) with a Japanese letter: a place a word may be cut. */
    protected static function cjkAt(string $s, bool $end = false): bool
    {
        return preg_match($end ? '/[\p{Han}\p{Hiragana}\p{Katakana}ー々]$/u' : '/^[\p{Han}\p{Hiragana}\p{Katakana}ー々]/u', $s) === 1;
    }

    /** The length of a date, a time or a repeat at the start of $p that the rest may be cut from (0: none). */
    protected static function leadJa(string $p, \DateTimeImmutable $now): int
    {
        $today = new \DateTimeImmutable('2026-01-05');
        $len = mb_strlen($p);
        if (QuickAddRepeat::startsJa($p)) {
            if (QuickAddRepeat::ja($p, $today) !== null) {
                // the whole word is one
                return 0;
            }
            // the longest repeat that is followed by other words (毎週水やり: 毎週, not 毎週水)
            for ($k = $len - 1; $k >= 2; $k--) {
                $pre = mb_substr($p, 0, $k);
                $rest = mb_substr($p, $k);
                $r = QuickAddRepeat::ja($pre, $today);
                if ($r === null || isset($r[0]['error'])) {
                    continue;
                }
                // a day of the week with no 曜 (毎週水, 毎週月水) is cut only at the end of a word
                if (preg_match('/(?:週|[・、,，\/と月火水木金土日])[月火水木金土日]$/u', $pre) || !static::cjkAt($rest)) {
                    continue;
                }

                return in_array(mb_substr($rest, 0, 1), ['の', '末'], true) ? 0 : $k;
            }

            return 0;
        }
        if (preg_match('/^(?:' . self::JA_DATE . '(?:' . self::JA_TIME . ')?|' . self::JA_TIME . ')' . self::JA_PARTICLE . '/u', $p, $m)) {
            $k = mb_strlen($m[0]);
            $rest = mb_substr($p, $k);
            if ($rest !== '' && static::cjkAt($rest) && mb_substr($rest, 0, 1) !== 'の' && static::oneWord($m[0], $today) !== null) {
                return $k;
            }
        }

        return 0;
    }

    /** The length of a date, a time or a repeat at the end of $p that may be cut off (0: none). */
    protected static function tailJa(string $p, \DateTimeImmutable $now): int
    {
        $today = new \DateTimeImmutable('2026-01-05');
        $len = mb_strlen($p);
        // a repeat: from the first 毎 / 隔 / 平日 that starts one reaching the end
        for ($k = 1; $k < $len - 1; $k++) {
            $suffix = mb_substr($p, $k);
            if (!QuickAddRepeat::startsJa($suffix) || !static::cjkAt(mb_substr($p, 0, $k), true)) {
                continue;
            }
            $r = QuickAddRepeat::ja($suffix, $today);
            if ($r !== null && !isset($r[0]['error'])) {
                return $len - $k;
            }
        }
        if (preg_match('/(?:' . self::JA_DATE . '(?:' . self::JA_TIME . ')?|' . self::JA_TIME . ')' . self::JA_PARTICLE . '$/u', $p, $m)) {
            $k = mb_strlen($m[0]);
            $head = mb_substr($p, 0, $len - $k);
            if ($head !== '' && static::cjkAt($head, true) && !preg_match('/[毎隔第]$/u', $head) && static::oneWord($m[0], $today) !== null) {
                return $k;
            }
        }

        return 0;
    }

    /**
     * A repeat starting at word $i: Japanese (one word, or 毎週 / 毎月 / 毎年 and the next word)
     * or English (every … over a few words).
     *
     * @param array<int, string> $words
     * @return array{0: int, 1: array<string, mixed>, 2: ?string}|null words used, the form (or
     *         ['error' => code]), a time written in the same word
     */
    protected static function repeatAt(array $words, int $i, \DateTimeImmutable $now): ?array
    {
        $n = count($words);
        $p = static::plain($words[$i]);
        $today = new \DateTimeImmutable($now->format('Y-m-d'));
        if (QuickAddRepeat::startsJa($p)) {
            if ($i + 1 < $n && preg_match('/^(毎週|毎月|毎年|隔週|隔月)$/u', $p)) {
                $two = QuickAddRepeat::ja($p . static::plain($words[$i + 1]), $today);
                if ($two !== null && !isset($two[0]['error'])) {
                    return [2, $two[0], $two[1]];
                }
            }
            $one = QuickAddRepeat::ja($p, $today);
            if ($one !== null) {
                return [1, $one[0], $one[1]];
            }
            if (preg_match('/^(毎(日|週|月|年)|隔(日|週|月))/u', $p)) {
                // 毎週… that is not a rule: an error, and the word it repeats on is not a date
                // (毎回, 毎朝 are words of the title)
                $used = 1;
                while ($i + $used < $n && static::isRepeatTail(static::plain($words[$i + $used]))) {
                    $used++;
                }

                return [$used, ['error' => 'unknown'], null];
            }

            return null;
        }
        $l = strtolower(rtrim($p, ',.'));
        if (!QuickAddRepeat::startsEn($l)) {
            return null;
        }
        $lower = [];
        for ($k = $i; $k < $n; $k++) {
            $lower[] = strtolower(rtrim(static::plain($words[$k]), ',.'));
        }
        $r = QuickAddRepeat::en($lower, 0, $today);
        if ($r === null) {
            return null;
        }

        return [max(1, $r[0]), $r[1], null];
    }

    /** A word as it is read: half-width letters, digits and signs. */
    protected static function plain(string $w): string
    {
        if (function_exists('mb_convert_kana')) {
            $w = mb_convert_kana($w, 'as', 'UTF-8');
        }

        return $w;
    }

    /**
     * A name after # or @: one word, or the words up to a closing quote (#"営業 案件").
     *
     * @param array<int, string> $words
     * @return array{0: string, 1: int} the name, and how many more words it used
     */
    protected static function quoted(string $first, array $words, int $i): array
    {
        if (!preg_match('/^["“「]/u', $first)) {
            return [$first, 0];
        }
        $buf = mb_substr($first, 1);
        $used = 0;
        $n = count($words);
        while (true) {
            if (preg_match('/["”」]$/u', $buf)) {
                return [trim(mb_substr($buf, 0, -1)), $used];
            }
            if ($i + $used + 1 >= $n) {
                // no closing quote: the first word alone, quote and all
                return [$first, 0];
            }
            $used++;
            $buf .= ' ' . $words[$i + $used];
        }
    }

    protected static function isRepeatTail(string $w): bool
    {
        $l = strtolower($w);

        return isset(self::WEEKDAYS_EN[$l]) || in_array($l, ['day', 'days', 'week', 'weeks', 'month', 'months', 'year', 'other', 'weekday', 'weekdays'], true)
            || preg_match('/^\d+$/', $l) || preg_match('/^[月火水木金土日](曜日?)?$/u', $w) || preg_match('/^(第\d+)?[月火水木金土日]曜日?$/u', $w)
            || preg_match('/^\d+日$/u', $w);
    }

    protected static function inOrder(string $q, string $k): bool
    {
        $at = 0;
        $len = mb_strlen($q);
        for ($j = 0; $j < $len; $j++) {
            $pos = mb_strpos($k, mb_substr($q, $j, 1), $at);
            if ($pos === false) {
                return false;
            }
            $at = $pos + 1;
        }

        return true;
    }

    // ---- dates and times -------------------------------------------------------------------

    /**
     * A date and / or a time starting at word $i.
     *
     * @param array<int, string> $words
     * @return array{0: int, 1: ?string, 2: ?string}|null words used, Y-m-d, H:i
     */
    protected static function dateAt(array $words, int $i, \DateTimeImmutable $now): ?array
    {
        $n = count($words);
        $w = static::plain($words[$i]);
        $l = strtolower(rtrim($w, ','));
        $next = $i + 1 < $n ? strtolower(rtrim(static::plain($words[$i + 1]), ',')) : null;
        $next2 = $i + 2 < $n ? strtolower(rtrim(static::plain($words[$i + 2]), ',')) : null;

        // English over more than one word
        if ($l === 'at' && $next !== null) {
            $t = static::timeEn($next, $i + 2 < $n ? $next2 : null);
            if ($t !== null) {
                return [2 + $t[1], null, $t[0]];
            }
        }
        if (($l === 'next' || $l === 'this') && $next !== null) {
            if (isset(self::WEEKDAYS_EN[$next])) {
                return [2, static::weekdayOfWeek($now, self::WEEKDAYS_EN[$next], $l === 'next' ? 1 : 0), null];
            }
            if ($l === 'next' && $next === 'week') {
                return [2, static::weekdayOfWeek($now, 1, 1), null];
            }
        }
        if ($l === 'in' && $next !== null && $next2 !== null && preg_match('/^\d{1,3}$/', $next)) {
            $k = intval($next);
            if (in_array($next2, ['day', 'days'], true)) {
                return [3, $now->modify('+' . $k . ' day')->format('Y-m-d'), null];
            }
            if (in_array($next2, ['week', 'weeks'], true)) {
                return [3, $now->modify('+' . ($k * 7) . ' day')->format('Y-m-d'), null];
            }
        }
        if ($l === 'end' && $next === 'of' && $next2 === 'month') {
            return [3, $now->modify('last day of this month')->format('Y-m-d'), null];
        }
        // dec 3, dec 3rd 2027, december 3
        if (isset(self::MONTHS_EN[$l]) && $next !== null && preg_match('/^(\d{1,2})(st|nd|rd|th)?$/', $next, $m)) {
            $year = ($next2 !== null && preg_match('/^\d{4}$/', $next2)) ? intval($next2) : null;
            $d = static::ymd($now, $year, self::MONTHS_EN[$l], intval($m[1]));
            if ($d !== null) {
                return [$year !== null ? 3 : 2, $d, null];
            }
        }
        // 3 dec, 3rd december
        if (preg_match('/^(\d{1,2})(st|nd|rd|th)?$/', $l, $m) && $next !== null && isset(self::MONTHS_EN[$next])) {
            $year = ($next2 !== null && preg_match('/^\d{4}$/', $next2)) ? intval($next2) : null;
            $d = static::ymd($now, $year, self::MONTHS_EN[$next], intval($m[1]));
            if ($d !== null) {
                return [$year !== null ? 3 : 2, $d, null];
            }
        }

        // one word: a date, a time, or a date with its time (明日15時)
        $one = static::oneWord($w, $now);
        if ($one !== null) {
            // 3 pm: a number and am / pm
            if ($one[0] === null && $one[1] === null) {
                return null;
            }

            return [1, $one[0], $one[1]];
        }
        if (preg_match('/^\d{1,2}(:\d{2})?$/', $l) && ($next === 'am' || $next === 'pm')) {
            $t = static::timeEn($l . $next, null);
            if ($t !== null) {
                return [2, null, $t[0]];
            }
        }

        return null;
    }

    /**
     * One word: [date, time] (either may be null), or null when it is neither.
     *
     * @return array{0: ?string, 1: ?string}|null
     */
    protected static function oneWord(string $w, \DateTimeImmutable $now): ?array
    {
        $l = strtolower($w);
        // English words
        if (in_array($l, ['today', 'tod'], true)) {
            return [$now->format('Y-m-d'), null];
        }
        if (in_array($l, ['tomorrow', 'tmr', 'tmrw'], true)) {
            return [$now->modify('+1 day')->format('Y-m-d'), null];
        }
        if ($l === 'eom') {
            return [$now->modify('last day of this month')->format('Y-m-d'), null];
        }
        if (isset(self::WEEKDAYS_EN[$l])) {
            return [static::nextWeekday($now, self::WEEKDAYS_EN[$l]), null];
        }
        if ($l === 'noon') {
            return [null, '12:00'];
        }
        $t = static::timeEn($l, null);
        if ($t !== null && $t[1] === 0) {
            return [null, $t[0]];
        }
        // numbers: 2026-12-03, 2026/12/3, 12/3
        if (preg_match('#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $w, $m)) {
            $d = static::ymd($now, intval($m[1]), intval($m[2]), intval($m[3]));

            return $d === null ? null : [$d, null];
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})$#', $w, $m)) {
            $d = static::ymd($now, null, intval($m[1]), intval($m[2]));

            return $d === null ? null : [$d, null];
        }

        // Japanese: a date, then a time, then a particle; each part may be missing, not all
        $rest = preg_replace('/(までに|まで|迄に|迄|には|に|は|から)$/u', '', $w);
        if ($rest === null || $rest === '') {
            return null;
        }
        $date = null;
        $time = null;
        $tail = $rest;
        $d = static::dateJa($tail, $now);
        if ($d !== null) {
            [$date, $tail] = $d;
        }
        if ($tail !== '') {
            $t = static::timeJa($tail);
            if ($t === null) {
                return null;
            }
            $time = $t;
            $tail = '';
        }
        if ($date === null && $time === null) {
            return null;
        }
        // a particle alone after a time (15時に) is fine; after nothing it was not ours
        return [$date, $time];
    }

    /**
     * A Japanese date at the start of $s.
     *
     * @return array{0: string, 1: string}|null the date, and what is left after it
     */
    protected static function dateJa(string $s, \DateTimeImmutable $now): ?array
    {
        $rules = [
            '/^(今日|きょう|本日)/u' => function () use ($now) {
                return $now->format('Y-m-d');
            },
            '/^(明後日|あさって)/u' => function () use ($now) {
                return $now->modify('+2 day')->format('Y-m-d');
            },
            '/^(明日|あした|あす)/u' => function () use ($now) {
                return $now->modify('+1 day')->format('Y-m-d');
            },
            '/^(今週|来週|再来週)の?([月火水木金土日])(?:曜日|曜)?/u' => function ($m) use ($now) {
                $weeks = ['今週' => 0, '来週' => 1, '再来週' => 2][$m[1]];

                return static::weekdayOfWeek($now, self::WEEKDAYS_JA[$m[2]], $weeks);
            },
            '/^(来週|再来週)/u' => function ($m) use ($now) {
                return static::weekdayOfWeek($now, 1, $m[1] === '来週' ? 1 : 2);
            },
            '/^([月火水木金土日])(?:曜日|曜)/u' => function ($m) use ($now) {
                return static::nextWeekday($now, self::WEEKDAYS_JA[$m[1]]);
            },
            '/^(今|来)?月末/u' => function ($m) use ($now) {
                $base = (($m[1] ?? '') === '来') ? $now->modify('first day of next month') : $now;

                return $base->modify('last day of this month')->format('Y-m-d');
            },
            '/^(今月|来月)(\d{1,2})日/u' => function ($m) use ($now) {
                $base = $m[1] === '来月' ? $now->modify('first day of next month') : $now;

                return static::exact(intval($base->format('Y')), intval($base->format('n')), intval($m[2]));
            },
            '/^(\d{4})年(\d{1,2})月(\d{1,2})日/u' => function ($m) use ($now) {
                return static::ymd($now, intval($m[1]), intval($m[2]), intval($m[3]));
            },
            '/^(\d{1,2})月(\d{1,2})日/u' => function ($m) use ($now) {
                return static::ymd($now, null, intval($m[1]), intval($m[2]));
            },
            '#^(\d{4})[/\-](\d{1,2})[/\-](\d{1,2})#u' => function ($m) use ($now) {
                return static::ymd($now, intval($m[1]), intval($m[2]), intval($m[3]));
            },
            '#^(\d{1,2})/(\d{1,2})(?!\d)#u' => function ($m) use ($now) {
                return static::ymd($now, null, intval($m[1]), intval($m[2]));
            },
            '/^(\d{1,3})日後/u' => function ($m) use ($now) {
                return $now->modify('+' . intval($m[1]) . ' day')->format('Y-m-d');
            },
            '/^(\d{1,2})週間後/u' => function ($m) use ($now) {
                return $now->modify('+' . (intval($m[1]) * 7) . ' day')->format('Y-m-d');
            },
        ];
        foreach ($rules as $re => $fn) {
            if (preg_match($re, $s, $m)) {
                $d = $fn($m);
                if ($d === null) {
                    return null;
                }

                return [$d, strval(substr($s, strlen($m[0])))];
            }
        }

        return null;
    }

    /** A Japanese or numeric time that is the whole of $s (15時, 午後3時半, 15:30, 3pm), or null. */
    protected static function timeJa(string $s): ?string
    {
        if (preg_match('/^(午前|午後)?(\d{1,2})時(半|(\d{1,2})分)?$/u', $s, $m)) {
            $h = intval($m[2]);
            $min = ($m[3] ?? '') === '半' ? 30 : intval($m[4] ?? 0);
            if (($m[1] ?? '') !== '') {
                // 午前0時 and 午後0時 are said too
                if ($h > 12) {
                    return null;
                }
                $h = $m[1] === '午後' ? ($h % 12) + 12 : $h % 12;
            }

            return static::hm($h, $min);
        }
        $t = static::timeEn(strtolower($s), null);

        return ($t !== null && $t[1] === 0) ? $t[0] : null;
    }

    /**
     * 15:30, 3pm, 3:30pm (and 3 pm over two words, when $next is am or pm).
     *
     * @return array{0: string, 1: int}|null the time, and how many more words it used
     */
    protected static function timeEn(string $w, ?string $next): ?array
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $w, $m)) {
            $t = static::hm(intval($m[1]), intval($m[2]));

            return $t === null ? null : [$t, 0];
        }
        if (preg_match('/^(\d{1,2})(?::(\d{2}))?(am|pm|a\.m\.|p\.m\.)$/', $w, $m)) {
            $h = intval($m[1]);
            if ($h < 1 || $h > 12) {
                return null;
            }
            $h = $m[3][0] === 'p' ? ($h % 12) + 12 : $h % 12;
            $t = static::hm($h, intval($m[2] ?? 0));

            return $t === null ? null : [$t, 0];
        }
        if ($next !== null && ($next === 'am' || $next === 'pm') && preg_match('/^\d{1,2}(:\d{2})?$/', $w)) {
            $t = static::timeEn($w . $next, null);

            return $t === null ? null : [$t[0], 1];
        }

        return null;
    }

    protected static function hm(int $h, int $min): ?string
    {
        if ($h < 0 || $h > 23 || $min < 0 || $min > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $min);
    }

    /** A month and day (and maybe a year): with no year, the next one from today on. */
    protected static function ymd(\DateTimeImmutable $now, ?int $year, int $month, int $day): ?string
    {
        if ($year !== null) {
            return static::exact($year, $month, $day);
        }
        $y = intval($now->format('Y'));
        $d = static::exact($y, $month, $day);
        if ($d !== null && strcmp($d, $now->format('Y-m-d')) < 0) {
            $d = static::exact($y + 1, $month, $day);
        }
        // 2/29 of a year without one: the next year that has it is too far to guess
        return $d;
    }

    protected static function exact(int $y, int $m, int $d): ?string
    {
        if ($y < 1900 || $y > 2999 || !checkdate($m, $d, $y)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }

    /** The weekday (1 Monday - 7 Sunday) from today on: today when today is that day. */
    protected static function nextWeekday(\DateTimeImmutable $now, int $wd): string
    {
        $today = intval($now->format('N'));
        $add = ($wd - $today + 7) % 7;

        return $now->modify('+' . $add . ' day')->format('Y-m-d');
    }

    /** The weekday of this week (0), next week (1) or the one after (2); weeks start on Monday. */
    protected static function weekdayOfWeek(\DateTimeImmutable $now, int $wd, int $weeks): string
    {
        $monday = $now->modify('-' . (intval($now->format('N')) - 1) . ' day');

        return $monday->modify('+' . ($weeks * 7 + $wd - 1) . ' day')->format('Y-m-d');
    }
}
