<?php

declare(strict_types=1);

namespace Leantime\Domain\Setting\Services {
    class Setting
    {
        public function getSetting(string $key, mixed $default): mixed
        {
            return $default;
        }
    }
}

namespace {
    use Leantime\Domain\Setting\Services\Setting;
    use Leantime\Plugins\LeanLib\Services\CompanySettingsEditor;
    use Leantime\Plugins\LeanLib\Services\GuiSurfaceRegistry;
    use Leantime\Plugins\LeanLib\Services\ProjectIntegrationRegistry;
    use Leantime\Plugins\LeanLib\Services\TodoLayoutEditor;

    require __DIR__.'/fixtures/provider-hook-runtime.php';

    function app(string $class): object
    {
        global $project, $gui;
        return match ($class) {
            GuiSurfaceRegistry::class => $gui,
            ProjectIntegrationRegistry::class => $project,
            CompanySettingsEditor::class => new class {
                public function render(): string { return '<p>Instance Company Settings editor</p>'; }
            },
            TodoLayoutEditor::class => new class {
                public function renderProjectControls(int $projectId, bool $canEdit): string { return '<p>Project To-do editor</p>'; }
            },
            default => throw new LogicException('Unexpected service '.$class),
        };
    }

    function view(): object
    {
        return new class {
            private array $surfaces;

            public function file(string $file, array $data): self
            {
                $this->surfaces = $data['guiSurfaces'];
                return $this;
            }

            public function render(): string
            {
                return implode('', array_column($this->surfaces, 'editorHtml'));
            }
        };
    }

    $providerContexts = [];
    registerFilter('leantime.plugins.leantimelib.gui.surfaces', 10, static function (array $entries) use (&$providerContexts): array {
        $entries[] = [
            'id' => 'fixture-provider',
            'label' => 'Fixture provider',
            'apiVersion' => 2,
            'renderEditor' => static function (array $context) use (&$providerContexts): string {
                $providerContexts[] = $context;
                return '<p>Provider project editor</p>';
            },
        ];
        return $entries;
    });

    $project = new ProjectIntegrationRegistry(new Setting());
    $gui = new GuiSurfaceRegistry();
    foreach ([false, true] as $canEdit) {
        $html = $project->renderPanels(17, $canEdit);
        if (str_contains($html, 'Instance Company Settings editor')) {
            throw new RuntimeException('Project settings must omit the instance-only Company Settings editor.');
        }
        if (!str_contains($html, 'Project To-do editor') || !str_contains($html, 'Provider project editor')) {
            throw new RuntimeException('Project settings must preserve project and provider editors.');
        }
    }
    if ($providerContexts !== [['projectId' => 17, 'canEdit' => false], ['projectId' => 17, 'canEdit' => true]]) {
        throw new RuntimeException('Provider GUI v2 receives the same project contexts.');
    }

    $instanceSurfaces = array_column($gui->getSurfaces(), null, 'id');
    if ($gui->renderEditor($instanceSurfaces['company-settings'], ['scope' => 'instance']) !== '<p>Instance Company Settings editor</p>') {
        throw new RuntimeException('Company Settings remains available on the instance GUI surface selector.');
    }
    echo "Project and instance GUI scope passed.\n";
}
