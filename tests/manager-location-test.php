<?php

require_once __DIR__.'/../Services/PluginManagerLocation.php';

use Leantime\Plugins\LeanLib\Services\PluginManagerLocation;

define('BASE_URL', 'https://leantime.example.test/workspace/');

$cases = [
    'native redirects default to the embedded manager' => [
        PluginManagerLocation::page(false),
        'https://leantime.example.test/workspace/setting/editCompanySettings#integrations',
    ],
    'embedded selection and post-action return include the selected folder' => [
        PluginManagerLocation::page(false, 'LeanLib'),
        'https://leantime.example.test/workspace/setting/editCompanySettings?libraryPlugin=LeanLib#integrations',
    ],
    'standalone selection and post-action return retain the standalone path' => [
        PluginManagerLocation::page(true, 'LeanLib'),
        'https://leantime.example.test/workspace/LeanLib/integrations?libraryPlugin=LeanLib',
    ],
    'the recovery URL can be opened without a selection' => [
        PluginManagerLocation::page(true),
        'https://leantime.example.test/workspace/LeanLib/integrations',
    ],
    'the manager is embedded when present in the Integrations content region' => [
        PluginManagerLocation::hasEmbeddedManager(['regions' => ['integrations' => ['content' => ['company.integrations']]]]),
        true,
    ],
    'the Integrations destination needs a fallback when the manager is moved' => [
        PluginManagerLocation::hasEmbeddedManager(['regions' => ['details' => ['content' => ['company.integrations']]]]),
        false,
    ],
    'the Integrations destination needs a fallback when the manager is parked' => [
        PluginManagerLocation::hasEmbeddedManager(['regions' => ['integrations' => ['content' => []]], 'parked' => ['company.integrations']]),
        false,
    ],
];

foreach ($cases as $description => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException($description.' did not match the expected value.');
    }
}

echo "Plugin manager location checks passed.\n";
