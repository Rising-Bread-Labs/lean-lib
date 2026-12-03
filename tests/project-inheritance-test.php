<?php

declare(strict_types=1);

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        public array $values = [];

        public function getSetting(string $key, mixed $default = false): mixed
        {
            return $this->values[$key] ?? $default;
        }
    }
}

namespace Leantime\Core\Events {
    class EventDispatcher
    {
        public static function dispatch_filter(string $hook, array $entries, array $context, string $namespace): array
        {
            if ($hook === 'plugins.leantimelib.gui.todo.widgets') {
                $entries[] = ['id' => 'test.widget', 'label' => 'Widget', 'render' => static fn (): string => 'Widget'];
            }
            return $entries;
        }
    }
}

namespace {
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoWidgetRegistry;

    foreach (['TodoFieldRegistry', 'TodoSectionRegistry', 'TodoSidebarSectionRegistry', 'TodoTabRegistry', 'TodoWidgetRegistry'] as $service) {
        require __DIR__.'/../Services/'.$service.'.php';
    }

    function __(string $key): string
    {
        return $key;
    }

    function app(string $class): TodoSectionRegistry
    {
        global $sections;
        if ($class !== TodoSectionRegistry::class) throw new RuntimeException('Unexpected service '.$class);
        return $sections;
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException($message);
    }

    $setting = new Setting();
    $sections = new TodoSectionRegistry($setting);
    $fields = new TodoFieldRegistry($setting, new TodoSidebarSectionRegistry($setting));
    $widgets = new TodoWidgetRegistry($setting, new TodoTabRegistry($setting));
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
    echo "Project layout inheritance and explicit empties passed.\n";
}
