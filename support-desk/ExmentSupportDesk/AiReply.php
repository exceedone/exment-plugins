<?php

namespace App\Plugins\ExmentSupportDesk;

use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Log;

/**
 * A draft of the reply by the AI (BYO AI of Exment 7.5): the support desk asks the AI worker the
 * administrators chose (settings: ai_agent, its name or id) for the work on a ticket, when the
 * ticket comes from a customer (ai_auto) or when an agent presses the button. The AI writes the
 * draft (ai_reply_draft) and its memo (ai_memo) on the ticket; the draft is put in the reply on
 * the desk, and what it wrote is copied to an internal note. People check it and send the reply.
 *
 * Only with an Exment that has the AI workers (AiAgents::requestOf), the feature on and an AI
 * worker chosen; with an older Exment nothing of it shows.
 */
class AiReply
{
    /** The entry of Exment (7.5). */
    const CORE = '\\Exceedone\\Exment\\Services\\AiAgent\\AiAgents';

    /** The record of the works of the AI (7.5). */
    const RUN = '\\Exceedone\\Exment\\Model\\AiAgentRun';

    /** The columns of the ticket the AI writes. */
    const DRAFT = 'ai_reply_draft';
    const MEMO = 'ai_memo';

    /** The channels of a customer: a ticket from them is asked automatically (ai_auto). */
    const CUSTOMER_CHANNELS = ['mail', 'form', 'portal', 'chat'];

    /** The source name of the works (the list of the works in Exment). */
    const SOURCE_NAME = 'exment_support_desk';

    /** The longest text copied to the internal note. */
    const NOTE_LENGTH = 4000;

    /**
     * Whether this Exment has the AI workers and they are used.
     */
    public static function available(): bool
    {
        $core = static::CORE;
        if (!class_exists($core) || !method_exists($core, 'requestOf')) {
            return false;
        }
        try {
            return (bool) $core::enabled();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The AI worker chosen in the settings ('' : none). */
    public static function agent(): string
    {
        return trim(strval(Its::setting('ai_agent', '')));
    }

    /** Whether the drafts by the AI are used: Exment has them and an AI worker is chosen. */
    public static function on(): bool
    {
        return static::agent() !== '' && static::available();
    }

    /**
     * Ask the AI worker for the draft of a ticket.
     *
     * @param mixed $by who asks (a login user), null: nobody (a mail made the ticket)
     * @return array{ok: bool, message: string}
     */
    public static function request(CustomValue $ticket, $by = null): array
    {
        if (!static::on()) {
            return ['ok' => false, 'message' => Lang::t('p_desk.ai_not_available')];
        }
        $core = static::CORE;
        try {
            $core::requestOf($ticket, static::agentKey(), $by, [
                'source_name' => static::SOURCE_NAME,
                'instruction' => static::instruction($ticket),
                // what it writes: the draft and the memo (the columns the AI worker may write on the ticket come from its settings)
            ]);
            return ['ok' => true, 'message' => Lang::t('p_desk.ai_asked')];
        } catch (\Throwable $e) {
            // AiAgentException of Exment: its reason (feature_off, busy, no_ai_worker, ...)
            $reason = strval(get_object_vars($e)['reason'] ?? '');
            Log::info('ExmentSupportDesk: the AI draft of ticket ' . $ticket->id . ' was not asked: ' . ($reason !== '' ? $reason : get_class($e)));
            $key = 'p_desk.ai_' . ($reason !== '' ? $reason : 'failed');
            return ['ok' => false, 'message' => Lang::has($key) ? Lang::t($key) : Lang::t('p_desk.ai_failed')];
        }
    }

    /**
     * A ticket was made: from a customer, asked automatically when the settings say so. Never
     * stops the ticket.
     */
    public static function onNewTicket(CustomValue $ticket): void
    {
        if (strval(Its::setting('ai_auto', '0')) !== '1') {
            return;
        }
        if (!in_array(strval(array_get($ticket->value, 'channel')), static::CUSTOMER_CHANNELS, true)) {
            return;
        }
        if (!static::on()) {
            return;
        }
        static::request($ticket);
    }

    /**
     * The AI wrote on a ticket (the event "After the AI wrote"): what it wrote is copied to an
     * internal note of the ticket, with the AI worker and the person whose AI did it.
     *
     * @param mixed $run the work (AiAgentRun)
     */
    public static function written(CustomValue $ticket, $run): void
    {
        if (!is_object($run) || !method_exists($run, 'planArray')) {
            return;
        }
        $body = static::noteBody((array) $run->planArray(), static::actedBy($run));
        if ($body === null) {
            return;
        }
        Tickets::addMessage($ticket, ['kind' => 'note', 'body' => $body, 'via' => 'staff', 'author_name' => 'BYO AI']);
    }

    /**
     * The internal note of what the AI wrote (null: nothing to copy).
     *
     * @param array<string, mixed> $plan the plan of the work: values (label, after), summary, notes
     */
    public static function noteBody(array $plan, string $who): ?string
    {
        $lines = [];
        foreach ((array) ($plan['values'] ?? []) as $value) {
            if (!is_array($value) || !isset($value['column'])) {
                continue;
            }
            $after = $value['after'] ?? '';
            $after = is_array($after) ? implode(', ', array_map('strval', $after)) : strval($after);
            $lines[] = '■' . strval($value['label'] ?? $value['column']) . "\n" . $after;
        }
        if (!empty($plan['summary'])) {
            $lines[] = '■' . Lang::t('js_desk.ai_summary') . "\n" . strval($plan['summary']);
        }
        if (!empty($plan['notes'])) {
            $lines[] = '■' . Lang::t('js_desk.ai_notes') . "\n" . implode("\n", array_map(function ($n) {
                return '・' . strval($n);
            }, (array) $plan['notes']));
        }
        if (count($lines) === 0) {
            return null;
        }
        $head = Lang::t('p_desk.ai_note_head', ['who' => $who]);
        return mb_substr($head . "\n\n" . implode("\n\n", $lines), 0, static::NOTE_LENGTH);
    }

    /**
     * What the ticket's AI work is now, for the desk: null when there is none.
     *
     * @return array{status: string, text: string}|null
     */
    public static function state(CustomValue $ticket): ?array
    {
        $runClass = static::RUN;
        if (!class_exists($runClass)) {
            return null;
        }
        try {
            $run = $runClass::query()->where('table_name', Its::T_TICKET)->where('record_id', intval($ticket->id))->orderByDesc('id')->first();
        } catch (\Throwable $e) {
            return null;
        }
        if (!isset($run)) {
            return null;
        }
        $at = isset($run->finished_at) ? $run->finished_at->format('Y/m/d H:i') : (isset($run->created_at) ? $run->created_at->format('Y/m/d H:i') : '');
        return static::stateOf(strval($run->status), $at, strval($run->reason));
    }

    /**
     * @return array{status: string, text: string}
     */
    public static function stateOf(string $status, string $at, string $reason): array
    {
        $key = in_array($status, ['pending', 'running', 'done', 'failed'], true) ? $status : 'pending';
        return ['status' => $status, 'text' => Lang::t('js_desk.ai_state_' . $key, ['at' => $at, 'reason' => $reason])];
    }

    /** Whether an agent may ask now: used, and no work waits or runs on the ticket. */
    public static function canAsk(CustomValue $ticket): bool
    {
        if (!static::on()) {
            return false;
        }
        $state = static::state($ticket);
        return !isset($state) || !in_array($state['status'], ['pending', 'running'], true);
    }

    /**
     * The instruction of the ticket (the AI worker's own instruction comes first).
     */
    public static function instruction(CustomValue $ticket): string
    {
        return static::instructionFor(strval(array_get($ticket->value, 'ticket_no')));
    }

    public static function instructionFor(string $no): string
    {
        return Lang::t('p_desk.ai_instruction', ['no' => $no, 'draft' => static::DRAFT, 'memo' => static::MEMO, 'knowledge' => Its::T_KNOWLEDGE]);
    }

    /**
     * The id or the name of the AI worker, as requestOf() takes it.
     *
     * @return int|string
     */
    protected static function agentKey()
    {
        $agent = static::agent();
        return ctype_digit($agent) ? intval($agent) : $agent;
    }

    /**
     * @param mixed $run
     */
    protected static function actedBy($run): string
    {
        $id = $run->claimed_by ?? $run->requested_user_id ?? null;
        if (!is_numeric($id) || !function_exists('getUserName')) {
            return '-';
        }
        $name = getUserName(strval($id));
        return is_string($name) && $name !== '' ? $name : '-';
    }
}
