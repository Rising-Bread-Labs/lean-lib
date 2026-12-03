<?php

namespace Leantime\Plugins\LeanLib\Services;

/** Resolves package metadata with Leantime's folder and PHAR conventions. */
final class PluginComposerMetadata
{
    public static function path(string $pluginPath, string $folder, ?string $format = null): ?string
    {
        if ($format !== 'phar') {
            $path = self::containedFile($pluginPath, 'composer.json');
            if ($path !== null || $format !== null) {
                return $path;
            }
        }

        $archive = self::containedFile($pluginPath, $folder.'.phar');

        return $archive === null ? null : 'phar://'.$archive.DIRECTORY_SEPARATOR.'composer.json';
    }

    /** @return list<string> */
    public static function authorErrors(mixed $authors): array
    {
        // Decode as objects so a JSON object, including {}, cannot become an author list.
        if (! is_array($authors) || ! array_is_list($authors)) {
            return ['Add an authors array to composer.json (it may be empty).'];
        }

        $errors = [];
        foreach ($authors as $index => $author) {
            $position = $index + 1;
            if (! $author instanceof \stdClass) {
                $errors[] = sprintf('Author entry %d must be an object.', $position);
                continue;
            }
            if (! is_string($author->name ?? null) || trim($author->name) === '') {
                $errors[] = sprintf('Author entry %d needs a non-empty name.', $position);
            }
            if (! is_string($author->email ?? null)) {
                $errors[] = sprintf('Author entry %d needs an email string (an empty string is allowed).', $position);
            } elseif (trim($author->email) !== '' && filter_var(trim($author->email), FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = sprintf('Author entry %d has an invalid email address.', $position);
            }
        }

        return $errors;
    }

    private static function containedFile(string $directory, string $name): ?string
    {
        $path = realpath($directory.DIRECTORY_SEPARATOR.$name);

        return $path !== false && is_file($path) && str_starts_with($path, $directory.DIRECTORY_SEPARATOR)
            ? $path : null;
    }
}
