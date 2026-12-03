<?php

declare(strict_types=1);

namespace Leantime\Core\Controller {
    class Controller {}
}

namespace Leantime\Core\Exceptions {
    class ValidationException extends \RuntimeException
    {
        public static function validate(array $input, array $rules): array { return $input; }
    }
}

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        public array $values = [];

        public function getSetting(string $key, mixed $default = null): mixed { return $this->values[$key] ?? $default; }

        public function saveSetting(string $key, string $value): bool
        {
            $this->values[$key] = $value;
            return true;
        }
    }
}

namespace {
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Controllers\Settings;
    use Leantime\Plugins\LeanLib\Services\CompanySettingsEditor;
    use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    function app(string $class): object
    {
        global $editor, $settings;
        return match ($class) {
            CompanySettingsEditor::class => $editor,
            Setting::class => $settings,
            default => throw new RuntimeException('Unexpected fixture service '.$class),
        };
    }

    function response(): object
    {
        return new class {
            public function json(array $value, int $status = 200): array { return [$status, $value]; }
        };
    }

    function session(): object
    {
        return new class {
            public function token(): string { return 'fixture-token'; }
        };
    }

    function request(): object
    {
        global $request;
        return $request;
    }

    function abort_unless(bool $condition, int $status): void
    {
        if (! $condition) throw new RuntimeException('Unexpected request rejection.', $status);
    }

    function check(bool $condition, string $message): void
    {
        if (! $condition) throw new RuntimeException($message);
    }

    function saveLayout(array $input): void
    {
        global $controller, $editor, $request;
        $editor = new CompanySettingsEditor();
        $request = new class($input + ['_token' => 'fixture-token']) {
            public function __construct(private array $input) {}
            public function isMethod(string $method): bool { return $method === 'POST'; }
            public function input(string $name, mixed $default): mixed { return $this->input[$name] ?? $default; }
            public function header(string $name): mixed { return null; }
            public function all(): array { return $this->input; }
        };

        check($controller->saveCompanySettingsLayout() === [200, ['saved' => true]], 'Company layout save must succeed.');
    }

    function editorInput(): array
    {
        $layout = (new CompanySettingsEditor())->layout();
        unset($layout['widgetDefinitions']);
        return $layout;
    }

    function savedLayout(): array
    {
        global $settings, $key;
        return json_decode($settings->values[$key], true, 512, JSON_THROW_ON_ERROR);
    }

    $settings = new Setting();
    $sidebar = new TodoSidebarSectionRegistry($settings);
    $controller = new Settings();
    $controller->init(new TodoTabRegistry($settings), new TodoSectionRegistry($settings), new TodoFieldRegistry($settings, $sidebar), $sidebar, $settings, new GuiSurfaceRegistry());
    $key = 'leantimelib.gui.companySettings';
    $hook = 'leantime.plugins.leantimelib.gui.companySettings.widgets';
    $placed = 'fixture.company.placed';
    $parked = 'fixture.company.parked';
    $healthy = 'fixture.company.healthy';
    $unknown = 'fixture.company.never-saved';
    $mode = 'available';
    $returnTarget = ['tab' => 'details', 'region' => 'sidebar'];
    $definition = static fn (string $id): array => [
        'id' => $id, 'label' => $id, 'tab' => 'integrations', 'region' => 'content', 'placement' => 'any',
        'render' => static fn (): string => 'Widget content',
    ];

    registerFilter($hook, 10, static function (array $entries) use (&$mode, $placed, $parked, $definition): array {
        if ($mode === 'throwing') throw new RuntimeException('Fixture Company provider failed.');
        if ($mode === 'missing') return $entries;
        return [...$entries, $definition($placed), $definition($parked)];
    });
    registerFilter($hook, 20, static fn (array $entries): array => [...$entries, $definition($healthy)]);

    foreach (['missing', 'throwing'] as $unavailable) {
        $mode = 'available';
        // Existing layouts may predate the current editor and omit available native widgets.
        $settings->values[$key] = json_encode([
            'tabs' => ['details'],
            'activeTab' => 'apiKeys',
            'regions' => ['details' => ['content' => ['company.details.profile', $placed, $healthy]]],
            'parked' => [$parked],
            'parkedTargets' => [$parked => $returnTarget],
        ], JSON_THROW_ON_ERROR);
        check(in_array('company.logo', editorInput()['regions']['details']['sidebar'], true), 'Read default uses the declared sidebar for the logo.');
        check(editorInput()['activeTab'] === 'apiKeys', 'A legacy saved active tab is valid after native tabs are restored.');

        $mode = $unavailable;
        $input = editorInput();
        check(! str_contains(json_encode($input, JSON_THROW_ON_ERROR), $placed) && $input['parked'] === [], 'The editor should omit unavailable provider widgets.');
        check(in_array($healthy, $input['regions']['details']['content'], true), 'A healthy sibling still appears.');
        unset($input['regions']['details']['sidebar']);
        $input['regions']['details']['content'] = [$healthy, 'company.details.profile', $unknown];
        $input['parked'] = [$unknown, 'company.details.save'];
        saveLayout($input);
        $saved = savedLayout();
        check(array_slice($saved['regions']['details']['content'], 0, 3) === [$healthy, $placed, 'company.details.profile'], 'Save must retain a previously placed unavailable widget at its saved position.');
        check($saved['parked'] === [$parked] && $saved['parkedTargets'] === [$parked => $returnTarget], 'Save must retain a previously parked unavailable widget and its return target.');
        check(in_array('company.logo', $saved['regions']['details']['sidebar'] ?? [], true), 'Sparse saves must use the declared sidebar for the logo.');
        check(! str_contains(json_encode($saved, JSON_THROW_ON_ERROR), $unknown), 'Unknown IDs never saved by LeanLib must not enter storage.');
        check(in_array('company.details.save', $saved['regions']['details']['content'], true), 'The native save control remains unparkable.');

        // If the provider returns between page render and POST, the older editor still omits its IDs.
        $mode = 'available';
        saveLayout($input);
        $restored = editorInput();
        check(array_slice($restored['regions']['details']['content'], 0, 3) === [$healthy, $placed, 'company.details.profile'], 'A stale editor must not reset the returning widget position.');
        check($restored['parked'] === [$parked] && $restored['parkedTargets'][$parked] === $returnTarget, 'The recovered widget retains its parked state and target.');

        // Explicit valid locations override both the old active location and the old parked state.
        $restored['regions']['details']['content'] = array_values(array_diff($restored['regions']['details']['content'], [$placed]));
        $restored['regions']['integrations']['content'][] = $placed;
        $restored['regions']['details']['sidebar'][] = $parked;
        $restored['parked'] = [];
        saveLayout($restored);
        $moved = editorInput();
        check($moved['parked'] === [] && $moved['parkedTargets'] === [], 'An explicitly restored widget stops being parked.');
        check(in_array($placed, $moved['regions']['integrations']['content'], true) && in_array($parked, $moved['regions']['details']['sidebar'], true), 'Both explicit destinations survive a reload.');

        saveLayout(['tabs' => ['details'], 'activeTab' => 'apiKeys', 'regions' => ['apiKeys' => ['content' => ['company.details.profile']]]]);
        $subset = editorInput();
        check($subset['activeTab'] === 'details' && in_array('company.details.profile', $subset['regions']['details']['content'], true), 'Explicit POST selections and positions may only refer to submitted tabs.');
        check(in_array($placed, $subset['regions']['integrations']['content'], true), 'A partial editor still retains a provider outside its submitted tabs.');
    }

    echo "Company Settings placement and recovery passed.\n";
}
