# Installation & Host Integration Guide

This guide walks through installing `pagekit-studio/laravel-php` and `@pagekit-studio/vue` into a Laravel application, publishing the starter theme stub, binding host contracts, registering custom Liquid drops, and mounting the visual theme editor.

For a complete, runnable reference implementation, see `playgrounds/php-demo` in this repository.

---

## 1. Install Packages

### Backend (Laravel PHP)

```bash
composer require pagekit-studio/laravel-php
```

> **Note (`0x15f/liquid` v0.2.x):** `0x15f/liquid` declares a non-existent `Keepsuit\Liquid\Laravel\LiquidServiceProvider` in its `composer.json` auto-discovery. Add `"0x15f/liquid"` to `extra.laravel.dont-discover` in your host `composer.json`:
>
> ```json
> "extra": {
>     "laravel": {
>         "dont-discover": ["0x15f/liquid"]
>     }
> }
> ```

### Frontend (Vue 3 / Inertia)

```bash
npm install @pagekit-studio/vue
```

---

## 2. Run the Installer (Config, Preview Runtime & Starter Theme)

Run the built-in Artisan installer to publish configuration, the self-hosted preview runtime script, and copy the bundled starter theme stub into `resources/themes/default`:

```bash
php artisan pagekit-studio:install
```

### Installer Options

| Option | Default | Description |
|---|---|---|
| `--theme=default` | `default` | Starter theme stub folder inside the package to copy |
| `--theme-path=` | `resources/themes/{theme}` | Custom destination directory for the starter theme |
| `--without-theme` | `false` | Skip copying the starter theme stub |
| `--force` | `false` | Overwrite existing published config, assets, and theme directory |

You can also publish individual tags manually via `vendor:publish`:

```bash
php artisan vendor:publish --tag=pagekit-studio-config
php artisan vendor:publish --tag=pagekit-studio-assets
php artisan vendor:publish --tag=pagekit-studio-theme
```

### Key Configuration Options (`config/pagekit-studio.php`)

| Key | Default | Purpose |
|---|---|---|
| `preview_script_path` | `'vendor/pagekit-studio/preview-client.js'` | Public path to the compiled preview runtime IIFE |
| `hash_prefix` | `'studio'` | URL hash prefix for iframe origin/session handshake |
| `event_prefix` | `'studio'` | DOM `CustomEvent` prefix (`<prefix>:section:load`, etc.) |
| `style_prefix` | `'studio-style-'` | `<style id="...">` prefix for per-section CSS |
| `theme_tokens_style_id` | `'studio-theme-tokens'` | `<style id="...">` for live theme token overrides (set to `'yp-theme-tokens'` when using the bundled `default` theme) |
| `css_var_prefix` | `'--theme-'` | Allowed CSS custom property prefix (set to `'--yp-'` when using the bundled `default` theme) |
| `default_title` | `null` | Fallback HTML `<title>` (defaults to `config('app.name')`) |
| `chrome_sections` | `['header', 'footer']` | Static global chrome region types |
| `fonts` | `[]` | Host font catalogue exposed to Liquid `font_face` filter |
| `platform_css` | `null` | Optional CSS appended to platform-owned blocks |
| `theme_storage` | `disk: local` | Multi-tenant theme storage driver config |
| `drop_providers` | `[]` | List of host `DropProvider` classes for custom Liquid drops |

---

## 3. Bind Host Contracts

Pagekit Studio stays completely decoupled from your database schema, tenancy model, and authentication. Bind your application's implementations in `AppServiceProvider::register()`:

```php
use PagekitStudio\Laravel\Contracts\DocumentRepository;
use PagekitStudio\Laravel\Contracts\MenuResolver;
use PagekitStudio\Laravel\Contracts\SectionRenderer;
use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Contracts\ThemeSettingsRepository;
use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;
use PagekitStudio\Laravel\Storage\Drivers\LocalDirectoryThemeStorage;

public function register(): void
{
    // Serve themes directly from resources/themes/ (or use FilesystemThemeStorage / CompositeThemeStorage)
    $this->app->singleton(ThemeStorage::class, static fn (): ThemeStorage => new LocalDirectoryThemeStorage(
        resource_path('themes'),
    ));

    $this->app->singleton(TenantContext::class, AppTenantContext::class);
    $this->app->singleton(SectionSchemaRepository::class, AppSectionSchemaRepository::class);
    $this->app->singleton(DocumentRepository::class, AppDocumentRepository::class);
    $this->app->singleton(ThemeSettingsRepository::class, AppThemeSettingsRepository::class);
    $this->app->singleton(SectionRenderer::class, AppSectionRenderer::class);
    $this->app->singleton(MenuResolver::class, AppMenuResolver::class);
}
```

### Contract Responsibilities

| Contract | Required | Purpose |
|---|---|---|
| `TenantContext` | For `Route::studio()` | Resolves the active tenant/workspace ID and optional actor abilities |
| `SectionSchemaRepository` | Yes | Returns compiled section schemas for a given `$themeVersionId` |
| `DocumentRepository` | For `Route::studio()` | Loads state, validates & applies `PatchEngine` ops with `base_version` concurrency, publishes drafts |
| `ThemeSettingsRepository` | For `Route::studio()` | Persists global theme tokens and chrome section (`header_section`, `footer_section`) overrides |
| `SectionRenderer` | For `Route::studio()` | Delegates full preview frame, incremental section renders, and live token CSS to `WebLiquidRenderer` |
| `MenuResolver` | Optional | Resolves `link_list` handles into `MenuDrop` trees |
| `ThemeStorage` | Optional | Defaults to `FilesystemThemeStorage`; swap to `LocalDirectoryThemeStorage` or `CompositeThemeStorage` |

---

## 4. Register Custom Liquid Drops

Core engine drops (`theme`, `section`, `block`, `color`, `menu`) are built into the package. Domain-specific drops (`document`, `workspace`, `product`, `member`, `post`, `cart`, etc.) belong to your application and are registered via `DropProvider` or `Studio::drop(...)`.

See [LIQUID_DROPS.md](./LIQUID_DROPS.md) for the complete developer guide and code examples.

---

## 5. Register Routes & Mount the Vue Editor

Use the `Route::studio()` macro inside any domain, prefix, or middleware group:

```php
Route::prefix('{workspace}')
    ->middleware(['web', 'auth', 'verified'])
    ->group(function (): void {
        Route::studio(
            prefix: 'studio/api',
            middleware: [],
            namePrefix: 'workspace.studio.',
        );
    });
```

### Registered Studio API Endpoints

| Method & URI | Route Name | Purpose |
|---|---|---|
| `GET {documentId}/manifest` | `manifest` | Resolved `BlockManifest` with `ETag` caching |
| `GET {documentId}/preview-frame` | `preview-frame` | Full CSP-nonced preview iframe HTML with injected preview runtime |
| `POST {documentId}/render-sections` | `render-sections` | Incremental `{ html, css, js }` morphdom effects payload |
| `GET {documentId}/state` | `state` | Latest document state for external sync / 409 conflict rebase |
| `POST {documentId}/ops` | `ops` | Atomic patch operations with `base_version` optimistic concurrency |
| `POST {documentId}/publish` | `publish` | Publish the document draft |
| `PATCH theme-settings` | `theme-settings` | Persist global theme tokens and chrome sections |

The package also registers the public theme asset route:

- `GET /_theme/{digest}/assets/{path}` (`studio.theme-asset`) with immutable caching and path-traversal protection.

### Mounting `<PagekitStudio>` in Vue / Inertia

Ensure your root Blade layout (`resources/views/app.blade.php`) includes a CSRF meta tag:

```html
<meta name="csrf-token" content="{{ csrf_token() }}">
```

Pass a `StudioBootstrap::toArray()` payload from your controller to your Inertia Vue page:

```vue
<script setup lang="ts">
import { PagekitStudio, createHttpBridge } from '@pagekit-studio/vue';
import '@pagekit-studio/vue/style.css';
import { computed } from 'vue';

const props = defineProps<{ studio: Record<string, any> }>();

const bridge = computed(() =>
    createHttpBridge({
        baseUrl: props.studio.endpoints?.baseUrl ?? '/studio/api',
    }),
);
</script>

<template>
    <PagekitStudio
        :key="`${studio.document.id}:${studio.theme?.version_id ?? ''}`"
        :bridge="bridge"
        :document="studio.document"
        :theme="studio.theme"
        :manifest="studio.manifest ?? null"
        :chrome-sections="studio.chromeSections ?? {}"
        :documents="studio.documents ?? []"
        :pickers="studio.pickers ?? {}"
        :config="studio.config ?? {}"
    />
</template>
```
