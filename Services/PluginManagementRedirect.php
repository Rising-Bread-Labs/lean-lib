<?php

namespace Leantime\Plugins\LeanLib\Services;

use Closure;
use Illuminate\Http\Request;
use Leantime\Domain\Plugins\Permissions\PluginsPermissions;
use Leantime\Domain\Setting\Permissions\SettingPermissions;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sends Leantime's native plugin manager and marketplace UI to the Library manager.
 *
 * The redirect also prevents native GET activation links and marketplace HTMX install
 * actions from bypassing Library preflight while lean-lib is enabled.
 */
class PluginManagementRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();
        $isNativeManager = preg_match('#^/plugins/(?:myapps|marketplace|details)(?:/|$)#i', $path) === 1;
        $isMarketplaceInstall = preg_match('#^/hx/plugins/details/install(?:/|$)#i', $path) === 1;

        if (($isNativeManager || $isMarketplaceInstall)
            && function_exists('can')
            && can(PluginsPermissions::MANAGE)) {
            $destination = PluginManagerLocation::page(! $this->canUseEmbeddedManager());
            if ($request->headers->get('HX-Request') === 'true') {
                // HTMX follows HTTP redirects before deciding what to swap into the page.
                return new Response('', Response::HTTP_OK, ['HX-Redirect' => $destination]);
            }

            return new RedirectResponse($destination);
        }

        return $next($request);
    }

    private function canUseEmbeddedManager(): bool
    {
        if (! can(SettingPermissions::COMPANY_VIEW)) {
            return false;
        }

        try {
            $layout = app(CompanySettingsEditor::class)->layout();

            return PluginManagerLocation::hasEmbeddedManager($layout);
        } catch (Throwable) {
            // The standalone manager is independent of the Company Settings layout.
            return false;
        }
    }
}
