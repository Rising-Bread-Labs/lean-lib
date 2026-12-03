<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Log;
use Leantime\Core\Controller\Frontcontroller;
use Leantime\Core\Events\EventDispatcher;
use Throwable;

/** Collects optional provider lists while keeping Leantime's filter ordering. */
final class ProviderContributionCollector
{
    public static function collect(string $filter, array $context = []): array
    {
        return self::collectWithStatus($filter, $context)['entries'];
    }

    /** @return array{entries: array, complete: bool} */
    public static function collectWithStatus(string $filter, array $context = []): array
    {
        $hook = 'leantime.'.$filter;
        $logContext = ['hook' => $hook];
        if (isset($context['pluginId'])) $logContext['plugin_id'] = $context['pluginId'];

        try {
            if (!method_exists(EventDispatcher::class, 'getFilterRegistry')) {
                $entries = EventDispatcher::dispatch_filter($filter, [], $context, 'leantime');
                if (!is_array($entries)) {
                    Log::error('Leantime Library received an invalid provider contribution list.', $logContext);
                    $entries = [];
                }
                // The legacy dispatcher can return a partial list after catching a failure.
                return ['entries' => $entries, 'complete' => false];
            }

            // The host's legacy filter dispatcher stops the chain on TypeError
            // and lets other exceptions escape. Keep its matching, order and
            // arguments, then advance only after a successful array return.
            $listeners = EventDispatcher::findEventListeners($hook, EventDispatcher::getFilterRegistry());
            if ($listeners === []) return ['entries' => [], 'complete' => true];

            usort($listeners, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);
            $availableParams = [
                'current_route' => Frontcontroller::getCurrentRoute(),
                'currentEvent' => $hook,
                ...$context,
            ];
        } catch (Throwable $exception) {
            Log::error('Leantime Library failed to collect provider contributions.', $logContext + [
                'exception_class' => $exception::class,
            ]);
            return ['entries' => [], 'complete' => false];
        }

        $entries = [];
        $complete = true;
        foreach ($listeners as $index => $listener) {
            $listenerContext = $logContext + ['listener_index' => $index];
            try {
                $input = $entries;
                $params = $availableParams;
                $next = $listener['listener']($input, $params);
                if (!is_array($next)) {
                    Log::error('Leantime Library skipped an invalid provider contribution list.', $listenerContext);
                    $complete = false;
                    continue;
                }

                $entries = $next;
            } catch (Throwable $exception) {
                $complete = false;
                Log::error('Leantime Library skipped a failing provider contribution listener.', $listenerContext + [
                    'exception_class' => $exception::class,
                    'exception_file' => basename($exception->getFile()),
                    'exception_line' => $exception->getLine(),
                ]);
            }
        }

        return ['entries' => $entries, 'complete' => $complete];
    }
}
