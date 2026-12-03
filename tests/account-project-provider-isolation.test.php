<?php

declare(strict_types=1);

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        public function __construct(public array $values) {}

        public function getSetting(string $key, mixed $default): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function saveSetting(string $key, string $value): bool
        {
            $this->values[$key] = $value;
            return true;
        }

        public function deleteSetting(string $key): void
        {
            unset($this->values[$key]);
        }
    }
}

namespace {
    use Leantime\Core\Controller\Frontcontroller;
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Services\AccountIntegrationRegistry;
    use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
    use Leantime\Plugins\LeanLib\Services\ProjectIntegrationRegistry;

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    function session(string $key, mixed $default): mixed
    {
        global $userId;
        return $key === 'userdata.id' ? $userId : $default;
    }

    function app(string $class): object
    {
        if ($class !== GuiSurfaceRegistry::class) throw new LogicException('Unexpected service '.$class);
        return new class extends GuiSurfaceRegistry {
            public function getSurfaces(): array { return []; }
        };
    }

    function view(): object
    {
        return new class {
            public function file(string $file, array $data): object { return $this; }
            public function render(): string { return ''; }
        };
    }

    function expectSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) throw new RuntimeException($message.' (received '.var_export($actual, true).')');
    }

    function registerBrokenCollectors(string $hook): void
    {
        registerFilter($hook, 5, static function (array &$entries): array {
            $entries = [];
            throw new Error('Fixture listener failed');
        });
        registerFilter($hook, 10, static fn (): string => 'invalid contribution list');
    }

    $accountHook = 'leantime.plugins.leantimelib.user.integrations.accounts';
    expectSame($accountHook, AccountIntegrationRegistry::FILTER, 'Public account hook name');
    Frontcontroller::$route = 'users.editOwn';
    $userId = 0;
    $accountFilterContexts = [];
    $accountRenderContext = null;
    $accountForm = '<form method="post" action="/DemoAccounts/connect">Connect</form>';
    registerFilter($accountHook, 1, static function (array $entries, array $context) use (&$accountFilterContexts, &$accountRenderContext, $accountForm): array {
        $accountFilterContexts[] = $context;
        return [...$entries, [
            'id' => 'demo.first', 'label' => 'First account', 'order' => 20,
            'render' => static function (array $context) use (&$accountRenderContext, $accountForm): string {
                $accountRenderContext = $context;
                return $accountForm;
            },
        ]];
    });
    registerBrokenCollectors($accountHook);
    registerFilter($accountHook, 20, static fn (array $entries): array => [...$entries,
        ['id' => 'demo.second', 'label' => 'Second account', 'order' => 10, 'render' => static fn (): string => '<p>Second connection</p>'],
        ['id' => 'demo.first', 'label' => 'Duplicate account', 'order' => 0, 'render' => static fn (): string => 'Duplicate'],
    ]);

    $accounts = new AccountIntegrationRegistry();
    expectSame([], $accounts->getEntries(), 'Anonymous sessions have no account contributions');
    expectSame([], $accountFilterContexts, 'Account discovery does not run anonymously');
    $userId = 7;
    expectSame(['Second account', 'First account'], array_column($accounts->getEntries(), 'label'), 'Order and first valid account contribution');
    ob_start();
    $accounts->renderTabHeader();
    $accounts->renderTabContent();
    $html = ob_get_clean();
    expectSame(true, str_contains($html, 'Connected accounts'), 'Connected accounts tab stays available');
    expectSame(true, str_contains($html, $accountForm), 'Account provider form and action remain intact');
    expectSame(true, str_contains($html, 'Second connection'), 'Healthy account listener after failures renders');
    expectSame(['userId' => 7, 'scope' => 'self'], $accountRenderContext, 'Account renderer receives only current user context');
    expectSame(array_fill(0, 3, [
        'current_route' => 'users.editOwn', 'currentEvent' => $accountHook, 'userId' => 7, 'scope' => 'self',
    ]), $accountFilterContexts, 'Published account hook receives its Leantime and authenticated context');

    $projectHook = 'leantime.plugins.leantimelib.project.integrations.panels';
    expectSame($projectHook, ProjectIntegrationRegistry::FILTER, 'Public project hook name');
    Frontcontroller::$route = 'LeanLib.projectIntegrations';
    $projectFilterContexts = [];
    $projectRenderId = null;
    $projectForm = '<form method="post" action="/DemoProjects/connect/41">Connect</form>';
    $projectDiscoveryFailure = 'throw';
    registerFilter($projectHook, 1, static function (array $entries, array $context) use (&$projectFilterContexts, &$projectRenderId, $projectForm): array {
        $projectFilterContexts[] = $context;
        return [...$entries, [
            'id' => 'demo-first', 'label' => 'First project panel', 'order' => 0,
            'render' => static function (int $projectId) use (&$projectRenderId, $projectForm): string {
                $projectRenderId = $projectId;
                return $projectForm;
            },
        ]];
    });
    registerFilter($projectHook, 5, static function (array &$entries) use (&$projectDiscoveryFailure): mixed {
        if ($projectDiscoveryFailure === 'throw') {
            $entries = [];
            throw new Error('Project provider is temporarily unavailable');
        }
        if ($projectDiscoveryFailure === 'invalid') return 'invalid project contribution list';

        return [...$entries, [
            'id' => 'demo-mobile', 'label' => 'Mobile project panel', 'order' => 60,
            'render' => static fn (): string => '<p>Recovered connection</p>',
        ]];
    });
    registerFilter($projectHook, 20, static fn (array $entries): array => [...$entries,
        ['id' => 'demo-second', 'label' => 'Second project panel', 'render' => static fn (): string => '<p>Second project connection</p>'],
        ['id' => 'demo-first', 'label' => 'Duplicate project panel', 'render' => static fn (): string => 'Duplicate'],
    ]);

    $saved = ['projectsettings.41.leantimelib.projectIntegrations.order' => '["demo-second","demo-first"]'];
    $settings = new Setting($saved);
    $projects = new ProjectIntegrationRegistry($settings);
    expectSame(['Second project panel', 'First project panel'], array_column($projects->getPanels(41), 'label'), 'Saved project order and first valid contribution');
    $html = $projects->renderPanels(41, false);
    expectSame(true, str_contains($html, $projectForm), 'Project provider form and action remain intact');
    expectSame(true, str_contains($html, 'Second project connection'), 'Healthy project listener after failures renders');
    expectSame(41, $projectRenderId, 'Project renderer receives the routed project ID');
    expectSame(array_fill(0, 2, [
        'current_route' => 'LeanLib.projectIntegrations', 'currentEvent' => $projectHook, 'projectId' => 41,
    ]), $projectFilterContexts, 'Published project hook receives its Leantime and project context');
    expectSame($saved, $settings->values, 'Discovery and rendering preserve project settings');

    $globalOrderKey = 'leantimelib.projectIntegrations.order';
    $projectOrderKey = 'projectsettings.41.'.$globalOrderKey;
    $emptyOrderKey = 'projectsettings.42.'.$globalOrderKey;
    $inheritedOrderKey = 'projectsettings.43.'.$globalOrderKey;
    $settings->values = [
        $globalOrderKey => '["demo-first","demo-mobile","demo-second"]',
        $projectOrderKey => '["demo-second","demo-mobile","demo-first"]',
        $emptyOrderKey => '[]',
    ];
    $before = $settings->values;
    expectSame(true, $projects->saveGlobalOrder(['demo-first', 'unknown-panel', 'demo-second']), 'A throwing project listener still allows a global order save');
    expectSame($before, $settings->values, 'The global save preserves the unavailable panel in its last known slot');

    $projectDiscoveryFailure = 'invalid';
    expectSame(true, $projects->saveProjectOrder(41, ['demo-second', 'demo-first']), 'An invalid list still allows a project order save');
    expectSame($before, $settings->values, 'The project save preserves the unavailable panel in its last known slot');
    expectSame(true, $projects->saveProjectOrder(42, ['demo-second', 'demo-first']), 'An explicitly empty override can be edited');
    expectSame('["demo-second","demo-first"]', $settings->values[$emptyOrderKey], 'An explicit override does not acquire unavailable instance IDs');
    expectSame(true, $projects->saveProjectOrder(43, ['demo-first', 'demo-second']), 'A new override can be saved during incomplete discovery');
    expectSame($before[$globalOrderKey], $settings->values[$inheritedOrderKey], 'The new project override keeps last-known IDs from its inherited order');

    expectSame(true, $projects->saveGlobalOrder(['demo-second', 'demo-first']), 'Healthy panels can still be reordered');
    expectSame($before[$projectOrderKey], $settings->values[$globalOrderKey], 'Reordering healthy panels retains the unavailable panel slot');
    $projectDiscoveryFailure = null;
    expectSame(['demo-second', 'demo-mobile', 'demo-first'], array_column($projects->getPanels(), 'id'), 'Recovered provider resumes its global slot');
    expectSame(['demo-second', 'demo-mobile', 'demo-first'], array_column($projects->getPanels(41), 'id'), 'Recovered provider resumes its saved project slot');
    expectSame(['demo-first', 'demo-mobile', 'demo-second'], array_column($projects->getPanels(43), 'id'), 'Recovered provider resumes its inherited slot in the new override');

    $projectDiscoveryFailure = 'throw';
    expectSame(true, $projects->saveProjectOrder(43, [], true), 'An explicit reset works during incomplete discovery');
    expectSame(false, array_key_exists($inheritedOrderKey, $settings->values), 'Reset removes the project override');

    echo "Connected accounts and project provider isolation passed.\n";
}
