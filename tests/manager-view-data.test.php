<?php

namespace Leantime\Domain\Plugins\Services {
    class Plugins
    {
        public array|false $plugins = false;

        public function getAllPlugins(): array|false
        {
            return $this->plugins;
        }
    }
}

namespace {
    use Leantime\Domain\Plugins\Services\Plugins;
    use Leantime\Plugins\LeanLib\Services\PluginManagerRegistry;
    use Leantime\Plugins\LeanLib\Services\PluginManagerViewData;
    use Leantime\Plugins\LeanLib\Services\PluginMetadataRenderer;
    use Leantime\Plugins\LeanLib\Services\PluginPreflight;

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    function expectSame(mixed $expected, mixed $actual, string $label): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($label.' (received '.var_export($actual, true).')');
        }
    }

    function view(): object
    {
        return new class {
            public function file(string $path, array $data): object
            {
                expectSame('plugin-metadata.blade.php', basename($path), 'Use the shared metadata template');
                return new class ($data['metadata']['version']) {
                    public function __construct(private string $version) {}
                    public function render(): string { return '<metadata>'.$this->version.'</metadata>'; }
                };
            }
        };
    }

    $root = sys_get_temp_dir().'/leanlib-manager-'.bin2hex(random_bytes(8));
    define('ROOT', $root.'/public');
    define('BASE_URL', 'https://example.test/workspace/');
    $controllers = $root.'/app/Plugins/Enabled/Controllers';
    mkdir(ROOT, 0700, true);
    mkdir($controllers, 0700, true);
    touch($controllers.'/Settings.php');

    try {
        $plugins = new Plugins();
        $preflight = new class extends PluginPreflight {
            public array $discovered = [];
            public array $disabledChecks = [];

            public function discover(Plugins $plugins, array $installed): array { return $this->discovered; }
            public function checksForDisabled(array $installed): array { return $this->disabledChecks; }
        };
        $manager = new PluginManagerViewData($plugins, $preflight, new PluginMetadataRenderer(), new PluginManagerRegistry());
        expectSame([], $manager->build(null, false)['managerEntries'], 'Unavailable native inventory is empty');
        expectSame(null, $manager->build(null, true)['selectedEntry'], 'Empty manager has no selection');

        $plugins->plugins = [
            (object) ['foldername' => 'Enabled', 'name' => 'Zebra', 'id' => 12, 'enabled' => true, 'version' => '1.2.3'],
            false,
            (object) ['foldername' => 'Disabled', 'name' => 'a disabled plugin', 'id' => 13, 'enabled' => false, 'version' => '1.0.0'],
        ];
        $preflight->discovered = [
            (object) ['foldername' => 'Invalid', 'name' => 'Bravo', 'version' => '1.0.0', 'preflightErrors' => ['Invalid metadata']],
            (object) ['foldername' => 'Available', 'name' => 'charlie', 'version' => '1.0.0', 'preflightValid' => true],
        ];
        $preflight->disabledChecks = [13 => ['valid' => false, 'errors' => ['Cannot enable'], 'metadata' => []]];
        $providerCalls = [];
        registerFilter(PluginManagerRegistry::HOOK, 1, static function () use (&$providerCalls): array {
            return [[
                'apiVersion' => PluginManagerRegistry::API_VERSION,
                'pluginId' => 'Enabled',
                'render' => static function (array $context) use (&$providerCalls): string {
                    $providerCalls[] = $context;
                    return '<overview>Enabled</overview>';
                },
            ]];
        });

        $embedded = $manager->build('Enabled', false);
        $standalone = $manager->build('Enabled', true);
        expectSame(array_replace($embedded, ['managerStandalone' => true]), $standalone, 'Both locations have the same manager content');
        expectSame(['installed', 'invalid', 'available', 'installed'], array_column($embedded['managerEntries'], 'state'), 'Stable display ordering and states');
        expectSame('Enabled', $embedded['selectedPlugin']->foldername, 'Select exact folder');
        expectSame('https://example.test/workspace/Enabled/settings', $embedded['pluginSettingsUrl'], 'Enabled plugin settings link');
        expectSame('<metadata>1.2.3</metadata>', $embedded['pluginMetadataHtml'], 'Display selected metadata');
        expectSame('<overview>Enabled</overview>', $embedded['pluginManagerContent'], 'Render selected enabled provider');

        $fallback = $manager->build(['Enabled'], false);
        expectSame('Disabled', $fallback['selectedPlugin']->foldername, 'Non-string selection falls back to first entry');
        expectSame($preflight->disabledChecks[13], $fallback['metadataCheck'], 'Disabled registration retains its preflight result');
        expectSame(null, $fallback['pluginSettingsUrl'], 'Disabled registration has no settings link');
        $invalid = $manager->build('Invalid', true);
        expectSame(['valid' => false, 'errors' => ['Invalid metadata']], $invalid['metadataCheck'], 'Invalid discovery retains its diagnostics');
        expectSame(null, $invalid['pluginManagerContent'], 'Unregistered plugin has no provider content');
        expectSame(array_fill(0, 2, ['pluginId' => 'Enabled', 'scope' => 'plugin-manager']), $providerCalls, 'Only the enabled selection invokes its provider');
    } finally {
        unlink($controllers.'/Settings.php');
        foreach ([$controllers, dirname($controllers), $root.'/app/Plugins', $root.'/app', ROOT, $root] as $path) {
            rmdir($path);
        }
    }

    echo "Shared plugin manager view data passed.\n";
}
