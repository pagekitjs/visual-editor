# Configuration

## Service Provider & Facade

`pagekitjs/studio-php` auto-discovers its Laravel adapter via Composer:

- **Service Provider:** `PagekitStudio\Laravel\StudioServiceProvider`
- **Facade:** `PagekitStudio\Laravel\Facades\Studio`

The core engine (`PagekitStudio\*` outside `src/Laravel/`) has zero Laravel runtime dependencies and receives its runtime configuration through the immutable `PagekitStudio\Support\StudioOptions` value object.

## Artisan Installer Options

When running `php artisan pagekit-studio:install`, you can customize what gets published:

| Option | Default | Description |
|---|---|---|
| `--theme=default` | `default` | Starter theme stub folder inside the package to copy |
| `--theme-path=` | `resources/themes/{theme}` | Custom destination directory for the starter theme |
| `--without-theme` | `false` | Skip copying the starter theme stub |
| `--force` | `false` | Overwrite existing published config, assets, and theme directory |

## Configuration Reference (`config/pagekit-studio.php`)

After publishing `config/pagekit-studio.php`, you can tailor Pagekit Studio's routes, prefixes, storage, and host extensions:

| Key | Default | Purpose |
|---|---|---|
| `preview_script_path` | `'vendor/pagekit-studio/preview-client.js'` | Public path to the compiled preview runtime IIFE |
| `hash_prefix` | `'studio'` | URL hash prefix for iframe origin/session handshake |
| `event_prefix` | `'studio'` | DOM `CustomEvent` prefix (`<prefix>:section:load`, etc.) |
| `style_prefix` | `'studio-style-'` | `<style id="...">` prefix for per-section CSS |
| `theme_tokens_style_id` | `'studio-theme-tokens'` | `<style id="...">` for live theme token overrides |
| `default_theme` | `'default'` | Active theme ID used by `StaticThemeResolver` when no custom `ThemeResolver` is bound |
| `default_theme_path` | `null` | Optional override path for the default theme (defaults to `resource_path('themes/' . $defaultTheme)`) |
| `api_base_url` | `'/studio'` | Base URL passed into `StudioBootstrap::$endpoints['baseUrl']` (match your `Route::studio(prefix: ...)` prefix) |
| `default_title` | `null` | Fallback HTML `<title>` (defaults to `config('app.name')`) |
| `chrome_sections` | `['header', 'footer']` | Static global chrome region IDs |
| `page_schema_id` | `'https://pagekit-studio.dev/spec/page.schema.json'` | Canonical Page Schema URI identifier |
| `theme_assets_path` | `null` | Optional directory override for `ThemeAssetController` (resolves via `ThemeStorage` or `resources/themes/` when `null`) |
| `asset_contributors` | `[]` | List of host `AssetContributor` classes injecting `<head>`/`<footer>` stylesheets or scripts |
| `theme_storage` | `disk: local, root: pagekit-studio` | Multi-tenant theme storage driver config (`disk`, `root`, `tenants_prefix`, `shared_prefix`, `register_block_source`) |
| `manifest_cache` | `enabled: true, store: null, ttl: 3600` | Cache settings for compiled `BlockManifest` payloads |
| `blocks` | `[]` | Declarative static block definitions |
| `drop_providers` | `[]` | List of host `DropProvider` classes for custom Liquid drops |
| `dynamic_sources` | `[]` | List of host `DynamicSourceProvider` classes for `list` field backend data binding |
| `liquid.limits` | sandbox defaults | Sandboxed Liquid execution limits (`render_length_limit`, `render_score_limit`, `assign_score_limit`, `collection_size_limit`, `render_time_limit_ms`, etc.) |
| `validation.draft_mode` | `'sanitize'` | Draft save validation mode: `'sanitize'` (auto-repair & sanitize without 422), `'draft'`, `'strict'`, or `'off'`/`false` |
| `validation.publish_mode` | `'off'` | Optional publish-time validation gate (`'off'`, `'draft'`, or `'strict'`) |
| `csp` | `frame_ancestors: "'self'"` | Preview iframe CSP settings (`frame_ancestors`, `extra_script_src`, `extra_style_src`) |
| `throttle` | `'120,1'` | Default rate limit for preview, manifest, section render, links, and dynamic-sources routes |

::: tip Theme-Owned Conventions
CSS variable prefixes (`tokens.prefix`), stylesheets, scripts, and lint rules belong in each theme's [`theme.json`](/php/theme-manifest) rather than global app config. This lets multiple themes coexist in the same application without colliding tokens or leaking styles.
:::

## Publishing Note

Composer/Packagist does not install directly from a monorepo subdirectory. When releasing `pagekitjs/studio-php`, `.github/workflows/split-laravel.yml` mirrors `packages/laravel-php/` to a read-only split repository.
