<?php

namespace App\Studio;

use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;
use PagekitStudio\Laravel\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Laravel\Themes\ThemePackageLoader;

/**
 * Loads compiled section schemas directly from the published `resources/themes/default` theme.
 */
final class DemoSectionSchemaRepository implements SectionSchemaRepository
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $cachedSchemas = null;

    public function __construct(
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeCompiler $compiler,
    ) {}

    public function forThemeVersion(?string $themeVersionId): array
    {
        if ($this->cachedSchemas !== null) {
            return $this->cachedSchemas;
        }

        $themeDir = resource_path('themes/default');

        if (! is_dir($themeDir)) {
            return [];
        }

        $package = $this->packageLoader->loadFromDirectory($themeDir);
        $compiled = $this->compiler->compile($package);

        $schemas = [];

        foreach ($compiled->sections as $type => $section) {
            $schemas[$type] = $section['schema'];
        }

        return $this->cachedSchemas = $schemas;
    }

    public function findSection(?string $themeVersionId, string $sectionType): ?array
    {
        $schemas = $this->forThemeVersion($themeVersionId);

        return $schemas[$sectionType] ?? null;
    }
}
