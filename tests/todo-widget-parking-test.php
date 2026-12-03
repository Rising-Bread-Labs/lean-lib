<?php

declare(strict_types=1);

namespace Leantime\Core\Events {
    class EventDispatcher
    {
        public static bool $reviewTabEnabled = true;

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
            if ($hook === 'plugins.leantimelib.todo.detail.tabs' && self::$reviewTabEnabled) {
                $entries[] = [
                    'id' => 'example-review',
                    'label' => 'Review',
                    'render' => static fn (): string => '<p>Review</p>',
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
    use Leantime\Core\Events\EventDispatcher;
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
        global $sections, $fields, $sidebar, $widgets;
        return match ($class) {
            TodoSectionRegistry::class => $sections,
            TodoFieldRegistry::class => $fields,
            TodoSidebarSectionRegistry::class => $sidebar,
            TodoWidgetRegistry::class => $widgets,
            default => throw new RuntimeException('Unexpected service '.$class),
        };
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    function renderedTabs(string $html, string $zone): array
    {
        preg_match_all('/data-widget-kind="tabs" data-widget-id="([^"]+)" [^>]+data-widget-zone="'.$zone.'"/', $html, $matches);
        return $matches[1];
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

    $order = ['files', 'example-review', 'timesheet', 'ticketdetails'];
    check($tabs->saveOrder($order) && $tabs->saveEnabled(['files', 'ticketdetails']), 'Instance tab parking fixture must save.');
    $global = $editor->renderGlobalControls([], []);
    check(renderedTabs($global, 'tabs') === ['files', 'ticketdetails'], 'Visible instance tab order must survive reload.');
    check(renderedTabs($global, 'parked') === ['example-review', 'timesheet'], 'Parked instance tabs must return in their saved order.');
    check(str_contains($global, 'data-widget-add aria-label="Show Review"'), 'A parked provider tab must have a restore button.');
    check(str_contains($global, 'name="tabEnabled[]" value="example-review" disabled'), 'Parking must not submit a tab as enabled.');
    check(str_contains($global, 'data-todo-preview-panel="example-review" hidden'), 'A parked tab must have a hidden preview.');
    check(str_contains($global, 'data-todo-generic-region="example-review:content"'), 'The restored provider tab must have its widget slot ready.');

    check($tabs->setProjectLayout(41, $order, ['timesheet']), 'Project tab parking fixture must save.');
    $project = $editor->renderProjectControls(41, true);
    check(renderedTabs($project, 'tabs') === ['timesheet'], 'Project visible tabs must use the saved project state.');
    check(renderedTabs($project, 'parked') === ['files', 'example-review', 'ticketdetails'], 'Parked project tabs must return in their saved order.');
    check(str_contains($project, 'data-todo-preview-panel="ticketdetails" hidden'), 'Parked Details must retain its preview and fields.');
    check(str_contains($project, 'data-todo-generic-region="ticketdetails:sidebar"'), 'The restored Details tab must have its sidebar widget slot ready.');
    check(renderedTabs($editor->renderProjectControls(41, false), 'parked') === [], 'Readonly editors must not expose restoration controls.');
    check(renderedTabs($editor->renderProjectControls(42, true), 'tabs') === ['files', 'ticketdetails'], 'The other project must keep inheriting instance tabs.');

    $placement = ['timesheet' => ['content' => [$id]]];
    foreach ([null, 43] as $projectId) {
        check($widgets->saveLayout($placement, [], $projectId), 'Move widget away from its default tab.');
        $visible = ['files', 'ticketdetails'];
        $tabsSaved = $projectId === null ? $tabs->saveEnabled($visible) : $tabs->setProjectLayout($projectId, $order, $visible);
        check($tabsSaved && $widgets->saveLayout($placement, [], $projectId), 'Save placement on a parked tab.');
        check(! isset($widgets->layout(null, $projectId)['regions']['timesheet']), 'Live widgets must exclude a parked tab.');
        $editorLayout = $widgets->editorLayout($projectId);
        check($editorLayout['regions']['timesheet']['content'] === [$id], 'A reload preserves dormant placement in the editor.');
        $visible[] = 'timesheet';
        $tabsSaved = $projectId === null ? $tabs->saveEnabled($visible) : $tabs->setProjectLayout($projectId, $order, $visible);
        check($tabsSaved && $widgets->saveLayout($editorLayout['regions'], [], $projectId), 'Restore and save the tab from the reloaded layout.');
        $restored = $widgets->layout(null, $projectId)['regions'];
        check($restored['timesheet']['content'] === [$id] && $restored['files']['content'] === [], 'Restoring the tab must restore its widget without a duplicate.');
    }
    check(! $widgets->hasProjectLayout(43), 'Inheriting a dormant instance placement must not create a project override.');

    check($tabs->setProjectLayout(44, $order, ['example-review']), 'A project may use only a provider tab.');
    $tabKey = 'projectsettings.44.leantimelib.todo.detail.tabLayout';
    $savedTabs = $settings->getSetting($tabKey);
    EventDispatcher::$reviewTabEnabled = false;
    $ticket = (object) ['projectId' => 44];
    ob_start();
    try {
        $tabs->renderTabHeaders(['ticket' => $ticket]);
        $headers = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    check(str_contains($headers, '&quot;tabs&quot;:[&quot;ticketdetails&quot;]'), 'The live adapter must receive the native fallback after the provider disappears.');
    $project = $editor->renderProjectControls(44, true);
    check(renderedTabs($project, 'tabs') === [], 'The editor must not show the runtime fallback as a saved visible selection.');
    check(in_array('ticketdetails', renderedTabs($project, 'parked'), true), 'Editors can explicitly restore Details.');
    check(str_contains($editor->renderProjectControls(44, false), 'data-todo-preview-panel="ticketdetails"><header>'), 'Readonly recovery also previews Details.');
    $visibleOrder = renderedTabs($project, 'parked');
    check($tabs->saveProjectLayout(44, $visibleOrder, []) === true, 'Unrelated project save can keep the unavailable tab as the only visible selection.');
    check($settings->getSetting($tabKey) === $savedTabs, 'Recovery must preserve the original tab layout on disk.');
    EventDispatcher::$reviewTabEnabled = true;
    check(array_column($tabs->getTabs($ticket), 'id') === ['example-review'], 'Returning providers must recover their saved visibility.');

    $orderKey = 'leantimelib.todo.detail.tabOrder';
    $disabledKey = 'leantimelib.todo.detail.disabledTabs';
    check($tabs->saveOrder($order) && $tabs->saveEnabled(['example-review']), 'Instance may use only a provider tab.');
    $settings->saveSetting($orderKey, json_encode(['files', 'example-review', 'example-archived', 'timesheet', 'ticketdetails'], JSON_THROW_ON_ERROR));
    $disabled = json_decode($settings->getSetting($disabledKey), true, flags: JSON_THROW_ON_ERROR);
    $settings->saveSetting($disabledKey, json_encode([...$disabled, 'example-archived'], JSON_THROW_ON_ERROR));
    $globalOrder = $settings->getSetting($orderKey);
    $globalDisabled = $settings->getSetting($disabledKey);
    EventDispatcher::$reviewTabEnabled = false;
    check(array_column($tabs->getTabs(), 'id') === ['ticketdetails'], 'Instance runtime recovers native Details.');
    $global = $editor->renderGlobalControls([], []);
    check(renderedTabs($global, 'tabs') === [], 'Instance editor keeps recovery out of submitted visibility.');
    check($tabs->canSaveEnabled([]), 'Instance settings accept an empty registered selection when only an unavailable tab is enabled.');
    check($tabs->saveOrder(renderedTabs($global, 'parked')) && $tabs->saveEnabled([]), 'Unrelated instance save keeps the unavailable tab.');
    check($settings->getSetting($orderKey) === $globalOrder && $settings->getSetting($disabledKey) === $globalDisabled, 'Unrelated instance save preserves stored order and visibility.');
    check($tabs->saveProjectLayout(45, renderedTabs($global, 'parked'), []) === true && ! $tabs->hasProjectLayout(45), 'An inheriting project does not acquire an override during recovery.');

    check($tabs->saveProjectLayout(44, $visibleOrder, ['ticketdetails']) === true, 'A project can deliberately restore Details during recovery.');
    check($tabs->saveEnabled(['ticketdetails']), 'An instance can deliberately restore Details during recovery.');
    check(in_array('example-archived', json_decode($settings->getSetting($disabledKey), true, flags: JSON_THROW_ON_ERROR), true), 'A different unavailable tab stays explicitly disabled.');
    check(! $tabs->canSaveEnabled([]) && ! $tabs->saveEnabled([]), 'Instance save cannot park the last registered visible choice.');
    check($tabs->saveProjectLayout(44, $visibleOrder, []) === null, 'Project save cannot park the last registered visible choice.');
    EventDispatcher::$reviewTabEnabled = true;
    check(array_column($tabs->getTabs(), 'id') === ['example-review', 'ticketdetails'], 'Details remains explicitly visible after the provider returns.');
    check(array_column($tabs->getTabs($ticket), 'id') === ['example-review', 'ticketdetails'], 'Project choices and unavailable provider visibility both survive.');

    echo "To-do tab and widget parking and inheritance passed.\n";
}
