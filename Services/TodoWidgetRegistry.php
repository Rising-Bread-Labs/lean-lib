<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Log;
use Leantime\Domain\Setting\Services\Setting as SettingService;
use Throwable;

/** Generic provider content that can move between To-do tabs and compatible regions. */
class TodoWidgetRegistry
{
    public const FILTER = 'plugins.leantimelib.gui.todo.widgets';
    public const INSTANCE_LAYOUT_KEY = 'leantimelib.todo.detail.contentWidgets';
    private const PROJECT_SUFFIX = '.leantimelib.todo.detail.contentWidgets';

    public function __construct(private SettingService $settings, private TodoTabRegistry $tabs) {}

    public function definitions(mixed $ticket = null, ?int $projectId = null): array
    {
        return $this->collectDefinitions($ticket, $this->tabs->getTabs($ticket, true, $projectId));
    }

    private function collectDefinitions(mixed $ticket, array $tabs, ?TodoProviderDiscovery $discovery = null): array
    {
        $defaultTab = array_column(array_filter($tabs, static fn (array $tab): bool => $tab['enabled']), 'id')[0] ?? 'ticketdetails';
        $tabs = array_column($tabs, 'id');
        $contributions = ($discovery ?? new TodoProviderDiscovery())->widgets($ticket)['entries'];
        $reserved = array_fill_keys(array_merge(TodoFieldRegistry::reservedWidgetIds(), $tabs), true);
        $widgets = [];
        foreach ($contributions as $index => $widget) {
            if (!is_array($widget)) continue;
            $id = $widget['id'] ?? null;
            $label = $widget['label'] ?? null;
            $region = $widget['region'] ?? 'content';
            $render = $widget['render'] ?? null;
            $template = $widget['template'] ?? null;
            $data = $widget['data'] ?? null;
            if (!$this->isWidgetId($id) || isset($reserved[$id])
                || !is_string($label) || trim($label) === ''
                || !is_string($region) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/', $region)
                || (!is_callable($render) && (!in_array($template, ['content', 'notice', 'link'], true) || !is_callable($data)))) {
                Log::error('Leantime Library skipped an invalid To-do widget contribution.', ['index' => $index]);
                continue;
            }
            $tab = is_string($widget['tab'] ?? null) && in_array($widget['tab'], $tabs, true) ? $widget['tab'] : $defaultTab;
            if (!in_array($region, $this->regionsForTab($tab), true)) {
                Log::error('Leantime Library skipped a To-do widget with an unsupported home region.', [
                    'widget_id' => $id,
                    'tab' => $tab,
                    'region' => $region,
                ]);
                continue;
            }
            $widgets[$id] = [
                'id' => $id,
                'label' => trim($label),
                'region' => $region,
                'tab' => $tab,
                'placement' => ($widget['placement'] ?? 'region') === 'any' ? 'any' : 'region',
                'render' => $render,
                'template' => $template,
                'data' => $data,
            ];
            $reserved[$id] = true;
        }
        return $widgets;
    }

    /** Native regions reflect the actual To-do tab: only Details has form/sidebar slots. */
    private function regionsForTab(string $tab): array
    {
        return $tab === 'ticketdetails' ? ['content', 'main', 'sidebar', 'auxiliary'] : ['content'];
    }

    public function layout(mixed $ticket = null, ?int $requestedProjectId = null): array
    {
        return $this->resolveLayout($ticket, $requestedProjectId, false);
    }

    /** Include dormant placements so restoring a tab also restores its content. */
    public function editorLayout(?int $projectId = null): array
    {
        return $this->resolveLayout(null, $projectId, true);
    }

    private function resolveLayout(mixed $ticket, ?int $requestedProjectId, bool $includeDisabled, ?TodoProviderDiscovery $discovery = null, bool $includeUnavailableWidgets = false): array
    {
        $projectId = $requestedProjectId ?? (int) (is_object($ticket) ? ($ticket->projectId ?? 0) : 0);
        $saved = $this->effectiveLayout($projectId);
        $tabs = $this->tabs->getTabs($ticket, true, $projectId, $discovery);
        $widgets = $this->collectDefinitions($ticket, $tabs, $discovery);
        $visibleTabs = array_column($this->tabs->visibleTabs($tabs), 'id');
        $tabs = array_column($tabs, 'id');
        $savedParked = is_array($saved['parked'] ?? null) ? $saved['parked'] : [];
        $dormantTargets = $includeDisabled ? $this->dormantParkedTargets($saved, $tabs, $widgets, $includeUnavailableWidgets) : [];
        $parked = array_values(array_unique(array_intersect(array_filter($savedParked, 'is_string'), [...array_keys($widgets), ...array_keys($dormantTargets)])));
        if ($includeUnavailableWidgets) $parked = $this->restoreUnavailableIds($parked, $savedParked, $widgets);
        $savedTargets = is_array($saved['parkedTargets'] ?? null) ? $saved['parkedTargets'] : [];
        $parkedTargets = [];
        $regions = [];
        foreach ($tabs as $tab) $regions[$tab] = array_fill_keys($this->regionsForTab($tab), []);
        $savedRegions = is_array($saved['regions'] ?? null) ? $saved['regions'] : [];
        $dormantPlacements = $includeDisabled ? $this->dormantPlacements($savedRegions, $tabs, $widgets) : [];
        $owners = [];
        foreach ($savedRegions as $tab => $tabRegions) {
            if (!is_array($tabRegions)) continue;
            foreach ($tabRegions as $ids) if (is_array($ids)) foreach ($ids as $id) if (is_string($id) && !isset($owners[$id])) $owners[$id] = $tab;
        }
        foreach ($tabs as $tab) {
            foreach ($regions[$tab] as $region => $_) {
                $ids = is_array($savedRegions[$tab][$region] ?? null) ? $savedRegions[$tab][$region] : [];
                $ids = array_values(array_unique(array_intersect(array_filter($ids, 'is_string'), array_keys($widgets))));
                $ids = array_values(array_filter($ids, fn ($id) => ($owners[$id] ?? $tab) === $tab
                    && (($widgets[$id]['placement'] ?? 'region') === 'any' || $widgets[$id]['region'] === $region)
                    && !in_array($id, $parked, true)));
                $regions[$tab][$region] = $ids;
            }
        }
        foreach ($widgets as $id => $widget) {
            if (in_array($id, $parked, true) || isset($dormantPlacements[$id])) continue;
            $tab = $owners[$id] ?? $widget['tab'];
            if (!in_array($tab, $tabs, true)) $tab = $widget['tab'];
            if ($widget['placement'] !== 'any' && !isset($regions[$tab][$widget['region']])) {
                $tab = in_array($widget['tab'], $tabs, true) ? $widget['tab'] : ($tabs[0] ?? 'ticketdetails');
            }
            $found = false;
            foreach ($regions[$tab] as $ids) if (in_array($id, $ids, true)) { $found = true; break; }
            if (!$found) {
                $region = isset($regions[$tab][$widget['region']]) ? $widget['region'] : 'content';
                $regions[$tab][$region][] = $id;
            }
        }
        // The editor renders only registered tab panels. Keep unavailable slots in its
        // canonical layout for persistence, without offering the live fallback as a move.
        foreach ($dormantPlacements as $id => ['tab' => $tab, 'region' => $region]) {
            if (!in_array($id, $parked, true)) $regions[$tab][$region][] = $id;
        }
        if ($includeUnavailableWidgets) $regions = $this->restoreUnavailableRegions($regions, $savedRegions, $tabs, $widgets, $parked);
        foreach ($parked as $id) {
            if (isset($dormantTargets[$id])) {
                $parkedTargets[$id] = $dormantTargets[$id];
                continue;
            }
            if (!isset($widgets[$id])) continue;
            $target = is_array($savedTargets[$id] ?? null) ? $savedTargets[$id] : [];
            $tab = is_string($target['tab'] ?? null) && in_array($target['tab'], $tabs, true) ? $target['tab'] : $widgets[$id]['tab'];
            if ($widgets[$id]['placement'] !== 'any' && !isset($regions[$tab][$widgets[$id]['region']])) {
                $tab = in_array($widgets[$id]['tab'], $tabs, true) ? $widgets[$id]['tab'] : ($tabs[0] ?? 'ticketdetails');
            }
            $region = is_string($target['region'] ?? null) && isset($regions[$tab][$target['region']])
                && ($widgets[$id]['placement'] === 'any' || $target['region'] === $widgets[$id]['region'])
                ? $target['region'] : (isset($regions[$tab][$widgets[$id]['region']]) ? $widgets[$id]['region'] : 'content');
            $parkedTargets[$id] = ['tab' => $tab, 'region' => $region];
        }
        if (! $includeDisabled) $regions = array_intersect_key($regions, array_flip($visibleTabs));
        return ['regions' => $regions, 'parked' => $parked, 'parkedTargets' => $parkedTargets, 'definitions' => $widgets];
    }

    public function saveLayout(array $regions, array $parked, ?int $projectId = null, array $requestedParkedTargets = [], ?TodoProviderDiscovery $discovery = null): bool
    {
        $discovery ??= new TodoProviderDiscovery();
        if (! $discovery->tabs()['complete'] || ! $discovery->widgets()['complete']) return false;
        $tabs = $this->tabs->getTabs(null, true, $projectId, $discovery);
        $value = $this->planLayout($regions, $parked, $projectId, $requestedParkedTargets, $tabs, $discovery);
        if ($value === null) {
            $this->reset($projectId);
            return true;
        }
        $key = $projectId > 0 ? self::projectLayoutKey($projectId) : self::INSTANCE_LAYOUT_KEY;
        return $this->settings->saveSetting($key, $value);
    }

    /** Returns null to inherit the instance layout or false if discovery failed. */
    public function planProjectLayout(int $projectId, array $regions, array $parked, array $requestedParkedTargets, array $tabs, TodoProviderDiscovery $discovery): string|false|null
    {
        if (! $discovery->tabs()['complete'] || ! $discovery->widgets()['complete']) return false;
        return $this->planLayout($regions, $parked, $projectId, $requestedParkedTargets, $tabs, $discovery);
    }

    public function planInstanceLayout(array $regions, array $parked, array $requestedParkedTargets, array $tabs, TodoProviderDiscovery $discovery): string|false
    {
        if (! $discovery->tabs()['complete'] || ! $discovery->widgets()['complete']) return false;
        return $this->planLayout($regions, $parked, null, $requestedParkedTargets, $tabs, $discovery);
    }

    private function planLayout(array $regions, array $parked, ?int $projectId, array $requestedParkedTargets, array $tabs, TodoProviderDiscovery $discovery): ?string
    {
        $widgets = $this->collectDefinitions(null, $tabs, $discovery);
        $tabs = array_column($tabs, 'id');
        $saved = $this->effectiveLayout($projectId);
        $dormantTargets = $this->dormantParkedTargets($saved, $tabs, $widgets, includeUnavailableWidgets: true);
        $parked = array_values(array_unique(array_intersect(array_filter($parked, 'is_string'), array_keys($widgets))));
        $savedParked = is_array($saved['parked'] ?? null) ? $saved['parked'] : [];
        $parked = $this->restoreUnavailableIds($parked, $savedParked, $widgets);
        $parkedTargets = [];
        foreach ($parked as $id) {
            $target = is_array($requestedParkedTargets[$id] ?? null) ? $requestedParkedTargets[$id] : [];
            if (isset($dormantTargets[$id]) && !$this->isRegisteredTarget($target, $tabs, $widgets[$id] ?? null)) {
                $parkedTargets[$id] = $dormantTargets[$id];
                continue;
            }
            if (!isset($widgets[$id])) continue;
            $tab = is_string($target['tab'] ?? null) && in_array($target['tab'], $tabs, true) ? $target['tab'] : $widgets[$id]['tab'];
            $supportedRegions = $this->regionsForTab($tab);
            if ($widgets[$id]['placement'] !== 'any' && !in_array($widgets[$id]['region'], $supportedRegions, true)) {
                $tab = in_array($widgets[$id]['tab'], $tabs, true) ? $widgets[$id]['tab'] : ($tabs[0] ?? 'ticketdetails');
                $supportedRegions = $this->regionsForTab($tab);
            }
            $region = is_string($target['region'] ?? null) && in_array($target['region'], $supportedRegions, true)
                && ($widgets[$id]['placement'] === 'any' || $target['region'] === $widgets[$id]['region'])
                ? $target['region'] : (in_array($widgets[$id]['region'], $supportedRegions, true) ? $widgets[$id]['region'] : 'content');
            $parkedTargets[$id] = ['tab' => $tab, 'region' => $region];
        }
        $normalized = [];
        $placed = [];
        foreach ($tabs as $tab) {
            foreach (($regions[$tab] ?? []) as $region => $ids) {
                if (!is_string($region) || !in_array($region, $this->regionsForTab($tab), true) || !is_array($ids)) continue;
                foreach (array_values(array_unique(array_intersect(array_filter($ids, 'is_string'), array_keys($widgets)))) as $id) {
                    if (isset($placed[$id]) || in_array($id, $parked, true)) continue;
                    $widget = $widgets[$id];
                    if ($widget['placement'] !== 'any' && $widget['region'] !== $region) continue;
                    $normalized[$tab][$region][] = $id;
                    $placed[$id] = true;
                }
            }
        }
        $savedRegions = is_array($saved['regions'] ?? null) ? $saved['regions'] : [];
        foreach ($this->dormantPlacements($savedRegions, $tabs, $widgets) as $id => ['tab' => $tab, 'region' => $region]) {
            if (isset($placed[$id]) || in_array($id, $parked, true)) continue;
            $normalized[$tab][$region][] = $id;
            $placed[$id] = true;
        }
        foreach ($widgets as $id => $widget) {
            if (isset($placed[$id]) || in_array($id, $parked, true)) continue;
            $tab = in_array($widget['tab'], $tabs, true) ? $widget['tab'] : ($tabs[0] ?? 'ticketdetails');
            $region = $widget['region'];
            $normalized[$tab][$region][] = $id;
        }
        $normalized = $this->restoreUnavailableRegions($normalized, $savedRegions, $tabs, $widgets, $parked);
        if ($projectId && $projectId > 0) {
            $compact = static function (array $regions): array {
                foreach ($regions as $tab => $tabRegions) {
                    foreach ($tabRegions as $region => $ids) if ($ids === []) unset($regions[$tab][$region]);
                    if (($regions[$tab] ?? []) === []) unset($regions[$tab]);
                    else ksort($regions[$tab]);
                }
                ksort($regions);
                return $regions;
            };
            $global = $this->resolveLayout(null, null, true, $discovery, includeUnavailableWidgets: true);
            if ($compact($normalized) === $compact($global['regions']) && $parked === $global['parked'] && $parkedTargets === $global['parkedTargets']) {
                return null;
            }
        }
        return json_encode(['regions' => $normalized, 'parked' => $parked, 'parkedTargets' => $parkedTargets], JSON_THROW_ON_ERROR);
    }

    private function effectiveLayout(?int $projectId): array
    {
        $project = $projectId > 0 ? $this->readLayout(self::projectLayoutKey($projectId)) : null;
        return $project ?? $this->readLayout(self::INSTANCE_LAYOUT_KEY) ?? [];
    }

    private function restoreUnavailableRegions(array $regions, array $savedRegions, array $tabs, array $widgets, array $parked): array
    {
        $used = array_fill_keys($parked, true);
        foreach ($regions as $tabRegions) {
            foreach ($tabRegions as $ids) foreach ($ids as $id) $used[$id] = true;
        }
        foreach ($tabs as $tab) {
            foreach ($this->regionsForTab($tab) as $region) {
                $savedIds = $savedRegions[$tab][$region] ?? null;
                if (!is_array($savedIds)) continue;
                $ids = $regions[$tab][$region] ?? [];
                $restored = $this->restoreUnavailableIds($ids, $savedIds, $widgets, $used);
                if ($restored !== $ids) {
                    $regions[$tab][$region] = $restored;
                    foreach ($restored as $id) $used[$id] = true;
                }
            }
        }
        return $regions;
    }

    private function restoreUnavailableIds(array $current, array $saved, array $widgets, array $used = []): array
    {
        $previous = null;
        $pending = [];
        foreach ($saved as $id) {
            if (!$this->isWidgetId($id)) continue;
            $position = array_search($id, $current, true);
            if ($position !== false) {
                // Insert before the next surviving neighbor without changing submitted order.
                if ($pending !== []) array_splice($current, $position, 0, $pending);
                $pending = [];
                $previous = $id;
            } elseif (!isset($widgets[$id]) && !isset($used[$id])) {
                $pending[] = $id;
                $used[$id] = true;
            }
        }
        if ($pending !== []) {
            $tail = $previous === null ? count($current) : array_search($previous, $current, true) + 1;
            array_splice($current, $tail, 0, $pending);
        }
        return $current;
    }

    private function dormantPlacements(array $regions, array $registeredTabs, array $widgets): array
    {
        $placements = [];
        foreach ($regions as $tab => $tabRegions) {
            if (!$this->isUnavailableTab($tab, $registeredTabs) || !is_array($tabRegions)) continue;
            foreach ($tabRegions as $region => $ids) {
                if (!is_array($ids)) continue;
                foreach ($ids as $id) {
                    if ($this->isWidgetId($id) && !isset($placements[$id]) && $this->supportsRegion($tab, $region, $widgets[$id] ?? null)) {
                        $placements[$id] = ['tab' => $tab, 'region' => $region];
                    }
                }
            }
        }
        return $placements;
    }

    private function dormantParkedTargets(array $saved, array $registeredTabs, array $widgets, bool $includeUnavailableWidgets = false): array
    {
        $targets = [];
        $savedParked = is_array($saved['parked'] ?? null) ? $saved['parked'] : [];
        $savedTargets = is_array($saved['parkedTargets'] ?? null) ? $saved['parkedTargets'] : [];
        foreach ($savedParked as $id) {
            if (!$this->isWidgetId($id) || !is_array($savedTargets[$id] ?? null)) continue;
            $tab = $savedTargets[$id]['tab'] ?? null;
            $region = $savedTargets[$id]['region'] ?? null;
            if ($this->isTabId($tab) && (!in_array($tab, $registeredTabs, true) || ($includeUnavailableWidgets && !isset($widgets[$id])))
                && $this->supportsRegion($tab, $region, $widgets[$id] ?? null)) {
                $targets[$id] = ['tab' => $tab, 'region' => $region];
            }
        }
        return $targets;
    }

    private function isWidgetId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,119}$/', $id) === 1;
    }

    private function isUnavailableTab(mixed $tab, array $registeredTabs): bool
    {
        return $this->isTabId($tab) && !in_array($tab, $registeredTabs, true);
    }

    private function isTabId(mixed $tab): bool
    {
        return is_string($tab) && preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,119}$/', $tab) === 1;
    }

    private function supportsRegion(string $tab, mixed $region, ?array $widget): bool
    {
        return in_array($region, $this->regionsForTab($tab), true)
            && ($widget === null || $widget['placement'] === 'any' || $widget['region'] === $region);
    }

    private function isRegisteredTarget(array $target, array $registeredTabs, ?array $widget): bool
    {
        $tab = $target['tab'] ?? null;
        return $widget !== null && is_string($tab) && in_array($tab, $registeredTabs, true)
            && $this->supportsRegion($tab, $target['region'] ?? null, $widget);
    }

    public function reset(?int $projectId = null): void
    {
        $key = $projectId > 0 ? self::projectLayoutKey($projectId) : self::INSTANCE_LAYOUT_KEY;
        $this->settings->deleteSetting($key);
    }

    public static function projectLayoutKey(int $projectId): string
    {
        return 'projectsettings.'.$projectId.self::PROJECT_SUFFIX;
    }

    public function hasProjectLayout(int $projectId): bool
    {
        return $projectId > 0 && $this->readLayout(self::projectLayoutKey($projectId)) !== null;
    }

    private function readLayout(string $key): ?array
    {
        $value = $this->settings->getSetting($key, null);
        $decoded = is_string($value) ? json_decode($value, true) : null;
        return is_array($decoded) ? $decoded : null;
    }

    public function renderWidgets(array $params): void
    {
        $ticket = $params['ticket'] ?? null;
        $layout = $this->layout($ticket);
        $ids = [];
        foreach ($layout['regions'] as $regions) foreach ($regions as $regionIds) foreach ($regionIds as $id) $ids[] = $id;
        $html = '';
        foreach (array_values(array_unique($ids)) as $id) {
            $widget = $layout['definitions'][$id] ?? null;
            if (!is_array($widget)) continue;
            try {
                $renderContext = $params + ['widgetId' => $id];
                if (is_callable($widget['render'] ?? null)) {
                    $content = ($widget['render'])($ticket, $renderContext);
                } else {
                    $data = ($widget['data'])($ticket, $renderContext);
                    $content = $this->renderGenericTemplate((string) $widget['template'], is_array($data) ? $data : []);
                }
                if (is_string($content)) $html .= '<div data-leantimelib-todo-widget="'.htmlspecialchars($id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'.$content.'</div>';
            } catch (Throwable $exception) {
                Log::error('Leantime Library To-do widget renderer failed.', [
                    'widget_id' => $id,
                    'ticket_id' => is_object($ticket) ? (int) ($ticket->id ?? 0) : null,
                    'exception_class' => $exception::class,
                    'exception_file' => basename($exception->getFile()),
                    'exception_line' => $exception->getLine(),
                ]);
            }
        }
        echo '<div hidden data-leantimelib-todo-widget-stash>'.$html.'</div>';
    }

    private function renderGenericTemplate(string $template, array $data): string
    {
        $escape = static fn (mixed $value): string => htmlspecialchars(is_string($value) ? $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $escape($data['title'] ?? '');
        $body = $escape($data['body'] ?? '');
        if ($template === 'notice') return '<div class="alert alert-info"><strong>'.$title.'</strong><p>'.$body.'</p></div>';
        if ($template === 'link') {
            $url = is_string($data['url'] ?? null) ? trim($data['url']) : '';
            $safe = filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
                ? $url
                : ((str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\')) ? $url : '');
            return '<div class="leantimelib-generic-widget"><strong>'.$title.'</strong>'.($safe !== '' ? ' <a href="'.$escape($safe).'">'.$escape($data['label'] ?? 'Open').'</a>' : '').'<p>'.$body.'</p></div>';
        }
        return '<div class="leantimelib-generic-widget"><strong>'.$title.'</strong><p>'.$body.'</p></div>';
    }
}
