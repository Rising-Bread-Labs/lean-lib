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
    public static function registrationErrors(\stdClass $metadata): array
    {
        $errors = [];
        foreach (['name', 'description', 'version', 'homepage'] as $field) {
            if (! is_string($metadata->$field ?? null)) {
                $errors[] = sprintf('Add a string "%s" field to composer.json.', $field);
            } elseif (in_array($field, ['name', 'version'], true) && trim($metadata->$field) === '') {
                $errors[] = sprintf('The %s field must not be empty.', $field);
            }
        }

        if (is_string($metadata->homepage ?? null) && trim($metadata->homepage) !== '') {
            $homepage = trim($metadata->homepage);
            if (filter_var($homepage, FILTER_VALIDATE_URL) === false
                || ! in_array(strtolower((string) parse_url($homepage, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                $errors[] = 'The homepage field must be an HTTP or HTTPS URL, or an empty string.';
            }
        }

        return array_merge($errors, self::authorErrors($metadata->authors ?? null));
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
