<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Log;
use Leantime\Core\Db\Db;
use Leantime\Domain\Setting\Services\SettingCache;
use Throwable;

/** Persists the prepared legacy project layout settings without writing uncommitted data to the host cache. */
final class ProjectTodoSettingsBatch
{
    public function __construct(private Db $db, private SettingCache $cache) {}

    /** @param array<string, string|null> $changes A null value removes a project override. */
    public function persist(array $changes): bool
    {
        $rows = [];
        $deletions = [];
        foreach ($changes as $key => $value) {
            if ($value === null) $deletions[] = $key;
            else $rows[] = ['key' => $key, 'value' => $value];
        }

        try {
            $connection = $this->db->getConnection();
            $connection->transaction(function () use ($connection, $rows, $deletions, $changes): void {
                if ($rows !== []) $connection->table('zp_settings')->upsert($rows, ['key'], ['value']);
                if ($deletions !== []) $connection->table('zp_settings')->whereIn('key', $deletions)->delete();

                $connection->afterCommit(fn () => $this->forgetCachedSettings(array_keys($changes)));
            }, 3);
            return true;
        } catch (Throwable $exception) {
            Log::error('Leantime Library could not persist the project To-do layout.', [
                'exception_class' => $exception::class,
                'exception_file' => basename($exception->getFile()),
                'exception_line' => $exception->getLine(),
            ]);
            return false;
        }
    }

    /** @param list<string> $keys */
    private function forgetCachedSettings(array $keys): void
    {
        foreach ($keys as $key) {
            try {
                $this->cache->forget($key);
            } catch (Throwable $exception) {
                Log::error('Leantime Library could not evict a committed project layout setting from cache.', [
                    'setting_key' => $key,
                    'exception_class' => $exception::class,
                ]);
            }
        }
    }
}
