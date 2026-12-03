<?php

declare(strict_types=1);

namespace Illuminate\Support\Facades {
    final class Log
    {
        public static array $records = [];

        public static function error(string $message, array $context = []): void
        {
            self::$records[] = [$message, $context];
        }

        public static function warning(string $message, array $context = []): void
        {
            self::$records[] = [$message, $context];
        }
    }
}

namespace Leantime\Core\Db {
    final class Db
    {
        public function __construct(private \ProjectSettingsConnection $connection) {}

        public function getConnection(): \ProjectSettingsConnection
        {
            return $this->connection;
        }
    }
}

namespace Leantime\Domain\Setting\Services {
    final class SettingCache
    {
        public array $attempts = [];
        public ?string $failingKey = null;

        public function __construct(public array $values, private \ProjectSettingsConnection $connection) {}

        public function forget(string $key): void
        {
            \expectSame(0, $this->connection->transactionLevel(), 'Cache eviction waits for the outer commit.');
            $this->attempts[] = $key;
            if ($key === $this->failingKey) {
                throw new \RuntimeException('Fixture cache is unavailable.');
            }
            unset($this->values[$key]);
        }
    }
}

namespace {
    use Illuminate\Support\Facades\Log;
    use Leantime\Core\Db\Db;
    use Leantime\Domain\Setting\Services\SettingCache;
    use Leantime\Plugins\LeanLib\Services\ProjectTodoSettingsBatch;

    require __DIR__.'/../Services/ProjectTodoSettingsBatch.php';

    function expectSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message.' Expected '.var_export($expected, true).', got '.var_export($actual, true));
        }
    }

    final class ProjectSettingsConnection
    {
        public array $writes = [];
        public bool $failDelete = false;
        private int $depth = 0;
        private array $pending = [];
        private array $afterCommit = [];
        private array $deleteKeys = [];

        public function __construct(public array $rows) {}

        public function transaction(callable $callback, int $attempts = 1): mixed
        {
            if ($this->depth === 0) {
                $this->pending = $this->rows;
            }
            $before = $this->pending;
            $callbacks = $this->afterCommit;
            ++$this->depth;
            try {
                $result = $callback($this);
            } catch (Throwable $exception) {
                $this->pending = $before;
                $this->afterCommit = $callbacks;
                --$this->depth;
                throw $exception;
            }
            --$this->depth;
            if ($this->depth === 0) {
                $this->rows = $this->pending;
                $callbacks = $this->afterCommit;
                $this->afterCommit = [];
                foreach ($callbacks as $afterCommit) $afterCommit();
            }
            return $result;
        }

        public function transactionLevel(): int
        {
            return $this->depth;
        }

        public function afterCommit(callable $callback): void
        {
            expectSame(true, $this->depth > 0, 'Register cache eviction inside the transaction.');
            $this->afterCommit[] = $callback;
        }

        public function table(string $table): self
        {
            expectSame('zp_settings', $table, 'Use the existing settings table.');
            return $this;
        }

        public function upsert(array $rows, array $uniqueBy, array $update): int
        {
            expectSame(true, $this->depth > 0, 'Upsert inside the transaction.');
            expectSame(['key'], $uniqueBy, 'Match the existing settings key.');
            expectSame(['value'], $update, 'Update only settings values.');
            $this->writes[] = 'upsert';
            $updated = 0;
            foreach ($rows as ['key' => $key, 'value' => $value]) {
                if (($this->pending[$key] ?? null) !== $value) ++$updated;
                $this->pending[$key] = $value;
            }
            return $updated;
        }

        public function whereIn(string $field, array $keys): self
        {
            expectSame('key', $field, 'Delete only specified setting keys.');
            $this->deleteKeys = $keys;
            return $this;
        }

        public function delete(): int
        {
            expectSame(true, $this->depth > 0, 'Delete inside the transaction.');
            $this->writes[] = 'delete';
            if ($this->failDelete) throw new RuntimeException('fixture database error with private detail');
            $before = count($this->pending);
            foreach ($this->deleteKeys as $key) unset($this->pending[$key]);
            return $before - count($this->pending);
        }
    }

    $tabs = 'projectsettings.7.leantimelib.todo.detail.tabLayout';
    $fields = 'projectsettings.7.leantimelib.todo.detail.fieldLayout';
    $widgets = 'projectsettings.7.leantimelib.todo.detail.contentWidgets';
    $other = 'projectsettings.8.leantimelib.todo.detail.tabLayout';
    $original = [$tabs => '{"visible":["files"]}', $widgets => '{}', $other => '{}'];
    $changes = [$tabs => '{"visible":["ticketdetails"]}', $fields => '[]', $widgets => null];
    $database = new ProjectSettingsConnection($original);
    $cache = new SettingCache($original + [$fields => false], $database);
    $batch = new ProjectTodoSettingsBatch(new Db($database), $cache);

    $database->failDelete = true;
    expectSame(false, $batch->persist($changes), 'A rejected delete fails the entire batch.');
    expectSame(['upsert', 'delete'], $database->writes, 'The failure follows an earlier write.');
    expectSame($original, $database->rows, 'The earlier write is rolled back.');
    expectSame([], $cache->attempts, 'A rollback leaves all cached values alone.');
    expectSame($original + [$fields => false], $cache->values, 'The cached miss survives rollback.');
    expectSame(true, Log::$records !== [], 'A storage failure is logged.');
    expectSame(false, str_contains(json_encode(Log::$records, JSON_THROW_ON_ERROR), 'private detail'), 'Database error details stay out of the log.');

    $database->failDelete = false;
    expectSame(true, $batch->persist($changes), 'The same batch can be retried.');
    $saved = [$tabs => $changes[$tabs], $other => '{}', $fields => '[]'];
    expectSame($saved, $database->rows, 'Successful retry applies the complete batch.');
    $evicted = $cache->attempts;
    sort($evicted);
    $expectedKeys = array_keys($changes);
    sort($expectedKeys);
    expectSame($expectedKeys, $evicted, 'Only keys in the saved batch are evicted, including cached misses.');
    expectSame([$other => '{}'], $cache->values, 'Another project keeps its cache entry.');
    expectSame(true, $batch->persist($changes), 'Zero changed-row counts do not turn an identical retry into a failure.');

    $cache->values = $saved;
    $cache->attempts = [];
    $database->transaction(function () use ($batch, $database, $cache, $saved, $tabs): void {
        expectSame(true, $batch->persist([$tabs => '{}']), 'The batch can participate in an outer transaction.');
        expectSame($saved, $database->rows, 'An inner transaction does not publish the database rows.');
        expectSame([], $cache->attempts, 'An inner transaction does not evict cache entries.');
    });
    expectSame([$tabs], $cache->attempts, 'Outer commit evicts the changed key.');
    $saved[$tabs] = '{}';

    $cache->attempts = [];
    try {
        $database->transaction(function () use ($batch, $tabs): void {
            expectSame(true, $batch->persist([$tabs => '[]']), 'The inner write is staged.');
            throw new RuntimeException('Abort the outer transaction.');
        });
        throw new LogicException('The outer rollback was not exercised.');
    } catch (RuntimeException $exception) {
        expectSame('Abort the outer transaction.', $exception->getMessage(), 'The outer caller can roll back.');
    }
    expectSame($saved, $database->rows, 'Outer rollback discards the full batch.');
    expectSame([], $cache->attempts, 'Outer rollback also discards the callback.');

    $cacheFailureChanges = [$tabs => '[]', $fields => null];
    $cacheFailureKeys = array_keys($cacheFailureChanges);
    sort($cacheFailureKeys);
    foreach ($cacheFailureKeys as $failingKey) {
        $cache->failingKey = $failingKey;
        $cache->attempts = [];
        Log::$records = [];
        expectSame(true, $batch->persist($cacheFailureChanges), 'A cache failure does not report a committed batch as failed.');
        expectSame('[]', $database->rows[$tabs], 'The update remains committed after a cache error.');
        expectSame(false, array_key_exists($fields, $database->rows), 'The deletion remains committed after a cache error.');
        sort($cache->attempts);
        expectSame($cacheFailureKeys, $cache->attempts, 'A cache failure does not prevent eviction of other keys.');
        expectSame(true, Log::$records !== [], 'Cache eviction failure is logged.');
    }

    echo "Project To-do settings batch commit and rollback passed.\n";
}
