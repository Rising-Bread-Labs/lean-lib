<?php

declare(strict_types=1);

namespace Leantime\Core\Events {
    class EventDispatcher
    {
        public static function dispatch_filter(string $hook, array $entries, array $context, string $namespace): array
        {
            if ($hook === 'plugins.leantimelib.gui.todo.widgets') {
                $entries[] = [
                    'id' => 'example.summary',
                    'label' => 'Summary',
                    'tab' => 'files',
                    'render' => static fn (): string => '<p>Summary</p>',
                ];
            }

            return $entries;
        }
    }
}

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        private array $values = [];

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

    foreach (['TodoFieldRegistry', 'TodoLayoutEditor', 'TodoSectionRegistry', 'TodoSidebarSectionRegistry', 'TodoTabRegistry', 'TodoWidgetRegistry'] as $service) {
        require __DIR__.'/../Services/'.$service.'.php';
    }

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
        global $sections;
        if ($class !== TodoSectionRegistry::class) {
            throw new RuntimeException('Unexpected service '.$class);
        }

        return $sections;
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $settings = new Setting();
    $sections = new TodoSectionRegistry($settings);
    $sidebar = new TodoSidebarSectionRegistry($settings);
    $fields = new TodoFieldRegistry($settings, $sidebar);
    $tabs = new TodoTabRegistry($settings);
    $widgets = new TodoWidgetRegistry($settings, $tabs);
    $editor = new TodoLayoutEditor($tabs, $sections, $fields, $sidebar, $widgets);
    $id = 'example.summary';
    $home = ['files' => ['content' => [$id]]];
    $target = [$id => ['tab' => 'files', 'region' => 'content']];

    check($widgets->saveLayout([], [$id], null, $target), 'Instance parking failed.');
    $global = $editor->renderGlobalControls([], []);
    check(str_contains($global, 'data-library-zone="parked" data-todo-generic-region="parked"'), 'The parked pool must be both a native and provider drop target.');
    check(str_contains($global, 'data-widget-tab="parked" data-default-region="content" data-return-tab="files" data-return-region="content"'), 'The parked widget must render its restore destination.');

    check($widgets->saveLayout($home, [], 41), 'Project restore failed.');
    check($widgets->layout(null, 41)['regions']['files']['content'] === [$id], 'Project 41 must restore the widget.');
    check($widgets->layout(null, 42)['parked'] === [$id], 'Project 42 must continue inheriting instance parking.');

    check($widgets->saveLayout($home, []), 'Instance restore failed.');
    check($widgets->saveLayout([], [$id], 41, $target), 'Project parking failed.');
    $project = $editor->renderProjectControls(41, true);
    check(str_contains($project, 'data-library-zone="parked" data-todo-generic-region="parked"'), 'The project editor must also publish the provider parking target.');
    check($widgets->layout(null, 42)['regions']['files']['content'] === [$id], 'Project 42 must follow the changed instance default.');
    $widgets->reset(41);
    check(!$widgets->hasProjectLayout(41) && $widgets->layout(null, 41)['regions']['files']['content'] === [$id], 'Reset must restore inheritance for project 41.');

    echo "To-do widget parking and inheritance passed.\n";
}
