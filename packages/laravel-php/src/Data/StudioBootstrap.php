<?php

namespace PagekitStudio\Laravel\Data;

use PagekitStudio\Laravel\Blocks\BlockManifest;

final readonly class StudioBootstrap
{
    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>|null  $theme
     * @param  array<int, array<string, mixed>>  $themePresets
     * @param  array<string, mixed>  $chromeSections
     * @param  array<int, array<string, mixed>>  $documents
     * @param  array<string, array<int, array<string, mixed>>>  $pickers
     * @param  array<string, string|null>  $endpoints
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        public array $document,
        public ?array $theme,
        public ?BlockManifest $manifest = null,
        public array $themePresets = [],
        public array $chromeSections = [],
        public array $documents = [],
        public array $pickers = [],
        public array $endpoints = [],
        public array $config = [],
    ) {}

    /**
     * Convert to a standardized array suitable for Inertia, Blade `@json`, or JSON APIs.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'document' => $this->document,
            'theme' => $this->theme,
            'manifest' => $this->manifest?->toArray(),
            'themePresets' => $this->themePresets,
            'chromeSections' => $this->chromeSections,
            'documents' => $this->documents,
            'pickers' => $this->pickers,
            'endpoints' => $this->endpoints,
            'config' => array_merge([
                'hashPrefix' => config('pagekit-studio.hash_prefix', 'studio'),
                'eventPrefix' => config('pagekit-studio.event_prefix', 'studio'),
                'themeTokensStyleId' => config('pagekit-studio.theme_tokens_style_id', 'studio-theme-tokens'),
            ], $this->config),
        ];
    }
}
