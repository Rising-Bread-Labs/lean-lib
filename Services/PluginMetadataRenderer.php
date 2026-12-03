<?php

namespace Leantime\Plugins\LeanLib\Services;

/** Resolves Composer metadata and renders its standard, data-only presentation. */
final class PluginMetadataRenderer
{
    /** @return array<string,mixed> */
    public function fromPluginFolder(string $pluginFolder, ?string $format = null): array
    {
        return $this->packageHeader($pluginFolder, $format);
    }

    private function packageHeader(string $pluginFolder, ?string $format, array $fallback = []): array
    {
        if (! preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $pluginFolder)
            || basename($pluginFolder) !== $pluginFolder
            || $pluginFolder === '.' || $pluginFolder === '..') return $fallback;

        $pluginRoot = realpath(ROOT.'/../app/Plugins');
        if ($pluginRoot === false || ! is_dir($pluginRoot)) return $fallback;
        $pluginPath = realpath($pluginRoot.DIRECTORY_SEPARATOR.$pluginFolder);
        if ($pluginPath === false || ! str_starts_with($pluginPath, $pluginRoot.DIRECTORY_SEPARATOR)) return $fallback;
        $composerPath = PluginComposerMetadata::path($pluginPath, $pluginFolder, $format);
        if ($composerPath === null) return $fallback;

        try {
            $composer = json_decode((string) @file_get_contents($composerPath), false, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return $fallback;
        }
        if (! $composer instanceof \stdClass) return $fallback;

        $packageAuthors = $composer->authors ?? null;
        $authors = $this->normalizeAuthors(is_array($packageAuthors) ? $packageAuthors : []);
        // A valid empty author list or homepage explicitly clears that display field.
        if ($authors === [] && $packageAuthors !== []) {
            $authors = $this->normalizeAuthors($fallback['authors'] ?? []);
        }
        $packageHomepage = $composer->homepage ?? null;
        $homepage = $this->webUrl($packageHomepage);
        if ($homepage === null && (! is_string($packageHomepage) || trim($packageHomepage) !== '')) {
            $homepage = $this->webUrl($fallback['homepage'] ?? null);
        }

        $support = $composer->support ?? null;
        $supportUrl = $this->firstWebUrl($support->issues ?? null, $support->docs ?? null, $support->forum ?? null);
        $funding = $composer->funding ?? [];
        $fundingLinks = is_array($funding) ? $funding : [$funding];
        $contributionsUrl = null;
        foreach ($fundingLinks as $fundingLink) {
            $candidate = is_object($fundingLink) ? ($fundingLink->url ?? null) : $fundingLink;
            $contributionsUrl = $this->webUrl($candidate);
            if ($contributionsUrl !== null) break;
        }

        $license = $composer->license ?? null;
        if (is_array($license)) $license = implode(', ', array_filter($license, 'is_string'));

        return [
            'title' => $this->text($composer->name ?? null),
            'description' => $this->text($composer->description ?? null),
            'version' => $this->text($composer->version ?? null) ?? $this->text($fallback['version'] ?? null),
            'authors' => $authors,
            'emails' => array_values(array_filter(array_column($authors, 'email'))),
            'license' => $this->text($license),
            'sourceUrl' => $this->webUrl($support->source ?? null),
            'homepage' => $homepage,
            'supportUrl' => $supportUrl,
            'contributionsUrl' => $contributionsUrl,
        ];
    }

    /** Use the package header when available, with a public registration fallback. */
    public function fromManagerPlugin(object $plugin): array
    {
        $folder = is_string($plugin->foldername ?? null) ? $plugin->foldername : null;
        $format = $plugin->format ?? (isset($plugin->id) ? 'folder' : null);

        // Leantime's registration license is an activation key.
        $fallback = [
            'version' => $plugin->version ?? null,
            'authors' => $plugin->authors ?? [],
            'homepage' => $plugin->homepage ?? null,
        ];
        $metadata = $folder === null ? $fallback : $this->packageHeader($folder, is_string($format) ? $format : null, $fallback);

        return ['pluginFolder' => $folder] + $metadata;
    }

    /** Render only Library-owned markup; provider input is data, never template code. */
    public function render(array $metadata): string
    {
        return view()->file(__DIR__.'/../Templates/plugin-metadata.blade.php', [
            'metadata' => $this->normalize($metadata),
        ])->render();
    }

    private function normalize(array $metadata): array
    {
        $license = $metadata['license'] ?? null;
        if (is_array($license)) $license = implode(', ', array_filter($license, 'is_string'));

        return [
            'pluginFolder' => $this->text($metadata['pluginFolder'] ?? null),
            'version' => $this->text($metadata['version'] ?? null),
            'authors' => $this->normalizeAuthors($metadata['authors'] ?? []),
            'license' => $this->text($license),
            'homepage' => $this->webUrl($metadata['homepage'] ?? null),
            'sourceUrl' => $this->webUrl($metadata['sourceUrl'] ?? null),
            'supportUrl' => $this->webUrl($metadata['supportUrl'] ?? null),
            'contributionsUrl' => $this->webUrl($metadata['contributionsUrl'] ?? null),
        ];
    }

    private function normalizeAuthors(mixed $authors): array
    {
        if (is_string($authors)) $authors = json_decode($authors, true) ?: [];
        if (is_object($authors)) $authors = (array) $authors;
        if (! is_array($authors)) $authors = [];

        $normalizedAuthors = [];
        foreach ($authors as $author) {
            if (is_object($author)) $author = (array) $author;
            if (! is_array($author) || ! is_string($author['name'] ?? null) || trim($author['name']) === '') continue;
            $email = is_string($author['email'] ?? null) && filter_var(trim($author['email']), FILTER_VALIDATE_EMAIL)
                ? trim($author['email']) : null;
            $normalizedAuthors[] = [
                'name' => trim($author['name']),
                'email' => $email,
                'homepage' => $this->webUrl($author['homepage'] ?? null),
            ];
        }

        return $normalizedAuthors;
    }

    private function firstWebUrl(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            $url = $this->webUrl($value);
            if ($url !== null) return $url;
        }
        return null;
    }

    private function webUrl(mixed $value): ?string
    {
        $url = $this->text($value);
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) return null;
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
