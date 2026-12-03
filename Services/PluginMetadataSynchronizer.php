<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Cache;
use Leantime\Core\Db\Db as DbCore;
use Leantime\Domain\Plugins\Repositories\Plugins as PluginRepository;
use RuntimeException;

/**
 * Refreshes the display metadata Leantime copied from installed plugin packages.
 * Leantime 3.10.0's Plugins repository has no update method, so this service uses
 * its database connection with an explicit metadata-only column allowlist.
 */
class PluginMetadataSynchronizer
{
    private $db;

    private PluginRepository $plugins;

    public function __construct(DbCore $db, PluginRepository $plugins)
    {
        $this->db = $db->getConnection();
        $this->plugins = $plugins;
    }

    /**
     * @return array{updated:int, unchanged:int, skipped:int, message:string}
     */
    public function syncInstalledPluginMetadata(): array
    {
        $pluginRoot = realpath(ROOT.'/../app/Plugins/');
        if ($pluginRoot === false || ! is_dir($pluginRoot)) {
            throw new RuntimeException('The installed plugin directory is not available.');
        }

        $pendingUpdates = [];
        $unchanged = 0;
        $skipped = 0;

        foreach ($this->plugins->getAllPlugins(false) as $plugin) {
            if (! isset($plugin->id) || (int) $plugin->id < 1 || ! is_string($plugin->foldername ?? null)) {
                // Config-only plugins have no database row to refresh.
                $skipped++;
                continue;
            }

            $folder = $plugin->foldername;
            if ($folder === '' || basename($folder) !== $folder) {
                $skipped++;
                continue;
            }

            $pluginPath = realpath($pluginRoot.DIRECTORY_SEPARATOR.$folder);
            if ($pluginPath === false || ! is_dir($pluginPath)
                || ! str_starts_with($pluginPath, $pluginRoot.DIRECTORY_SEPARATOR)) {
                $skipped++;
                continue;
            }

            $format = ($plugin->format ?? '') === 'phar' ? 'phar' : 'folder';
            $composerPath = PluginComposerMetadata::path($pluginPath, $folder, $format);
            if ($composerPath === null) {
                $skipped++;
                continue;
            }

            $metadata = json_decode((string) @file_get_contents($composerPath));
            if (! $metadata instanceof \stdClass
                || ! is_string($metadata->name ?? null)
                || trim($metadata->name) === ''
                || ! is_string($metadata->version ?? null)
                || trim($metadata->version) === '') {
                $skipped++;
                continue;
            }

            if (PluginComposerMetadata::authorErrors($metadata->authors ?? null) !== []) {
                // Do not invent missing author fields during refresh. Leave the
                // existing database row untouched until the package metadata is fixed.
                $skipped++;
                continue;
            }
            $fields = [
                'name' => trim($metadata->name),
                'description' => is_string($metadata->description ?? null) ? $metadata->description : '',
                'version' => trim($metadata->version),
                'homepage' => is_string($metadata->homepage ?? null) ? $metadata->homepage : '',
                'authors' => json_encode($metadata->authors, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ];
            $currentAuthors = is_array($plugin->authors ?? null)
                ? json_encode($plugin->authors, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : (string) ($plugin->authors ?? '');

            if ($fields['name'] === ($plugin->name ?? null)
                && $fields['description'] === ($plugin->description ?? null)
                && $fields['version'] === ($plugin->version ?? null)
                && $fields['homepage'] === ($plugin->homepage ?? null)
                && $fields['authors'] === $currentAuthors) {
                $unchanged++;
                continue;
            }

            $pendingUpdates[] = ['id' => (int) $plugin->id, 'fields' => $fields];
        }

        $this->db->transaction(function () use ($pendingUpdates): void {
            foreach ($pendingUpdates as $update) {
                $this->db->table('zp_plugins')
                    ->where('id', $update['id'])
                    ->update($update['fields']);
            }
        });

        // Leantime 3.17 keys the enabled inventory by host version. Keep the legacy key clear too.
        $installationCache = Cache::store('installation');
        $installationCache->forget('plugins.enabledPlugins');
        $installationCache->forget('plugins.enabledPlugins.'.get_release_version());

        $updated = count($pendingUpdates);
        return [
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
            'message' => sprintf(
                'Refreshed metadata for %d plugin(s); %d already current; %d skipped because metadata was unavailable or incomplete. Plugin code, enablement, licenses, and install dates were left unchanged.',
                $updated,
                $unchanged,
                $skipped
            ),
        ];
    }
}
