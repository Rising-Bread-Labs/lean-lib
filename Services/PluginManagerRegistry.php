<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Log;
use Leantime\Core\Controller\Frontcontroller;
use Leantime\Core\Events\EventDispatcher;
use Throwable;

/** Optional enabled-plugin detail fragments for the Library manager. */
class PluginManagerRegistry
{
    public const API_VERSION = 1;
    /** Leantime's public hook name is leantime.plugins.leantimelib.pluginManager.settings. */
    public const FILTER = 'plugins.leantimelib.pluginManager.settings';
    public const HOOK = 'leantime.'.self::FILTER;

    public function renderSettings(string $pluginId): ?string
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $pluginId)) return null;

        $context = ['pluginId' => $pluginId, 'scope' => 'plugin-manager'];
        try {
            $contributions = $this->collectContributions($context);
        } catch (Throwable $exception) {
            Log::error('Leantime Library failed to collect plugin manager contributions.', [
                'plugin_id' => $pluginId,
                'exception_class' => $exception::class,
            ]);
            return null;
        }

        $selected = null;
        foreach ($contributions as $index => $contribution) {
            if (!is_array($contribution)) {
                Log::error('Leantime Library skipped a malformed plugin manager contribution.', ['index' => $index]);
                continue;
            }
            $candidateId = $contribution['pluginId'] ?? null;
            $render = $contribution['render'] ?? null;
            if (($contribution['apiVersion'] ?? null) !== self::API_VERSION
                || !is_string($candidateId) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $candidateId)
                || !is_callable($render)) {
                Log::error('Leantime Library skipped an invalid plugin manager contribution.', [
                    'plugin_id' => is_string($candidateId) ? substr($candidateId, 0, 100) : null,
                    'index' => $index,
                ]);
                continue;
            }
            if ($candidateId !== $pluginId) continue;
            if ($selected !== null) {
                Log::error('Leantime Library skipped a duplicate plugin manager contribution.', ['plugin_id' => $pluginId]);
                continue;
            }
            $selected = $render;
        }

        if ($selected === null) return null;

        try {
            $content = $selected($context);
            if (!is_string($content)) throw new \UnexpectedValueException('Plugin manager renderers must return a string.');
            return trim($content) !== '' ? $content : null;
        } catch (Throwable $exception) {
            Log::error('Leantime Library plugin manager content failed to render.', [
                'plugin_id' => $pluginId,
                'exception_class' => $exception::class,
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            return null;
        }
    }

    /** @param array{pluginId: string, scope: string} $context */
    private function collectContributions(array $context): array
    {
        if (!method_exists(EventDispatcher::class, 'getFilterRegistry')) {
            $entries = EventDispatcher::dispatch_filter(self::FILTER, [], $context, 'leantime');
            if (is_array($entries)) return $entries;

            Log::error('Leantime Library received an invalid plugin manager contribution list.');
            return [];
        }

        // The host's legacy filter dispatcher stops the chain on TypeError and
        // lets other exceptions escape. Keep its matching, order and arguments,
        // but only advance this optional hook after a successful array return.
        $listeners = EventDispatcher::findEventListeners(self::HOOK, EventDispatcher::getFilterRegistry());
        if ($listeners === []) return [];

        usort($listeners, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);
        $availableParams = [
            'current_route' => Frontcontroller::getCurrentRoute(),
            'currentEvent' => self::HOOK,
            ...$context,
        ];

        $entries = [];
        foreach ($listeners as $index => $listener) {
            try {
                $input = $entries;
                $params = $availableParams;
                $next = $listener['listener']($input, $params);
                if (!is_array($next)) {
                    Log::error('Leantime Library skipped an invalid plugin manager contribution list.', [
                        'plugin_id' => $context['pluginId'],
                        'listener_index' => $index,
                    ]);
                    continue;
                }

                $entries = $next;
            } catch (Throwable $exception) {
                Log::error('Leantime Library skipped a failing plugin manager contribution listener.', [
                    'plugin_id' => $context['pluginId'],
                    'listener_index' => $index,
                    'exception_class' => $exception::class,
                    'exception_file' => basename($exception->getFile()),
                    'exception_line' => $exception->getLine(),
                ]);
            }
        }

        return $entries;
    }
}
