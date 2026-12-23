# Installation & Host Integration

## 1. Install & Publish

```bash
composer require pagekit-studio/laravel-php
php artisan vendor:publish --tag=pagekit-studio-config
php artisan vendor:publish --tag=pagekit-studio-assets
```

`config/pagekit-studio.php` controls all host-specific identifiers so the package stays completely brand-agnostic:

| Key | Default | Purpose |
|---|---|---|
| `preview_script_path` | `'vendor/pagekit-studio/preview-client.js'` | Public path to the compiled preview runtime IIFE |
| `hash_prefix` | `'studio'` | URL hash prefix for iframe origin/session handshake |
| `event_prefix` | `'studio'` | DOM `CustomEvent` prefix (`<prefix>:section:load`, etc.) |
| `style_prefix` | `'studio-style-'` | `<style id="...">` prefix for per-section CSS |
| `theme_tokens_style_id` | `'studio-theme-tokens'` | `<style id="...">` for live theme token overrides |
| `css_var_prefix` | `'--theme-'` | Allowed CSS custom property prefix (e.g. `'--yp-'`) |
| `default_title` | `null` | Fallback HTML `<title>` (defaults to `config('app.name')`) |
| `chrome_sections` | `['header', 'footer']` | Static global chrome region types |
| `fonts` | `[]` | Host font catalogue exposed to Liquid `font_face` filter |
| `platform_css` | `null` | Optional CSS appended to platform-owned blocks |
| `theme_storage` | `disk: local` | Multi-tenant theme storage driver config |

## 2. Bind Host Contracts

In your `AppServiceProvider::register()` (or dedicated module provider), bind your application's implementations:

| Contract | Required | Purpose |
|---|---|---|
| `PagekitStudio\Laravel\Contracts\SectionSchemaRepository` | Yes | Returns compiled section schemas for a given `$themeVersionId` |
| `PagekitStudio\Laravel\Contracts\TenantContext` | For `Route::studio()` | Resolves the active tenant/workspace ID |
| `PagekitStudio\Laravel\Contracts\DocumentRepository` | For `Route::studio()` | Loads state, applies patch ops, publishes documents |
| `PagekitStudio\Laravel\Contracts\ThemeSettingsRepository` | For `Route::studio()` | Persists theme token/settings overrides |
| `PagekitStudio\Laravel\Contracts\SectionRenderer` | For `Route::studio()` | Renders preview frame and partial section HTML |
| `PagekitStudio\Laravel\Contracts\MenuResolver` | Optional | Resolves `link_list` handles into `MenuDrop` trees |
| `PagekitStudio\Laravel\Storage\Contracts\ThemeStorage` | Optional | Defaults to `FilesystemThemeStorage` |

## 3. Register Routes

Use the `Route::studio()` macro inside any domain/prefix/middleware group:

```php
Route::prefix('{workspace}')
    ->middleware(['web', 'auth', 'verified'])
    ->group(function (): void {
        Route::studio(
            prefix: 'studio',
            middleware: [],
            namePrefix: 'workspace.studio.',
        );
    });
```

Registered endpoints:

- `GET {documentId}/manifest` — Resolved `BlockManifest` with `ETag` caching
- `GET {documentId}/preview-frame` — Full CSP-nonced preview iframe HTML
- `POST {documentId}/render-sections` — Partial-section `{ html, css, js }` effects payload
- `GET {documentId}/state` — Latest document state for external sync / conflict rebase
- `POST {documentId}/ops` — Atomic patch operations with `base_version` concurrency
- `POST {documentId}/publish` — Publish the document draft
- `PATCH theme-settings` — Persist workspace theme settings

The package also registers the public theme asset route:

- `GET /_theme/{digest}/assets/{path}` (`studio.theme-asset`) with immutable caching and path-traversal protection.
