<?php

declare(strict_types=1);

namespace Illuminate\Http {
    class Request
    {
        public function __construct(private array $input, private bool $expectsJson = true) {}

        public function isMethod(string $method): bool { return $method === 'POST'; }
        public function expectsJson(): bool { return $this->expectsJson; }
        public function header(string $name): mixed { return null; }
        public function input(string $key, mixed $default): mixed { return $this->input[$key] ?? $default; }

        public function only(array $keys): array
        {
            return array_intersect_key($this->input, array_fill_keys($keys, true));
        }
    }
}

namespace Leantime\Core\Controller {
    class Controller
    {
        public \Illuminate\Http\Request $incomingRequest;
        public object $tpl;
    }
}

namespace Leantime\Core\Db {
    class Db
    {
        public function __construct(private object $connection) {}
        public function getConnection(): object { return $this->connection; }
    }
}

namespace Leantime\Core\Auth\Permissions {
    class PermissionService
    {
        public function authorize(string $permission, int $projectId): void {}
    }
}

namespace Leantime\Core\Exceptions {
    class ValidationException extends \RuntimeException
    {
        public static function validate(array $input, array $rules): array
        {
            return $input;
        }
    }
}

namespace Leantime\Domain\Projects\Permissions {
    class ProjectsPermissions
    {
        public const EDIT = 'projects.edit';
    }
}

namespace Leantime\Domain\Setting\Services {
    class SettingCache
    {
        public array $forgotten = [];

        public function forget(string $key): void
        {
            $this->forgotten[] = $key;
        }
    }

    class Setting
    {
        public array $values = [];
        public array $writes = [];
        public ?string $failingKey = null;

        public function getSetting(string $key, mixed $default = false): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function saveSetting(string $key, string $value): bool
        {
            $this->writes[] = $key;
            if ($key === $this->failingKey) return false;
            $this->values[$key] = $value;
            return true;
        }

        public function deleteSetting(string $key): void
        {
            $this->writes[] = $key;
            unset($this->values[$key]);
        }
    }
}

namespace {
    use Illuminate\Http\Request;
    use Leantime\Core\Auth\Permissions\PermissionService;
    use Leantime\Core\Db\Db;
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Domain\Setting\Services\SettingCache;
    use Leantime\Plugins\LeanLib\Controllers\ProjectIntegrations;
    use Leantime\Plugins\LeanLib\Controllers\Settings;
    use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
    use Leantime\Plugins\LeanLib\Services\ProjectIntegrationRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSettingsBatch;
    use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoWidgetRegistry;

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    const BASE_URL = 'https://leanlib.test';

    registerFilter('leantime.'.TodoWidgetRegistry::FILTER, 10, static fn (array $entries): array => [...$entries,
        ['id' => 'test.widget', 'label' => 'Widget', 'render' => static fn (): string => 'Widget'],
    ]);

    function __(string $key): string
    {
        return $key;
    }

    function app(string $class): object
    {
        global $tabs, $sections, $fields, $widgets, $settingsBatch, $projectIntegrations;
        return match ($class) {
            TodoTabRegistry::class => $tabs,
            TodoSectionRegistry::class => $sections,
            TodoFieldRegistry::class => $fields,
            TodoWidgetRegistry::class => $widgets,
            TodoSettingsBatch::class => $settingsBatch,
            ProjectIntegrationRegistry::class => $projectIntegrations,
            default => throw new RuntimeException('Unexpected service '.$class),
        };
    }

    function response(): object
    {
        return new class {
            public function json(array $body, int $status = 200): array
            {
                return [$status, $body];
            }
        };
    }

    function request(): Request
    {
        global $instanceController;
        return $instanceController->incomingRequest;
    }

    function session(): object
    {
        return new class {
            public function token(): string { return 'fixture-token'; }
        };
    }

    function abort_unless(bool $allowed, int $status): void
    {
        if (! $allowed) throw new RuntimeException('Unexpected request rejection.', $status);
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException($message);
    }

    $setting = new Setting();
    $cache = new SettingCache();
    $connection = new class($setting, $cache) {
        private array $deletions = [];
        private array $afterCommit = [];

        public function __construct(private Setting $setting, private SettingCache $cache) {}

        public function transaction(callable $write, int $attempts): void
        {
            $before = $this->setting->values;
            $forgotten = $this->cache->forgotten;
            try {
                $write();
                check($this->cache->forgotten === $forgotten, 'The settings batch must wait for commit to evict cache entries.');
            } catch (Throwable $exception) {
                $this->setting->values = $before;
                $this->afterCommit = [];
                throw $exception;
            }

            $callbacks = $this->afterCommit;
            $this->afterCommit = [];
            foreach ($callbacks as $callback) $callback();
        }

        public function table(string $name): self
        {
            check($name === 'zp_settings', 'Layout writes only to Leantime settings.');
            return $this;
        }

        public function upsert(array $rows, array $unique, array $columns): void
        {
            foreach ($rows as $row) $this->write($row['key'], $row['value']);
        }

        public function whereIn(string $column, array $keys): self
        {
            $this->deletions = $keys;
            return $this;
        }

        public function delete(): void
        {
            foreach ($this->deletions as $key) $this->write($key, null);
        }

        public function afterCommit(callable $callback): void
        {
            $this->afterCommit[] = $callback;
        }

        private function write(string $key, ?string $value): void
        {
            $this->setting->writes[] = $key;
            if ($key === $this->setting->failingKey) throw new RuntimeException('Fixture failed at '.$key);
            if ($value === null) unset($this->setting->values[$key]);
            else $this->setting->values[$key] = $value;
        }
    };
    $settingsBatch = new TodoSettingsBatch(new Db($connection), $cache);
    $sections = new TodoSectionRegistry($setting);
    $sidebar = new TodoSidebarSectionRegistry($setting);
    $fields = new TodoFieldRegistry($setting, $sidebar);
    $tabs = new TodoTabRegistry($setting);
    $widgets = new TodoWidgetRegistry($setting, $tabs);
    $projectIntegrations = new ProjectIntegrationRegistry($setting);
    $fieldKey = 'leantimelib.todo.detail.fieldLayout';
    $widgetKey = 'leantimelib.todo.detail.contentWidgets';
    $setting->values[$fieldKey] = '{"hidden":["headline"]}';
    $setting->values[$widgetKey] = '{"parked":["test.widget"]}';

    foreach (['', 'invalid JSON', 'null', 'false'] as $invalid) {
        $setting->values['projectsettings.1.'.$fieldKey] = $invalid;
        $setting->values['projectsettings.1.'.$widgetKey] = $invalid;
        check(!$fields->hasProjectOverride(1), 'Unreadable field data must be treated as absent.');
        check(!$widgets->hasProjectLayout(1), 'Unreadable widget data must be treated as absent.');
        check($fields->getLayout(1) === $fields->getLayout(2), 'Unreadable field data must inherit the instance layout.');
        check($widgets->layout(null, 1)['parked'] === ['test.widget'], 'Unreadable widget data must inherit the instance layout.');
    }

    $setting->values['projectsettings.1.'.$fieldKey] = '{}';
    $setting->values['projectsettings.1.'.$widgetKey] = '[]';
    check($fields->hasProjectOverride(1) && !in_array('headline', $fields->getLayout(1)['hidden'], true), 'An explicitly empty field layout must use definition defaults.');
    check($widgets->hasProjectLayout(1) && $widgets->layout(null, 1)['parked'] === [], 'An explicitly empty widget layout must use definition defaults.');
    check(in_array('headline', $fields->getLayout(2)['hidden'], true), 'The other project must still inherit instance fields.');
    check($widgets->layout(null, 2)['parked'] === ['test.widget'], 'The other project must still inherit parked widgets.');

    $setting->values['projectsettings.1.'.$widgetKey] = '{"parked":false}';
    check($widgets->layout(null, 1)['parked'] === [], 'A legacy invalid parked value must render without an exception.');

    $controller = new ProjectIntegrations(new ProjectIntegrationRegistry($setting), new PermissionService());
    $payload = [
        'tabs' => ['order' => ['files', 'ticketdetails'], 'visible' => ['removed-tab']],
        'fields' => ['main' => ['headline'], 'auxiliary' => [], 'sidebar' => [], 'hidden' => [], 'groups' => []],
        'widgets' => ['regions' => [], 'parked' => []],
    ];
    $before = $setting->values;
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($setting->writes === [] && $setting->values === $before, 'Stale tabs must fail before field and widget writes.');
    check($status === 422, 'An override with no recognized visible tabs must report a validation error.');
    check($tabs->setProjectLayout(7, ['files'], ['removed-tab']) === false, 'The existing registry method returns false for stale tabs.');

    $payload['tabs']['visible'][] = 'files';
    foreach ([false, true] as $reset) {
        [$status] = $controller->saveTodoLayout(new Request($payload + ['reset' => $reset]), 0);
        check($status === 422 && $setting->writes === [] && $setting->values === $before, 'Project zero must never save or reset the instance layout.');
    }

    $projectTab = 'projectsettings.7.leantimelib.todo.detail.tabLayout';
    $projectField = 'projectsettings.7.'.$fieldKey;
    $projectWidget = 'projectsettings.7.'.$widgetKey;
    $setting->failingKey = $projectTab;
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 500 && $setting->writes === [$projectTab] && $setting->values === $before, 'A rejected tab write must leave the saved layout untouched.');
    check($cache->forgotten === [], 'A failed save must leave the cache untouched.');

    $setting->writes = [];
    $setting->failingKey = $projectField;
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 500 && $setting->writes === [$projectTab, $projectField] && $setting->values === $before, 'A rejected field write must roll back the preceding tab write.');
    check($cache->forgotten === [], 'A rollback after the first mutation must leave the cache untouched.');

    $setting->writes = [];
    $setting->failingKey = null;
    [$status, $result] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 200 && $result === ['saved' => true], 'At least one recognized visible tab must allow the save.');
    check($setting->writes === [$projectTab, $projectField, $projectWidget], 'Valid layouts save tabs before dependent fields and widgets.');
    check($cache->forgotten === [$projectTab, $projectField, $projectWidget], 'A successful retry evicts only committed layout keys.');
    check($widgets->layout(null, 7)['regions']['files']['content'] === ['test.widget'], 'Widget placement uses the new project tabs.');

    $inheritedTabsPayload = $payload;
    $inheritedTabsPayload['tabs'] = [
        'order' => ['ticketdetails', 'files', 'timesheet'],
        'visible' => ['ticketdetails', 'files', 'timesheet'],
    ];
    [$status] = $controller->saveTodoLayout(new Request($inheritedTabsPayload), 7);
    check($status === 200 && !array_key_exists($projectTab, $setting->values), 'Matching the instance tab layout removes the project tab override.');
    check($widgets->layout(null, 7)['regions']['ticketdetails']['content'] === ['test.widget'], 'Widget placement uses inherited tabs when the planned tab setting is deleted.');

    $failureHook = null;
    $seenContexts = [];
    $widgetHook = 'leantime.'.TodoWidgetRegistry::FILTER;
    foreach ([TodoTabRegistry::FILTER, TodoSectionRegistry::FILTER, $widgetHook] as $hook) {
        registerFilter($hook, 15, static function (array &$entries, array $context) use ($hook, &$failureHook, &$seenContexts): mixed {
            $seenContexts[$hook][] = $context;
            if ($failureHook !== $hook) return $entries;
            if ($hook === TodoSectionRegistry::FILTER) return 'invalid list';
            $entries = [];
            throw new RuntimeException('Fixture provider unavailable');
        });
    }
    registerFilter(TodoTabRegistry::FILTER, 20, static fn (array $entries): array => [...$entries,
        ['id' => 'healthy-tab', 'label' => 'Healthy tab', 'render' => static fn (): string => 'Tab content'],
    ]);
    registerFilter(TodoSectionRegistry::FILTER, 20, static fn (array $entries): array => [...$entries,
        ['id' => 'healthy-section', 'label' => 'Healthy section', 'render' => static fn (): string => 'Section content'],
    ]);
    registerFilter($widgetHook, 20, static fn (array $entries): array => [...$entries,
        ['id' => 'healthy.widget', 'label' => 'Healthy widget', 'render' => static fn (): string => 'Widget content'],
    ]);

    $savedProject = $setting->values;
    foreach ([TodoTabRegistry::FILTER, TodoSectionRegistry::FILTER, $widgetHook] as $failureHook) {
        $setting->writes = [];
        [$status] = $controller->saveTodoLayout(new Request($payload), 7);
        check($status === 503 && $setting->writes === [] && $setting->values === $savedProject, 'Incomplete discovery must leave the whole project layout unchanged for '.$failureHook);
    }

    $ticket = (object) ['id' => 10, 'projectId' => 7];
    $failureHook = TodoTabRegistry::FILTER;
    check(in_array('healthy-tab', array_column($tabs->getTabs($ticket, true), 'id'), true), 'A later tab survives a failing listener.');
    check($tabs->saveOrder(['files']) === false && $tabs->saveEnabled(['files']) === false, 'Tab writes reject incomplete discovery.');
    check(! $widgets->saveLayout([], []), 'A widget write also requires complete tab discovery.');
    $failureHook = TodoSectionRegistry::FILTER;
    check(array_column($sections->getSections($ticket, ['view' => 'todo'], true), 'id') === ['healthy-section'], 'A later section survives a non-array filter response.');
    check(! $fields->saveLayout([]) && ! $sections->saveOrder([]) && ! $sections->setProjectLayout(7, [], []), 'Section-backed writes reject incomplete discovery.');
    $failureHook = $widgetHook;
    check(array_keys($widgets->definitions($ticket)) === ['test.widget', 'healthy.widget'], 'Widgets before and after a failed listener remain available.');
    check(! $widgets->saveLayout([], []), 'An incomplete widget list may not replace the saved layout.');
    check($setting->writes === [] && $setting->values === $savedProject, 'Direct registry writes also preserve saved layouts.');
    check($seenContexts[TodoTabRegistry::FILTER][array_key_last($seenContexts[TodoTabRegistry::FILTER])]['ticket'] === null, 'Tab writes still discover without a ticket.');
    check(in_array(['current_route' => 'setting.editCompanySettings', 'currentEvent' => TodoSectionRegistry::FILTER, 'ticket' => $ticket, 'view' => 'todo'], $seenContexts[TodoSectionRegistry::FILTER], true), 'Section discovery still forwards the ticket and render parameters.');
    check(in_array(['current_route' => 'setting.editCompanySettings', 'currentEvent' => $widgetHook, 'ticket' => $ticket], $seenContexts[$widgetHook], true), 'Widget discovery still forwards the ticket.');

    $failureHook = null;
    $seenContexts = [];
    [$status, $result] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 200 && $result === ['saved' => true], 'The layout can be saved after providers recover.');
    check(array_map('count', $seenContexts) === [TodoTabRegistry::FILTER => 1, TodoSectionRegistry::FILTER => 1, $widgetHook => 1], 'Validation and all dependent project writes reuse the same discovery.');
    check($seenContexts[TodoSectionRegistry::FILTER][0]['projectId'] === 7, 'Project layouts discover sections for the routed project.');

    $setting->writes = [];
    unset($payload['widgets']);
    $failureHook = $widgetHook;
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 200 && !in_array($projectWidget, $setting->writes, true), 'A save from a caller that omits widgets must preserve widget overrides.');

    $failureHook = TodoTabRegistry::FILTER;
    $seenContexts = [];
    $resetKeys = [
        $projectTab,
        'projectsettings.7.leantimelib.todo.detail.tabWidgets',
        'projectsettings.7.leantimelib.todo.detail.sectionOverrides',
        'projectsettings.7.leantimelib.todo.detail.sectionOrderOverride',
        $projectField,
        $projectWidget,
    ];
    foreach ($resetKeys as $key) $setting->values[$key] ??= '[]';
    $beforeReset = $setting->values;
    $setting->writes = [];
    $cache->forgotten = [];
    $setting->failingKey = $resetKeys[1];
    [$status] = $controller->saveTodoLayout(new Request($payload + ['reset' => true]), 7);
    check($status === 500 && $setting->writes === array_slice($resetKeys, 0, 2) && $setting->values === $beforeReset, 'A rejected reset deletion must restore every override.');
    check($cache->forgotten === [], 'A failed reset must leave the cache untouched.');

    $setting->failingKey = null;
    [$status, $result] = $controller->saveTodoLayout(new Request($payload + ['reset' => true]), 7);
    check($status === 200 && $result === ['saved' => true, 'reset' => true], 'A valid project reset succeeds.');
    check($cache->forgotten === $resetKeys, 'A successful reset retry evicts all six project layout keys.');
    check($seenContexts === [], 'Reset does not discover contributions.');
    check($setting->values === $before, 'A project reset restores inheritance while leaving instance and other project settings intact.');

    $instanceController = new Settings();
    $instanceController->init($tabs, $sections, $fields, $sidebar, $setting, new GuiSurfaceRegistry());
    $instanceController->tpl = new class {
        public array $notifications = [];

        public function setNotification(string $message, string $status): void
        {
            $this->notifications[] = [$message, $status];
        }
    };
    $sidebarKey = 'leantimelib.todo.detail.sidebarSections';
    $fastOnboardingKey = 'leantimelib.ui.fastOnboarding';
    $panelOrderKey = 'leantimelib.projectIntegrations.order';
    $setting->values[$sidebarKey] = '[{"id":"sidebar-old","label":"Old group","icon":""}]';
    $setting->values[$fastOnboardingKey] = '0';
    $setting->values[$panelOrderKey] = '["old-panel"]';
    registerFilter(ProjectIntegrationRegistry::FILTER, 10, static fn (array $entries): array => [...$entries,
        ['id' => 'new-panel', 'label' => 'New panel', 'render' => static fn (): string => 'Panel'],
    ]);
    $beforeInstanceSave = $setting->values;
    $instancePayload = [
        '_token' => 'fixture-token',
        'tabOrder' => ['files', 'ticketdetails'],
        'tabEnabled' => ['files'],
        'sidebarSectionsPresent' => true,
        'sidebarSections' => ['sidebar-new' => ['label' => 'New group']],
        'fieldLayout' => ['main' => ['headline'], 'sidebar' => ['sidebar-new', 'type'], 'groups' => ['sidebar-new' => ['type']]],
        'tabWidgets' => ['files' => ['headline']],
        'tabWidgetsActive' => 'files',
        'projectIntegrationOrder' => ['new-panel'],
        'fastOnboarding' => true,
    ];
    $instanceController->incomingRequest = new Request($instancePayload);
    $setting->writes = [];
    $failureHook = $widgetHook;
    [$status] = $instanceController->post([]);
    check($status === 503 && $setting->writes === [] && $setting->values === $beforeInstanceSave, 'A late widget discovery failure must block all instance layout writes.');

    $failureHook = null;
    $seenContexts = [];
    $cache->forgotten = [];
    $instanceController->incomingRequest = new Request(array_replace($instancePayload, ['tabEnabled' => []]));
    [$status] = $instanceController->post([]);
    check($status === 422 && $setting->writes === [] && $cache->forgotten === [], 'An empty selection remains invalid when known tabs are available.');
    $instanceController->incomingRequest = new Request(array_replace($instancePayload, ['tabEnabled' => ['unknown-tab']]));
    [$status] = $instanceController->post([]);
    check($status === 500 && $setting->writes === [] && $cache->forgotten === [], 'A stale nonempty tab selection cannot partially save a layout.');
    $instanceController->incomingRequest = new Request($instancePayload);
    $seenContexts = [];
    $setting->failingKey = $panelOrderKey;
    [$status] = $instanceController->post([]);
    check($status === 500 && $setting->values === $beforeInstanceSave, 'Failure on the last instance setting rolls back both layout and unrelated submitted settings.');
    check($setting->writes[0] === $sidebarKey && end($setting->writes) === $panelOrderKey && $cache->forgotten === [], 'Instance rollback must follow earlier writes and skip all cache eviction.');
    check(array_column($sidebar->definitions(), 'id') === ['sidebar-old'], 'The failed save must not publish staged sidebar definitions.');

    $setting->failingKey = null;
    $setting->writes = [];
    $seenContexts = [];
    [$status, $result] = $instanceController->post([]);
    check($status === 200 && $result === ['saved' => true], 'The instance layout can be saved after retrying failed persistence.');
    check($cache->forgotten === $setting->writes, 'A successful retry evicts only the instance settings it persisted.');
    check(array_column($sidebar->definitions(), 'id') === ['sidebar-new'], 'The successful retry replaces the existing sidebar group.');
    check(json_decode($setting->values[$fieldKey], true)['groups'] === ['sidebar-new' => ['type']], 'Field layout validation uses the newly saved sidebar group.');
    check($tabs->getTabWidgets() === ['files' => ['headline'], 'activeTab' => 'files'], 'Legacy tab widget order and active tab still persist.');
    check(in_array('test.widget', json_decode($setting->values[$widgetKey], true)['regions']['files']['content'], true), 'An implicit widget home uses prospective tab visibility.');
    check($setting->values[$fastOnboardingKey] === '1' && $setting->values[$panelOrderKey] === '["new-panel"]', 'Optional settings commit with the submitted layout.');
    check(array_map('count', $seenContexts) === [TodoTabRegistry::FILTER => 1, TodoSectionRegistry::FILTER => 2, $widgetHook => 1], 'Instance writes use one collection per distinct filter context.');
    check($seenContexts[TodoSectionRegistry::FILTER][0]['projectId'] === 0 && !array_key_exists('projectId', $seenContexts[TodoSectionRegistry::FILTER][1]), 'The two existing instance section contexts are preserved.');

    $failureHook = $widgetHook;
    $seenContexts = [];
    $instanceController->incomingRequest = new Request($instancePayload + ['resetLayout' => true]);
    $instanceResetKeys = [
        'leantimelib.todo.detail.tabOrder', 'leantimelib.todo.detail.disabledTabs', 'leantimelib.todo.detail.tabWidgets',
        $widgetKey, $sidebarKey, $fieldKey, 'leantimelib.todo.detail.sectionOrder', 'leantimelib.todo.detail.disabledSections',
    ];
    $setting->values['leantimelib.todo.detail.sectionOrder'] = '["healthy-section"]';
    $beforeInstanceReset = $setting->values;
    $setting->writes = [];
    $cache->forgotten = [];
    $setting->failingKey = $instanceResetKeys[1];
    [$status] = $instanceController->post([]);
    check($status === 500 && $setting->writes === array_slice($instanceResetKeys, 0, 2), 'A failed instance reset attempts deletion before the rollback.');
    check($setting->values === $beforeInstanceReset && $cache->forgotten === [] && $seenContexts === [], 'A failed reset preserves settings and skips both discovery and cache eviction.');

    $setting->failingKey = null;
    [$status, $result] = $instanceController->post([]);
    check($status === 200 && $result === ['saved' => true, 'reset' => true] && $seenContexts === [], 'Instance reset bypasses discovery even while a provider is failing.');
    check($cache->forgotten === $instanceResetKeys && $setting->values === array_diff_key($beforeInstanceReset, array_flip($instanceResetKeys)), 'A successful reset removes only the eight instance layout keys and evicts their cache entries.');

    $instanceController->incomingRequest = new Request($instancePayload + ['resetLayout' => true], false);
    check($instanceController->post([]) === BASE_URL.'/LeanLib/settings' && $instanceController->tpl->notifications === [['To-do layout reset to defaults.', 'success']], 'The native form reset preserves its settings redirect and notification.');

    $tabOrderKey = 'leantimelib.todo.detail.tabOrder';
    $tabDisabledKey = 'leantimelib.todo.detail.disabledTabs';
    $savedOrder = '["files","missing-tab","ticketdetails","timesheet","healthy-tab"]';
    $savedDisabled = '["files","ticketdetails","timesheet","healthy-tab"]';
    $setting->values[$tabOrderKey] = $savedOrder;
    $setting->values[$tabDisabledKey] = $savedDisabled;
    $setting->values[$widgetKey] = '{"regions":{"missing-tab":{"content":["healthy.widget"]}},"parked":[]}';
    $instancePayload['tabOrder'] = json_decode($savedDisabled, true, 512, JSON_THROW_ON_ERROR);
    $instancePayload['tabEnabled'] = [];
    unset($instancePayload['projectIntegrationOrder'], $instancePayload['sidebarSectionsPresent']);
    $instanceController->incomingRequest = new Request($instancePayload);
    $setting->writes = [];
    $beforeUnavailableSave = $setting->values;
    $failureHook = TodoTabRegistry::FILTER;
    [$status] = $instanceController->post([]);
    check($status === 503 && $setting->writes === [] && $setting->values === $beforeUnavailableSave, 'Failed discovery cannot authorize an unrelated save while a saved tab is unavailable.');
    $failureHook = $widgetHook;
    [$status] = $instanceController->post([]);
    check($status === 503 && $setting->writes === [] && $setting->values === $beforeUnavailableSave, 'Failed widget discovery cannot rewrite the dormant widget placement.');

    $failureHook = null;
    $seenContexts = [];
    [$status, $result] = $instanceController->post([]);
    check($status === 200 && $result === ['saved' => true], 'Complete discovery allows an unrelated save while the saved visible provider tab is unavailable.');
    check($setting->values[$tabOrderKey] === $savedOrder && $setting->values[$tabDisabledKey] === $savedDisabled, 'The unrelated save preserves the unavailable tab preference.');
    check(! in_array($panelOrderKey, $setting->writes, true) && ! in_array($sidebarKey, $setting->writes, true), 'An older caller may omit the optional panel order and sidebar definitions.');
    check(json_decode($setting->values[$widgetKey], true)['regions']['missing-tab']['content'] === ['healthy.widget'], 'The unrelated save also preserves the dormant widget owner.');
    check(count($seenContexts[TodoTabRegistry::FILTER]) === 1, 'Recovery validation and writes reuse one tab collection.');
    check(count($seenContexts[$widgetHook]) === 1, 'Widget validation and dormant placement saves reuse one collection.');
    check(array_column($tabs->getTabs(), 'id') === ['ticketdetails'], 'The live To-do still shows Details without saving it as visible.');
    echo "Project layout inheritance and save consistency passed.\n";
}
