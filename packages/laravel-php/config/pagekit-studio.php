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
    | Default Page Title & Chrome Sections
    |--------------------------------------------------------------------------
    */
    'default_title' => null,
    'chrome_sections' => ['header', 'footer'],
    'page_schema_id' => 'https://pagekit-studio.dev/spec/page.schema.json',

    /*
    |--------------------------------------------------------------------------
    | Host Font Catalogue, Theme Assets Path & Asset Contributors
    |--------------------------------------------------------------------------
    |
    | Set `theme_assets_path` to an absolute directory containing themes or a
    | single theme's `assets/` files. When null, ThemeAssetController resolves
    | assets via `ThemeStorage` or `resources/themes/{theme}/assets`.
    |
    */
    'fonts' => [],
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
    |
    | Register host-application `DropProvider` classes to expose domain-specific
    | Liquid drops (e.g. `document`, `workspace`, `product`, `member`, `post`).
    | Each class is resolved from the Laravel container, automatically whitelisted
    | in Liquid's TemplatePolicy, injected into renders, and exported in DropCatalog.
    |
    */
    'drop_providers' => [],

    /*
    |--------------------------------------------------------------------------
    | Liquid Sandbox Resource Limits
    |--------------------------------------------------------------------------
    |
    | Tune the default `0x15f/liquid` resource limits applied when rendering
    | Liquid templates. Any omitted key falls back to the factory defaults.
    |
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
