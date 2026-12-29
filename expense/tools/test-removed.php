<?php

/**
 * The request that deletes the plugin: its folder is gone before the request ends, and what the plugin
 * listens to at the end of a request (PluginEvent::listen) must still run without an error.
 *
 *   php expense/tools/test-removed.php
 *
 * No Exment here: the classes of the plugin are read by an autoloader that finds nothing any more once the
 * folder is "deleted".
 */

namespace Exceedone\Exment\Services\Plugin {
    class PluginEventBase
    {
    }
}

namespace Illuminate\Support\Facades {
    class Event
    {
        /** @var array<string, \Closure> */
        public static array $listeners = [];

        public static function listen(string $name, \Closure $do): void
        {
            static::$listeners[$name] = $do;
        }
    }
}

namespace {
    use App\Plugins\ExmentExpense\PluginEvent;
    use Illuminate\Foundation\Http\Events\RequestHandled;
    use Illuminate\Queue\Events\JobProcessed;
    use Illuminate\Support\Facades\Event;

    final class FakeApp
    {
        /** @var array<int, \Closure> */
        public static array $terminating = [];

        public function terminating(\Closure $do): void
        {
            static::$terminating[] = $do;
        }
    }

    function app(): FakeApp
    {
        return new FakeApp();
    }

    $deleted = false;
    spl_autoload_register(function (string $class) use (&$deleted): void {
        $file = __DIR__ . '/../' . str_replace(['App\\Plugins\\', '\\'], ['', '/'], $class) . '.php';
        if (!$deleted && str_starts_with($class, 'App\\Plugins\\') && is_file($file)) {
            require $file;
        }
    });

    PluginEvent::listen();
    $deleted = true;

    $bad = 0;
    $ends = ['the end of the request' => Event::$listeners[RequestHandled::class], 'the end of a job' => Event::$listeners[JobProcessed::class]];
    foreach (FakeApp::$terminating as $i => $do) {
        $ends['after the answer ' . ($i + 1)] = $do;
    }
    foreach ($ends as $name => $do) {
        try {
            $do();
            echo "OK  $name\n";
        } catch (\Throwable $e) {
            echo "NG  $name: " . $e->getMessage() . "\n";
            $bad++;
        }
    }
    if (count($ends) < 3) {
        echo "NG  fewer ends than the plugin listens to\n";
        $bad++;
    }
    echo $bad === 0 ? "all OK\n" : "$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
