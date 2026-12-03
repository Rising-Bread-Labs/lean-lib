<?php

namespace Illuminate\Support\Facades {
    final class Cache
    {
        public static array $invalidated = [];

        private function __construct(private string $name) {}

        public static function store(string $name): self
        {
            return new self($name);
        }

        public function forget(string $key): void
        {
            self::$invalidated[] = [$this->name, $key];
        }
    }
}

namespace Leantime\Core\Db {
    final class Db
    {
        public function __construct(private object $connection) {}

        public function getConnection(): object
        {
            return $this->connection;
        }
    }
}

namespace Leantime\Domain\Plugins\Repositories {
    final class Plugins
    {
        public function __construct(private array $plugins) {}

        public function getAllPlugins(bool $enabledOnly): array
        {
            return $this->plugins;
        }
    }
}

namespace {
    use Illuminate\Support\Facades\Cache;
    use Leantime\Core\Db\Db;
    use Leantime\Domain\Plugins\Repositories\Plugins;
    use Leantime\Plugins\LeanLib\Services\PluginMetadataRenderer;
    use Leantime\Plugins\LeanLib\Services\PluginMetadataSynchronizer;
    use Leantime\Plugins\LeanLib\Services\PluginPreflight;

    foreach (['PluginComposerMetadata', 'PluginMetadataRenderer', 'PluginMetadataSynchronizer', 'PluginPreflight'] as $service) {
        require __DIR__.'/../Services/'.$service.'.php';
    }

    function expectSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message.' Expected '.var_export($expected, true).', got '.var_export($actual, true));
        }
    }

    function get_release_version(): string
    {
        return '3.17.0';
    }

    $sandbox = sys_get_temp_dir().'/leanlib-metadata-'.bin2hex(random_bytes(8));
    mkdir($sandbox.'/public', 0700, true);
    define('ROOT', $sandbox.'/public');
    $pluginRoot = $sandbox.'/app/Plugins';

    try {
        $package = [
            'name' => 'fixture/metadata',
            'version' => '2.0.0',
            'description' => 'Updated description',
            'homepage' => '',
            'license' => ['MIT', 'BSD-3-Clause'],
        ];
        $authors = [['name' => 'Fixture Author', 'email' => '']];
        $cases = [
            'EmptyList' => [[], []],
            'NamedAuthor' => [$authors, []],
            'EmptyObject' => [(object) [], ['Add an authors array to composer.json (it may be empty).']],
            'KeyedObject' => [(object) ['primary' => $authors[0]], ['Add an authors array to composer.json (it may be empty).']],
            'NumericObject' => [(object) $authors, ['Add an authors array to composer.json (it may be empty).']],
            'InvalidEmail' => [[['name' => 'Fixture Author', 'email' => 'invalid']], ['Author entry 1 has an invalid email address.']],
            'MissingEmail' => [[['name' => 'Fixture Author']], ['Author entry 1 needs an email string (an empty string is allowed).']],
            'ListEntry' => [[[]], ['Author entry 1 must be an object.']],
        ];

        $preflight = new PluginPreflight();
        $installed = [];
        foreach ($cases as $folder => [$caseAuthors, $errors]) {
            $path = $pluginRoot.'/'.$folder;
            mkdir($path, 0700, true);
            file_put_contents($path.'/composer.json', json_encode($package + ['authors' => $caseAuthors], JSON_THROW_ON_ERROR));
            $result = $preflight->inspect($folder);
            expectSame($errors === [], $result['valid'], $folder.' preflight verdict');
            expectSame($errors, $result['errors'], $folder.' preflight errors');
            $installed[] = (object) [
                'id' => count($installed) + 1,
                'foldername' => $folder,
                'homepage' => 'https://old.example.com',
                'version' => '1.0.0',
                'authors' => [['name' => 'Old Author', 'email' => 'old@example.com']],
            ];
        }
        expectSame($authors, $preflight->inspect('NamedAuthor')['metadata']['authors'], 'Associative preflight return');

        mkdir($pluginRoot.'/Archive', 0700, true);
        $archive = new Phar($pluginRoot.'/Archive/Archive.phar');
        $archive['composer.json'] = json_encode($package + ['authors' => $authors], JSON_THROW_ON_ERROR);
        unset($archive);
        expectSame(true, $preflight->inspect('Archive')['valid'], 'Archive preflight');
        $archivePlugin = (object) ['id' => 9, 'foldername' => 'Archive', 'format' => 'phar'];
        $installed[] = $archivePlugin;

        $presenter = new PluginMetadataRenderer();
        $manager = $presenter->fromManagerPlugin($installed[0]);
        $settings = $presenter->fromPluginFolder('EmptyList');
        expectSame(['pluginFolder' => 'EmptyList'] + $settings, $manager, 'Package header parity');
        expectSame([], $manager['authors'], 'Explicitly empty author list');
        expectSame(null, $manager['homepage'], 'Explicitly empty homepage');
        expectSame('MIT, BSD-3-Clause', $manager['license'], 'Public Composer license');
        expectSame($presenter->fromPluginFolder('NamedAuthor'), $presenter->fromPluginFolder('Archive'), 'Archive header parity');
        expectSame([['name' => 'Fixture Author', 'email' => null, 'homepage' => null]], $presenter->fromPluginFolder('MissingEmail')['authors'], 'Display can show an author without an email');

        $loosePackage = array_replace($package, ['version' => '3.0.0', 'license' => 'Apache-2.0', 'authors' => []]);
        file_put_contents($pluginRoot.'/Archive/composer.json', json_encode($loosePackage, JSON_THROW_ON_ERROR));
        expectSame('3.0.0', $preflight->inspect('Archive')['metadata']['version'], 'Discovery prefers the loose manifest');
        expectSame('3.0.0', $presenter->fromPluginFolder('Archive')['version'], 'Folder-only header prefers the loose manifest');
        expectSame('2.0.0', $preflight->inspectRegisteredPlugin($archivePlugin)['metadata']['version'], 'Enablement preflight respects the PHAR registration');
        expectSame('2.0.0', $preflight->checksForDisabled([$archivePlugin])[9]['metadata']['version'], 'Disabled entry uses the enablement manifest');
        expectSame('MIT, BSD-3-Clause', $presenter->fromManagerPlugin($archivePlugin)['license'], 'Manager header respects the PHAR registration');
        expectSame(false, $preflight->inspectRegisteredPlugin((object) ['foldername' => 'NamedAuthor', 'format' => 'phar'])['valid'], 'An absent registered PHAR cannot fall back to a loose manifest');

        $fallback = $presenter->fromManagerPlugin(new class {
            public string $foldername = 'MissingPackage';
            public string $version = '1.0.0';

            public function __isset(string $field): bool
            {
                if ($field === 'license') {
                    throw new LogicException('The public header must never read the registration license.');
                }

                return false;
            }
        });
        expectSame('1.0.0', $fallback['version'], 'Missing package keeps public registration fields');
        expectSame(false, array_key_exists('license', $fallback), 'Missing package has no public license');

        $partial = $package;
        unset($partial['version'], $partial['homepage'], $partial['license']);
        $partialCases = [
            'PartialMissing' => [$partial, 'folder', null],
            'PartialInvalid' => [$partial + ['version' => false, 'homepage' => 'ftp://example.com', 'authors' => [[]]], 'folder', null],
            'PartialArchive' => [$partial + ['license' => 'ISC'], 'phar', 'ISC'],
        ];
        $registeredAuthors = [['name' => 'Registered Author', 'email' => 'registered@example.com', 'homepage' => null]];
        foreach ($partialCases as $folder => [$manifest, $format, $publicLicense]) {
            $path = $pluginRoot.'/'.$folder;
            mkdir($path, 0700, true);
            if ($format === 'phar') {
                $archive = new Phar($path.'/'.$folder.'.phar');
                $archive['composer.json'] = json_encode($manifest, JSON_THROW_ON_ERROR);
                unset($archive);
                $manifest = $loosePackage;
            }
            file_put_contents($path.'/composer.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            $registered = (object) [
                'id' => count($installed) + 1,
                'foldername' => $folder,
                'format' => $format,
                'version' => '1.0.0',
                'homepage' => 'https://registered.example.com',
                'authors' => json_encode($registeredAuthors, JSON_THROW_ON_ERROR),
                'license' => 'fixture-private-activation-key',
            ];
            $installed[] = $registered;

            $header = $presenter->fromManagerPlugin($registered);
            expectSame('1.0.0', $header['version'], $folder.' uses the registered version');
            expectSame('https://registered.example.com', $header['homepage'], $folder.' uses the registered homepage');
            expectSame($registeredAuthors, $header['authors'], $folder.' uses the registered authors');
            expectSame(['registered@example.com'], $header['emails'], $folder.' uses emails from the same authors');
            expectSame($publicLicense, $header['license'], $folder.' has only a public manifest license');
            expectSame('Updated description', $header['description'], $folder.' retains usable manifest metadata');
            expectSame(false, $preflight->inspectRegisteredPlugin($registered)['valid'], $folder.' display fallback leaves enablement preflight strict');
        }
        expectSame(null, $presenter->fromPluginFolder('PartialMissing')['version'], 'Folder-only header has no registration fallback');
        expectSame('Old Author', $presenter->fromManagerPlugin($installed[2])['authors'][0]['name'], 'An invalid object is distinct from an empty author list');

        $connection = new class {
            public array $updates = [];
            private int $id;

            public function transaction(callable $callback): void
            {
                $callback();
            }

            public function table(string $table): self
            {
                expectSame('zp_plugins', $table, 'Metadata table');
                return $this;
            }

            public function where(string $column, int $id): self
            {
                expectSame('id', $column, 'Metadata row identity');
                $this->id = $id;
                return $this;
            }

            public function update(array $fields): void
            {
                $this->updates[$this->id] = $fields;
            }
        };
        $sync = new PluginMetadataSynchronizer(new Db($connection), new Plugins($installed));
        $counts = $sync->syncInstalledPluginMetadata();
        expectSame(3, $counts['updated'], 'Refresh updates valid packages');
        expectSame(9, $counts['skipped'], 'Refresh skips invalid author lists and partial manifests');
        expectSame([1, 2, 9], array_keys($connection->updates), 'Refreshed package rows');
        $fields = [
            'name' => 'fixture/metadata',
            'description' => 'Updated description',
            'version' => '2.0.0',
            'homepage' => '',
            'authors' => '[]',
        ];
        expectSame($fields, $connection->updates[1], 'Refresh writes only metadata and preserves an empty list');
        $fields['authors'] = json_encode($authors, JSON_THROW_ON_ERROR);
        expectSame($fields, $connection->updates[2], 'Refresh preserves explicit author email');
        expectSame($fields, $connection->updates[9], 'Refresh reads the archive registration format');
        $inventoryKeys = [
            ['installation', 'plugins.enabledPlugins'],
            ['installation', 'plugins.enabledPlugins.3.17.0'],
        ];
        expectSame($inventoryKeys, Cache::$invalidated, 'Refresh invalidates only the enabled-plugin inventory');

        foreach ($connection->updates as $id => $updatedFields) {
            $record = $installed[$id - 1];
            foreach ($updatedFields as $field => $value) {
                $record->$field = $value;
            }
        }
        $connection->updates = [];
        Cache::$invalidated = [];
        $counts = $sync->syncInstalledPluginMetadata();
        expectSame(3, $counts['unchanged'], 'Refresh recognizes current metadata');
        expectSame([], $connection->updates, 'Repeated refresh makes no writes');
        expectSame($inventoryKeys, Cache::$invalidated, 'A repeated refresh still clears cached inventory');
    } finally {
        if (is_dir($sandbox)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($sandbox);
        }
    }

    echo "Plugin metadata checks passed.\n";
}
