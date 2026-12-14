<?php
// ExmentSupportDesk: the draft of the reply by the AI (BYO AI of Exment 7.5, AiReply): the note
// copied from what the AI wrote, the state shown on the desk, the instruction, and nothing of it
// without an Exment that has the AI workers. Plain PHP, no Exment needed (CI):
//   php support-desk/tools/test-ai-reply.php
$dir = dirname(__DIR__) . '/ExmentSupportDesk';
spl_autoload_register(function ($class) use ($dir) {
    $prefix = 'App\\Plugins\\ExmentSupportDesk\\';
    if (strpos($class, $prefix) === 0) {
        $file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use App\Plugins\ExmentSupportDesk\AiReply;
use App\Plugins\ExmentSupportDesk\Lang;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
    $cond ? $ok++ : $bad++;
};

// without the AI workers of Exment: not available
$check('no AI workers in this Exment: not available', AiReply::available() === false);

// the note of what the AI wrote
$note = AiReply::noteBody([
    'values' => [
        ['column' => 'ai_reply_draft', 'label' => 'AI の返信案', 'after' => "お問い合わせありがとうございます。\n手順は次のとおりです。"],
        ['column' => 'priority', 'label' => '優先度', 'after' => ['high']],
    ],
    'summary' => 'ログインできない',
    'notes' => ['契約の期限を確かめる'],
], '山田');
$check('the note: the head with who', is_string($note) && strpos($note, '山田') !== false && strpos($note, '★') === 0, $note);
$check('the note: each column with its value', strpos($note, "■AI の返信案\nお問い合わせありがとうございます。") !== false && strpos($note, "■優先度\nhigh") !== false, $note);
$check('the note: the summary and the points to check', strpos($note, 'ログインできない') !== false && strpos($note, '・契約の期限を確かめる') !== false, $note);
$check('nothing written: no note', AiReply::noteBody(['values' => []], '山田') === null);
$long = AiReply::noteBody(['values' => [['column' => 'x', 'label' => 'x', 'after' => str_repeat('あ', 9000)]]], '-');
$check('the note: cut', mb_strlen($long) === AiReply::NOTE_LENGTH, mb_strlen((string) $long));

// the state on the desk
$s = AiReply::stateOf('failed', '2026/12/09 10:00', 'cancelled');
$check('the state: back to a person with the reason', $s['status'] === 'failed' && strpos($s['text'], 'cancelled') !== false, $s);
$s = AiReply::stateOf('done', '2026/12/09 10:00', '');
$check('the state: written at', strpos($s['text'], '2026/12/09 10:00') !== false, $s);
$check('an unknown state reads as waiting', AiReply::stateOf('other', 'x', '')['text'] === Lang::t('js_desk.ai_state_pending', ['at' => 'x']));

// the instruction names the ticket and the columns
$i = AiReply::instructionFor('SUP-00012');
$check('the instruction: the ticket and the columns', strpos($i, 'SUP-00012') !== false && strpos($i, 'ai_reply_draft') !== false && strpos($i, 'ai_memo') !== false && strpos($i, 'sd_knowledge') !== false, $i);

// every language has the lines
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $locale) {
    $missing = [];
    foreach (['js_desk.ai_reply', 'js_desk.ai_state_failed', 'v_settings.ai_header', 'p_desk.ai_instruction', 'p_desk.ai_note_head', 'names.column.sd_ticket.ai_reply_draft', 'names.column.sd_ticket.ai_memo'] as $key) {
        if (Lang::in($locale, $key) === null) {
            $missing[] = $key;
        }
    }
    $check("$locale: the lines of the AI draft", count($missing) === 0, $missing);
}

echo "\n$ok OK, $bad NG\n";
exit($bad === 0 ? 0 : 1);
