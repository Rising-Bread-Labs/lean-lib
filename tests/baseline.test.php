<?php

declare(strict_types=1);

use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
use Leantime\Plugins\LeanLib\Services\PluginManagerRegistry;
use Leantime\Plugins\LeanLib\Services\PluginPreflight;
use Leantime\Plugins\LeanLib\Services\SettingsPage;
use Leantime\Plugins\LeanLib\Services\SettingsPageRenderer;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Leantime\\Plugins\\LeanLib\\';
    if (str_starts_with($class, $prefix)) {
        require __DIR__.'/../'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    }
});

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

verify(PluginManagerRegistry::API_VERSION === 1, 'Manager content providers use API v1.');
verify(GuiSurfaceRegistry::API_VERSION === 2, 'GUI surface providers use API v2.');
verify(SettingsPage::API_VERSION === 3 && SettingsPageRenderer::API_VERSION === SettingsPage::API_VERSION,
    'Shared settings providers use API v3 across the builder and renderer.');

$guide = file_get_contents(__DIR__.'/../PLUGIN_DEVELOPMENT.md');
$documentedApis = [
    ['Shared plugin settings page', 'Settings API', SettingsPage::API_VERSION, false],
    ['Library plugin manager detail content', 'Plugin Manager Content API', PluginManagerRegistry::API_VERSION, true],
    ['GUI customization surfaces', 'GUI surface API', GuiSurfaceRegistry::API_VERSION, true],
];

foreach ($documentedApis as [$heading, $label, $version, $hasExampleVersion]) {
    $sectionPattern = '/^## '.preg_quote($heading, '/').'\R(.*?)(?=^## |\z)/ms';
    verify(preg_match($sectionPattern, $guide, $section) === 1, "The provider guide needs the {$heading} section.");
    verify(preg_match('/\b'.preg_quote($label, '/').' v'.$version.'\b/', $section[1]) === 1,
        "The provider guide should document {$label} v{$version}.");
    if ($hasExampleVersion) {
        preg_match_all("/'apiVersion'\s*=>\s*([0-9]+)\b/", $section[1], $example);
        verify($example[1] !== [] && array_unique($example[1]) === [(string) $version],
            "The {$heading} examples should use API version {$version}.");
    }
}

$root = sys_get_temp_dir().'/leanlib-preflight-'.bin2hex(random_bytes(8));
$fixtures = ['SmokeAbsent', 'SmokeRenderFailure', 'SmokeInvalid'];

try {
    mkdir($root.'/public', 0700, true);
    mkdir($root.'/app/Plugins', 0700, true);
    define('ROOT', $root.'/public');

    foreach ($fixtures as $fixture) {
        $folder = $root.'/app/Plugins/'.$fixture;
        mkdir($folder, 0700);
        copy(__DIR__.'/smoke/fixtures/'.$fixture.'/composer.json', $folder.'/composer.json');
    }

    $preflight = new PluginPreflight;
    verify($preflight->inspect('SmokeAbsent')['valid'], 'A named author with a valid email is accepted.');
    verify($preflight->inspect('SmokeRenderFailure')['valid'], 'An explicitly empty email is accepted.');
    $invalid = $preflight->inspect('SmokeInvalid');
    verify(!$invalid['valid'] && str_contains(implode(' ', $invalid['errors']), 'needs an email string'),
        'An author missing an email field is rejected before registration.');
} finally {
    foreach ($fixtures as $fixture) {
        $folder = $root.'/app/Plugins/'.$fixture;
        if (is_file($folder.'/composer.json')) {
            unlink($folder.'/composer.json');
        }
        if (is_dir($folder)) {
            rmdir($folder);
        }
    }
    foreach (['/app/Plugins', '/app', '/public', ''] as $path) {
        if (is_dir($root.$path)) {
            rmdir($root.$path);
        }
    }
}
