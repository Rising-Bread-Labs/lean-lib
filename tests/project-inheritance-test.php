<?php

declare(strict_types=1);

namespace Illuminate\Http {
    class Request
    {
        public function __construct(private array $input) {}

        public function only(array $keys): array
        {
            return array_intersect_key($this->input, array_fill_keys($keys, true));
        }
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
    use Illuminate\Http\Request;
    use Leantime\Core\Auth\Permissions\PermissionService;
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Controllers\ProjectIntegrations;
    use Leantime\Plugins\LeanLib\Services\ProjectIntegrationRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoWidgetRegistry;

    foreach (['ProjectIntegrationRegistry', 'TodoFieldRegistry', 'TodoSectionRegistry', 'TodoSidebarSectionRegistry', 'TodoTabRegistry', 'TodoWidgetRegistry'] as $service) {
        require __DIR__.'/../Services/'.$service.'.php';
    }
    require __DIR__.'/../Controllers/ProjectIntegrations.php';

    function __(string $key): string
    {
        return $key;
    }

    function app(string $class): object
    {
        global $tabs, $sections, $fields, $widgets;
        return match ($class) {
            TodoTabRegistry::class => $tabs,
            TodoSectionRegistry::class => $sections,
            TodoFieldRegistry::class => $fields,
            TodoWidgetRegistry::class => $widgets,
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

    function check(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException($message);
    }

    $setting = new Setting();
    $sections = new TodoSectionRegistry($setting);
    $fields = new TodoFieldRegistry($setting, new TodoSidebarSectionRegistry($setting));
    $tabs = new TodoTabRegistry($setting);
    $widgets = new TodoWidgetRegistry($setting, $tabs);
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
    check($status === 500 && $setting->writes === [$projectTab], 'A rejected tab write must stop the save.');

    $setting->writes = [];
    $setting->failingKey = $projectField;
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 500 && $setting->writes === [$projectTab, $projectField], 'A rejected field write must stop the widget write.');

    $setting->writes = [];
    $setting->failingKey = null;
    [$status, $result] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 200 && $result === ['saved' => true], 'At least one recognized visible tab must allow the save.');
    check($setting->writes === [$projectTab, $projectField, $projectWidget], 'Valid layouts save tabs before dependent fields and widgets.');
    check($widgets->layout(null, 7)['regions']['files']['content'] === ['test.widget'], 'Widget placement uses the new project tabs.');

    $setting->writes = [];
    unset($payload['widgets']);
    [$status] = $controller->saveTodoLayout(new Request($payload), 7);
    check($status === 200 && !in_array($projectWidget, $setting->writes, true), 'A save from a caller that omits widgets must preserve widget overrides.');

    [$status, $result] = $controller->saveTodoLayout(new Request($payload + ['reset' => true]), 7);
    check($status === 200 && $result === ['saved' => true, 'reset' => true], 'A valid project reset succeeds.');
    check($setting->values === $before, 'A project reset restores inheritance while leaving instance and other project settings intact.');
    echo "Project layout inheritance and save consistency passed.\n";
}
