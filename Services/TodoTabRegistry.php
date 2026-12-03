<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Log;
use Leantime\Domain\Setting\Services\Setting as SettingService;
use Throwable;

/** Central registry and layout controller for native and plugin To-do tabs. */
class TodoTabRegistry
{
    public const FILTER = 'leantime.plugins.leantimelib.todo.detail.tabs';

    private const ORDER_SETTING = 'leantimelib.todo.detail.tabOrder';
    private const DISABLED_SETTING = 'leantimelib.todo.detail.disabledTabs';
    private const WIDGET_SETTING = 'leantimelib.todo.detail.tabWidgets';
    private const PROJECT_LAYOUT_SUFFIX = '.leantimelib.todo.detail.tabLayout';

    public function __construct(private SettingService $settings) {}

    public function renderTabHeaders(array $params): void
    {
        if (! is_array($params)) return;
        $ticket = $params['ticket'] ?? null;

        foreach ($this->getTabs($ticket) as $tab) {
            if ($tab['builtin']) continue;
            $id = htmlspecialchars($tab['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $label = htmlspecialchars($tab['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $icon = htmlspecialchars($tab['icon'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            echo '<li data-leantimelib-tab="'.$id.'"><a href="#'.$id.'"><span class="'.$icon.'"></span> '.$label.'</a></li>';
        }

        // The native showTicketModal dispatches ticketTabs while building its
        // header list, before ticketTabsContent panels and before JS tab init.
        $projectId = is_object($ticket) ? (int) ($ticket->projectId ?? 0) : null;
        $tabWidgets = $this->getTabWidgets($projectId);
        $fields = app(TodoFieldRegistry::class)->getRenderedLayout($projectId, $tabWidgets);
        $contentWidgets = app(TodoWidgetRegistry::class)->layout($ticket);
        $layout = [
            'tabs' => array_column($this->getTabs($ticket), 'id'),
            'fields' => $fields,
            'sidebarSections' => app(TodoSidebarSectionRegistry::class)->definitions(),
            'tabWidgets' => $tabWidgets,
            'contentWidgets' => ['regions' => $contentWidgets['regions']],
        ];
        $layoutJson = json_encode($layout, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        echo '<li class="leantimelib-todo-layout-order" data-layout="'.htmlspecialchars($layoutJson, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" hidden aria-hidden="true"></li>';
    }

    public function renderTabPanels(array $params): void
    {
        if (! is_array($params)) return;
        $ticket = $params['ticket'] ?? null;

        foreach ($this->getTabs($ticket) as $tab) {
            if ($tab['builtin']) continue;
            $id = htmlspecialchars($tab['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            echo '<div id="'.$id.'" data-leantimelib-panel="'.$id.'">'.$this->renderContribution($tab, $ticket, $params).'</div>';
        }

    }

    public function renderContribution(array $tab, mixed $ticket, array $params = []): string
    {
        try {
            $content = ($tab['render'])($ticket, $params);
            return is_string($content) ? $content : '';
        } catch (Throwable $exception) {
            Log::error('Leantime Library To-do tab renderer failed.', [
                'tab' => $tab['id'] ?? null,
                'ticket_id' => is_object($ticket) ? (int) ($ticket->id ?? 0) : null,
                'exception_class' => $exception::class,
                'exception_code' => (int) $exception->getCode(),
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            return '<p>Unable to load this plugin tab.</p>';
        }
    }

    /** @return array<int, array{id:string,label:string,icon:string,order:int,render:callable,builtin:bool}> */
    public function getTabs(mixed $ticket = null, bool $includeDisabled = false, ?int $projectId = null, ?TodoProviderDiscovery $discovery = null): array
    {
        $collection = ($discovery ?? new TodoProviderDiscovery())->tabs($ticket);
        return $this->resolveTabs($collection['entries'], $ticket, $includeDisabled, $projectId);
    }

    /** Resolve the editor's tabs before the project layout is written. */
    public function getProspectiveProjectTabs(int $projectId, array $layout, TodoProviderDiscovery $discovery): array
    {
        return $this->resolveTabs($discovery->tabs()['entries'], null, true, $projectId, $layout);
    }

    private function resolveTabs(array $tabs, mixed $ticket, bool $includeDisabled, ?int $projectId, ?array $projectLayout = null, ?array $instanceLayout = null): array
    {
        $projectId ??= (int) (is_object($ticket) ? ($ticket->projectId ?? 0) : 0);

        $normalized = [];
        $seen = ['ticketdetails' => true, 'files' => true, 'timesheet' => true];
        foreach ($tabs as $index => $tab) {
            if (! is_array($tab)) {
                Log::error('Leantime Library skipped a malformed To-do tab contribution.', ['index' => $index]);
                continue;
            }
            $id = $tab['id'] ?? null;
            $label = $tab['label'] ?? null;
            $icon = $tab['icon'] ?? '';
            $render = $tab['render'] ?? null;
            if (! is_string($id) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,119}$/', $id)
                || isset($seen[$id]) || ! is_string($label) || trim($label) === ''
                || ! is_string($icon) || ! preg_match('/^[a-zA-Z0-9 _-]*$/', $icon)
                || ! is_callable($render)) {
                Log::error('Leantime Library skipped an invalid To-do tab contribution.', [
                    'tab_id' => is_string($id) ? substr($id, 0, 120) : null,
                    'index' => $index,
                ]);
                continue;
            }
            $seen[$id] = true;
            $normalized[] = [
                'id' => $id, 'label' => trim($label), 'icon' => trim($icon),
                'order' => is_int($tab['order'] ?? null) ? $tab['order'] : 100,
                'render' => $render, 'builtin' => false,
            ];
        }

        $normalized = array_merge([
            ['id' => 'ticketdetails', 'label' => __('tabs.ticketDetails'), 'icon' => 'fa fa-star', 'order' => 0, 'render' => static fn () => '', 'builtin' => true],
            ['id' => 'files', 'label' => __('tabs.files'), 'icon' => 'fa fa-file', 'order' => 10, 'render' => static fn () => '', 'builtin' => true],
            ['id' => 'timesheet', 'label' => __('tabs.time_tracking'), 'icon' => 'fa fa-clock', 'order' => 20, 'render' => static fn () => '', 'builtin' => true],
        ], $normalized);

        $projectLayout ??= $projectId > 0 ? $this->readProjectLayout($projectId) : [];
        $savedRanks = array_flip(is_array($projectLayout['order'] ?? null) ? $projectLayout['order'] : ($instanceLayout['order'] ?? $this->readSavedOrder()));
        usort($normalized, static function (array $left, array $right) use ($savedRanks): int {
            $leftHasSavedRank = isset($savedRanks[$left['id']]);
            $rightHasSavedRank = isset($savedRanks[$right['id']]);
            if ($leftHasSavedRank && $rightHasSavedRank) return $savedRanks[$left['id']] <=> $savedRanks[$right['id']];
            if ($leftHasSavedRank !== $rightHasSavedRank) return $leftHasSavedRank ? -1 : 1;
            return ($left['order'] <=> $right['order']) ?: strcmp($left['id'], $right['id']);
        });

        $disabled = $instanceLayout['disabled'] ?? $this->readDisabledIds();
        $projectVisible = is_array($projectLayout['visible'] ?? null) ? $projectLayout['visible'] : null;
        foreach ($normalized as &$tab) {
            $tab['defaultEnabled'] = ! in_array($tab['id'], $disabled, true);
            $tab['overridden'] = $projectVisible !== null && in_array($tab['id'], $projectVisible, true) !== $tab['defaultEnabled'];
            $tab['enabled'] = $projectVisible === null ? $tab['defaultEnabled'] : in_array($tab['id'], $projectVisible, true);
        }
        unset($tab);

        return $includeDisabled ? $normalized : $this->visibleTabs($normalized);
    }

    /** Runtime fallback when a saved selection has no registered tabs. */
    public function visibleTabs(array $tabs): array
    {
        $visible = array_values(array_filter($tabs, static fn (array $tab): bool => $tab['enabled']));
        if ($visible !== []) return $visible;

        foreach ($tabs as $tab) {
            if ($tab['id'] === 'ticketdetails') {
                $tab['enabled'] = true;
                return [$tab];
            }
        }
        return [];
    }

    public function saveOrder(array $requestedOrder, ?TodoProviderDiscovery $discovery = null): bool
    {
        $tabs = $this->tabsForSave($discovery);
        if ($tabs === null) return false;
        $availableIds = array_column($tabs, 'id');
        $order = $this->normalizeOrder($requestedOrder, $availableIds, $this->readSavedOrder());
        return $this->settings->saveSetting(self::ORDER_SETTING, json_encode($order, JSON_THROW_ON_ERROR));
    }

    public function canSaveEnabled(array $enabledIds, ?TodoProviderDiscovery $discovery = null): bool
    {
        $tabs = $this->tabsForSave($discovery);
        return $tabs !== null && $this->enabledSelection($enabledIds, array_column($tabs, 'id')) !== null;
    }

    public function saveEnabled(array $enabledIds, ?TodoProviderDiscovery $discovery = null): bool
    {
        $tabs = $this->tabsForSave($discovery);
        if ($tabs === null) return false;
        $availableIds = array_column($tabs, 'id');
        $enabled = $this->enabledSelection($enabledIds, $availableIds);
        if ($enabled === null) return false;
        if ($enabled === []) return true;
        return $this->settings->saveSetting(self::DISABLED_SETTING, json_encode($this->disabledSelection($availableIds, $enabled), JSON_THROW_ON_ERROR));
    }

    /** @return array{changes:array<string,string>,tabs:array}|false */
    public function planInstanceLayout(array $requestedOrder, array $requestedEnabled, TodoProviderDiscovery $discovery): array|false
    {
        $current = $this->tabsForSave($discovery);
        if ($current === null) return false;
        $available = array_column($current, 'id');
        $order = $this->normalizeOrder($requestedOrder, $available, $this->readSavedOrder());
        $available = array_values(array_intersect($order, $available));
        $enabled = $this->enabledSelection($requestedEnabled, $available, $order);
        if ($enabled === null) return false;
        $changes = [self::ORDER_SETTING => json_encode($order, JSON_THROW_ON_ERROR)];
        $layout = ['order' => $order];
        if ($enabled !== []) {
            $layout['disabled'] = $this->disabledSelection($available, $enabled);
            $changes[self::DISABLED_SETTING] = json_encode($layout['disabled'], JSON_THROW_ON_ERROR);
        }
        return [
            'changes' => $changes,
            'tabs' => $this->resolveTabs($discovery->tabs()['entries'], null, true, null, null, $layout),
        ];
    }

    private function disabledSelection(array $available, array $enabled): array
    {
        return array_values(array_unique(array_merge(
            array_diff($this->readDisabledIds(), $available),
            array_diff($available, $enabled),
        )));
    }

    private function enabledSelection(array $requested, array $available, ?array $order = null): ?array
    {
        $enabled = array_values(array_intersect($available, array_filter($requested, 'is_string')));
        if ($enabled !== []) return $enabled;
        $disabled = $this->readDisabledIds();
        $savedVisible = array_diff($order ?? $this->readSavedOrder(), $disabled);
        return $requested === [] && $this->isUnavailableSelection($savedVisible, $available)
            && array_diff($available, $disabled) === [] ? [] : null;
    }

    private function isUnavailableSelection(array $visible, array $available): bool
    {
        return $visible !== [] && array_intersect($visible, $available) === [];
    }

    public function setProjectLayout(int $projectId, array $requestedOrder, array $visibleIds): bool
    {
        return $this->saveProjectLayout($projectId, $requestedOrder, $visibleIds) === true;
    }

    /** Returns null for invalid input and false when discovery or storage fails. */
    public function saveProjectLayout(int $projectId, array $requestedOrder, array $visibleIds, ?TodoProviderDiscovery $discovery = null): ?bool
    {
        $layout = $this->planProjectLayout($projectId, $requestedOrder, $visibleIds, $discovery);
        if (! is_array($layout)) return $layout;

        $key = self::projectLayoutKeys($projectId)['layout'];
        if ($layout === []) {
            $this->settings->deleteSetting($key);
            return true;
        }
        return $this->settings->saveSetting($key, json_encode($layout, JSON_THROW_ON_ERROR));
    }

    /** Returns an empty array to inherit, null for invalid input, or false if discovery failed. */
    public function planProjectLayout(int $projectId, array $requestedOrder, array $visibleIds, ?TodoProviderDiscovery $discovery = null): array|false|null
    {
        if ($projectId < 1) return null;
        $tabs = $this->tabsForSave($discovery);
        if ($tabs === null) return false;
        $available = array_column($tabs, 'id');
        $instanceOrder = $this->readSavedOrder();
        $defaults = $this->normalizeOrder($available, $available, $instanceOrder);
        $defaultVisible = array_values(array_diff($defaults, $this->readDisabledIds()));
        $saved = $this->readProjectLayout($projectId);
        $savedOrder = is_array($saved['order'] ?? null) ? $saved['order'] : $instanceOrder;
        $savedVisible = is_array($saved['visible'] ?? null) ? $saved['visible'] : $defaultVisible;
        $visible = array_values(array_intersect($available, array_filter($visibleIds, 'is_string')));
        if ($visible === [] && ($visibleIds !== [] || ! $this->isUnavailableSelection($savedVisible, $available))) return null;

        $order = $this->normalizeOrder($requestedOrder, $available, $savedOrder);
        $layout = [];
        if ($order !== $defaults) $layout['order'] = $order;
        if ($visible === []) {
            if (is_array($saved['visible'] ?? null)) $layout['visible'] = $savedVisible;
        } else {
            $visible = array_merge($visible, array_diff($savedVisible, $available));
            if (array_diff($visible, $defaultVisible) !== [] || array_diff($defaultVisible, $visible) !== []) $layout['visible'] = $visible;
        }
        return $layout;
    }

    public function resetProjectLayout(int $projectId): void
    {
        if ($projectId > 0) {
            foreach (self::projectLayoutKeys($projectId) as $key) $this->settings->deleteSetting($key);
        }
    }

    /** @return array{layout: string, widgets: string} */
    public static function projectLayoutKeys(int $projectId): array
    {
        return [
            'layout' => 'projectsettings.'.$projectId.self::PROJECT_LAYOUT_SUFFIX,
            'widgets' => 'projectsettings.'.$projectId.'.leantimelib.todo.detail.tabWidgets',
        ];
    }

    public function hasProjectLayout(int $projectId): bool
    {
        if ($projectId < 1) return false;
        $value = $this->settings->getSetting(self::projectLayoutKeys($projectId)['layout'], null);
        return is_string($value) && $value !== '' && is_array(json_decode($value, true));
    }

    public function resetLayout(): void
    {
        foreach (self::instanceLayoutKeys() as $key) $this->settings->deleteSetting($key);
        app(TodoWidgetRegistry::class)->reset();
    }

    public static function instanceLayoutKeys(): array
    {
        return ['order' => self::ORDER_SETTING, 'disabled' => self::DISABLED_SETTING, 'widgets' => self::WIDGET_SETTING];
    }

    public function getTabWidgets(?int $projectId = null): array
    {
        if ($projectId !== null && $projectId > 0) {
            $project = $this->settings->getSetting(self::projectLayoutKeys($projectId)['widgets'], null);
            if (is_string($project)) {
                $decoded = json_decode($project, true);
                if (is_array($decoded)) return $decoded;
            }
        }
        $value = $this->settings->getSetting(self::WIDGET_SETTING, '{}');
        if (!is_string($value)) return [];
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function saveTabWidgets(array $widgets, ?int $projectId = null, ?TodoProviderDiscovery $discovery = null): bool
    {
        $discovery ??= new TodoProviderDiscovery();
        $tabs = $this->tabsForSave($discovery);
        if ($tabs === null || ! $discovery->sections(null, ['projectId' => 0])['complete']) return false;
        $fields = app(TodoFieldRegistry::class)->fields(null, $discovery);
        $key = $projectId && $projectId > 0 ? self::projectLayoutKeys($projectId)['widgets'] : self::WIDGET_SETTING;
        return $this->settings->saveSetting($key, $this->normalizeTabWidgets($widgets, $tabs, $fields, $projectId));
    }

    public function planTabWidgets(array $widgets, array $tabs, array $fields): string
    {
        return $this->normalizeTabWidgets($widgets, $tabs, $fields, null);
    }

    private function normalizeTabWidgets(array $widgets, array $tabs, array $fields, ?int $projectId): string
    {
        $tabs = array_column($tabs, 'id');
        $normalized = [];
        $activeTab = is_string($widgets['activeTab'] ?? null) ? $widgets['activeTab'] : null;
        unset($widgets['activeTab']);
        $placed = [];
        foreach ($widgets as $tabId => $ids) {
            if (!is_string($tabId) || !in_array($tabId, $tabs, true) || !is_array($ids)) continue;
            foreach ($ids as $id) {
                if (!is_string($id) || !isset($fields[$id]) || ($fields[$id]['kind'] ?? '') === 'sectionHeader') continue;
                if (($fields[$id]['zone'] ?? '') === 'auxiliary' && $tabId !== 'ticketdetails') continue;
                if (isset($placed[$id])) continue;
                if (!isset($normalized[$tabId])) $normalized[$tabId] = [];
                $normalized[$tabId][] = $id;
                $placed[$id] = true;
            }
        }
        $savedDetails = $this->getTabWidgets($projectId)['ticketdetails'] ?? null;
        if (in_array('ticketdetails', $tabs, true) && is_array($savedDetails)) {
            $details = TodoLayoutOrder::restoreUnavailable($normalized['ticketdetails'] ?? [], $savedDetails, $fields, TodoSectionRegistry::isProviderSectionId(...));
            if ($details !== []) $normalized['ticketdetails'] = $details;
        }
        if ($activeTab !== null && in_array($activeTab, $tabs, true)) $normalized['activeTab'] = $activeTab;
        return json_encode($normalized, JSON_THROW_ON_ERROR);
    }

    private function tabsForSave(?TodoProviderDiscovery $discovery): ?array
    {
        $collection = ($discovery ?? new TodoProviderDiscovery())->tabs();
        return $collection['complete'] ? $this->resolveTabs($collection['entries'], null, true, null) : null;
    }

    private function readProjectLayout(int $projectId): array
    {
        $value = $this->settings->getSetting(self::projectLayoutKeys($projectId)['layout'], '{}');
        if (! is_string($value)) return [];
        $layout = json_decode($value, true);
        return is_array($layout) ? $layout : [];
    }

    private function normalizeOrder(array $requested, array $available, array $saved): array
    {
        $order = [];
        foreach ($requested as $id) if (is_string($id) && in_array($id, $available, true) && ! in_array($id, $order, true)) $order[] = $id;
        foreach ($available as $id) if (! in_array($id, $order, true)) $order[] = $id;
        foreach (array_values($saved) as $index => $id) {
            if (is_string($id) && ! in_array($id, $order, true)) array_splice($order, $index, 0, [$id]);
        }
        return $order;
    }

    private function readSavedOrder(): array
    {
        $value = $this->settings->getSetting(self::ORDER_SETTING, '[]');
        if (! is_string($value)) return [];
        $order = json_decode($value, true);
        return is_array($order) ? array_values(array_filter($order, 'is_string')) : [];
    }

    private function readDisabledIds(): array
    {
        $value = $this->settings->getSetting(self::DISABLED_SETTING, '[]');
        if (! is_string($value)) return [];
        $ids = json_decode($value, true);
        return is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }
}
