<?php

declare(strict_types=1);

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

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    $reviewTabEnabled = true;
    $summaryWidgetEnabled = true;
    $extraWidgets = [];
    registerFilter(TodoTabRegistry::FILTER, 10, static function (array $entries) use (&$reviewTabEnabled): array {
        if ($reviewTabEnabled) {
            $entries[] = ['id' => 'example-review', 'label' => 'Review', 'render' => static fn (): string => '<p>Review</p>'];
        }
        return $entries;
    });
    registerFilter('leantime.'.TodoWidgetRegistry::FILTER, 10, static function (array $entries) use (&$summaryWidgetEnabled, &$extraWidgets): array {
        if ($summaryWidgetEnabled) {
            $entries[] = ['id' => 'example.summary', 'label' => 'Summary', 'tab' => 'files', 'render' => static fn (): string => '<p>Summary</p>'];
        }
        foreach ($extraWidgets as $id) {
            $entries[] = ['id' => $id, 'label' => $id, 'tab' => 'files', 'render' => static fn (): string => '<p>Fixture widget</p>'];
        }
        return $entries;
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
    $reviewTabEnabled = false;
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
    $reviewTabEnabled = true;
    check(array_column($tabs->getTabs($ticket), 'id') === ['example-review'], 'Returning providers must recover their saved visibility.');

    $orderKey = 'leantimelib.todo.detail.tabOrder';
    $disabledKey = 'leantimelib.todo.detail.disabledTabs';
    check($tabs->saveOrder($order) && $tabs->saveEnabled(['example-review']), 'Instance may use only a provider tab.');
    $settings->saveSetting($orderKey, json_encode(['files', 'example-review', 'example-archived', 'timesheet', 'ticketdetails'], JSON_THROW_ON_ERROR));
    $disabled = json_decode($settings->getSetting($disabledKey), true, flags: JSON_THROW_ON_ERROR);
    $settings->saveSetting($disabledKey, json_encode([...$disabled, 'example-archived'], JSON_THROW_ON_ERROR));
    $globalOrder = $settings->getSetting($orderKey);
    $globalDisabled = $settings->getSetting($disabledKey);
    $reviewTabEnabled = false;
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
    $reviewTabEnabled = true;
    check(array_column($tabs->getTabs(), 'id') === ['example-review', 'ticketdetails'], 'Details remains explicitly visible after the provider returns.');
    check(array_column($tabs->getTabs($ticket), 'id') === ['example-review', 'ticketdetails'], 'Project choices and unavailable provider visibility both survive.');

    check($tabs->saveEnabled(['files', 'example-review', 'ticketdetails']), 'Keep the default widget tab available during recovery.');
    $providerPlacement = ['example-review' => ['content' => [$id]]];
    check($widgets->saveLayout($providerPlacement, []), 'Place the widget on a provider tab.');
    $reviewTabEnabled = false;
    check($widgets->layout()['regions']['files']['content'] === [$id], 'Live rendering may temporarily use the native home.');
    $editorMarkup = $editor->renderGlobalControls([], []);
    check(! str_contains($editorMarkup, 'data-todo-content-widget="'.$id.'"'), 'The editor must not submit the temporary runtime placement.');
    check($widgets->saveLayout([], [], 51) && ! $widgets->hasProjectLayout(51), 'An unrelated project save keeps inheriting the dormant position.');
    $settings->saveSetting('projectsettings.53.leantimelib.todo.detail.contentWidgets', '{"regions":[],"parked":[]}');
    check($widgets->editorLayout(53)['regions']['files']['content'] === [$id], 'An explicit empty project layout still uses the widget default.');
    check($widgets->saveLayout($home, [], 53) && $widgets->hasProjectLayout(53), 'The explicit project key must not acquire an inherited dormant owner.');
    check($widgets->saveLayout([], []), 'An unrelated instance save keeps the dormant position.');
    $summaryWidgetEnabled = false;
    check($widgets->saveLayout([], []), 'An unrelated save also works while the widget contribution is unavailable.');
    $summaryWidgetEnabled = true;
    $reviewTabEnabled = true;
    check($widgets->layout()['regions']['example-review']['content'] === [$id], 'Returning provider restores the instance widget owner.');
    check($widgets->layout(null, 51)['regions']['example-review']['content'] === [$id], 'Returning provider restores the inherited widget owner.');
    check($widgets->layout(null, 53)['regions']['files']['content'] === [$id], 'The explicit project placement remains independent when the provider returns.');

    check($widgets->saveLayout($home, []) && $widgets->saveLayout($providerPlacement, [], 52), 'Set a distinct project widget owner.');
    $reviewTabEnabled = false;
    check($widgets->saveLayout(['files' => ['unsupported' => [$id]]], [], 52) && $widgets->hasProjectLayout(52), 'An unrelated project save or invalid destination cannot discard a dormant override.');
    $reviewTabEnabled = true;
    check($widgets->layout(null, 52)['regions']['example-review']['content'] === [$id], 'Returning provider restores the distinct project widget owner.');
    $reviewTabEnabled = false;
    check($widgets->saveLayout(['ticketdetails' => ['content' => [$id]]], [], 52), 'An explicit project placement can supersede a dormant owner.');
    $reviewTabEnabled = true;
    $moved = $widgets->layout(null, 52)['regions'];
    check($moved['ticketdetails']['content'] === [$id] && $moved['example-review']['content'] === [], 'An explicit move wins when the provider returns.');
    $widgets->reset(52);
    check(! $widgets->hasProjectLayout(52) && $widgets->layout(null, 52)['regions']['files']['content'] === [$id], 'An explicit reset still returns to instance inheritance.');

    $providerTarget = [$id => ['tab' => 'example-review', 'region' => 'content']];
    check($widgets->saveLayout([], [$id], null, $providerTarget), 'Park the widget with a provider return target.');
    $reviewTabEnabled = false;
    check($widgets->editorLayout()['parkedTargets'] === $providerTarget, 'Editor keeps the unavailable parked return target.');
    check($widgets->saveLayout([], [$id], null, $providerTarget), 'An unrelated save keeps the unavailable parked return target.');
    $summaryWidgetEnabled = false;
    check($widgets->saveLayout([], []), 'A missing parked widget can be omitted while its return tab is unavailable.');
    $summaryWidgetEnabled = true;
    $reviewTabEnabled = true;
    check($widgets->layout()['parkedTargets'] === $providerTarget, 'Returning providers recover the parked widget and its original return target.');

    $first = 'example.first';
    $middle = 'example.middle';
    $second = 'example.second';
    $last = 'example.last';
    $legacy = 'example.legacy';
    $targeted = 'example.targeted';
    $visibleParked = 'example.visibleParked';
    $extraWidgets = [$first, $middle, $second, $last, $legacy, $targeted, $visibleParked];
    $files = [$id, $first, $middle, $second, $last];
    $projectFiles = [$last, $first, $middle, $second, $id];
    $parkedWidgets = [$legacy, $visibleParked, $targeted];
    $returnTarget = ['tab' => 'ticketdetails', 'region' => 'content'];
    check($widgets->saveLayout(['files' => ['content' => $files]], $parkedWidgets, null, [$targeted => $returnTarget]), 'Save instance widgets across registered regions and parking.');
    check($widgets->saveLayout(['files' => ['content' => $projectFiles]], $parkedWidgets, 62, [$targeted => $returnTarget]), 'Project widget order differs from the instance.');

    $instanceWidgetKey = 'leantimelib.todo.detail.contentWidgets';
    $projectWidgetKey = TodoWidgetRegistry::projectLayoutKey(62);
    foreach ([$instanceWidgetKey, $projectWidgetKey] as $key) {
        $saved = json_decode($settings->getSetting($key), true, flags: JSON_THROW_ON_ERROR);
        unset($saved['parkedTargets'][$legacy]);
        $saved['parked'][] = $targeted;
        $saved['regions']['files']['content'][] = $first;
        $settings->saveSetting($key, json_encode($saved, JSON_THROW_ON_ERROR));
    }
    $missingWidgets = [$first, $second, $legacy, $targeted];
    $extraWidgets = array_diff($extraWidgets, $missingWidgets);
    check($widgets->layout()['regions']['files']['content'] === [$id, $middle, $last], 'Only registered widgets are exposed by the live layout.');
    check($widgets->layout()['parked'] === [$visibleParked], 'Live parking excludes missing widget IDs.');
    check(array_keys($widgets->layout()['parkedTargets']) === [$visibleParked], 'Live targets also exclude missing widget IDs.');
    $markup = $editor->renderProjectControls(62, true);
    foreach ($missingWidgets as $missing) {
        check(!str_contains($markup, 'data-todo-content-widget="'.$missing.'"'), 'Unavailable widgets must not become editable tiles.');
    }

    $submitted = ['files' => ['content' => [$id, $middle, $last, 'example.neverRegistered']]];
    check($widgets->saveLayout($submitted, [$visibleParked, 'example.neverRegistered']), 'An unrelated instance save accepts the registered layout.');
    $saved = json_decode($settings->getSetting($instanceWidgetKey), true, flags: JSON_THROW_ON_ERROR);
    check($saved['regions']['files']['content'] === $files, 'Instance save keeps multiple unavailable widgets in their saved slots and ignores brand-new IDs.');
    check($saved['parked'] === $parkedWidgets, 'Instance save preserves parked order across unavailable widgets.');
    check(!isset($saved['parkedTargets'][$legacy]) && $saved['parkedTargets'][$targeted] === $returnTarget, 'Save preserves an optional parked target without making one up for a missing widget.');
    check($widgets->saveLayout($submitted, [$visibleParked], 61) && !$widgets->hasProjectLayout(61), 'Canonical comparison keeps inherited unavailable widgets sparse.');
    $explicitProjectKey = TodoWidgetRegistry::projectLayoutKey(63);
    $settings->saveSetting($explicitProjectKey, '{"regions":[],"parked":[]}');
    $explicit = $widgets->editorLayout(63);
    check($widgets->saveLayout($explicit['regions'], $explicit['parked'], 63), 'Save an explicit empty project layout during a provider outage.');
    $savedExplicit = json_decode($settings->getSetting($explicitProjectKey), true, flags: JSON_THROW_ON_ERROR);
    check($savedExplicit['parked'] === [] && !in_array($first, $savedExplicit['regions']['files']['content'], true), 'An explicit project layout does not gain unavailable instance widgets.');

    $changed = ['files' => ['content' => [$middle, $id]], 'ticketdetails' => ['content' => [$last]]];
    check($widgets->saveLayout($changed, [$visibleParked], 62), 'A project can edit available placements while other widgets are unavailable.');
    $saved = json_decode($settings->getSetting($projectWidgetKey), true, flags: JSON_THROW_ON_ERROR);
    check($saved['regions']['files']['content'] === [$first, $middle, $second, $id], 'Unavailable widgets keep their slots beside surviving neighbors when a leading widget is moved.');
    check($saved['parked'] === $parkedWidgets && !isset($saved['parkedTargets'][$legacy]), 'Project save preserves parked history, including missing targets.');

    array_push($extraWidgets, ...$missingWidgets);
    check($widgets->layout(null, 61)['regions']['files']['content'] === $files, 'Returning widgets recover their inherited order.');
    $restored = $widgets->layout(null, 62);
    check($restored['regions']['files']['content'] === [$first, $middle, $second, $id] && $restored['regions']['ticketdetails']['content'] === [$last], 'Returning widgets recover their project slots alongside explicit moves.');
    check($restored['parked'] === $parkedWidgets && $restored['parkedTargets'][$targeted] === $returnTarget, 'Returning widgets recover their parked state and target.');
    $restored['regions']['ticketdetails']['content'][] = $legacy;
    check($widgets->saveLayout($restored['regions'], [$visibleParked, $targeted], 62), 'A returning widget can be explicitly restored to a registered region.');
    check($widgets->layout(null, 62)['regions']['ticketdetails']['content'] === [$last, $legacy], 'Explicit restoration supersedes saved parking.');
    $widgets->reset(62);
    check(!$widgets->hasProjectLayout(62) && $widgets->layout(null, 62)['regions']['files']['content'] === $files, 'Reset restores instance inheritance.');

    echo "To-do tab and widget parking and inheritance passed.\n";
}
