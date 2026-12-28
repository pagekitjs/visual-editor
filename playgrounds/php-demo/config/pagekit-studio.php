<?php

use App\Studio\Drops\DemoDropProvider;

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
    'drop_providers' => [
        DemoDropProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Page Save & Publish Validation Modes
    |--------------------------------------------------------------------------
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
