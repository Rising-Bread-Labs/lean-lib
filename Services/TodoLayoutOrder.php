<?php

namespace Leantime\Plugins\LeanLib\Services;

final class TodoLayoutOrder
{
    /** Keep saved unavailable IDs beside their surviving neighbors without reordering submitted IDs. */
    public static function restoreUnavailable(array $current, array $saved, array $available, callable $isValidId, array $used = []): array
    {
        $previous = null;
        $pending = [];
        foreach ($saved as $id) {
            if (!is_string($id)) continue;
            $position = array_search($id, $current, true);
            if ($position !== false) {
                if ($pending !== []) array_splice($current, $position, 0, $pending);
                $pending = [];
                $previous = $id;
            } elseif ($isValidId($id) && !isset($available[$id]) && !isset($used[$id])) {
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
}
