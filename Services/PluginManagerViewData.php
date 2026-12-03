<?php

namespace Leantime\Plugins\LeanLib\Services;

use Leantime\Domain\Plugins\Services\Plugins as PluginService;

/** Prepares the same manager content for the standalone page and Company Settings widget. */
final class PluginManagerViewData
{
    public function __construct(
        private PluginService $plugins,
        private PluginPreflight $preflight,
        private PluginMetadataRenderer $metadata,
        private PluginManagerRegistry $providers,
    ) {}

    public function build(mixed $selectedFolder, bool $standalone): array
    {
        $installed = $this->plugins->getAllPlugins();
        $installed = is_array($installed) ? $installed : [];
        $discovered = $this->preflight->discover($this->plugins, $installed);
        $disabledChecks = $this->preflight->checksForDisabled($installed);

        $entries = [];
        foreach (['installed' => $installed, 'discovered' => $discovered] as $source => $plugins) {
            foreach ($plugins as $plugin) {
                if (!is_object($plugin) || !is_string($plugin->foldername ?? null)) continue;
                $state = $source === 'installed' ? 'installed' : (!empty($plugin->preflightValid) ? 'available' : 'invalid');
                $entries[] = ['plugin' => $plugin, 'state' => $state];
            }
        }
        usort($entries, static fn (array $a, array $b): int => strcasecmp(
            (string) ($a['plugin']->name ?? $a['plugin']->foldername),
            (string) ($b['plugin']->name ?? $b['plugin']->foldername),
        ));

        $selected = $entries[0] ?? null;
        if (is_string($selectedFolder)) {
            foreach ($entries as $entry) {
                if (hash_equals($entry['plugin']->foldername, $selectedFolder)) {
                    $selected = $entry;
                    break;
                }
            }
        }

        $plugin = $selected['plugin'] ?? null;
        $pluginSettingsUrl = null;
        $pluginManagerContent = null;
        $pluginMetadataHtml = '';
        $metadataCheck = ['valid' => true, 'errors' => []];

        if ($plugin !== null) {
            $enabled = $selected['state'] === 'installed' && !empty($plugin->enabled);
            if ($enabled) {
                $pluginSettingsUrl = $this->settingsUrl($plugin->foldername);
            }

            $pluginMetadataHtml = $this->metadata->render($this->metadata->fromManagerPlugin($plugin));
            if ($enabled) {
                $pluginManagerContent = $this->providers->renderSettings($plugin->foldername);
            }

            $metadataCheck = $selected['state'] === 'invalid'
                ? ['valid' => false, 'errors' => is_array($plugin->preflightErrors ?? null) ? $plugin->preflightErrors : []]
                : ($disabledChecks[(string) ($plugin->id ?? '')] ?? $metadataCheck);
        }

        return [
            'managerStandalone' => $standalone,
            'managerEntries' => $entries,
            'selectedEntry' => $selected,
            'selectedPlugin' => $plugin,
            'pluginSettingsUrl' => $pluginSettingsUrl,
            'pluginMetadataHtml' => $pluginMetadataHtml,
            'pluginManagerContent' => $pluginManagerContent,
            'metadataCheck' => $metadataCheck,
        ];
    }

    private function settingsUrl(string $folder): ?string
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $folder)) return null;

        $pluginRoot = realpath(ROOT.'/../app/Plugins');
        if ($pluginRoot === false) return null;

        $settingsFile = realpath($pluginRoot.DIRECTORY_SEPARATOR.$folder.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Settings.php');
        if ($settingsFile === false || !str_starts_with($settingsFile, $pluginRoot.DIRECTORY_SEPARATOR)) return null;

        return rtrim(BASE_URL, '/').'/'.rawurlencode($folder).'/settings';
    }
}
