<?php
// ExmentExpense: a receipt read by each AI that can be chosen (Claude, the APIs of the form of OpenAI as a local LLM, Gemini), from
// the file to the fields. Made-up answers: nothing leaves the machine, no key, no database.
// The providers, the request and the reading of the answer are the ones of Exment 8.0 itself, its folder is given:
//   php expense/tools/test-ocr.php C:/exment
// Around them stand-ins (the database, the settings, the HTTP client, the package of Anthropic).

namespace Carbon {
    class Carbon
    {
        public static int $now = 1800000000;

        public function __construct(public int $at)
        {
        }

        public static function now(): self
        {
            return new self(self::$now);
        }

        public function copy(): self
        {
            return new self($this->at);
        }

        public function addMinutes($n): self
        {
            return $this->addSeconds($n * 60);
        }

        public function addSeconds($n): self
        {
            $this->at += $n;
            return $this;
        }

        public function isFuture(): bool
        {
            return $this->at > self::$now;
        }

        public function greaterThanOrEqualTo($other): bool
        {
            return $this->at >= $other->at;
        }
    }
}

namespace Illuminate\Support {
    class Str
    {
        public static int $n = 0;

        public static function uuid(): string
        {
            return sprintf('00000000-0000-4000-8000-%012d', ++self::$n);
        }
    }
}

namespace Illuminate\Http {
    class UploadedFile
    {
        public function __construct(private string $path, private string $name)
        {
        }

        public function getClientOriginalName()
        {
            return $this->name;
        }

        public function getClientOriginalExtension()
        {
            return pathinfo($this->name, PATHINFO_EXTENSION);
        }

        public function getSize()
        {
            return filesize($this->path);
        }

        public function getRealPath()
        {
            return $this->path;
        }
    }
}

namespace Illuminate\Support\Facades {
    class Event
    {
        public static array $listeners = [];

        public static function listen(string $name, \Closure $do): void
        {
            static::$listeners[$name][] = $do;
        }
    }

    class Cache
    {
        public static array $kept = [];

        public static function put($key, $value, $seconds): void
        {
            static::$kept[$key] = $value;
        }

        public static function get($key)
        {
            return static::$kept[$key] ?? null;
        }
    }

    class Http
    {
        /** @var array<string, mixed> what the service answers: status, body; or an exception */
        public static $answer;
        /** @var array<int, array{url: string, headers: array, body: array, timeout: int}> */
        public static array $sent = [];
        /** @var \Closure|null what goes on while the AI reads */
        public static ?\Closure $meanwhile = null;
        private array $headers = [];
        private int $timeout = 0;

        public static function withHeaders(array $headers): self
        {
            $me = new self();
            $me->headers = $headers;
            return $me;
        }

        public function timeout($seconds): self
        {
            $this->timeout = $seconds;
            return $this;
        }

        public function __call($name, $arguments)
        {
            return $this;
        }

        public function post($url, $body)
        {
            static::$sent[] = ['url' => $url, 'headers' => $this->headers, 'body' => $body, 'timeout' => $this->timeout];
            if (static::$meanwhile) {
                (static::$meanwhile)();
            }
            if (static::$answer instanceof \Throwable) {
                throw static::$answer;
            }
            return new class (static::$answer) {
                public function __construct(private array $answer)
                {
                }

                public function status()
                {
                    return $this->answer['status'] ?? 200;
                }

                public function json()
                {
                    return $this->answer['body'];
                }

                public function body()
                {
                    return json_encode($this->answer['body']);
                }
            };
        }
    }
}

// the package of Anthropic
namespace Anthropic {
    class Client
    {
        public static $answer;
        public static array $sent = [];
        public $messages;

        public function __construct(...$options)
        {
            $this->messages = new class () {
                public function create(...$params)
                {
                    \Anthropic\Client::$sent[] = $params;
                    return \Anthropic\Client::$answer;
                }
            };
        }
    }
}

namespace GuzzleHttp {
    class Client
    {
        public function __construct(array $options)
        {
        }
    }
}

namespace Exceedone\Exment\Enums {
    class ColumnType
    {
        public const TEXT = 'text';
        public const TEXTAREA = 'textarea';
        public const URL = 'url';
        public const EMAIL = 'email';
        public const INTEGER = 'integer';
        public const DECIMAL = 'decimal';
        public const CURRENCY = 'currency';
        public const DATE = 'date';
        public const DATETIME = 'datetime';
        public const TIME = 'time';
        public const SELECT = 'select';
        public const SELECT_VALTEXT = 'select_valtext';
    }
}

namespace Exceedone\Exment\Model {
    class System
    {
        public static array $values = [];

        public static function __callStatic($name, $arguments)
        {
            return static::$values[$name] ?? null;
        }
    }

    class CustomTable
    {
        public static function getEloquent($name)
        {
            return new static();
        }
    }

    class CustomColumn
    {
        public const TYPES = ['use_date' => 'date', 'payee' => 'text', 'amount' => 'currency', 'invoice_no' => 'text', 'tax_rate' => 'select_valtext', 'content' => 'textarea', 'receipt' => 'file'];
        public $column_type;

        public function __construct(public string $column_name)
        {
            $this->column_type = self::TYPES[$column_name] ?? 'text';
        }

        public static function getEloquent($name, $table)
        {
            return new static($name);
        }

        public function createSelectOptions(): array
        {
            return ['10' => '10%', '8' => '軽減 8%', 'exempt' => '対象外・非課税'];
        }
    }

    // the send log, in memory
    class AiFeatureRequest
    {
        public const PROCESSING = 'processing';
        public const COMPLETED = 'completed';
        public const FAILED = 'failed';
        public const ERROR_LENGTH = 1000;
        public static array $rows = [];
        private array $a = [];
        private $output;

        public function __get($name)
        {
            return $this->a[$name] ?? null;
        }

        public function __set($name, $value)
        {
            $this->a[$name] = $value;
        }

        public function __isset($name)
        {
            return isset($this->a[$name]);
        }

        public static function tableExists(): bool
        {
            return false;
        }

        public function fill(array $values): void
        {
            $this->a = $values + $this->a;
        }

        public function save(): void
        {
            if (!in_array($this, static::$rows, true)) {
                static::$rows[] = $this;
                $this->a['created_at'] = \Carbon\Carbon::now();
                foreach (\Illuminate\Support\Facades\Event::$listeners['eloquent.created: ' . self::class] ?? [] as $do) {
                    $do($this);
                }
            }
        }

        public function isOpen(): bool
        {
            return $this->status === self::PROCESSING;
        }

        public function setOutput($output): void
        {
            $this->output = $output;
        }

        public function output()
        {
            return $this->output;
        }

        public static function query()
        {
            return new class () {
                private array $wheres = [];

                public function where($name, $value): self
                {
                    $this->wheres[$name] = $value;
                    return $this;
                }

                public function first()
                {
                    foreach (AiFeatureRequest::$rows as $row) {
                        if (count(array_filter($this->wheres, fn ($value, $name) => $row->$name !== $value, ARRAY_FILTER_USE_BOTH)) === 0) {
                            return $row;
                        }
                    }
                    return null;
                }
            };
        }
    }
}

namespace Exceedone\Exment\Services {
    class Features
    {
        public const BYO_AI_OCR = 'byo_ai_ocr';

        public static function allowed($feature): bool
        {
            return true;
        }
    }
}

namespace Exceedone\Exment\Services\Encryption {
    class EncryptedColumns
    {
        public static function isEncrypted($column): bool
        {
            return false;
        }
    }
}

namespace Exceedone\Exment\Services\AiFeatures {
    class ByoAiOcrConsent
    {
    }
}

namespace Exceedone\Exment\Services\Ai {
    class AiGuard
    {
        public static function __callStatic($name, $arguments)
        {
            return in_array($name, ['providerAllowed', 'modelAllowed'], true) ? true : null;
        }
    }

    class AiCostLimits
    {
        public const MONTHLY_LIMIT = 'monthly_limit';
        public const MONTHLY_LIMIT_USER = 'monthly_limit_user';

        public static function __callStatic($name, $arguments)
        {
            return null;
        }
    }

    class AiSent
    {
        public const CHANNEL_SERVER = 'server';

        public static function flush(...$arguments): void
        {
        }
    }

    class AiMasking
    {
        public static function mask($text)
        {
            return $text;
        }

        public static function takeTotal(): int
        {
            return 0;
        }

        public static function takeCounts(): array
        {
            return [];
        }
    }

    class AiDataFilter
    {
        public static function tableHidden($table): bool
        {
            return false;
        }

        public static function columnExcluded($column): bool
        {
            return false;
        }
    }

    class AiEndpoint
    {
        public static function inspect($url): array
        {
            return ['reason' => null, 'host' => strval(parse_url($url, PHP_URL_HOST)), 'port' => 80, 'ips' => [], 'internal' => true];
        }

        public static function azure($url): bool
        {
            return false;
        }
    }

    class AiNoRedirectClient
    {
        public function __construct($client)
        {
        }
    }
}

namespace App\Plugins\ExmentExpense {
    class Claims
    {
        public const DETAIL = 'request_expense_detail';
        public const RECEIPT = 'receipt';

        public static function details()
        {
            return new \Exceedone\Exment\Model\CustomTable();
        }

        public static function isInvoiceNo($number): bool
        {
            return preg_match('/^T\d{13}$/', $number) === 1;
        }
    }

    class Items
    {
        public const TABLE = 'expense_item';

        public static function all(): array
        {
            return [['no' => 1, 'name' => '旅費交通費'], ['no' => 5, 'name' => '会議費']];
        }
    }

    class Pack
    {
        public static int $allowed = 0;

        public static function allow(int $seconds): void
        {
            static::$allowed = $seconds;
        }

        public static function trans($key, $replace = [])
        {
            return $key;
        }
    }
}

namespace {
    use App\Plugins\ExmentExpense\Ocr;
    use App\Plugins\ExmentExpense\Pack;
    use Exceedone\Exment\Model\AiFeatureRequest;
    use Exceedone\Exment\Model\System;
    use Illuminate\Http\UploadedFile;
    use Illuminate\Support\Facades\Http;

    class Exment
    {
        public static int $user = 3;

        public static function getUserId()
        {
            return static::$user;
        }
    }

    class Log
    {
        public static function warning($text): void
        {
        }
    }

    function config($key, $default = null)
    {
        return [
            'exment.ai_agent.timeout' => 120, 'exment.ai_agent.max_retries' => 0, 'exment.ai_agent.model' => 'claude-test',
            'exment.ai_agent.vision_models' => ['claude-test'], 'exment.ai_agent.prices' => [],
            'exment.ai_agent.anthropic.api_key' => 'test', 'exment.ai_agent.gemini.api_key' => 'test',
        ][$key] ?? $default;
    }
    function exmtrans($key)
    {
        return $key;
    }
    function is_nullorempty($value): bool
    {
        return is_null($value) || $value === '';
    }
    function data_get($data, $key, $default = null)
    {
        foreach (explode('.', $key) as $part) {
            if (!is_array($data) || !isset($data[$part])) {
                return $default;
            }
            $data = $data[$part];
        }
        return $data;
    }
    function class_basename($class): string
    {
        return basename(str_replace('\\', '/', is_object($class) ? get_class($class) : $class));
    }

    $core = rtrim(str_replace('\\', '/', $argv[1] ?? dirname(__DIR__, 2) . '/.github/ci/vendor/exceedone/exment'), '/');
    if (!is_file($core . '/src/Services/Ai/AiProviders.php')) {
        fwrite(STDERR, "The source of Exment 8.0 is not in $core\n");
        exit(2);
    }
    // whatever of Exment is asked for, and is not a stand-in
    $used = [];
    spl_autoload_register(function (string $class) use ($core, &$used) {
        foreach (['Exceedone\\Exment\\' => $core . '/src/', 'App\\Plugins\\ExmentExpense\\' => dirname(__DIR__) . '/ExmentExpense/'] as $prefix => $dir) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (str_starts_with($class, $prefix) && is_file($file)) {
                $used[] = $class;
                require $file;
            }
        }
    });

    $bad = 0;
    $check = function (string $name, $got, $wanted) use (&$bad) {
        $ok = $got === $wanted;
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : "\n      got    " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n      wanted " . json_encode($wanted, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };
    $folder = sys_get_temp_dir() . '/exment-expense-ocr-' . getmypid();
    mkdir($folder);
    file_put_contents($folder . '/a.jpg', 'made-up picture');
    $picture = new UploadedFile($folder . '/a.jpg', '山田さんの領収書.jpg');
    $pdf = new UploadedFile($folder . '/a.jpg', 'a.pdf');

    $openai = fn (string $text) => ['body' => ['id' => 'x', 'model' => 'm', 'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $text]]]]];
    $gemini = fn (string $text) => ['body' => ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]]];
    $claude = fn (string $text) => (object)['id' => 'x', 'model' => 'claude-test', 'stopReason' => 'end_turn', 'content' => [(object)['type' => 'text', 'text' => $text]]];
    $local = ['ai_providers' => ['provider' => 'openai', 'openai' => ['base_url' => 'http://192.168.1.10:11434/v1', 'models' => [
        ['id' => 'qwen-vl:7b', 'documents' => true], ['id' => 'reads-pdf', 'documents' => true, 'pdf' => true], ['id' => 'text-only'],
    ]]], 'byo_ai_ocr_model' => 'qwen-vl:7b'];

    $answer = ['use_date' => '2026年12月3日', 'payee' => 'カフェ見本', 'amount' => '1,320円', 'invoice_no' => 'T1234567890123', 'tax_rate' => '10%', 'content' => null,
        'amount_10' => null, 'amount_8' => null, 'account' => '5 会議費', 'account_reason' => '飲食店'];
    $fields = ['use_date' => '2026-12-03', 'payee' => 'カフェ見本', 'amount' => 1320, 'invoice_no' => 'T1234567890123', 'tax_rate' => '10', 'account_no' => 5, 'account_reason' => '飲食店'];
    // as the screen does it: the file, then the question for what was read
    $read = function ($file = null, ?string $word = null) use ($picture) {
        $got = Ocr::read($file ?? $picture, $word);
        return isset($got['wait']) ? Ocr::check($got['wait']) : $got;
    };

    foreach ([
        'Claude' => [['byo_ai_ocr_model' => 'claude-test'], $claude],
        'an API of the form of OpenAI on a server of the site (a local LLM, no key)' => [$local, $openai],
        'Gemini' => [['ai_providers' => ['provider' => 'gemini', 'gemini' => ['models' => [['id' => 'gemini-test', 'documents' => true, 'pdf' => true]]]], 'byo_ai_ocr_model' => 'gemini-test'], $gemini],
    ] as $name => [$settings, $form]) {
        System::$values = $settings;
        Http::$sent = \Anthropic\Client::$sent = [];
        Http::$answer = \Anthropic\Client::$answer = $form(json_encode($answer, JSON_UNESCAPED_UNICODE));
        $check("$name: can be used", Ocr::enabled(), true);
        $got = $read();
        $check("$name: into the fields", (array)$got['values'], $fields);
        $sent = json_encode([Http::$sent, \Anthropic\Client::$sent], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $check("$name: the picture goes, the name of the file does not", [str_contains($sent, base64_encode('made-up picture')), str_contains($sent, '山田')], [true, false]);
        $check("$name: asked once", count(Http::$sent) + count(\Anthropic\Client::$sent), 1);
    }

    // a model on the site's own server
    System::$values = $local;
    Http::$sent = [];
    Http::$answer = $openai(json_encode($answer, JSON_UNESCAPED_UNICODE));
    $read();
    $check('local: the address of the site, no key', [Http::$sent[0]['url'], Http::$sent[0]['headers']], ['http://192.168.1.10:11434/v1/chat/completions', []]);
    $check('local: five minutes for one receipt', [Http::$sent[0]['timeout'], Pack::$allowed >= 360], [300, true]);
    $check('local: a model that reads no PDF', [Ocr::supports($picture), Ocr::supports($pdf), Ocr::notSupported($pdf)], [true, false, 'ocr.pdf']);
    System::$values['byo_ai_ocr_model'] = 'reads-pdf';
    $check('local: a model that reads PDFs', Ocr::supports($pdf), true);
    System::$values['byo_ai_ocr_model'] = 'text-only';
    $check('local: a model that reads no pictures cannot be used', Ocr::enabled(), false);
    System::$values = $local;

    foreach ([
        'in a block of code' => ["```json\n" . json_encode(['amount' => 500, 'payee' => '店']) . "\n```", ['payee' => '店', 'amount' => 500]],
        'only some of the fields, others of a wrong kind' => ['{"amount":"980","use_date":"きのう","payee":["a","b"],"invoice_no":"T12","tax_rate":"12%"}', ['amount' => 980]],
        'inside another object' => ['{"fields":{"amount":"¥980","payee":"店"}}', ['payee' => '店', 'amount' => 980]],
        'a list of names and values' => ['{"result":[{"name":"amount","value":980},{"name":"payee","value":"店"}]}', ['payee' => '店', 'amount' => 980]],
        'other capitals' => ['{"Amount":"980","Use Date":"2026-12-03"}', ['use_date' => '2026-12-03', 'amount' => 980]],
        'words for nothing' => ['{"amount":"980","payee":"null","content":"不明","invoice_no":"N/A","tax_rate":true}', ['amount' => 980]],
        'fields nobody asked for' => ['{"total":"980"}', []],
    ] as $name => [$text, $wanted]) {
        Http::$answer = $openai($text);
        $check("the form is not kept, $name", (array)$read()['values'], $wanted);
    }
    Http::$answer = $openai('I cannot read this.');
    $got = $read();
    $check('no JSON at all: no values, a word, another try', [(array)$got['values'], $got['read'], $got['message'], $got['again']], [[], false, 'ocr.failed', true]);
    Http::$answer = new RuntimeException('cURL error 28: Operation timed out');
    $got = $read();
    $check('no answer in time: no values, a word, another try', [(array)$got['values'], $got['message'], $got['again']], [[], 'ocr.failed', true]);

    // the web server gives up the request while the AI reads: the screen asks with its word
    $word = str_repeat('0a', 16);
    Http::$answer = $openai(json_encode($answer, JSON_UNESCAPED_UNICODE));
    Http::$meanwhile = function () use ($word, $check) {
        $got = Ocr::check($word);
        $check('while it reads: wait, and it is not taken for cut off', [isset($got['wait']), end(AiFeatureRequest::$rows)->status], [true, 'processing']);
        Exment::$user = 4;
        $check('while it reads: nothing for another person', Ocr::check($word), null);
        Exment::$user = 3;
        \Carbon\Carbon::$now += 200;
        $check('after 200 seconds: still wait', isset(Ocr::check($word)['wait']), true);
        \Carbon\Carbon::$now += 200;
        $check('after 400 seconds: too late', Ocr::check($word)['message'], 'ocr.failed');
        \Carbon\Carbon::$now -= 400;
    };
    Ocr::read($picture, $word);
    Http::$meanwhile = null;
    $check('then the values, with the word', (array)Ocr::check($word)['values'], $fields);
    $check('words that are none', [Ocr::check('0a'), Ocr::check(['a']), Ocr::check(str_repeat('f', 32))], [null, null, null]);

    // only the AI of BYO AI: no part of a service of exments.com
    $check('nothing but BYO AI is used', array_values(array_filter($used, fn ($class) => preg_match('/saas|cloud|exments/i', $class) === 1)), []);
    $check('nothing of a service is named in the reading', preg_match('/saas|exments\.com/i', file_get_contents(dirname(__DIR__) . '/ExmentExpense/Ocr.php')), 0);

    unlink($folder . '/a.jpg');
    rmdir($folder);
    echo $bad === 0 ? "all OK\n" : "$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
