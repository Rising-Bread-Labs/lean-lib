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
    function registerFilter(string $hook, int $priority, callable $listener): void
    {
        \Leantime\Core\Events\EventDispatcher::$registry[$hook][] = ['listener' => $listener, 'priority' => $priority];
    }
}
