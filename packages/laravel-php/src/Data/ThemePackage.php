<?php

namespace PagekitStudio\Data;

use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeManifest;
use PagekitStudio\Themes\TokenNamespace;

readonly class ThemePackage
{
    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, array<string, mixed>>  $sections
     * @param  array<string, string>  $layouts
     * @param  array<string, array<string, mixed>>  $templates
     * @param  array<string, array<string, mixed>>  $bundles
     * @param  array<int, array<string, mixed>>  $migrations
     * @param  array<string, string>  $files
     * @param  array<string, array<string, mixed>>  $regions
     * @param  array<string, array{size: int, mtime: int}>  $assetIndex
     */
    public function __construct(
        public string $filesPath,
        public string $digest,
        public array $manifest,
        public array $settingsSchema,
        public array $sections,
        public array $layouts,
        public array $templates,
        public array $bundles,
        public array $migrations,
        public array $files,
        public array $regions = [],
        public array $assetIndex = [],
    ) {}

    public function name(): string
    {
        return is_string($this->manifest['name'] ?? null) ? $this->manifest['name'] : 'Untitled Theme';
    }

    public function slug(): string
    {
        return is_string($this->manifest['slug'] ?? null) ? $this->manifest['slug'] : 'theme';
    }

    public function semver(): string
    {
        return is_string($this->manifest['semver'] ?? null) ? $this->manifest['semver'] : '1.0.0';
    }

    public function themeManifest(): ThemeManifest
    {
        return ThemeManifest::fromArray($this->manifest);
    }

    public function tokens(): TokenNamespace
    {
        return $this->themeManifest()->tokens;
    }

    /**
     * Return compiled schema_json stored on theme_versions (with fragments expanded
     * and `@theme` / private `_` blocks resolved).
     *
     * @return array<string, mixed>
     */
    public function compiledSchema(): array
    {
        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $compiled = $compiler->compile($this);

        return [
            'settings' => $compiled->settingsSchema,
            'sections' => $compiled->sectionSchemas(),
            'blocks' => $compiled->blockSchemas(),
            'templates' => array_keys($this->templates),
            'regions' => array_keys($this->regions),
            'bundles' => array_keys($this->bundles),
        ];
    }
}
