<?php

namespace Leantime\Plugins\LeanLib\Services;

use Leantime\Domain\Auth\Models\Roles;
use Leantime\Domain\Auth\Services\Auth;

/** The embedded and standalone destinations share the same plugin selection. */
final class PluginManagerLocation
{
    public static function hasEmbeddedManager(array $layout): bool
    {
        return in_array('company.integrations', $layout['regions']['integrations']['content'] ?? [], true);
    }

    public static function page(bool $standalone, ?string $folder = null): string
    {
        $path = $standalone ? '/LeanLib/integrations' : '/setting/editCompanySettings';
        $query = $folder !== null && $folder !== '' ? '?'.http_build_query(['libraryPlugin' => $folder]) : '';

        return rtrim(BASE_URL, '/').$path.$query.($standalone ? '' : '#integrations');
    }

    public static function afterAction(bool $standalone, string $folder, ?string $successfulAction): string
    {
        // A successful self-disable or self-remove unloads both Library manager views.
        if (strcasecmp($folder, 'LeanLib') === 0 && in_array($successfulAction, ['disable', 'remove'], true)) {
            // Match My Apps' global role gate, which is stricter than plugins.manage.
            $path = Auth::userHasRole([Roles::$owner, Roles::$admin], true) ? '/plugins/myapps' : '/dashboard/home';

            return rtrim(BASE_URL, '/').$path;
        }

        return self::page($standalone, $folder);
    }
}
