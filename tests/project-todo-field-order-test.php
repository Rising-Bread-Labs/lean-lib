<?php

declare(strict_types=1);

namespace Leantime\Core\Events {
    class EventDispatcher
    {
        public static function getFilterRegistry(): array
        {
            return [
                'leantime.plugins.leantimelib.todo.detail.sections',
                'leantime.plugins.leantimelib.gui.todo.widgets',
            ];
        }

        public static function findEventListeners(string $hook, array $registry): array
        {
            if (! in_array($hook, $registry, true)) return [];
            return [['priority' => 10, 'listener' => static fn (array $entries, array $context): array => self::dispatch_filter(
                substr($hook, strlen('leantime.')), $entries, $context, 'leantime'
            )]];
        }

        public static function dispatch_filter(string $hook, array $entries, array $context, string $namespace): array
        {
            if ($hook === 'plugins.leantimelib.todo.detail.sections' && ($context['projectId'] ?? 0) === 42) {
                $entries[] = ['id' => 'project-checklist', 'label' => 'Project checklist', 'render' => static fn (): string => 'Checklist'];
            }
            if ($hook === 'plugins.leantimelib.gui.todo.widgets') {
                $entries[] = [
                    'id' => 'example.status',
                    'label' => 'Example status',
                    'tab' => 'ticketdetails',
                    'render' => new class {
                        public string $rendererState = 'Example renderer';

                        public function __invoke(): string
                        {
                            return $this->rendererState;
                        }
                    },
                ];
            }
            return $entries;
        }
    }
}

namespace Leantime\Core\Controller {
    class Frontcontroller
    {
        public static function getCurrentRoute(): string { return 'LeanLib.projectIntegrations'; }
    }
}

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        public array $values = [];

        public function getSetting(string $key, mixed $default = false): mixed
        {
            return $this->values[$key] ?? $default;
        }

        public function saveSetting(string $key, mixed $value): bool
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
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoLayoutEditor;
    use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoWidgetRegistry;

    spl_autoload_register(static function (string $class): void {
        $namespace = 'Leantime\\Plugins\\LeanLib\\';
        if (str_starts_with($class, $namespace)) {
            require __DIR__.'/../'.str_replace('\\', '/', substr($class, strlen($namespace))).'.php';
        }
    });

    define('BASE_URL', 'http://localhost');

    function __(string $message): string
    {
        return $message;
    }

    function csrf_token(): string
    {
        return 'test-token';
    }

    function app(string $class): object
    {
        global $services;
        return $services[$class] ?? throw new RuntimeException('Unexpected service '.$class);
    }

    function expectSame(mixed $expected, mixed $actual, string $message): void
    {
        global $failures;
        if ($expected !== $actual) {
            $failures[] = $message.' Expected '.json_encode($expected).', got '.json_encode($actual).'.';
        }
    }

    function expectMainOrder(int $projectId, array $expected, string $case): void
    {
        $previewOrder = previewWidgetIds($projectId, '//*[@data-library-zone="main"]/*[@data-widget-id]');
        expectSame($expected, array_slice($previewOrder, 0, count($expected)), $case.' preview order.');

        $modal = liveModalLayout((object) ['projectId' => $projectId]);
        expectSame($expected, array_slice($modal['fields']['main'], 0, count($expected)), $case.' live modal order.');
    }

    function liveModalLayout(object $ticket): array
    {
        global $tabs;

        ob_start();
        $tabs->renderTabHeaders(['ticket' => $ticket]);
        $headers = ob_get_clean();
        if (!preg_match('/data-layout="([^"]+)"/', $headers, $matches)) {
            throw new RuntimeException('Missing native To-do modal layout configuration.');
        }
        return json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
    }

    function previewWidgetIds(int $projectId, string $query): array
    {
        global $editor;
        $preview = new DOMDocument();
        $preview->loadHTML($editor->renderProjectControls($projectId, true), LIBXML_NOERROR | LIBXML_NOWARNING);
        $widgets = (new DOMXPath($preview))->query($query);
        $ids = [];
        foreach ($widgets as $widget) $ids[] = $widget->getAttribute('data-widget-id');
        return $ids;
    }

    $failures = [];
    $setting = new Setting();
    $sections = new TodoSectionRegistry($setting);
    $sidebar = new TodoSidebarSectionRegistry($setting);
    $fields = new TodoFieldRegistry($setting, $sidebar);
    $tabs = new TodoTabRegistry($setting);
    $widgets = new TodoWidgetRegistry($setting, $tabs);
    $editor = new TodoLayoutEditor($tabs, $sections, $fields, $sidebar, $widgets);
    $services = [
        TodoFieldRegistry::class => $fields,
        TodoSectionRegistry::class => $sections,
        TodoSidebarSectionRegistry::class => $sidebar,
        TodoTabRegistry::class => $tabs,
        TodoWidgetRegistry::class => $widgets,
    ];
    $legacyKey = 'leantimelib.todo.detail.tabWidgets';
    $projectFieldKey = 'projectsettings.41.leantimelib.todo.detail.fieldLayout';
    $instanceLegacy = '{"ticketdetails":["status","headline"]}';
    $projectLegacy = '{"ticketdetails":["priority","headline"]}';
    $setting->saveSetting($legacyKey, $instanceLegacy);

    $ticket = (object) ['projectId' => 41];
    $contentWidgets = $widgets->layout($ticket);
    expectSame(true, is_callable($contentWidgets['definitions']['example.status']['render']), 'The server layout preserves the provider renderer.');
    expectSame(['example.status'], $contentWidgets['regions']['ticketdetails']['content'], 'The provider widget is placed in Details.');
    expectSame(['regions' => $contentWidgets['regions']], liveModalLayout($ticket)['contentWidgets'], 'The live modal receives only widget placement.');

    $raw = $fields->getLayout();
    $explicit = $raw;
    $explicit['main'] = ['priority', 'headline', 'status', ...array_slice($raw['main'], 3)];
    expectSame(true, $fields->saveLayout($explicit, 41), 'Explicit project save succeeds.');
    expectMainOrder(41, ['priority', 'headline', 'status'], 'Project override');
    expectMainOrder(42, ['status', 'headline', 'priority'], 'Inheriting project');

    expectSame(true, $fields->saveLayout($raw, 41), 'Saving the raw default order succeeds.');
    expectSame(true, $fields->hasProjectOverride(41), 'Raw default order differs from the rendered instance order.');
    expectMainOrder(41, ['headline', 'status', 'priority'], 'Explicit raw default');

    $setting->saveSetting('projectsettings.42.'.$legacyKey, $projectLegacy);
    expectMainOrder(42, ['priority', 'headline', 'status'], 'Legacy project ranks with no field override');
    expectSame(true, $fields->saveLayout($explicit, 42), 'Saving the effective legacy project order succeeds.');
    expectSame(false, $fields->hasProjectOverride(42), 'Effective legacy project order still inherits.');

    $setting->saveSetting($projectFieldKey, '{}');
    expectMainOrder(41, ['headline', 'status', 'priority'], 'Explicitly empty project field record');
    $fields->resetProjectLayout(41);
    expectMainOrder(41, ['status', 'headline', 'priority'], 'Project reset');
    expectSame($instanceLegacy, $setting->getSetting($legacyKey), 'Instance legacy setting remains intact.');
    expectSame($projectLegacy, $setting->getSetting('projectsettings.42.'.$legacyKey), 'Project legacy setting remains intact.');

    $setting->saveSetting($legacyKey, '{"ticketdetails":["project","type"]}');
    $organization = previewWidgetIds(41, '//*[@data-section-preview="organization"]//*[@data-widget-id]');
    expectSame(['type', 'project'], array_slice($organization, 0, 2), 'Organization uses its own child order.');
    $submitted = $fields->getLayout(41);
    $submitted['sidebar'] = previewWidgetIds(41, '//*[@data-library-zone="sidebar"]//*[@data-widget-id]');
    expectSame(true, $fields->saveLayout($submitted, 41), 'Saving the unchanged grouped sidebar succeeds.');
    expectSame(false, $fields->hasProjectOverride(41), 'Flattening grouped children does not change inherited order.');

    if ($failures !== []) throw new RuntimeException(implode(PHP_EOL, $failures));
    echo "Project To-do field order passed.\n";
}
