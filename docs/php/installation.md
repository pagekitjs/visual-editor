# Installation

## Meet Pagekit Studio

Pagekit Studio for Laravel PHP (`pagekitjs/studio-php`) pairs with `@pagekitjs/visual-studio` to bring a full visual theme and page editor into any Laravel application — completely decoupled from your database schema, tenancy model, and authentication.

## Installing Packages

### Backend (Laravel PHP)

Install the Composer package:

```bash
composer require pagekitjs/studio-php
```

`StudioServiceProvider` is auto-discovered via `composer.json`.

::: warning Note for `0x15f/liquid` v0.2.x
`0x15f/liquid` declares a non-existent `Keepsuit\Liquid\Laravel\LiquidServiceProvider` in its `composer.json` auto-discovery. Add `"0x15f/liquid"` to `extra.laravel.dont-discover` in your host `composer.json`:

```json
"extra": {
    "laravel": {
        "dont-discover": ["0x15f/liquid"]
    }
}
```
:::

### Frontend (Vue 3 / Inertia)

Install the Vue 3 studio package:

```bash
npm install @pagekitjs/visual-studio
```

## Running the Installer

Run the built-in Artisan installer to publish configuration, the self-hosted preview runtime script, and copy the bundled starter theme stub into `resources/themes/default`:

```bash
php artisan pagekit-studio:install
```

You can also publish individual tags manually via `vendor:publish`:

```bash
php artisan vendor:publish --tag=pagekit-studio-config
php artisan vendor:publish --tag=pagekit-studio-assets
php artisan vendor:publish --tag=pagekit-studio-theme
```

See [Configuration](/php/configuration) for all installer flags and `config/pagekit-studio.php` options.

## Registering Routes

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
| `GET {pageId}/manifest` | `manifest` | Resolved `BlockManifest` with `ETag` caching |
| `GET {pageId}/preview-frame` | `preview-frame` | Full CSP-nonced preview iframe HTML with injected preview runtime |
| `POST {pageId}/render-sections` | `render-sections` | Incremental `{ html, css, js }` morphdom effects payload |
| `GET {pageId}/state` | `state` | Latest page state for external sync / 409 conflict rebase |
| `POST {pageId}/ops` | `ops` | Atomic patch operations with `base_version` optimistic concurrency |
| `POST {pageId}/publish` | `publish` | Publish the active page draft |
| `PATCH theme-settings` | `theme-settings` | Persist global theme tokens and shared region overrides |
| `GET links` | `links` | Categorized Link picker categories & live category item refresh (`?category=&q=`) |
| `GET dynamic-sources` | `dynamic-sources` | Registered dynamic backend data sources for `list` fields (`?category=&kind=&q=`) |

The package also registers the public theme asset routes:

- `GET /_theme/{theme}/{digest}/assets/{path}` (`studio.theme-asset`) — immutable digest-busted asset delivery.
- `GET /_theme/{theme}/assets/{path}` (`studio.theme-asset.stable`) — stable `ETag`-cached asset delivery.

## Mounting `<PagekitStudio>` in Vue / Inertia

Ensure your root Blade layout (`resources/views/app.blade.php`) includes a CSRF meta tag:

```html
<meta name="csrf-token" content="{{ csrf_token() }}">
```

Pass a `StudioBootstrap::toArray()` payload from your controller to your Inertia Vue page:

```vue
<script setup lang="ts">
import { PagekitStudio, createHttpBridge } from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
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
        :key="`${studio.page.id}:${studio.theme?.version_id ?? ''}`"
        :bridge="bridge"
        :page="studio.page"
        :theme="studio.theme"
        :manifest="studio.manifest ?? null"
        :regions="studio.regions ?? {}"
        :theme-presets="studio.themePresets ?? []"
        :pages="studio.pages ?? []"
        :pickers="studio.pickers ?? {}"
        :link-categories="studio.linkCategories ?? []"
        :dynamic-source-categories="studio.dynamicSourceCategories ?? []"
        :config="studio.config ?? {}"
    />
</template>
```

## Next Steps

- Configure package options in [Configuration](/php/configuration).
- Bind your application's repositories in [Host Contracts](/php/host-contracts).
- Expose domain objects to templates with [Custom Liquid Drops](/php/liquid-drops).
- Build your first theme with the [Theme Creation Guide](/php/themes).
