<?php

declare(strict_types=1);

use Leantime\Plugins\LeanLib\Services\PluginMetadataRenderer;
use Leantime\Plugins\LeanLib\Services\SettingsPage;
use Leantime\Plugins\LeanLib\Services\SettingsPageRenderer;

require __DIR__.'/../Services/SettingsPage.php';
require __DIR__.'/../Services/SettingsPageRenderer.php';

function app(string $class): object
{
    if ($class !== PluginMetadataRenderer::class) {
        throw new RuntimeException('Unexpected service '.$class);
    }

    return new class {
        public function render(array $metadata): string
        {
            return '';
        }
    };
}

function view(): object
{
    return new class {
        public function file(string $file, array $data): object
        {
            if (($data['apiVersion'] ?? null) !== SettingsPage::API_VERSION) {
                throw new RuntimeException('The shared view must receive the public settings API version.');
            }

            if (!str_contains(file_get_contents($file), 'data-settings-api-version="{{ $apiVersion }}"')) {
                throw new RuntimeException('The shared view must render the API version supplied by the renderer.');
            }

            return new class {
                public function render(): string
                {
                    return '';
                }
            };
        }
    };
}

(new SettingsPageRenderer())->render([]);
echo "Shared settings API version passed.\n";
