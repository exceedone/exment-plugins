<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\AiFeatureRequest;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Services\Ai\AiCostLimits;
use Exceedone\Exment\Services\Ai\AiDataFilter;
use Exceedone\Exment\Services\Ai\AiMasking;
use Exceedone\Exment\Services\Ai\AiProviderException;
use Exceedone\Exment\Services\Ai\AiProviders;
use Exceedone\Exment\Services\Ai\AiResponse;
use Exceedone\Exment\Services\Ai\AiVision;
use Exceedone\Exment\Services\Ai\OpenAiProvider;
use Exceedone\Exment\Services\AiFeatures\AiFeatureCall;
use Exceedone\Exment\Services\AiFeatures\ByoAiOcr;
use Exceedone\Exment\Services\AiFeatures\ByoAiOcrConsent;
use Exceedone\Exment\Services\AiFeatures\ByoAiOcrPrompt;
use Exceedone\Exment\Services\Encryption\EncryptedColumns;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * 領収書の読み取り: one receipt, read into the values of one line. Nothing is saved here.
 *
 * It is the AI-OCR of Exment (BYO AI) with the fields of an expense: its feature, its model, its consent, its limits,
 * its masking and its send log apply. Where it is not on, or this Exment does not have it, nothing is sent anywhere and
 * the screens show the picture beside empty fields.
 *
 * What cannot be read is never an error of the screen: the picture stays there, and the fields are filled by hand.
 */
class Ocr
{
    /** The columns of a line the AI may read, and how a receipt names them. */
    public const FIELDS = [
        'use_date' => ['日付', '発行日', '利用日', '領収日'],
        'payee' => ['支払先', '店名', '発行者', '会社名'],
        'amount' => ['合計（税込）', 'お支払い金額', '請求金額'],
        'invoice_no' => ['登録番号', 'インボイス番号', '適格請求書発行事業者登録番号'],
        'tax_rate' => ['税率'],
        'content' => ['品名', '内容', '但し書き'],
    ];

    /** The amounts of a receipt with both rates (スーパー, コンビニ): the rate of the line => the name in the answer. */
    public const SPLIT = ['10' => 'amount_10', '8' => 'amount_8'];

    /** How long a text of a line may be (Claims::validate): an AI may put the whole receipt into one field. */
    protected const LENGTHS = ['payee' => 200, 'content' => 1000];

    /** The failures another try does not change: a limit is reached, or the administrator has to see to it. */
    protected const FINAL = [
        AiFeatureCall::DAILY_LIMIT, AiCostLimits::MONTHLY_LIMIT, AiCostLimits::MONTHLY_LIMIT_USER,
        AiProviderException::NOT_INSTALLED, AiProviderException::NO_KEY, AiProviderException::AUTH, AiProviderException::UNKNOWN_PROVIDER,
        AiProviderException::BLOCKED_URL, AiProviderException::REDIRECT,
    ];

    /**
     * How long the screen asks again for the answer of a provider that answers later, and how long one request may take, where the
     * provider answers at once (seconds). No request of the server waits for a later answer: a few receipts read at the same time
     * would keep everybody else waiting.
     */
    protected const WAIT = 120;
    protected const HOLD = 600;

    /** How long an AI on a server of the site's own may take for one receipt (seconds): one to three minutes are usual without a large GPU. */
    protected const OWN_SERVER = 300;

    /** How long the word of the screen for its request is kept (seconds). */
    protected const KEPT = 1200;

    /** @var string|null the word of the screen for the request that is being made */
    protected static ?string $word = null;
    protected static bool $listens = false;

    /** Whether the login user can have a receipt read now. Not where the site keeps 領収書 itself from the AI: the picture is what is sent. */
    public static function enabled(): bool
    {
        return class_exists(ByoAiOcr::class) && ByoAiOcr::enabled() && !AiDataFilter::tableHidden(Claims::details())
            && static::mayRead(CustomColumn::getEloquent(Claims::RECEIPT, Claims::DETAIL)) && count(static::readable()) > 0;
    }

    /**
     * The tables an administrator still has to open to AI, by their names: from the version of Exment on in which every table is closed to
     * AI at first. They are not opened here: it is up to the site what AI is given.
     *
     * @return array<int, string>
     */
    public static function closed(): array
    {
        if (!method_exists(AiDataFilter::class, 'tableAccess')) {
            return [];
        }
        $tables = array_filter([Claims::details(), CustomTable::getEloquent(Items::TABLE)]);
        return array_values(array_map(fn ($table) => strval($table->table_view_name), array_filter($tables, fn ($table) => AiDataFilter::tableHidden($table))));
    }

    /** The text to agree to before the first picture is sent (null: agreed already). */
    public static function consentText(): ?string
    {
        return ByoAiOcrConsent::given() ? null : ByoAiOcrConsent::text();
    }

    /** Whether the AI of the site reads such a file (its type and its size). */
    public static function supports(UploadedFile $file): bool
    {
        return ByoAiOcr::supports(strval($file->getClientOriginalName()), intval($file->getSize()));
    }

    /** Whether the AI of the site reads PDFs: a model on a server of the site's own often reads pictures only. */
    public static function readsPdf(): bool
    {
        return class_exists(ByoAiOcr::class) && ByoAiOcr::readsPdf();
    }

    /** Why the AI of the site does not read a file (supports). */
    public static function notSupported(UploadedFile $file): string
    {
        return Pack::trans(strtolower($file->getClientOriginalExtension()) === 'pdf' && !static::readsPdf() ? 'ocr.pdf' : 'ocr.file');
    }

    /**
     * @param array<string, mixed> $values
     * @return array{read: bool, message: string, again: bool, values: object} again: another try may work
     */
    public static function result(array $values, string $message = '', bool $again = false): array
    {
        return ['read' => count($values) > 0, 'message' => $message, 'again' => $again, 'values' => (object)$values];
    }

    /**
     * The values are not given here but to the question that follows (check). Where the AI takes minutes, the web server before
     * PHP may have given up this request: the reading goes on, and the screen asks with the word it sent.
     *
     * @param mixed $word the word of the screen for this request (32 hexadecimal digits)
     * @return array{wait: string}|array{read: bool, message: string, again: bool, values: object} as answer()
     */
    public static function read(UploadedFile $file, $word = null): array
    {
        $timeout = static::timeout();
        Pack::allow(max(static::HOLD, $timeout + 60));
        ignore_user_abort(true);
        $contents = strval(file_get_contents(strval($file->getRealPath())));
        AiMasking::takeTotal();
        $fields = static::fields();
        $masked = AiMasking::takeTotal();
        $text = ByoAiOcrPrompt::text($fields);
        $request = AiProviders::request(static::system($fields), $text, [], ByoAiOcrPrompt::schema($fields), [
            'model' => ByoAiOcr::model(),
            'fallbacks' => static::fallbacks(ByoAiOcr::model()),
            'max_tool_calls' => 0,
            'timeout' => $timeout,
        ]);
        // the picture and its type only, never the name of the file
        $request->attachments = [[
            'media_type' => AiVision::mediaType($file->getClientOriginalExtension()),
            'data' => base64_encode($contents),
        ]];
        static::listen($word);
        try {
            $row = AiFeatureCall::start(ByoAiOcr::LOG_FEATURE, $request, [
                'target' => Claims::DETAIL, 'bytes' => strlen($contents) + strlen($text), 'masked' => $masked,
            ], static::keep(...));
        } finally {
            static::$word = null;
        }
        return $row->status === AiFeatureRequest::FAILED ? static::answer($row) : ['wait' => strval($row->request_id)];
    }

    /** Exment gives the number of a request only with its answer: it is kept for the word of the screen as soon as there is one. */
    protected static function listen($word): void
    {
        static::$word = static::isWord($word) ? $word : null;
        if (is_null(static::$word) || static::$listens) {
            return;
        }
        static::$listens = true;
        Event::listen('eloquent.created: ' . AiFeatureRequest::class, function (AiFeatureRequest $row): void {
            if (!is_null(static::$word)) {
                Cache::put(static::keyOf(static::$word), strval($row->request_id), static::KEPT);
                static::$word = null;
            }
        });
    }

    protected static function isWord($word): bool
    {
        return is_string($word) && preg_match('/^[0-9a-f]{32}$/D', $word) === 1;
    }

    protected static function keyOf(string $word): string
    {
        return 'exment_expense_ocr_' . \Exment::getUserId() . '_' . $word;
    }

    /** How long the AI may take for one receipt (seconds): as the settings say, and more on a server of the site's own. */
    protected static function timeout(): int
    {
        $timeout = max(1, intval(config('exment.ai_agent.timeout', 120)));
        $own = AiProviders::providerName() === OpenAiProvider::NAME && !AiProviders::isOpenAiHost(AiProviders::baseUrl(OpenAiProvider::NAME));
        return $own ? max($timeout, static::OWN_SERVER) : $timeout;
    }

    /**
     * The answer to a receipt that was given to the AI before (read), for the person who gave it.
     *
     * @param mixed $id "wait" of answer(), or the word of the screen
     * @return array{wait: string}|array{read: bool, message: string, again: bool, values: object}|null as answer(); null: no such request
     */
    public static function check($id): ?array
    {
        $id = static::isWord($id) ? Cache::get(static::keyOf($id)) : $id;
        $row = !is_string($id) || preg_match('/^[0-9a-f-]{36}$/D', $id) !== 1 ? null : AiFeatureRequest::query()->where('request_id', $id)
            ->where('feature', ByoAiOcr::LOG_FEATURE)->where('target', Claims::DETAIL)->where('created_user_id', \Exment::getUserId())->first();
        if (!($row instanceof AiFeatureRequest)) {
            return null;
        }
        // no ticket: the request that asks the AI is still running. Exment would take it for one that was cut off
        return static::answer($row->isOpen() && is_nullorempty($row->ticket) ? $row : AiFeatureCall::check($row, static::keep(...)));
    }

    /** @return array<string, mixed> what is kept of an answer until it is taken */
    protected static function keep(AiResponse $response): array
    {
        return OcrAnswer::shape($response->data, array_merge(array_keys(static::FIELDS), array_values(static::SPLIT), ['account', 'account_reason']));
    }

    /**
     * @return array{wait: string}|array{read: bool, message: string, again: bool, values: object} wait: there is no answer yet, the
     *     screen asks for it again with this
     */
    protected static function answer(AiFeatureRequest $row): array
    {
        $wait = is_nullorempty($row->ticket) ? static::timeout() + 30 : static::WAIT;
        if ($row->status === AiFeatureRequest::PROCESSING && $row->created_at && $row->created_at->copy()->addSeconds($wait)->isFuture()) {
            return ['wait' => strval($row->request_id)];
        }
        if ($row->status !== AiFeatureRequest::COMPLETED) {
            $failed = $row->status === AiFeatureRequest::FAILED;
            return static::result(
                [],
                Pack::trans('ocr.failed', ['reason' => $failed ? AiFeatureCall::failureText($row->error_code) : Pack::trans('ocr.late')]),
                !$failed || !in_array($row->error_code, static::FINAL, true)
            );
        }
        $asked = array_column(static::fields(), 'column_name');
        // only their names here: these masks are not counted as sent
        AiMasking::takeTotal();
        AiMasking::takeCounts();
        $values = static::normalize(ByoAiOcrPrompt::values(AiFeatureCall::take($row), $asked));
        return static::result($values, count($values) > 0 ? '' : Pack::trans('ocr.nothing'), count($values) === 0);
    }

    /**
     * The fallback models of the settings that read documents too and that the guard allows (as ByoAiOcr).
     *
     * @return array<int, string>
     */
    protected static function fallbacks(string $model): array
    {
        return array_values(array_intersect(AiProviders::fallbackModelsOf(config('exment.ai_agent.fallbacks', ''), $model), AiVision::selectableModels()));
    }

    // ---- what is asked -----------------------------------------------------------------------

    /**
     * The columns of FIELDS that may go to the AI: not the ones the site keeps from it, and not the encrypted ones.
     *
     * @return array<string, CustomColumn>
     */
    protected static function readable(): array
    {
        $columns = [];
        foreach (array_keys(static::FIELDS) as $name) {
            $column = CustomColumn::getEloquent($name, Claims::DETAIL);
            if (static::mayRead($column)) {
                $columns[$name] = $column;
            }
        }
        return $columns;
    }

    protected static function mayRead(?CustomColumn $column): bool
    {
        return !is_null($column) && !AiDataFilter::columnExcluded($column) && !EncryptedColumns::isEncrypted($column);
    }

    /**
     * The items as they are sent (masked, as the choices of the AI-OCR of Exment): text => number. Empty: the site keeps
     * the items from the AI, and the item is chosen by the words of the line.
     *
     * @return array<string, int>
     */
    protected static function itemTexts(): array
    {
        if (AiDataFilter::tableHidden(CustomTable::getEloquent(Items::TABLE)) || !static::mayRead(CustomColumn::getEloquent('account_no', Items::TABLE))
            || !static::mayRead(CustomColumn::getEloquent('account_name', Items::TABLE)) || !static::mayRead(CustomColumn::getEloquent('account_item', Claims::DETAIL))) {
            return [];
        }
        $texts = [];
        foreach (Items::all() as $item) {
            $texts[AiMasking::mask($item['no'] . ' ' . $item['name'])][] = $item['no'];
        }
        // two items that look the same once they are masked: the answer would not say which
        return array_map(fn ($numbers) => $numbers[0], array_filter($texts, fn ($numbers) => count($numbers) === 1));
    }

    /** @return array<int, array<string, mixed>> */
    protected static function fields(): array
    {
        $columns = static::readable();
        $fields = [];
        foreach ($columns as $name => $column) {
            $options = $name === 'tax_rate' ? array_map(fn ($text) => AiMasking::mask(strval($text)), array_values($column->createSelectOptions())) : null;
            $fields[] = ByoAiOcrPrompt::field($name, $name === 'amount' ? 'integer' : strval($column->column_type), static::FIELDS[$name], $options);
        }
        if (isset($columns['amount'], $columns['tax_rate'])) {
            $fields[] = ByoAiOcrPrompt::field(static::SPLIT['10'], 'integer', ['10%対象', '10%対象計', '標準税率']);
            $fields[] = ByoAiOcrPrompt::field(static::SPLIT['8'], 'integer', ['8%対象', '軽減税率対象', '軽減8%']);
        }
        $items = static::itemTexts();
        if (count($items) > 0) {
            $fields[] = ByoAiOcrPrompt::field('account', 'select', ['勘定科目'], array_map('strval', array_keys($items)));
            $fields[] = ByoAiOcrPrompt::field('account_reason', 'text', ['科目の理由']);
        }
        return $fields;
    }

    /**
     * The instructions of the AI-OCR of Exment, and the ones for what a receipt does not say as such.
     *
     * @param array<int, array<string, mixed>> $fields
     */
    protected static function system(array $fields): string
    {
        $asked = array_column($fields, 'column_name');
        $text = ByoAiOcrPrompt::system();
        if (in_array(static::SPLIT['8'], $asked, true)) {
            $text .= "\n- The fields amount_10 and amount_8: only when the document has items of both tax rates (10% and the reduced 8%). The amount of each rate including its tax, so that the two add up to the amount. Null for both in every other case.";
        }
        if (in_array('account', $asked, true)) {
            $text .= "\n- Exception, the field account: it is not written in the document. Choose the option that fits the expense best; null if none fits."
                . "\n- Exception, the field account_reason: why that option, in Japanese, 20 characters at most (as 飲食店・2 名).";
        }
        return $text;
    }

    // ---- what is answered --------------------------------------------------------------------

    /**
     * The values as the fields of the screen take them; what cannot be read so is left out.
     *
     * @param array<string, string> $read
     * @return array<string, mixed>
     */
    protected static function normalize(array $read): array
    {
        $values = [];
        $columns = static::readable();
        foreach ($columns as $name => $column) {
            $value = isset($read[$name]) ? ByoAiOcr::normalize($column, $read[$name]) : null;
            if ($value !== null && $value !== '') {
                $values[$name] = isset(static::LENGTHS[$name]) ? mb_substr($value, 0, static::LENGTHS[$name]) : $value;
            }
        }
        if (isset($values['amount'])) {
            $values['amount'] = static::yen($values['amount']);
        }
        if (isset($values['invoice_no'])) {
            $number = strtoupper(strval(preg_replace('/[\s\-－ー]/u', '', mb_convert_kana($values['invoice_no'], 'as'))));
            // not the form of a number: left empty, as every value that was not read
            if (Claims::isInvoiceNo($number)) {
                $values['invoice_no'] = $number;
            } else {
                unset($values['invoice_no']);
            }
        }
        $split = [];
        foreach (isset($columns['amount'], $columns['tax_rate']) ? static::SPLIT : [] as $rate => $name) {
            $amount = isset($read[$name]) ? static::yen(ByoAiOcr::normalize($columns['amount'], $read[$name])) : 0;
            if ($amount > 0) {
                $split[$rate] = $amount;
            }
        }
        if (count($split) === count(static::SPLIT)) {
            // the person sees the total beside the two amounts, and the difference when there is one
            $values['split'] = (object)$split;
            $values['amount'] = $values['amount'] ?? array_sum($split);
            unset($values['tax_rate']);
        }
        $no = static::itemOf($read['account'] ?? '');
        if (!is_null($no)) {
            $values['account_no'] = $no;
            $values['account_reason'] = mb_substr($read['account_reason'] ?? '', 0, 50);
        }
        return $values;
    }

    /** The number of the item of an answer: its text as it was sent, or its number alone. */
    protected static function itemOf(string $answer): ?int
    {
        $texts = static::itemTexts();
        // only compared here: these masks are not counted as sent
        AiMasking::takeTotal();
        AiMasking::takeCounts();
        return $texts[$answer] ?? (ctype_digit($answer) && in_array(intval($answer), $texts, true) ? intval($answer) : null);
    }

    protected static function yen(?string $value): int
    {
        return intval(round(floatval($value)));
    }
}
