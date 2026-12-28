<?php

namespace PagekitStudio\Data;

use PagekitStudio\Blocks\BlockManifest;

final readonly class StudioBootstrap
{
    /**
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>|null  $theme
     * @param  array<int, array<string, mixed>>  $themePresets
     * @param  array<string, array<string, mixed>>  $regions
     * @param  array<int, array<string, mixed>>  $pages
     * @param  array<string, array<int, array<string, mixed>>>  $pickers
     * @param  array<int, array<string, mixed>>  $linkCategories
     * @param  array<int, array<string, mixed>>  $dynamicSourceCategories
     * @param  array<string, string|null>  $endpoints
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        public array $page,
        public ?array $theme,
        public ?BlockManifest $manifest = null,
        public array $themePresets = [],
        public array $regions = [],
        public array $pages = [],
        public array $pickers = [],
        public array $endpoints = [],
        public array $config = [],
        public array $linkCategories = [],
        public array $dynamicSourceCategories = [],
    ) {}

    /**
     * Convert to a standardized array suitable for Inertia, Blade `@json`, or JSON APIs.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'page' => $this->page,
            'theme' => $this->theme,
            'manifest' => $this->manifest?->toArray(),
            'themePresets' => $this->themePresets,
            'regions' => $this->regions,
            'pages' => $this->pages,
            'pickers' => $this->pickers,
            'linkCategories' => $this->linkCategories,
            'dynamicSourceCategories' => $this->dynamicSourceCategories,
            'endpoints' => $this->endpoints,
            'config' => array_merge([
                'hashPrefix' => 'studio',
                'eventPrefix' => 'studio',
                'themeTokensStyleId' => 'studio-theme-tokens',
            ], $this->config),
        ];
    }
}
