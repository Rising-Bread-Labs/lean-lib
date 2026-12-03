<?php

namespace Leantime\Plugins\LeanLib\Services;

use Illuminate\Support\Facades\Cache;
use Leantime\Core\Db\Db as DbCore;
use Leantime\Domain\Plugins\Repositories\Plugins as PluginRepository;
use RuntimeException;

/**
 * Refreshes registration metadata from installed plugin packages, with an explicit
 * column allowlist that keeps lifecycle fields and credentials in Leantime's control.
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
            if (! $metadata instanceof \stdClass || PluginComposerMetadata::registrationErrors($metadata) !== []) {
                $skipped++;
                continue;
            }
            $fields = [
                'name' => trim($metadata->name),
                'description' => $metadata->description,
                'version' => trim($metadata->version),
                'homepage' => $metadata->homepage,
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

            $pendingUpdates[] = [
                'registration' => [
                    'id' => (int) $plugin->id,
                    'foldername' => $folder,
                    'format' => $plugin->format ?? null,
                    'name' => $plugin->name ?? null,
                    'version' => $plugin->version ?? null,
                ],
                'fields' => $fields,
            ];
        }

        $updated = $this->db->transaction(function () use ($pendingUpdates): int {
            $updated = 0;
            foreach ($pendingUpdates as $update) {
                // Leave a registration removed or replaced by a native action alone.
                $updated += $this->db->table('zp_plugins')
                    ->where($update['registration'])
                    ->update($update['fields']);
            }

            return $updated;
        });
        $skipped += count($pendingUpdates) - $updated;

        // Leantime 3.17 keys the enabled inventory by host version. Keep the legacy key clear too.
        $installationCache = Cache::store('installation');
        $installationCache->forget('plugins.enabledPlugins');
        $installationCache->forget('plugins.enabledPlugins.'.get_release_version());

        return [
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
            'message' => sprintf(
                'Refreshed metadata for %d plugin(s). %d already current. %d skipped due to unavailable or invalid metadata or a registration change during refresh. Plugin code, enablement, licenses, and install dates were left unchanged.',
                $updated,
                $unchanged,
                $skipped
            ),
        ];
    }
}
