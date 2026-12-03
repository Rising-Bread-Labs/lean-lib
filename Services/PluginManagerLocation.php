<?php

namespace Leantime\Plugins\LeanLib\Services;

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
}
