<?php

namespace Leantime\Plugins\LeanLib\Services;

use Leantime\Domain\Setting\Services\Setting as SettingService;

/** Layout registry for Leantime's native To-do form controls. */
class TodoFieldRegistry
{
    public const INSTANCE_LAYOUT_KEY = 'leantimelib.todo.detail.fieldLayout';
    private const PROJECT_SUFFIX = '.leantimelib.todo.detail.fieldLayout';
    private const ZONES = ['main', 'sidebar', 'auxiliary', 'hidden'];
    private const FIELDS = [
        'headline' => ['label' => 'Title', 'zone' => 'main', 'selector' => '[name="headline"]'],
        'status' => ['label' => 'Status', 'zone' => 'main', 'selector' => '#status-select'],
        'priority' => ['label' => 'Priority', 'zone' => 'main', 'selector' => '#priority'],
        'effort' => ['label' => 'Effort', 'zone' => 'main', 'selector' => '#storypoints'],
        'editor' => ['label' => 'Assignee', 'zone' => 'main', 'selector' => '#editorId'],
        'collaborators' => ['label' => 'Collaborators', 'zone' => 'main', 'selector' => '#collaborators'],
        'dueDate' => ['label' => 'Due date', 'zone' => 'main', 'selector' => '[name="dateToFinish"]'],
        'tags' => ['label' => 'Tags', 'zone' => 'main', 'selector' => '#tags'],
        'description' => ['label' => 'Description', 'zone' => 'main', 'selector' => '#descriptionEditor'],
        'subtasks' => ['label' => 'Subtasks', 'zone' => 'auxiliary', 'selector' => '@subtasks'],
        'discussion' => ['label' => 'Discussion', 'zone' => 'auxiliary', 'selector' => '@discussion'],
        'type' => ['label' => 'To-do type', 'zone' => 'sidebar', 'selector' => '#type'],
        'project' => ['label' => 'Project', 'zone' => 'sidebar', 'selector' => '[name="projectId"]'],
        'milestone' => ['label' => 'Milestone', 'zone' => 'sidebar', 'selector' => '[name="milestoneid"]'],
        'sprint' => ['label' => 'Sprint', 'zone' => 'sidebar', 'selector' => '#sprint-select'],
        'related' => ['label' => 'Related To-do', 'zone' => 'sidebar', 'selector' => '[name="dependingTicketId"]'],
        'workStart' => ['label' => 'Schedule start', 'zone' => 'sidebar', 'selector' => '[name="editFrom"]'],
        'workEnd' => ['label' => 'Schedule end', 'zone' => 'sidebar', 'selector' => '[name="editTo"]'],
        'plannedHours' => ['label' => 'Planned and remaining hours', 'zone' => 'sidebar', 'selector' => '[name="planHours"]'],
    ];

    /** Stable IDs occupied by native detail controls and their section headers. */
    public static function reservedWidgetIds(): array
    {
        return array_merge(array_keys(self::FIELDS), ['organization', 'schedule']);
    }

    public function __construct(private SettingService $settings, private TodoSidebarSectionRegistry $sidebarSections) {}

    public function fields(?int $projectId = null, ?TodoProviderDiscovery $discovery = null): array
    {
        return $this->fieldsWithSidebar($projectId, $discovery, null);
    }

    private function fieldsWithSidebar(?int $projectId, ?TodoProviderDiscovery $discovery, ?array $sidebarDefinitions): array
    {
        $fields = self::FIELDS;
        foreach (app(TodoSectionRegistry::class)->getSections(null, ['projectId' => $projectId ?? 0], true, $discovery) as $section) {
            $fields[$section['id']] = [
                'label' => $section['label'], 'icon' => $section['icon'], 'zone' => 'sidebar',
                'kind' => 'sections', 'enabled' => $section['enabled'], 'defaultEnabled' => $section['defaultEnabled'],
            ];
        }
        foreach ($sidebarDefinitions ?? $this->sidebarSections->definitions() as $section) {
            $fields[$section['id']] = [
                'label' => $section['label'], 'icon' => $section['icon'], 'zone' => 'sidebar',
                'kind' => 'sectionHeader', 'children' => $section['defaultChildren'] ?? [],
                'enabled' => true, 'defaultEnabled' => true,
            ];
        }
        return $fields;
    }

    public function getLayout(?int $projectId = null): array
    {
        $saved = $projectId > 0 ? $this->readLayout(self::projectLayoutKey($projectId)) : null;
        $saved ??= $this->readLayout(self::INSTANCE_LAYOUT_KEY) ?? [];
        $available = $this->fields($projectId);

        return $this->layoutForFields($saved, $available);
    }

    private function layoutForFields(array $saved, array $available): array
    {
        $zones = self::ZONES;
        $layout = array_fill_keys($zones, []);
        foreach ($zones as $zone) {
            $ids = is_array($saved[$zone] ?? null) ? $saved[$zone] : [];
            foreach ($ids as $id) {
                if (! is_string($id) || ! isset($available[$id])) continue;
                // Older Library versions stored Subtasks and Discussion in main. Keep existing
                // layouts, but route those fixed below-footer components to their real region.
                $targetZone = $zone === 'main' && ($available[$id]['zone'] ?? null) === 'auxiliary'
                    ? 'auxiliary'
                    : $zone;
                $alreadyPlaced = false;
                foreach ($zones as $existingZone) {
                    if (in_array($id, $layout[$existingZone], true)) {
                        $alreadyPlaced = true;
                        break;
                    }
                }
                if (! $alreadyPlaced) $layout[$targetZone][] = $id;
            }
        }
        $layout['groups'] = [];
        $groupMembership = [];
        $hasSavedGroups = is_array($saved['groups'] ?? null);
        if ($hasSavedGroups) {
            foreach ($saved['groups'] as $sectionId => $childIds) {
                if (! is_string($sectionId) || ! isset($available[$sectionId]) || ($available[$sectionId]['kind'] ?? '') !== 'sectionHeader' || ! is_array($childIds)) continue;
                foreach ($childIds as $childId) {
                    if (! is_string($childId) || ! isset($available[$childId]) || ($available[$childId]['zone'] ?? '') !== 'sidebar'
                        || ($available[$childId]['kind'] ?? '') === 'sectionHeader'
                        || (! in_array($childId, $layout['sidebar'], true) && ! in_array($childId, $layout['hidden'], true))
                        || isset($groupMembership[$childId])) continue;
                    $layout['groups'][$sectionId][] = $childId;
                    $groupMembership[$childId] = $sectionId;
                }
            }
        }
        $defaultOrder = ['organization', 'type', 'project', 'milestone', 'sprint', 'related', 'schedule', 'workStart', 'workEnd', 'plannedHours'];
        foreach (array_keys($available) as $id) if (! in_array($id, $defaultOrder, true)) $defaultOrder[] = $id;
        foreach ($defaultOrder as $id) {
            if (! isset($available[$id])) continue;
            $field = $available[$id];
            if (! in_array($id, $layout['main'], true) && ! in_array($id, $layout['sidebar'], true)
                && ! in_array($id, $layout['auxiliary'], true) && ! in_array($id, $layout['hidden'], true)) {
                $defaultZone = in_array($field['kind'] ?? '', ['sections', 'sectionHeader'], true) && ! ($field['enabled'] ?? true) ? 'hidden' : $field['zone'];
                $layout[$defaultZone][] = $id;
            }
        }
        if (! $hasSavedGroups) {
            foreach ($this->sidebarSections->definitions() as $section) {
                $defaultChildren = $section['defaultChildren'] ?? [];
                $sequence = array_merge($layout['sidebar'], $layout['hidden']);
                foreach ($sequence as $childId) {
                    if (in_array($childId, $defaultChildren, true) && isset($available[$childId]) && ! isset($groupMembership[$childId])) {
                        $layout['groups'][$section['id']][] = $childId;
                        $groupMembership[$childId] = $section['id'];
                    }
                }
            }
        }
        return $layout;
    }

    public function hasProjectOverride(int $projectId): bool
    {
        return $projectId > 0 && $this->readLayout(self::projectLayoutKey($projectId)) !== null;
    }

    private function readLayout(string $key): ?array
    {
        $value = $this->settings->getSetting($key, null);
        $decoded = is_string($value) ? json_decode($value, true) : null;
        return is_array($decoded) ? $decoded : null;
    }

    public function getRenderedLayout(?int $projectId, array $tabWidgets): array
    {
        $layout = $this->getLayout($projectId);
        // Explicit project fields already define their placement and order.
        if ($projectId !== null && $this->hasProjectOverride($projectId)) return $layout;

        return $this->withLegacyWidgetOrder($layout, $tabWidgets);
    }

    private function withLegacyWidgetOrder(array $layout, array $tabWidgets): array
    {
        $legacyOrder = $tabWidgets['ticketdetails'] ?? null;
        if (!is_array($legacyOrder)) return $layout;

        $ranks = array_flip(array_filter($legacyOrder, 'is_string'));
        foreach (['main', 'sidebar', 'auxiliary'] as $zone) {
            usort($layout[$zone], static fn ($left, $right) => ($ranks[$left] ?? PHP_INT_MAX) <=> ($ranks[$right] ?? PHP_INT_MAX));
        }

        return $layout;
    }

    private function comparableLayout(array $layout): array
    {
        // The editor flattens sidebar groups on save. Their children have a separate order.
        $grouped = array_merge(...array_values($layout['groups']));
        $layout['sidebar'] = array_values(array_diff($layout['sidebar'], $grouped));
        ksort($layout['groups']);

        return $layout;
    }

    public function saveLayout(array $layout, ?int $projectId = null, ?TodoProviderDiscovery $discovery = null): bool
    {
        $discovery ??= new TodoProviderDiscovery();
        if ($projectId > 0) {
            $value = $this->planProjectLayout($projectId, $layout, $discovery);
            if ($value === false) return false;
            $key = self::projectLayoutKey($projectId);
            if ($value === null) {
                $this->settings->deleteSetting($key);
                return true;
            }
            return $this->settings->saveSetting($key, $value);
        }

        if (! $discovery->sections(null, ['projectId' => $projectId ?? 0])['complete']) return false;
        $available = $this->fields($projectId, $discovery);
        $normalized = $this->retainUnavailableLayout($this->normalizeLayout($layout, $available), $this->readLayout(self::INSTANCE_LAYOUT_KEY) ?? [], $available);
        if (! $projectId) {
            if (! app(TodoSectionRegistry::class)->saveEnabled($this->enabledSectionIds($available, $normalized), $discovery)) return false;
        }
        return $this->settings->saveSetting(self::INSTANCE_LAYOUT_KEY, json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    /** @return array{changes:array<string,string>,fields:array}|false */
    public function planInstanceLayout(array $layout, TodoProviderDiscovery $discovery, ?array $sidebarDefinitions): array|false
    {
        if (! $discovery->sections(null, ['projectId' => 0])['complete']) return false;
        $fields = $this->fieldsWithSidebar(null, $discovery, $sidebarDefinitions);
        $normalized = $this->retainUnavailableLayout($this->normalizeLayout($layout, $fields), $this->readLayout(self::INSTANCE_LAYOUT_KEY) ?? [], $fields);
        $disabledSections = app(TodoSectionRegistry::class)->planEnabled($this->enabledSectionIds($fields, $normalized), $discovery);
        if ($disabledSections === false) return false;
        return [
            'changes' => [
                TodoSectionRegistry::instanceLayoutKeys()['disabled'] => $disabledSections,
                self::INSTANCE_LAYOUT_KEY => json_encode($normalized, JSON_THROW_ON_ERROR),
            ],
            'fields' => $fields,
        ];
    }

    private function enabledSectionIds(array $available, array $layout): array
    {
        $sectionIds = array_keys(array_filter($available, static fn (array $field): bool => ($field['kind'] ?? '') === 'sections'));
        return array_values(array_intersect($sectionIds, array_merge($layout['main'], $layout['sidebar'])));
    }

    /** Returns null to inherit the instance layout or false if discovery failed. */
    public function planProjectLayout(int $projectId, array $layout, TodoProviderDiscovery $discovery): string|false|null
    {
        if (! $discovery->sections(null, ['projectId' => $projectId])['complete']) return false;
        $available = $this->fields($projectId, $discovery);
        $instance = $this->readLayout(self::INSTANCE_LAYOUT_KEY) ?? [];
        $saved = $this->readLayout(self::projectLayoutKey($projectId)) ?? $instance;
        $normalized = $this->retainUnavailableLayout($this->normalizeLayout($layout, $available), $saved, $available);
        $inheritedWidgets = app(TodoTabRegistry::class)->getTabWidgets($projectId);
        $inherited = $this->withLegacyWidgetOrder($this->layoutForFields($instance, $available), $inheritedWidgets);
        $defaultLayout = $this->retainUnavailableLayout($inherited, $instance, $available);

        return $this->comparableLayout($normalized) === $this->comparableLayout($defaultLayout)
            ? null : json_encode($normalized, JSON_THROW_ON_ERROR);
    }

    private function retainUnavailableLayout(array $layout, array $saved, array $available): array
    {
        $placed = array_fill_keys([...$layout['main'], ...$layout['sidebar'], ...$layout['auxiliary'], ...$layout['hidden']], true);
        foreach (self::ZONES as $zone) {
            if (!is_array($saved[$zone] ?? null)) continue;
            $layout[$zone] = TodoLayoutOrder::restoreUnavailable($layout[$zone], $saved[$zone], $available, TodoSectionRegistry::isProviderSectionId(...), $placed);
            foreach ($layout[$zone] as $id) $placed[$id] = true;
        }

        $groups = is_array($saved['groups'] ?? null) ? $saved['groups'] : [];
        $grouped = array_fill_keys(array_merge(...array_values($layout['groups'])), true);
        $sidebar = [...$layout['sidebar'], ...$layout['hidden']];
        foreach ($groups as $group => $savedChildren) {
            // Removed sidebar headers are user edits, not unavailable provider sections.
            if (($available[$group]['kind'] ?? '') !== 'sectionHeader' || !is_array($savedChildren)) continue;
            $savedChildren = array_values(array_intersect(array_filter($savedChildren, 'is_string'), $sidebar));
            $children = TodoLayoutOrder::restoreUnavailable($layout['groups'][$group] ?? [], $savedChildren, $available, TodoSectionRegistry::isProviderSectionId(...), $grouped);
            if ($children !== []) $layout['groups'][$group] = $children;
            foreach ($children as $child) $grouped[$child] = true;
        }
        return $layout;
    }

    private function normalizeLayout(array $layout, array $available): array
    {
        $zones = self::ZONES;
        $normalized = array_fill_keys($zones, []);
        foreach ($zones as $zone) {
            foreach ($layout[$zone] ?? [] as $id) {
                if (! is_string($id) || ! isset($available[$id])) continue;
                $targetZone = $zone === 'main' && ($available[$id]['zone'] ?? null) === 'auxiliary'
                    ? 'auxiliary'
                    : $zone;
                $alreadyPlaced = false;
                foreach ($zones as $existingZone) {
                    if (in_array($id, $normalized[$existingZone], true)) {
                        $alreadyPlaced = true;
                        break;
                    }
                }
                if (! $alreadyPlaced) $normalized[$targetZone][] = $id;
            }
        }
        $normalized['groups'] = [];
        $grouped = [];
        foreach ($layout['groups'] ?? [] as $sectionId => $childIds) {
            if (! is_string($sectionId) || ! isset($available[$sectionId]) || ($available[$sectionId]['kind'] ?? '') !== 'sectionHeader' || ! is_array($childIds)) continue;
            foreach ($childIds as $id) {
                if (! is_string($id) || ! isset($available[$id]) || ($available[$id]['zone'] ?? '') !== 'sidebar'
                    || ($available[$id]['kind'] ?? '') === 'sectionHeader'
                    || (! in_array($id, $normalized['sidebar'], true) && ! in_array($id, $normalized['hidden'], true))
                    || isset($grouped[$id])) continue;
                $normalized['groups'][$sectionId][] = $id;
                $grouped[$id] = true;
            }
        }
        foreach ($available as $id => $field) {
            $placed = false;
            foreach ($zones as $zone) {
                if (in_array($id, $normalized[$zone], true)) {
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                $defaultZone = in_array($field['kind'] ?? '', ['sections', 'sectionHeader'], true) && ! ($field['enabled'] ?? true) ? 'hidden' : $field['zone'];
                $normalized[$defaultZone][] = $id;
            }
        }
        return $normalized;
    }

    public function resetProjectLayout(int $projectId): void
    {
        if ($projectId > 0) $this->settings->deleteSetting(self::projectLayoutKey($projectId));
    }

    public static function projectLayoutKey(int $projectId): string
    {
        return 'projectsettings.'.$projectId.self::PROJECT_SUFFIX;
    }

    public function resetLayout(): void
    {
        $this->settings->deleteSetting(self::INSTANCE_LAYOUT_KEY);
        app(TodoSectionRegistry::class)->resetLayout();
    }
}
