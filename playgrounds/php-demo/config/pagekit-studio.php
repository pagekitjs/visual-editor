<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Preview Runtime Script Path
    |--------------------------------------------------------------------------
    |
    | Public asset path to the compiled @pagekitjs/visual-studio preview runtime.
    | Publishable via: php artisan vendor:publish --tag=pagekit-studio-assets
    |
    */
    'preview_script_path' => 'vendor/pagekit-studio/preview-client.js',

    /*
    |--------------------------------------------------------------------------
    | Handshake & DOM Lifecycle Event Prefixes
    |--------------------------------------------------------------------------
    */
    'hash_prefix' => 'studio',
    'event_prefix' => 'studio',

    /*
    |--------------------------------------------------------------------------
    | Style Tag Identifiers
    |--------------------------------------------------------------------------
    */
    'style_prefix' => 'studio-style-',
    'theme_tokens_style_id' => 'studio-theme-tokens',

    /*
    |--------------------------------------------------------------------------
    | Default Theme, API Base URL, Page Title & Chrome Sections
    |--------------------------------------------------------------------------
    */
    'default_theme' => 'default',
    'default_theme_path' => null,
    'api_base_url' => '/studio/api',
    'default_title' => null,
    'chrome_sections' => ['header', 'footer'],
    'page_schema_id' => 'https://pagekit-studio.dev/spec/page.schema.json',

    /*
    |--------------------------------------------------------------------------
    | Theme Assets Path & Asset Contributors
    |--------------------------------------------------------------------------
    |
    | Set `theme_assets_path` to an absolute directory containing themes or a
    | single theme's `assets/` files. When null, ThemeAssetController resolves
    | assets via `ThemeStorage` or `resources/themes/{theme}/assets`.
    |
    */
    'theme_assets_path' => null,
    'asset_contributors' => [],

    /*
    |--------------------------------------------------------------------------
    | Tenant-Aware Theme Storage (Filesystem / Database / Composite)
    |--------------------------------------------------------------------------
    */
    'theme_storage' => [
        'disk' => env('STUDIO_THEME_DISK', 'local'),
        'root' => 'pagekit-studio',
        'tenants_prefix' => 'tenants',
        'shared_prefix' => 'shared',
        'register_block_source' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Block Manifest Cache
    |--------------------------------------------------------------------------
    */
    'manifest_cache' => [
        'enabled' => true,
        'store' => null,
        'ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Declarative Static Block Definitions (optional)
    |--------------------------------------------------------------------------
    */
    'blocks' => [],

    /*
    |--------------------------------------------------------------------------
    | Custom Liquid Drop Providers (optional)
    |--------------------------------------------------------------------------
    */
    'drop_providers' => [],

    /*
    |--------------------------------------------------------------------------
    | Dynamic Backend Data Source Providers (optional)
    |--------------------------------------------------------------------------
    |
    | Classes implementing `PagekitStudio\Contracts\DynamicSourceProvider`
    | exposed to `list` property fields via the database icon picker.
    |
    */
    'dynamic_sources' => [],

    /*
    |--------------------------------------------------------------------------
    | Liquid Sandbox Resource Limits
    |--------------------------------------------------------------------------
    */
    'liquid' => [
        'limits' => [
            'render_length_limit' => 524_288,
            'render_score_limit' => 50_000,
            'assign_score_limit' => 262_144,
            'cumulative_render_score_limit' => 250_000,
            'cumulative_assign_score_limit' => 1_048_576,
            'intermediate_bytes_limit' => 2_097_152,
            'collection_size_limit' => 1_000,
            'render_time_limit_ms' => 5_000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Page Save & Publish Validation Modes
    |--------------------------------------------------------------------------
    |
    | Controls how `PageService` handles validation during visual editor saves
    | and publishing. Supported values:
    | - 'sanitize' (default for drafts): auto-repairs minor structural drift and
    |   sanitizes unsafe HTML/URLs/CSS in-place without blocking saves (422).
    | - 'draft': blocks structural & security errors (422); schema rules warn.
    | - 'strict': enforces full theme schema compliance (422 on any violation).
    | - 'off' (or false): skips PageValidator/PageSanitizer (Liquid still escapes).
    |
    */
    'validation' => [
        'draft_mode' => env('STUDIO_VALIDATION_DRAFT_MODE', 'sanitize'),
        'publish_mode' => env('STUDIO_VALIDATION_PUBLISH_MODE', 'off'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy for Preview Iframes
    |--------------------------------------------------------------------------
    */
    'csp' => [
        'frame_ancestors' => "'self'",
        'extra_script_src' => '',
        'extra_style_src' => '',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Rate Limit for Preview, Manifest & Section Render Routes
    |--------------------------------------------------------------------------
    */
    'throttle' => '120,1',
];
