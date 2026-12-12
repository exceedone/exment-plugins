<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Support\Facades\DB;

/**
 * The time of each part of the project page, and its queries, sent as a Server-Timing header.
 *
 * To find what makes the switch from one project to another slow on a site, without a profiler:
 * the browser's developer tools show it (Network → the page → Timing), on the site itself.
 * Only durations and counts are sent, never the queries. Off with
 * config exment.pmportal.server_timing = false.
 */
class PortalTiming
{
    /** @var float|null */
    protected static $start;
    /** @var float */
    protected static $last = 0.0;
    /** @var int */
    protected static $queries = 0;
    /** @var int */
    protected static $lastQueries = 0;
    /** @var array<int, array{0: string, 1: float, 2: int}> */
    protected static $marks = [];
    /** @var bool */
    protected static $listening = false;

    /**
     * Seconds on a clock that only goes forward (hrtime): the wall clock (microtime) may be set back
     * while a page is built - a virtual machine's time sync did, and a page's total came out as
     * -1172 ms. The parts and the total are spans, so only the steady clock is right for them.
     */
    protected static function now(): float
    {
        return hrtime(true) / 1e9;
    }

    public static function enabled(): bool
    {
        return boolval(config('exment.pmportal.server_timing', true));
    }

    /** Starts the clock and counts the queries from here. */
    public static function start(): void
    {
        if (!static::enabled()) {
            return;
        }
        static::$start = static::$last = static::now();
        static::$queries = static::$lastQueries = 0;
        static::$marks = [];
        static::$notes = [];
        // What the request cost before this page's own work began: the start of the
        // framework, the admin's middleware (sign-in, menu, plugins). Every request of the
        // portal pays it, the smallest too, so it is shown beside the page's parts. It is
        // not counted in the total, which stays the page's own.
        if (defined('LARAVEL_START')) {
            // LARAVEL_START is the wall clock (microtime): compared with the wall clock, and never shown
            // below zero when the clock was set back in between
            static::$marks[] = ['boot', max(0.0, (microtime(true) - floatval(LARAVEL_START)) * 1000), 0];
        }
        if (!static::$listening) {
            static::$listening = true;
            DB::listen(function () {
                static::$queries++;
            });
        }
    }

    /** @var array<string, string> */
    protected static $notes = [];

    /**
     * A word beside the times (no time of its own): what happened, for whoever reads the header
     * - pm-cache;desc="hit" or "miss:key-changed:records".
     */
    public static function note(string $name, string $text): void
    {
        if (isset(static::$start)) {
            static::$notes[$name] = $text;
        }
    }

    /** The part that ends here: its time since the last mark and its queries. */
    public static function mark(string $name): void
    {
        if (!isset(static::$start)) {
            return;
        }
        $now = static::now();
        static::$marks[] = [$name, ($now - static::$last) * 1000, static::$queries - static::$lastQueries];
        static::$last = $now;
        static::$lastQueries = static::$queries;
    }

    /** The header's value: each part (ms and queries), then the whole. */
    public static function header(): string
    {
        if (!isset(static::$start)) {
            return '';
        }
        $parts = [];
        foreach (static::$marks as $mark) {
            $parts[] = sprintf('pm-%s;dur=%.1f;desc="%d queries"', preg_replace('/[^a-z0-9_-]/', '', strtolower($mark[0])), $mark[1], $mark[2]);
        }
        $parts[] = sprintf('pm-total;dur=%.1f;desc="%d queries"', (static::now() - static::$start) * 1000, static::$queries);
        foreach (static::$notes as $name => $text) {
            $parts[] = sprintf('pm-%s;desc="%s"', preg_replace('/[^a-z0-9_-]/', '', strtolower($name)), preg_replace('/[^A-Za-z0-9_:,.-]/', '', $text));
        }

        return implode(', ', $parts);
    }

    /** @var string the value sent last (lastHeader) */
    protected static $sent = '';

    /**
     * The value of the header sent last: what a tool that calls a page from the command line (where
     * no header is sent) reads the times from.
     */
    public static function lastHeader(): string
    {
        return static::$sent;
    }

    /** Sends the header (before the response's own headers, which keep it). */
    public static function send(): void
    {
        $value = static::header();
        static::$start = null;
        static::$sent = $value;
        if ($value !== '' && !headers_sent()) {
            header('Server-Timing: ' . $value, false);
        }
    }
}
