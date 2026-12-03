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
        public static function getCurrentRoute(): string
        {
            return 'setting.editCompanySettings';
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
    use Illuminate\Support\Facades\Log;
    use Leantime\Core\Events\EventDispatcher;
    use Leantime\Plugins\LeanLib\Services\PluginManagerRegistry;

    require __DIR__.'/../Services/PluginManagerRegistry.php';

    function expectSame(mixed $expected, mixed $actual, string $label): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($label.' (received '.var_export($actual, true).')');
        }
    }

    function contribution(callable $render, string $pluginId = 'LeanLib'): array
    {
        return ['apiVersion' => 1, 'pluginId' => $pluginId, 'render' => $render];
    }

    function registerFilter(string $hook, int $priority, callable $listener): void
    {
        EventDispatcher::$registry[$hook][] = ['listener' => $listener, 'priority' => $priority];
    }

    $manager = new PluginManagerRegistry();
    $hook = PluginManagerRegistry::HOOK;
    expectSame(null, $manager->renderSettings('LeanLib'), 'No registered providers');

    $payloadSeen = null;
    $contextSeen = null;
    $renderContextSeen = null;
    $unselected = contribution(static fn () => throw new RuntimeException('Unselected renderer must not run'), 'LeanOther');
    registerFilter($hook, 20, static function (array $entries, array $context) use (&$payloadSeen, &$contextSeen, &$renderContextSeen): array {
        $payloadSeen = $entries;
        $contextSeen = $context;
        $entries[] = contribution(static function (array $context) use (&$renderContextSeen): string {
            $renderContextSeen = $context;
            return '<p>LeanLib overview</p>';
        });
        return $entries;
    });
    registerFilter($hook, 10, static function (array &$entries, array &$context): array {
        $entries = [];
        $context['pluginId'] = 'Unexpected';
        throw new RuntimeException('Provider discovery failed');
    });
    registerFilter($hook, 15, static fn (): string => 'invalid list');
    registerFilter($hook, 17, static function (): array {
        return null;
    });
    registerFilter($hook, 20, static function (array $entries): array {
        $entries[] = contribution(static fn (): string => '<p>Duplicate</p>');
        return $entries;
    });
    registerFilter('leantime.plugins.*.pluginManager.settings', 5, static fn (array $entries): array => [...$entries, $unselected]);
    registerFilter('leantime.plugins.leantimelib.anotherHook', 1, static fn (): array => []);

    $selectedContext = ['pluginId' => 'LeanLib', 'scope' => 'plugin-manager'];
    expectSame('<p>LeanLib overview</p>', $manager->renderSettings('LeanLib'), 'Healthy listener after throwing and invalid listeners');
    expectSame([$unselected], $payloadSeen, 'Preserved contribution from earlier wildcard listener');
    expectSame([
        'current_route' => 'setting.editCompanySettings',
        'currentEvent' => $hook,
        ...$selectedContext,
    ], $contextSeen, 'Legacy Leantime filter context');
    expectSame($selectedContext, $renderContextSeen, 'Public renderer context');
    expectSame(4, count(Log::$errors), 'Log each failed listener and the duplicate contribution');
    expectSame(null, $manager->renderSettings('NoProvider'), 'No matching contribution');

    foreach ([
        'Throwing renderer' => static fn () => throw new RuntimeException('Renderer failed'),
        'Invalid render return' => static fn (): array => [],
        'Blank render return' => static fn (): string => '  ',
    ] as $label => $render) {
        EventDispatcher::$registry = [];
        registerFilter($hook, 10, static fn (): array => [contribution($render)]);
        expectSame(null, $manager->renderSettings('LeanLib'), $label);
    }

    echo "Plugin manager provider isolation passed.\n";
}
