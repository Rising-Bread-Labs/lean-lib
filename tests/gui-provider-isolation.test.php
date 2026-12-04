<?php

use Illuminate\Support\Facades\Log;
use Leantime\Core\Controller\Frontcontroller;
use Leantime\Domain\Setting\Services\Setting;
use Leantime\Plugins\LeanLib\Services\CompanySettingsEditor;
use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;

require __DIR__.'/fixtures/provider-hook-runtime.php';

define('BASE_URL', 'https://leantime.example.test');

function csrf_token(): string
{
    return 'fixture-token';
}

function app(string $class): object
{
    if ($class !== Setting::class) throw new LogicException('Unexpected service '.$class);
    return new class {
        public function getSetting(string $key, mixed $default): mixed
        {
            return $key === 'leantimelib.gui.companySettings'
                ? '{"parked":["company.details.save","company.logo"],"parkedTargets":{"company.details.save":{"tab":"details","region":"content"}}}'
                : $default;
        }
    };
}

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message.' (received '.var_export($actual, true).')');
    }
}

function widget(string $id, callable $render): array
{
    return ['id' => $id, 'label' => $id, 'tab' => 'details', 'region' => 'content', 'render' => $render];
}

function surface(string $id, int $order): array
{
    return [
        'apiVersion' => 2,
        'id' => $id,
        'label' => $id,
        'order' => $order,
        'renderEditor' => static fn (array $context): string => '<p>'.$context['scope'].'</p>',
    ];
}

$widgetHook = 'leantime.plugins.leantimelib.gui.companySettings.widgets';
$surfaceHook = 'leantime.'.GuiSurfaceRegistry::FILTER;
$seenContext = [];

registerFilter('leantime.plugins.leantimelib.gui.*', 5, static function (array &$entries): array {
    $entries = [];
    throw new Error('Fixture collector failed after mutating its input');
});
registerFilter('leantime.plugins.leantimelib.gui.*', 10, static fn (): string => 'invalid list');

registerFilter($widgetHook, 1, static fn (array $entries): array => [
    ...$entries,
    widget('test.before', static fn (): string => '<p>Widget before failure</p>'),
]);
registerFilter($widgetHook, 15, static function (array $entries, array $context) use (&$seenContext): array {
    $seenContext[] = $context;
    return [
        ...$entries,
        widget('test.broken-renderer', static fn () => throw new RuntimeException('Fixture renderer failed')),
        widget('test.after', static fn (): string => '<p>Widget after failure</p>'),
    ];
});

$company = new CompanySettingsEditor();
$layout = $company->layout();
expectSame(['details', 'apiKeys', 'integrations'], $layout['tabs'], 'Native Company Settings tabs');
expectSame(['company.logo'], $layout['parked'], 'An old layout can still park the logo but restores the native submit control');
expectSame(true, in_array('company.details.save', $layout['regions']['details']['content'], true), 'The native submit control returns to Details');
$editor = $company->render();
expectSame(1, preg_match('/<li [^>]*data-company-widget="company\.details\.save"[^>]*>(.*?)<\/li>/', $editor, $submitWidget), 'The editor renders the native submit tile');
expectSame(false, str_contains($submitWidget[1], 'data-company-park-widget'), 'The submit tile has no park button');
expectSame(['test.before', 'test.broken-renderer', 'test.after'], array_values(array_filter(
    $layout['regions']['details']['content'], static fn (string $id): bool => str_starts_with($id, 'test.')
)), 'Healthy Company Settings contributions collected in order');
ob_start();
$company->renderTabHeader();
$company->renderTabContent();
$html = ob_get_clean();
preg_match_all('/data-leantimelib-company-tab="([^"]+)"/', $html, $headers);
preg_match_all('/data-leantimelib-company-panel="([^"]+)"/', $html, $panels);
expectSame(['integrations'], $headers[1], 'LeanLib contributes only the Integrations tab header');
expectSame(['integrations'], $panels[1], 'LeanLib contributes only the Integrations tab panel');
expectSame(1, preg_match('/data-leantimelib-company-layout="([^"]+)"/', $html, $payload), 'Layout metadata is present');
expectSame(
    ['tabs' => $layout['tabs'], 'widgets' => $layout['regions']],
    json_decode(html_entity_decode($payload[1], ENT_QUOTES, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR),
    'Layout metadata still includes native and contributed widgets'
);
expectSame(1, substr_count($html, 'data-company-live-widget="company.integrations"'), 'The embedded integrations widget is emitted once');
expectSame(true, str_contains($html, 'Widget before failure'), 'Earlier widget renders in Company Settings');
expectSame(true, str_contains($html, 'Widget after failure'), 'Later widget renders in Company Settings');
expectSame(false, str_contains($html, 'data-company-live-widget="test.broken-renderer"'), 'Throwing widget renderer is skipped');

Frontcontroller::$route = 'LeanLib.settings';
registerFilter($surfaceHook, 1, static fn (array $entries): array => [...$entries, surface('test-before', 5)]);
registerFilter($surfaceHook, 15, static function (array $entries, array $context) use (&$seenContext): array {
    $seenContext[] = $context;
    return [...$entries, surface('test-after', 30)];
});
$gui = new GuiSurfaceRegistry();
$surfaces = $gui->getSurfaces();
expectSame(['todo-modal', 'test-before', 'project-integrations', 'company-settings', 'test-after'], array_column($surfaces, 'id'), 'Built-in and healthy GUI surfaces in declared order');
expectSame('<p>instance</p>', $gui->renderEditor($surfaces[4], ['scope' => 'instance']), 'GUI v2 renderer context');
expectSame([
    ['current_route' => 'setting.editCompanySettings', 'currentEvent' => $widgetHook],
    ['current_route' => 'LeanLib.settings', 'currentEvent' => $surfaceHook],
], $seenContext, 'Leantime filter contexts and Company Settings collection cache');
expectSame(5, count(Log::$errors), 'Two logged collection failures per hook and one widget render failure');

echo "GUI and Company Settings provider isolation passed.\n";
