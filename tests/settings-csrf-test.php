<?php

declare(strict_types=1);

namespace Leantime\Core\Controller {
    class Controller {}
}

namespace Leantime\Plugins\LeanLib\Services {
    class PluginMetadataSynchronizer
    {
        public int $runs = 0;

        public function syncInstalledPluginMetadata(): array
        {
            $this->runs++;
            return ['updated' => 0];
        }
    }
}

namespace {
    use Leantime\Plugins\LeanLib\Controllers\Settings;
    use Leantime\Plugins\LeanLib\Services\PluginMetadataSynchronizer;

    require __DIR__.'/../Controllers/Settings.php';

    class TestRequest
    {
        public string $method = 'POST';
        public mixed $bodyToken = null;
        public mixed $headerToken = null;

        public function isMethod(string $method): bool
        {
            return $this->method === $method;
        }

        public function header(string $name): mixed
        {
            return $name === 'X-CSRF-TOKEN' ? $this->headerToken : null;
        }

        public function input(string $name, mixed $default): mixed
        {
            return $name === '_token' ? $this->bodyToken ?? $default : $default;
        }
    }

    function request(): TestRequest
    {
        global $request;
        return $request;
    }

    function session(): object
    {
        return new class {
            public function token(): string
            {
                return 'known-session-token';
            }
        };
    }

    function app(string $class): PluginMetadataSynchronizer
    {
        global $synchronizer;
        if ($class !== PluginMetadataSynchronizer::class) throw new RuntimeException('Unexpected service '.$class);
        return $synchronizer;
    }

    function response(): object
    {
        return new class {
            public function json(array $body): array
            {
                return $body;
            }
        };
    }

    function abort(int $status, string $message = ''): never
    {
        throw new RuntimeException($message, $status);
    }

    function abort_unless(bool $allowed, int $status): void
    {
        if (!$allowed) abort($status);
    }

    $request = new TestRequest();
    $synchronizer = new PluginMetadataSynchronizer();
    $settings = new Settings();

    foreach ([
        ['GET', 'known-session-token', 405],
        ['POST', null, 419],
        ['POST', ['known-session-token'], 419],
    ] as [$method, $token, $status]) {
        $request->method = $method;
        $request->bodyToken = $token;
        try {
            $settings->syncPluginMetadata();
            throw new RuntimeException('Refresh accepted a request that should have been denied.');
        } catch (RuntimeException $error) {
            if ($error->getCode() !== $status || $synchronizer->runs !== 0) throw $error;
        }
    }

    $request->method = 'POST';
    $request->bodyToken = null;
    $request->headerToken = 'known-session-token';
    if ($settings->syncPluginMetadata() !== ['updated' => 0] || $synchronizer->runs !== 1) {
        throw new RuntimeException('A valid session header must allow a metadata-only refresh.');
    }

    echo "Settings POST session-token guard passed.\n";
}
