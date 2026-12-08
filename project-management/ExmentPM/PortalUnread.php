<?php

namespace App\Plugins\ExmentPM;

/**
 * The 未読 tab of the dashboard, the part without a database (tested on its own:
 * tools/test-pm-unread.php). PortalDashboardTrait::dashboardUnread reads the
 * rows; here it is decided which issues are unread and what one line says
 * about each.
 *
 * Unread: an issue that involves the reader (assignee, creator, watcher, or a
 * notice about it) that somebody else changed or commented on after the reader
 * last opened it - or never opened. Changes older than the window do not count,
 * and the reader's own changes never do. An issue the reader marked unread by
 * hand stays unread.
 */
class PortalUnread
{
    /**
     * Unread issue id => when somebody else last touched it, newest first.
     *
     * @param array<int, array{at: string, by: int}> $issues id => last change of the issue (updated_at, updated_user_id)
     * @param array<int, string> $comments id => newest comment by somebody else
     * @param array<string, string> $reads id => when the reader last opened it ('' = marked unread by hand)
     * @param string $since changes before this do not count (Y-m-d H:i:s)
     * @return array<int, string>
     */
    public static function pick(array $issues, array $comments, array $reads, int $me, string $since): array
    {
        $out = [];
        foreach ($issues as $id => $issue) {
            $id = intval($id);
            $read = array_key_exists(strval($id), $reads) ? strval($reads[strval($id)]) : null;
            $last = '';
            if (intval($issue['by']) !== $me && intval($issue['by']) > 0 && strcmp(strval($issue['at']), $since) >= 0) {
                $last = strval($issue['at']);
            }
            $comment = strval($comments[$id] ?? '');
            if ($comment !== '' && strcmp($comment, $since) >= 0 && strcmp($comment, $last) > 0) {
                $last = $comment;
            }
            if ($read === '') {
                // by hand: unread whatever happened, at its last change (or now, for the order)
                $out[$id] = $last !== '' ? $last : strval($issue['at']);
                continue;
            }
            if ($last !== '' && ($read === null || strcmp($last, $read) > 0)) {
                $out[$id] = $last;
            }
        }
        uasort($out, function ($a, $b) {
            return strcmp($b, $a);
        });

        return $out;
    }

    /**
     * What happened since the reader's last visit, in one line: "2 comments ·
     * Status → In progress". Only other people's comments and changes after
     * $read (all in the window when never read).
     *
     * @param array<int, array{tp: string, at: string, by: int, changes?: array<int, array<int, string>>}> $events
     *        tp: cmt (a comment), chg (a change, with [label, old, new]), add (created)
     * @param string|null $read when the reader last opened it (null or '' = never / by hand)
     * @param array{comments: string, created: string, more: string} $words
     *        comments ":n" filled in; more ":n" filled in
     * @return array{line: string, by: int, at: string}
     */
    public static function summary(array $events, ?string $read, int $me, array $words): array
    {
        $comments = 0;
        $created = false;
        $fields = [];      // label => new value, the newest change of each field
        $by = 0;
        $at = '';
        usort($events, function ($a, $b) {
            return strcmp(strval($b['at']), strval($a['at']));
        });
        foreach ($events as $e) {
            if (intval($e['by']) === $me) {
                continue;
            }
            if ($read !== null && $read !== '' && strcmp(strval($e['at']), $read) <= 0) {
                continue;
            }
            if ($at === '') {
                $at = strval($e['at']);
                $by = intval($e['by']);
            }
            if ($e['tp'] === 'cmt') {
                $comments++;
            } elseif ($e['tp'] === 'add') {
                $created = true;
            } else {
                foreach ((array) ($e['changes'] ?? []) as $c) {
                    $label = strval($c[0] ?? '');
                    if ($label !== '' && !array_key_exists($label, $fields)) {
                        $fields[$label] = strval($c[2] ?? '');
                    }
                }
            }
        }
        $parts = [];
        if ($created) {
            $parts[] = $words['created'];
        }
        if ($comments > 0) {
            $parts[] = str_replace(':n', strval($comments), $words['comments']);
        }
        $shown = 0;
        foreach ($fields as $label => $value) {
            if ($shown >= 2) {
                break;
            }
            $parts[] = $label . ($value !== '' ? ' → ' . mb_strimwidth($value, 0, 30, '…') : '');
            $shown++;
        }
        if (count($fields) > $shown) {
            $parts[] = str_replace(':n', strval(count($fields) - $shown), $words['more']);
        }

        return ['line' => implode(' · ', $parts), 'by' => $by, 'at' => $at];
    }
}
