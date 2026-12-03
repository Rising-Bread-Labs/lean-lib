<?php

namespace Leantime\Plugins\LeanLib\Services;

/** Keeps the same provider contributions for validation and writes in a layout save. */
final class TodoProviderDiscovery
{
    private array $collections = [];

    public function tabs(mixed $ticket = null): array
    {
        return $this->collect(substr(TodoTabRegistry::FILTER, strlen('leantime.')), ['ticket' => $ticket]);
    }

    public function sections(mixed $ticket = null, array $params = []): array
    {
        return $this->collect(substr(TodoSectionRegistry::FILTER, strlen('leantime.')), ['ticket' => $ticket] + $params);
    }

    public function widgets(mixed $ticket = null): array
    {
        return $this->collect(TodoWidgetRegistry::FILTER, ['ticket' => $ticket]);
    }

    public function canSaveLayout(?int $projectId = null, bool $includesWidgets = true): bool
    {
        return $this->tabs()['complete']
            && $this->sections(null, ['projectId' => $projectId ?? 0])['complete']
            && ($projectId !== null || $this->sections()['complete'])
            && (! $includesWidgets || $this->widgets()['complete']);
    }

    /** @return array{entries: array, complete: bool} */
    private function collect(string $filter, array $context): array
    {
        foreach ($this->collections[$filter] ?? [] as [$arguments, $result]) {
            if ($arguments === $context) return $result;
        }
        $result = ProviderContributionCollector::collectWithStatus($filter, $context);
        $this->collections[$filter][] = [$context, $result];
        return $result;
    }
}
