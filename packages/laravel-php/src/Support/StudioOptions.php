<?php

namespace PagekitStudio\Support;

use PagekitStudio\Enums\ValidationMode;

/**
 * Immutable typed configuration mapped ONCE from host config in the framework adapter
 * and injected into core and adapter services (P1 & P7: zero runtime config reads).
 */
final readonly class StudioOptions
{
    /**
     * @param  list<string>  $chromeSections
     * @param  array<string, int>  $liquidLimits
     * @param  array<string, string>  $assetMimeTypes
     */
    public function __construct(
        public string $previewScriptPath = 'vendor/pagekit-studio/preview-client.js',
        public string $hashPrefix = 'studio',
        public string $eventPrefix = 'studio',
        public string $stylePrefix = 'studio-style-',
        public string $themeTokensStyleId = 'studio-theme-tokens',
        public string $defaultTitle = 'Site',
        public array $chromeSections = ['header', 'footer'],
        public string $pageSchemaId = 'https://pagekit-studio.dev/spec/page.schema.json',
        public ?string $themeAssetsPath = null,
        public string $defaultThemeId = 'default',
        public ?string $defaultThemePath = null,
        public string $cspFrameAncestors = "'self'",
        public string $cspExtraScriptSrc = '',
        public string $cspExtraStyleSrc = '',
        public string $throttle = '120,1',
        public string $apiBaseUrl = '/studio',
        public array $liquidLimits = [],
        public array $assetMimeTypes = [],
        public ValidationMode $draftValidationMode = ValidationMode::Sanitize,
        public ValidationMode $publishValidationMode = ValidationMode::Off,
    ) {}

    /**
     * Build immutable `StudioOptions` from a raw config array.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw, string $appName = 'Site', ?string $defaultThemesRoot = null): self
    {
        $csp = is_array($raw['csp'] ?? null) ? $raw['csp'] : [];
        $liquid = is_array($raw['liquid'] ?? null) ? $raw['liquid'] : [];
        $rawLimits = is_array($liquid['limits'] ?? null) ? $liquid['limits'] : [];
        $limits = [];

        foreach ($rawLimits as $key => $val) {
            if (is_string($key) && is_numeric($val)) {
                $limits[$key] = max(1, (int) $val);
            }
        }

        $rawMime = is_array($raw['asset_mime_types'] ?? null) ? $raw['asset_mime_types'] : [];
        $mimeTypes = [];

        foreach ($rawMime as $ext => $mime) {
            if (is_string($ext) && is_string($mime)) {
                $mimeTypes[$ext] = $mime;
            }
        }

        $themeId = is_string($raw['default_theme'] ?? null) && $raw['default_theme'] !== ''
            ? $raw['default_theme']
            : 'default';

        $themePath = is_string($raw['default_theme_path'] ?? null) && $raw['default_theme_path'] !== ''
            ? $raw['default_theme_path']
            : ($defaultThemesRoot !== null ? rtrim($defaultThemesRoot, '/\\').DIRECTORY_SEPARATOR.$themeId : null);

        $defaultTitle = is_string($raw['default_title'] ?? null) && $raw['default_title'] !== ''
            ? $raw['default_title']
            : $appName;

        $validation = is_array($raw['validation'] ?? null) ? $raw['validation'] : [];
        $draftValidationMode = ValidationMode::fromConfig($validation['draft_mode'] ?? null, ValidationMode::Sanitize);
        $publishValidationMode = ValidationMode::fromConfig($validation['publish_mode'] ?? null, ValidationMode::Off);

        return new self(
            previewScriptPath: is_string($raw['preview_script_path'] ?? null) ? $raw['preview_script_path'] : 'vendor/pagekit-studio/preview-client.js',
            hashPrefix: is_string($raw['hash_prefix'] ?? null) ? $raw['hash_prefix'] : 'studio',
            eventPrefix: is_string($raw['event_prefix'] ?? null) ? $raw['event_prefix'] : 'studio',
            stylePrefix: is_string($raw['style_prefix'] ?? null) ? $raw['style_prefix'] : 'studio-style-',
            themeTokensStyleId: is_string($raw['theme_tokens_style_id'] ?? null) ? $raw['theme_tokens_style_id'] : 'studio-theme-tokens',
            defaultTitle: $defaultTitle,
            chromeSections: is_array($raw['chrome_sections'] ?? null) ? array_values(array_filter($raw['chrome_sections'], 'is_string')) : ['header', 'footer'],
            pageSchemaId: is_string($raw['page_schema_id'] ?? null) ? $raw['page_schema_id'] : 'https://pagekit-studio.dev/spec/page.schema.json',
            themeAssetsPath: is_string($raw['theme_assets_path'] ?? null) && $raw['theme_assets_path'] !== '' ? $raw['theme_assets_path'] : null,
            defaultThemeId: $themeId,
            defaultThemePath: $themePath,
            cspFrameAncestors: is_string($csp['frame_ancestors'] ?? null) ? $csp['frame_ancestors'] : "'self'",
            cspExtraScriptSrc: is_string($csp['extra_script_src'] ?? null) ? $csp['extra_script_src'] : '',
            cspExtraStyleSrc: is_string($csp['extra_style_src'] ?? null) ? $csp['extra_style_src'] : '',
            throttle: is_string($raw['throttle'] ?? null) ? $raw['throttle'] : '120,1',
            apiBaseUrl: is_string($raw['api_base_url'] ?? null) ? $raw['api_base_url'] : '/studio',
            liquidLimits: $limits,
            assetMimeTypes: $mimeTypes,
            draftValidationMode: $draftValidationMode,
            publishValidationMode: $publishValidationMode,
        );
    }
}
