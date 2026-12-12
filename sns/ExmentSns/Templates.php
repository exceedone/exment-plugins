<?php

namespace App\Plugins\ExmentSns;

/**
 * A message template (the table sns_template) as messages to send. They are built in the shape of
 * LINE's messages (the only SNS available now); a provider added later turns them into its own.
 *
 * Kinds of the first stage: text, image, buttons. In the text, {name} is the friend's display
 * name. A button is a line "label|action|value" of the column buttons:
 *
 *   詳しく見る|url|https://example.com/      opens the page
 *   はい|message|はい                         the friend sends the text
 *   興味あり|tag_add|12                       adds the tag 12 (postback)
 *   やめる|tag_remove|12                      takes the tag 12 away (postback)
 *   始める|scenario|3                         starts the scenario 3 (postback)
 *   配信を止める|optout|                       stops the messages to the friend (postback)
 *
 * A postback carries a short code only ("lp=<code>"); what it does is kept on the server
 * (sns_postbacks) and read from there, so the data a phone sends back cannot ask for anything
 * else.
 */
class Templates
{
    const KINDS = ['text', 'image', 'buttons'];

    const ACTIONS = ['url', 'message', 'tag_add', 'tag_remove', 'scenario', 'optout'];

    /** The postback actions, kept on the server. */
    const POSTBACK_ACTIONS = ['tag_add', 'tag_remove', 'scenario', 'optout'];

    /** Messages of one send at most (LINE's limit; Provider::maxMessages() of the others). */
    const MAX_MESSAGES = 5;

    /**
     * The messages of the templates (at most 5), for one friend (or none: a broadcast; {name} is
     * then empty).
     *
     * @param int[] $templateIds
     * @param array<string, mixed>|null $friend
     * @return array{messages: array<int, array<string, mixed>>, errors: string[]}
     */
    public static function build(Store $store, int $accountId, array $templateIds, ?array $friend): array
    {
        $messages = [];
        $errors = [];
        foreach (array_slice(array_values(array_unique(array_map('intval', $templateIds))), 0, static::MAX_MESSAGES) as $id) {
            $template = $store->template($id);
            if (!isset($template)) {
                $errors[] = 'template ' . $id . ': not found';
                continue;
            }
            $one = static::message($store, $accountId, $template, $friend);
            if (isset($one['error'])) {
                $errors[] = 'template ' . $id . ': ' . $one['error'];
                continue;
            }
            $messages[] = $one['message'];
        }

        return ['messages' => $messages, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $template
     * @param array<string, mixed>|null $friend
     * @return array{message?: array<string, mixed>, error?: string}
     */
    public static function message(Store $store, int $accountId, array $template, ?array $friend): array
    {
        $kind = strval($template['kind'] ?? 'text');
        $text = static::fill(strval($template['text'] ?? ''), $friend);
        if ($kind === 'image') {
            $original = strval($template['image_url'] ?? '');
            $preview = strval($template['preview_url'] ?? '') ?: $original;
            if (!static::https($original) || !static::https($preview)) {
                return ['error' => 'image_url'];
            }

            return ['message' => ['type' => 'image', 'originalContentUrl' => $original, 'previewImageUrl' => $preview]];
        }
        if ($kind === 'buttons') {
            $actions = [];
            foreach (static::buttonLines(strval($template['buttons'] ?? '')) as $i => $line) {
                $action = static::action($store, $accountId, intval($template['id'] ?? 0), $i, $line);
                if ($action === null) {
                    return ['error' => 'button ' . ($i + 1)];
                }
                $actions[] = $action;
            }
            if (count($actions) === 0 || count($actions) > 4) {
                return ['error' => 'buttons'];
            }
            $title = mb_substr(trim(strval($template['title'] ?? '')), 0, 40);
            $image = strval($template['image_url'] ?? '');
            // LINE: 160 characters, 60 with a title or an image
            $max = ($title !== '' || $image !== '') ? 60 : 160;
            if ($text === '') {
                return ['error' => 'text'];
            }
            $body = ['type' => 'buttons', 'text' => mb_substr($text, 0, $max), 'actions' => $actions];
            if ($title !== '') {
                $body['title'] = $title;
            }
            if ($image !== '') {
                if (!static::https($image)) {
                    return ['error' => 'image_url'];
                }
                $body['thumbnailImageUrl'] = $image;
            }
            $alt = trim(strval($template['alt_text'] ?? '')) ?: ($title !== '' ? $title : $text);

            return ['message' => ['type' => 'template', 'altText' => mb_substr($alt, 0, 400), 'template' => $body]];
        }
        if ($text === '') {
            return ['error' => 'text'];
        }

        return ['message' => ['type' => 'text', 'text' => mb_substr($text, 0, 5000)]];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}> label, action, value
     */
    public static function buttonLines(string $buttons): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $buttons) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 3));
            $out[] = [$parts[0], strtolower($parts[1] ?? ''), $parts[2] ?? ''];
        }

        return $out;
    }

    /**
     * @param array{0: string, 1: string, 2: string} $line
     * @return array<string, mixed>|null
     */
    protected static function action(Store $store, int $accountId, int $templateId, int $index, array $line): ?array
    {
        [$label, $action, $value] = $line;
        $label = mb_substr($label, 0, 20);
        if ($label === '' || !in_array($action, static::ACTIONS, true)) {
            return null;
        }
        if ($action === 'url') {
            return static::https($value) || preg_match('#\Ahttp://#', $value) === 1 ? ['type' => 'uri', 'label' => $label, 'uri' => $value] : null;
        }
        if ($action === 'message') {
            $value = $value !== '' ? $value : $label;

            return ['type' => 'message', 'label' => $label, 'text' => mb_substr($value, 0, 300)];
        }
        if ($action !== 'optout' && intval($value) <= 0) {
            return null;
        }
        $code = static::postbackCode($accountId, $templateId, $index, $action, $value);
        $store->addPostback([
            'code' => $code,
            'account_id' => $accountId,
            'template_id' => $templateId,
            'action' => $action,
            'value' => $action === 'optout' ? '' : strval(intval($value)),
            'label' => $label,
        ]);

        return ['type' => 'postback', 'label' => $label, 'data' => 'lp=' . $code, 'displayText' => $label];
    }

    /** The same button of the same template gives the same code (one row, counted together). */
    public static function postbackCode(int $accountId, int $templateId, int $index, string $action, string $value): string
    {
        return substr(hash('sha256', implode('|', [$accountId, $templateId, $index, $action, $value])), 0, 20);
    }

    /** The code of a postback's data ("lp=<code>"), or null. */
    public static function codeOf(string $data): ?string
    {
        return preg_match('/\Alp=([0-9a-f]{20})\z/', $data, $m) === 1 ? $m[1] : null;
    }

    /** @param array<string, mixed>|null $friend */
    public static function fill(string $text, ?array $friend): string
    {
        return strtr($text, ['{name}' => strval($friend['display_name'] ?? '')]);
    }

    public static function https(string $url): bool
    {
        return preg_match('#\Ahttps://[^\s]+\z#', $url) === 1 && mb_strlen($url) <= 2000;
    }

    /** A short summary for the log (no personal data beyond the text itself, 100 characters). */
    public static function summary(array $messages): string
    {
        $parts = [];
        foreach ($messages as $m) {
            $type = strval($m['type'] ?? '');
            if ($type === 'text') {
                $parts[] = strval($m['text'] ?? '');
            } elseif ($type === 'template') {
                $parts[] = '[' . strval($m['altText'] ?? 'template') . ']';
            } else {
                $parts[] = '[' . $type . ']';
            }
        }

        return mb_substr(implode(' / ', $parts), 0, 100);
    }
}
