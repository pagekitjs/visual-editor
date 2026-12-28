<?php

namespace PagekitStudio\Themes\Compiler;

use PagekitStudio\Themes\ThemeManifest;
use PagekitStudio\Themes\TokenNamespace;

final readonly class CompiledTheme
{
    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, 'css'|'markup'>  $settingAffects
     * @param  array<string, array{schema: array<string, mixed>, web: ?string, style: ?string, script: ?string, private: bool}>  $blocks
     * @param  array<string, array{schema: array<string, mixed>, web: ?string, style: ?string, script: ?string, accepts: list<string>}>  $sections
     * @param  array<string, string>  $layouts
     * @param  array<string, array<string, mixed>>  $templates
     * @param  array<string, array<string, mixed>>  $bundles
     * @param  array<string, string>  $snippets
     * @param  array<string, string>  $assets
     * @param  array<string, array<string, mixed>>  $regions
     */
    public function __construct(
        public string $digest,
        public array $manifest,
        public array $settingsSchema,
        public array $settingAffects,
        public array $blocks,
        public array $sections,
        public array $layouts,
        public array $templates,
        public array $bundles,
        public array $snippets,
        public array $assets,
        public array $regions = [],
    ) {}

    /**
     * Export compiled section schemas keyed by section type (for PageValidator and BlockRegistry).
     *
     * @return array<string, array<string, mixed>>
     */
    public function sectionSchemas(): array
    {
        $out = [];

        foreach ($this->sections as $type => $data) {
            $out[$type] = $data['schema'];
        }

        return $out;
    }

    /**
     * Export slim section schemas for frontend fallback payloads: keeps each section's
     * own settings and presets while replacing embedded child block definitions with
     * `{type}` stubs (eliminating ~16x duplication of shared block schemas).
     *
     * @return array<string, array<string, mixed>>
     */
    public function slimSectionSchemas(): array
    {
        $out = [];

        foreach ($this->sections as $type => $data) {
            $schema = $data['schema'];
            $schema['blocks'] = array_map(
                static fn (string $blockType): array => ['type' => $blockType],
                $data['accepts'],
            );
            $out[$type] = $schema;
        }

        return $out;
    }

    /**
     * Export compiled shared block schemas keyed by global block type.
     *
     * @return array<string, array<string, mixed>>
     */
    public function blockSchemas(): array
    {
        $out = [];

        foreach ($this->blocks as $type => $data) {
            $out[$type] = $data['schema'];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public function publicBlockTypes(): array
    {
        $out = [];

        foreach ($this->blocks as $type => $data) {
            if (! $data['private']) {
                $out[] = $type;
            }
        }

        return $out;
    }

    public function themeManifest(): ThemeManifest
    {
        return ThemeManifest::fromArray($this->manifest);
    }

    public function tokens(): TokenNamespace
    {
        return $this->themeManifest()->tokens;
    }
}
