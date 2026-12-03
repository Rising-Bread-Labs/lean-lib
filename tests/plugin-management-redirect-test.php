<?php

// Minimal HTTP and permission doubles let the route policy run without Leantime bootstrapping.
namespace Illuminate\Http {
    final class Request
    {
        public object $headers;

        public function __construct(private string $path, array $headers = [])
        {
            $this->headers = new class ($headers) {
                public function __construct(private array $values) {}

                public function get(string $key): ?string
                {
                    return $this->values[$key] ?? null;
                }
            };
        }

        public function getPathInfo(): string
        {
            return $this->path;
        }
    }
}

namespace Symfony\Component\HttpFoundation {
    class Response
    {
        public const HTTP_OK = 200;

        public function __construct(public string $content, public int $status, public array $headers) {}
    }

    final class RedirectResponse extends Response
    {
        public function __construct(string $destination)
        {
            parent::__construct('', 302, ['Location' => $destination]);
        }
    }
}

namespace Leantime\Domain\Plugins\Permissions {
    final class PluginsPermissions
    {
        public const MANAGE = 'plugins.manage';
    }
}

namespace Leantime\Domain\Setting\Permissions {
    final class SettingPermissions
    {
        public const COMPANY_VIEW = 'company.settings.view';
    }
}

namespace {
    use Illuminate\Http\Request;
    use Leantime\Domain\Plugins\Permissions\PluginsPermissions;
    use Leantime\Domain\Setting\Permissions\SettingPermissions;
    use Leantime\Plugins\LeanLib\Services\PluginManagementRedirect;
    use Symfony\Component\HttpFoundation\Response;

    require_once __DIR__.'/../Services/PluginManagerLocation.php';
    require_once __DIR__.'/../Services/PluginManagementRedirect.php';

    define('BASE_URL', 'https://leantime.example.test/workspace');

    function can(string $permission): bool
    {
        return match ($permission) {
            PluginsPermissions::MANAGE => true,
            SettingPermissions::COMPANY_VIEW => false,
        };
    }

    $redirect = new PluginManagementRedirect();
    $next = static fn (): never => throw new RuntimeException('Native management should stay intercepted.');
    $destination = BASE_URL.'/LeanLib/integrations';

    $normal = $redirect->handle(new Request('/plugins/myapps'), $next);
    if ($normal->status !== 302 || $normal->headers !== ['Location' => $destination]) {
        throw new RuntimeException('A normal request should retain its HTTP redirect.');
    }

    $htmx = $redirect->handle(new Request('/hx/plugins/details/install', ['HX-Request' => 'true']), $next);
    if ($htmx->status !== Response::HTTP_OK || $htmx->headers !== ['HX-Redirect' => $destination] || $htmx->content !== '') {
        throw new RuntimeException('HTMX should navigate its window without swapping page content.');
    }

    echo "Native plugin manager redirect checks passed.\n";
}
