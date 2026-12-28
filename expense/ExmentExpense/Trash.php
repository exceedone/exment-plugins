<?php

namespace App\Plugins\ExmentExpense;

/**
 * Which lines of a claim come back from the trash with it. Exment brings back all of them, also the ones that had been taken out of
 * the claim before it was deleted. The time a line went says which one it is: the lines that go with their claim get its time.
 * Only the rules are here, without the database (Claims reads and writes).
 */
class Trash
{
    /**
     * Claims deleted before the plugin gave the lines one time: Exment deletes the lines one after the other and then the claim, each
     * this many seconds after the one before at most.
     */
    public const AT_ONCE = 2;

    /**
     * When a claim has gone to the trash with its lines: the times to write. A line that went a moment before, by itself, is put far
     * enough back to be told from them.
     *
     * @param string $claimAt when the claim went
     * @param array<int, string> $lines the lines of it that are in the trash: id => when it went
     * @param array<int, int> $went the ones that went with it
     * @return array<string, array<int, int>> time => lines
     */
    public static function times(string $claimAt, array $lines, array $went): array
    {
        $claim = strtotime($claimAt);
        $before = $claim - static::AT_ONCE - 1;
        $times = [];
        foreach ($lines as $id => $at) {
            $time = strtotime($at);
            $new = in_array($id, $went, true) ? $claim : min($time, $before);
            if ($new !== $time) {
                $times[date('Y-m-d H:i:s', $new)][] = $id;
            }
        }
        return $times;
    }

    /**
     * When a claim comes back: the lines that stay in the trash.
     *
     * @param array<int, string> $lines as in times()
     * @return array<int, int>
     */
    public static function stay(string $claimAt, array $lines): array
    {
        $last = strtotime($claimAt);
        $times = array_map('strtotime', $lines);
        arsort($times);
        foreach ($times as $id => $time) {
            if ($last - $time > static::AT_ONCE) {
                break;
            }
            $last = $time;
            unset($times[$id]);
        }
        return array_keys($times);
    }
}
