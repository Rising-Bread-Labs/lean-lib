<?php

use Leantime\Core\Events\EventDispatcher;

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.pluginManager.settings',
    static function (array $entries, array $context): array {
        if ($context['pluginId'] === 'SmokeRenderFailure') {
            $entries[] = [
                'apiVersion' => 1,
                'pluginId' => 'SmokeRenderFailure',
                'render' => static fn () => throw new RuntimeException('Smoke fixture deliberately fails to render.'),
            ];
        }
        return $entries;
    }
);

EventDispatcher::add_filter_listener(
    'leantime.plugins.leantimelib.gui.todo.widgets',
    static function (array $widgets): array {
        $widgets[] = [
            'id' => 'smoke.todoWidget',
            'label' => 'Smoke To-do widget',
            'tab' => 'ticketdetails',
            'region' => 'content',
            'placement' => 'any',
            'render' => static fn () => '<p>Disposable To-do widget</p>',
        ];
        return $widgets;
    }
);
