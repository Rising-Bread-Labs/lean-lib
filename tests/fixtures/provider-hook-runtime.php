<?php

namespace Illuminate\Support\Facades {
    class Log
    {
        public static array $errors = [];

        public static function error(string $message, array $context = []): void
        {
            self::$errors[] = [$message, $context];
        }
    }
}

namespace Leantime\Core\Controller {
    class Frontcontroller
    {
        public static string $route = 'setting.editCompanySettings';

        public static function getCurrentRoute(): string
        {
            return self::$route;
        }

        public static function redirect(string $target): string
        {
            return $target;
        }
    }
}

namespace Leantime\Core\Events {
    class EventDispatcher
    {
        public static array $registry = [];

        public static function getFilterRegistry(): array
        {
            return self::$registry;
        }

        public static function findEventListeners(string $hook, array $registry): array
        {
            $listeners = [];
            foreach ($registry as $pattern => $matches) {
                if (fnmatch($pattern, $hook)) $listeners = array_merge($listeners, $matches);
            }
            return $listeners;
        }
    }
}

namespace {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'Leantime\\Plugins\\LeanLib\\';
        if (!str_starts_with($class, $prefix)) return;

        $file = __DIR__.'/../../'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) require $file;
    });

    function registerFilter(string $hook, int $priority, callable $listener): void
    {
        \Leantime\Core\Events\EventDispatcher::$registry[$hook][] = ['listener' => $listener, 'priority' => $priority];
    }
}
