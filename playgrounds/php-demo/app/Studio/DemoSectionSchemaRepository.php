<?php

namespace App\Studio;

use PagekitStudio\Contracts\SectionSchemaRepository;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;

/**
 * Loads slim compiled section schemas from `resources/themes/default` without
 * duplicating nested block definitions into the Inertia bootstrap payload.
 */
final class DemoSectionSchemaRepository implements SectionSchemaRepository
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $cachedSchemas = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $cachedBlockSchemas = null;

    public function __construct(
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeCompiler $compiler,
    ) {}

    public function forThemeVersion(?string $themeVersionId): array
    {
        if ($this->cachedSchemas !== null) {
            return $this->cachedSchemas;
        }

        $this->loadCompiled();

        return $this->cachedSchemas ?? [];
    }

    public function findSection(?string $themeVersionId, string $sectionType): ?array
    {
        $schemas = $this->forThemeVersion($themeVersionId);

        return $schemas[$sectionType] ?? null;
    }

    /**
     * Flat map of shared block schemas (with `accepts` populated on container blocks)
     * for fast server-side `PageValidator` checks without bloating the frontend payload.
     *
     * @return array<string, array<string, mixed>>
     */
    public function blockSchemas(): array
    {
        if ($this->cachedBlockSchemas !== null) {
            return $this->cachedBlockSchemas;
        }

        $this->loadCompiled();

        return $this->cachedBlockSchemas ?? [];
    }

    private function loadCompiled(): void
    {
        $themeDir = resource_path('themes/default');

        if (! is_dir($themeDir)) {
            $this->cachedSchemas = [];
            $this->cachedBlockSchemas = [];

            return;
        }

        $package = $this->packageLoader->loadFromDirectory($themeDir);
        $compiled = $this->compiler->compile($package);

        $publicBlockTypes = array_values(array_filter(
            array_keys($compiled->blocks),
            static fn (string $k): bool => ! str_starts_with($k, '_'),
        ));

        $blocks = [];
        foreach ($compiled->blocks as $blockType => $blockData) {
            $schema = $blockData['schema'];
            if (is_array($schema['blocks'] ?? null) && $schema['blocks'] !== []) {
                $schema['accepts'] = $publicBlockTypes;
            }
            $blocks[$blockType] = $schema;
        }

        $sections = [];
        foreach ($compiled->sections as $type => $section) {
            $schema = $section['schema'];
            if (is_array($section['accepts'] ?? null) && $section['accepts'] !== []) {
                $schema['accepts'] = $section['accepts'];
            }
            $sections[$type] = $schema;
        }

        $this->cachedSchemas = $sections;
        $this->cachedBlockSchemas = $blocks;
    }
}
