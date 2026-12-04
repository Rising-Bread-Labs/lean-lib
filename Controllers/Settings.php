<?php

namespace Leantime\Plugins\LeanLib\Controllers;

use Illuminate\Support\Facades\Log;
use Leantime\Core\Auth\Permissions\RequiresPermission;
use Leantime\Core\Controller\Controller;
use Leantime\Core\Controller\Frontcontroller;
use Leantime\Core\Exceptions\ValidationException;
use Leantime\Domain\Plugins\Permissions\PluginsPermissions;
use Leantime\Domain\Setting\Services\Setting as SettingService;
use Leantime\Domain\Plugins\Services\Plugins as PluginService;
use Leantime\Plugins\LeanLib\Services\CompanySettingsEditor;
use Leantime\Plugins\LeanLib\Services\TodoSectionRegistry;
use Leantime\Plugins\LeanLib\Services\TodoFieldRegistry;
use Leantime\Plugins\LeanLib\Services\TodoProviderDiscovery;
use Leantime\Plugins\LeanLib\Services\TodoSidebarSectionRegistry;
use Leantime\Plugins\LeanLib\Services\TodoTabRegistry;
use Leantime\Plugins\LeanLib\Services\TodoSettingsBatch;
use Leantime\Plugins\LeanLib\Services\TodoWidgetRegistry;
use Leantime\Plugins\LeanLib\Services\ProjectIntegrationRegistry;
use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
use Leantime\Plugins\LeanLib\Services\SettingsPage;
use Leantime\Plugins\LeanLib\Services\SettingsPageBlock;
use Leantime\Plugins\LeanLib\Services\PluginPreflight;
use Leantime\Plugins\LeanLib\Services\PluginManagerLocation;
use Leantime\Plugins\LeanLib\Services\PluginManagerViewData;
use Throwable;

class Settings extends Controller
{
    private TodoTabRegistry $registry;
    private TodoSectionRegistry $sectionRegistry;
    private TodoFieldRegistry $fieldRegistry;
    private TodoSidebarSectionRegistry $sidebarSectionRegistry;
    private SettingService $settings;
    private GuiSurfaceRegistry $guiSurfaces;

    public function init(TodoTabRegistry $registry, TodoSectionRegistry $sectionRegistry, TodoFieldRegistry $fieldRegistry, TodoSidebarSectionRegistry $sidebarSectionRegistry, SettingService $settings, GuiSurfaceRegistry $guiSurfaces): void
    {
        $this->registry = $registry;
        $this->sectionRegistry = $sectionRegistry;
        $this->fieldRegistry = $fieldRegistry;
        $this->sidebarSectionRegistry = $sidebarSectionRegistry;
        $this->settings = $settings;
        $this->guiSurfaces = $guiSurfaces;
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function get($params)
    {
        $this->assignPageData();

        return $this->tpl->display('leanlib.settings');
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function syncPluginMetadata()
    {
        $this->requireValidSessionToken();

        try {
            $result = app(\Leantime\Plugins\LeanLib\Services\PluginMetadataSynchronizer::class)->syncInstalledPluginMetadata();
            return response()->json($result);
        } catch (\Throwable $exception) {
            Log::error('Leantime Library plugin metadata refresh failed.', [
                'exception_class' => $exception::class,
                'exception_code' => (int) $exception->getCode(),
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            return response()->json(['error' => 'Plugin metadata could not be refreshed. Check the Leantime application log.'], 500);
        }
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function post($params)
    {
        $this->requireValidSessionToken();

        $wantsJson = request()->expectsJson();
        $input = $this->incomingRequest->only(['tabOrder', 'tabEnabled', 'fieldLayout', 'tabWidgets', 'tabWidgetsActive', 'todoContentWidgets', 'sidebarSectionsPresent', 'sidebarSections', 'projectIntegrationOrder', 'fastOnboarding', 'resetLayout']);
        try {
            $validated = ValidationException::validate($input, [
                'tabOrder' => ['nullable', 'array'],
                'tabOrder.*' => ['required', 'string', 'max:120'],
                'tabEnabled' => ['nullable', 'array'],
                'tabEnabled.*' => ['required', 'string', 'max:120'],
                'fieldLayout' => ['nullable', 'array'],
                'fieldLayout.main' => ['nullable', 'array'],
                'fieldLayout.main.*' => ['required', 'string', 'max:120'],
                'fieldLayout.auxiliary' => ['nullable', 'array'],
                'fieldLayout.auxiliary.*' => ['required', 'string', 'max:120'],
                'fieldLayout.sidebar' => ['nullable', 'array'],
                'fieldLayout.sidebar.*' => ['required', 'string', 'max:120'],
                'fieldLayout.parked' => ['nullable', 'array'],
                'fieldLayout.parked.*' => ['required', 'string', 'max:120'],
                'fieldLayout.groups' => ['nullable', 'array'],
                'fieldLayout.groups.*' => ['nullable', 'array'],
                'fieldLayout.groups.*.*' => ['required', 'string', 'max:120'],
                'tabWidgets' => ['nullable', 'array'],
                'tabWidgets.*' => ['nullable', 'array'],
                'tabWidgets.*.*' => ['required', 'string', 'max:120'],
                'tabWidgetsActive' => ['nullable', 'string', 'max:120'],
                'todoContentWidgets' => ['nullable', 'array'],
                'todoContentWidgets.regions' => ['nullable', 'array'],
                'todoContentWidgets.regions.*' => ['nullable', 'array'],
                'todoContentWidgets.regions.*.*' => ['nullable', 'array'],
                'todoContentWidgets.regions.*.*.*' => ['required', 'string', 'max:120'],
                'todoContentWidgets.parked' => ['nullable', 'array'],
                'todoContentWidgets.parked.*' => ['required', 'string', 'max:120'],
                'todoContentWidgets.parkedTargets' => ['nullable', 'array'],
                'todoContentWidgets.parkedTargets.*' => ['nullable', 'array'],
                'todoContentWidgets.parkedTargets.*.tab' => ['required_with:todoContentWidgets.parkedTargets.*', 'string', 'max:120'],
                'todoContentWidgets.parkedTargets.*.region' => ['required_with:todoContentWidgets.parkedTargets.*', 'string', 'max:40', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/'],
                'sidebarSectionsPresent' => ['nullable', 'boolean'],
                'sidebarSections' => ['nullable', 'array'],
                'sidebarSections.*.label' => ['required', 'string', 'max:80'],
                'sidebarSections.*.icon' => ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9 _-]*$/'],
                'projectIntegrationOrder' => ['sometimes', 'array'],
                'projectIntegrationOrder.*' => ['required', 'string', 'max:80'],
                'fastOnboarding' => ['nullable', 'boolean'],
                'resetLayout' => ['nullable', 'boolean'],
            ], [
                'tabOrder.array' => 'The tab order was not submitted in the expected format.',
                'tabOrder.*.string' => 'A tab identifier must be text.',
                'tabOrder.*.max' => 'A tab identifier is too long.',
            ]);
        } catch (ValidationException $exception) {
            $errors = $exception->getErrorData();
            $first = reset($errors);
            $message = is_array($first) ? reset($first) : 'Check the submitted Library settings and try again.';
            if ($wantsJson) return response()->json(['error' => $message, 'errors' => $errors], 422);
            $this->assignPageData(is_array($first) ? reset($first) : 'Check the tab order and try again.');

            return $this->tpl->display('leanlib.settings');
        }

        $resetLayout = filter_var($validated['resetLayout'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $discovery = new TodoProviderDiscovery();
        if (! $resetLayout && ! $discovery->canSaveLayout()) {
            $message = 'To-do providers could not be loaded. Try again before saving the layout.';
            if ($wantsJson) return response()->json(['error' => $message], 503);
            $this->assignPageData($message);

            return $this->tpl->display('leanlib.settings');
        }
        if (! $resetLayout && ($validated['tabEnabled'] ?? []) === [] && ! $this->registry->canSaveEnabled([], $discovery)) {
            $message = 'Keep at least one To-do tab visible.';
            if ($wantsJson) return response()->json(['error' => $message], 422);
            $this->assignPageData($message);

            return $this->tpl->display('leanlib.settings');
        }

        try {
            $changes = $resetLayout ? $this->planTodoReset() : $this->planTodoSave($validated, $discovery);
            if ($changes === false) Log::error('Leantime Library could not prepare the instance To-do settings.');
            $saved = $changes !== false && app(TodoSettingsBatch::class)->persist($changes);
        } catch (Throwable $exception) {
            Log::error('Leantime Library could not prepare the instance To-do settings.', [
                'exception_class' => $exception::class,
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            $saved = false;
        }
        if (! $saved) {
            $message = 'The Library settings could not be saved.';
            if ($wantsJson) return response()->json(['error' => $message], 500);
            $this->assignPageData($message);

            return $this->tpl->display('leanlib.settings');
        }

        if ($wantsJson) return response()->json($resetLayout ? ['saved' => true, 'reset' => true] : ['saved' => true]);
        $this->tpl->setNotification($resetLayout ? 'To-do layout reset to defaults.' : 'Library settings saved.', 'success');

        return Frontcontroller::redirect(BASE_URL.'/LeanLib/settings');
    }

    private function planTodoReset(): array
    {
        return array_fill_keys([
            ...array_values(TodoTabRegistry::instanceLayoutKeys()),
            TodoWidgetRegistry::INSTANCE_LAYOUT_KEY,
            TodoSidebarSectionRegistry::INSTANCE_LAYOUT_KEY,
            TodoFieldRegistry::INSTANCE_LAYOUT_KEY,
            ...array_values(TodoSectionRegistry::instanceLayoutKeys()),
        ], null);
    }

    private function planTodoSave(array $input, TodoProviderDiscovery $discovery): array|false
    {
        $changes = [];
        $sidebarDefinitions = null;
        if (filter_var($input['sidebarSectionsPresent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $sidebar = $this->sidebarSectionRegistry->planDefinitions($input['sidebarSections'] ?? []);
            if ($sidebar === false) return false;
            $changes[TodoSidebarSectionRegistry::INSTANCE_LAYOUT_KEY] = $sidebar['value'];
            $sidebarDefinitions = $sidebar['definitions'];
        }

        $tabs = $this->registry->planInstanceLayout($input['tabOrder'] ?? [], $input['tabEnabled'] ?? [], $discovery);
        if ($tabs === false) return false;
        $fields = $this->fieldRegistry->planInstanceLayout([
            'main' => $input['fieldLayout']['main'] ?? [],
            'auxiliary' => $input['fieldLayout']['auxiliary'] ?? [],
            'sidebar' => $input['fieldLayout']['sidebar'] ?? [],
            'hidden' => $input['fieldLayout']['parked'] ?? [],
            'groups' => $input['fieldLayout']['groups'] ?? [],
        ], $discovery, $sidebarDefinitions);
        if ($fields === false) return false;

        $tabWidgets = $input['tabWidgets'] ?? [];
        if (isset($input['tabWidgetsActive'])) $tabWidgets['activeTab'] = $input['tabWidgetsActive'];
        $widgets = $input['todoContentWidgets'] ?? [];
        $contentWidgets = app(TodoWidgetRegistry::class)->planInstanceLayout(
            $widgets['regions'] ?? [], $widgets['parked'] ?? [], $widgets['parkedTargets'] ?? [], $tabs['tabs'], $discovery
        );
        if ($contentWidgets === false) return false;

        $changes += $tabs['changes'] + $fields['changes'];
        $changes[TodoTabRegistry::instanceLayoutKeys()['widgets']] = $this->registry->planTabWidgets($tabWidgets, $tabs['tabs'], $fields['fields']);
        $changes[TodoWidgetRegistry::INSTANCE_LAYOUT_KEY] = $contentWidgets;
        $changes['leantimelib.ui.fastOnboarding'] = filter_var($input['fastOnboarding'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        if (array_key_exists('projectIntegrationOrder', $input)) {
            $changes[ProjectIntegrationRegistry::INSTANCE_ORDER_KEY] = app(ProjectIntegrationRegistry::class)->planGlobalOrder($input['projectIntegrationOrder']);
        }
        return $changes;
    }

    private function assignPageData(?string $error = null): void
    {
        $tabs = $this->registry->getTabs(null, true);
        $sections = $this->sectionRegistry->getSections(null, [], true);
        $surfaces = $this->guiSurfaces->getSurfaces();
        foreach ($surfaces as &$surface) {
            $surface['editorHtml'] = $this->guiSurfaces->renderEditor($surface, ['scope' => 'instance']);
        }
        unset($surface);
        $fastOnboarding = $this->settings->getSetting('leantimelib.ui.fastOnboarding', null);
        if ($fastOnboarding === null || $fastOnboarding === false) {
            $fastOnboarding = filter_var($this->settings->getSetting('leantimelib.ui.hideOnboardingSteps', '0'), FILTER_VALIDATE_BOOLEAN)
                || filter_var($this->settings->getSetting('leantimelib.ui.disableStarterProject', '0'), FILTER_VALIDATE_BOOLEAN);
        }
        $fastOnboarding = filter_var($fastOnboarding, FILTER_VALIDATE_BOOLEAN);

        $pluginTabs = array_filter($tabs, static fn ($tab) => ! $tab['builtin']);
        $pluginSections = array_filter($sections, static fn ($section) => ! $section['builtin']);
        $guiEditorHtml = view()->file(__DIR__.'/../Templates/gui-settings-editor.blade.php', [
            'guiSurfaces' => $surfaces,
            'hasContributions' => count($pluginTabs) > 0 || count($pluginSections) > 0,
            'showContributionMessage' => true,
        ])->render();
        $settingsContent = SettingsPage::forPlugin('LeanLib')
            ->title('lean-lib')
            ->description('One place to manage how enabled Leantime plugins and native interface components fit together.')
            ->footer(true)
            ->footerAction('Refresh metadata', BASE_URL.'/LeanLib/plugins/check-for-updates', csrf_token())
            ->insert(
                SettingsPageBlock::section('General improvements', 'Optional changes to Leantime’s navigation and onboarding.'),
                SettingsPageBlock::checkbox('fastOnboarding', 'Fast Onboarding', 'Skip appearance and schedule steps, avoid creating a starter “My Project,” and let users adjust their schedule later in Profile settings.'),
                SettingsPageBlock::section('GUI customization', 'Arrange native interface parts and plugin contributions through one shared layout. Plugins provide their widgets; the Library controls where they appear and which ones are visible. If the editor looks cramped or squished, press Ctrl + - to zoom out.'),
                SettingsPageBlock::description('Projects use this layout unless they have a project override.'),
                SettingsPageBlock::custom(static fn (array $values = [], array $errors = []): string => $guiEditorHtml)
            )
            ->render([
            'fastOnboarding' => $fastOnboarding,
        ]);
        $this->tpl->assign('settingsContent', $settingsContent);
        $this->tpl->assign('error', $error);
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function saveCompanySettingsLayout(): mixed
    {
        abort_unless(request()->isMethod('POST'), 405);

        $sessionToken = session()->token();
        $requestToken = request()->input('_token', request()->header('X-CSRF-TOKEN'));
        if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
            return response()->json(['error' => 'The session token is invalid. Refresh the page and try again.'], 419);
        }
        $input = request()->all();
        try {
            $validated = ValidationException::validate($input, [
                'tabs' => ['required', 'array', 'min:1', 'max:3'],
                'tabs.*' => ['required', 'string', 'max:48', 'regex:/^(details|apiKeys|integrations)$/'],
                'activeTab' => ['required', 'string', 'max:48', 'regex:/^(details|apiKeys|integrations)$/'],
                'regions' => ['nullable', 'array'],
                'regions.*' => ['nullable', 'array'],
                'regions.*.*' => ['nullable', 'array'],
                'regions.*.*.*' => ['required', 'string', 'max:120'],
                'parked' => ['nullable', 'array'],
                'parked.*' => ['required', 'string', 'max:120'],
                'parkedTargets' => ['nullable', 'array'],
                'parkedTargets.*' => ['nullable', 'array'],
                'parkedTargets.*.tab' => ['required_with:parkedTargets.*', 'string', 'max:48', 'regex:/^(details|apiKeys|integrations)$/'],
                'parkedTargets.*.region' => ['required_with:parkedTargets.*', 'string', 'max:40', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/'],
            ]);
            $layout = app(CompanySettingsEditor::class)->layoutForSave($validated);
            $ok = $this->settings->saveSetting(CompanySettingsEditor::LAYOUT_SETTING, json_encode($layout, JSON_THROW_ON_ERROR));
            return response()->json($ok ? ['saved' => true] : ['error' => 'Company settings layout could not be saved.'], $ok ? 200 : 500);
        } catch (ValidationException $exception) {
            return response()->json(['error' => 'The company settings layout was invalid.', 'errors' => $exception->getErrorData()], 422);
        }
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function integrations(): mixed
    {
        $data = app(PluginManagerViewData::class)->build(request()->query('libraryPlugin'), true);
        $content = view()->file(__DIR__.'/../Templates/integrations.blade.php', $data)->render();
        $this->tpl->assign('settingsContent', $content);
        return $this->tpl->display('leanlib.integrations-page');
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function activatePlugin(): mixed
    {
        return $this->handlePluginAction('install');
    }

    #[RequiresPermission(PluginsPermissions::MANAGE, global: true)]
    public function managePlugin(): mixed
    {
        $action = request()->input('action');
        if (!is_string($action) || !in_array($action, ['install', 'enable', 'disable', 'remove'], true)) {
            abort(422, 'The plugin action is invalid.');
        }
        return $this->handlePluginAction($action);
    }

    private function handlePluginAction(string $action): mixed
    {
        $this->requireValidSessionToken();

        $plugins = app(PluginService::class);
        $installed = $plugins->getAllPlugins();
        $installed = is_array($installed) ? $installed : [];
        $pluginInput = request()->input('plugin');
        $folder = '';
        $id = null;

        if ($action === 'install') {
            if (!is_string($pluginInput) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $pluginInput)) {
                abort(422, 'The plugin folder identifier is invalid.');
            }
            foreach ($installed as $plugin) {
                if (is_object($plugin) && is_string($plugin->foldername ?? null) && strcasecmp($plugin->foldername, $pluginInput) === 0) {
                    $this->tpl->setNotification('This plugin is already registered with Leantime.', 'error');
                    return $this->managerRedirect($plugin->foldername);
                }
            }
            $check = app(PluginPreflight::class)->inspect($pluginInput);
            if (!$check['valid']) {
                $this->tpl->setNotification('Plugin metadata preflight failed: '.implode(' ', $check['errors']), 'error');
                return $this->managerRedirect($pluginInput);
            }
            $folder = $pluginInput;
            $id = $pluginInput;
        } else {
            if (!is_string($pluginInput) || !ctype_digit($pluginInput) || (int) $pluginInput < 1) {
                abort(422, 'The installed plugin identifier is invalid.');
            }
            $id = (int) $pluginInput;
            $selected = null;
            foreach ($installed as $plugin) {
                if (is_object($plugin) && isset($plugin->id) && (int) $plugin->id === $id) {
                    $selected = $plugin;
                    break;
                }
            }
            if ($selected === null || !is_string($selected->foldername ?? null) || ($selected->type ?? '') === 'system') {
                abort(404, 'The installed plugin was not found or cannot be managed.');
            }
            $folder = $selected->foldername;
            if ($action === 'enable') {
                $check = app(PluginPreflight::class)->inspectRegisteredPlugin($selected);
                if (!$check['valid']) {
                    $this->tpl->setNotification('Plugin metadata preflight failed: '.implode(' ', $check['errors']), 'error');
                    return $this->managerRedirect($folder);
                }
            }
        }

        $successfulAction = null;
        try {
            $result = $plugins->performPluginAction($action, $id);
            if (($result[1] ?? null) === 'success') {
                $successfulAction = $action;
            }
            if (is_array($result) && isset($result[1]) && $result[1] === 'error') {
                $this->tpl->setNotification((string) ($result[0] ?? 'The plugin action failed.'), 'error');
            } else {
                $this->tpl->setNotification((string) ($result[0] ?? 'Plugin action completed.'), 'success');
            }
        } catch (Throwable $exception) {
            Log::error('Leantime Library plugin lifecycle action failed.', [
                'action' => $action,
                'plugin_folder' => $folder,
                'exception_class' => $exception::class,
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            $this->tpl->setNotification('Leantime could not complete this plugin action. Check the application log.', 'error');
        }

        if ($successfulAction !== null) {
            try {
                // Native actions clear before writing. Discard caches rebuilt during the write.
                $plugins->clearCache();
            } catch (Throwable $exception) {
                Log::warning('Leantime Library could not clear the cache after a successful plugin action.', [
                    'action' => $successfulAction,
                    'plugin_folder' => $folder,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        $nativeReturn = PluginManagerLocation::nativeAfterSelfAction($folder, $successfulAction);

        return $nativeReturn === null ? $this->managerRedirect($folder) : Frontcontroller::redirect($nativeReturn);
    }

    private function requireValidSessionToken(): void
    {
        abort_unless(request()->isMethod('POST'), 405);

        $sessionToken = session()->token();
        $requestToken = request()->input('_token', request()->header('X-CSRF-TOKEN'));
        if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
            abort(419, 'The session token is invalid. Refresh the page and try again.');
        }
    }

    private function managerRedirect(string $folder): mixed
    {
        $standalone = request()->query('returnTo') === 'standalone';

        return Frontcontroller::redirect(PluginManagerLocation::page($standalone, $folder));
    }
}
