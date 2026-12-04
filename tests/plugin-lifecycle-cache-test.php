<?php

declare(strict_types=1);

namespace Illuminate\Support\Facades {
    final class Log
    {
        public static array $warnings = [];

        public static function warning(string $message, array $context): void
        {
            self::$warnings[] = $context;
        }
    }
}

namespace Leantime\Core\Controller {
    class Controller
    {
        public object $tpl;
    }

    final class Frontcontroller
    {
        public static function redirect(string $url): string
        {
            return $url;
        }
    }
}

namespace Leantime\Domain\Auth\Models {
    final class Roles
    {
        public static string $owner = 'owner';
        public static string $admin = 'admin';
    }
}

namespace Leantime\Domain\Auth\Services {
    final class Auth
    {
        public static function userHasRole(array $roles, bool $global): bool
        {
            return $global && in_array('owner', $roles, true);
        }
    }
}

namespace Leantime\Domain\Plugins\Services {
    final class Plugins
    {
        public bool $enabled = false;
        public bool $rejectAction = false;
        public bool $rejectClear = false;
        public ?bool $cachedEnabled = null;
        public array $calls = [];

        public function getAllPlugins(): array
        {
            return [(object) ['id' => 1, 'foldername' => 'LeanLib']];
        }

        public function performPluginAction(string $action, int $id): array
        {
            $this->calls[] = $action;
            if ($this->rejectAction) {
                return ['native failure', 'error'];
            }

            // Model a reader replacing the inventory after Leantime's pre-write clear.
            $this->cachedEnabled = $this->enabled;
            $this->enabled = $action === 'enable';
            return ['native success', 'success'];
        }

        public function clearCache(): void
        {
            $this->calls[] = 'clear';
            if ($this->rejectClear) {
                throw new \RuntimeException('cache unavailable');
            }
            $this->cachedEnabled = null;
        }
    }
}

namespace Leantime\Plugins\LeanLib\Services {
    final class PluginPreflight
    {
        public function inspectRegisteredPlugin(object $plugin): array
        {
            return ['valid' => true];
        }
    }
}

namespace {
    use Illuminate\Support\Facades\Log;
    use Leantime\Domain\Plugins\Services\Plugins;
    use Leantime\Plugins\LeanLib\Controllers\Settings;
    use Leantime\Plugins\LeanLib\Services\PluginPreflight;

    require __DIR__.'/../Controllers/Settings.php';
    require __DIR__.'/../Services/PluginManagerLocation.php';

    define('BASE_URL', 'https://leantime.example.test');

    function app(string $class): object
    {
        global $native;
        return match ($class) {
            Plugins::class => $native,
            PluginPreflight::class => new PluginPreflight(),
        };
    }

    function request(): object
    {
        return new class {
            public function isMethod(string $method): bool
            {
                return $method === 'POST';
            }

            public function header(string $name): ?string
            {
                return null;
            }

            public function query(string $key): ?string
            {
                return null;
            }

            public function input(string $key, mixed $default = null): mixed
            {
                global $action;
                return ['action' => $action, 'plugin' => '1', '_token' => 'test-token'][$key] ?? $default;
            }
        };
    }

    function session(): object
    {
        return new class {
            public function token(): string
            {
                return 'test-token';
            }
        };
    }

    function abort_unless(bool $allowed, int $status): void
    {
        if (!$allowed) {
            throw new RuntimeException('Unexpected permission failure.', $status);
        }
    }

    $native = new Plugins();
    $controller = new Settings();
    $controller->tpl = new class {
        public array $notifications = [];

        public function setNotification(string $message, string $severity): void
        {
            $this->notifications[] = [$message, $severity];
        }
    };

    $action = 'enable';
    $controller->managePlugin();
    if (!$native->enabled || $native->cachedEnabled !== null || $native->calls !== ['enable', 'clear']) {
        throw new RuntimeException('Successful native enable must clear stale inventory after persistence.');
    }

    $native->calls = [];
    $native->rejectAction = true;
    $controller->managePlugin();
    if ($native->calls !== ['enable'] || end($controller->tpl->notifications) !== ['native failure', 'error']) {
        throw new RuntimeException('Failed native actions must retain their outcome without another cache clear.');
    }

    $native->calls = [];
    $native->rejectAction = false;
    $native->rejectClear = true;
    $action = 'disable';
    if ($controller->managePlugin() !== BASE_URL.'/plugins/myapps' || $native->enabled ||
        $native->calls !== ['disable', 'clear'] || end($controller->tpl->notifications) !== ['native success', 'success'] ||
        Log::$warnings !== [['action' => 'disable', 'plugin_folder' => 'LeanLib', 'exception_class' => RuntimeException::class]]) {
        throw new RuntimeException('Cache failure must be reported without changing successful self-disable recovery.');
    }

    echo "Native lifecycle cache checks passed.\n";
}
