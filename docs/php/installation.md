# Installation

## Meet Pagekit Studio

Pagekit Studio for Laravel PHP (`pagekitjs/studio-php`) pairs with `@pagekitjs/visual-studio` to bring a full visual theme and document editor into any Laravel application — completely decoupled from your database schema, tenancy model, and authentication.

For a complete, runnable reference implementation, see `playgrounds/php-demo` in the monorepo.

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
| `GET {documentId}/manifest` | `manifest` | Resolved `BlockManifest` with `ETag` caching |
| `GET {documentId}/preview-frame` | `preview-frame` | Full CSP-nonced preview iframe HTML with injected preview runtime |
| `POST {documentId}/render-sections` | `render-sections` | Incremental `{ html, css, js }` morphdom effects payload |
| `GET {documentId}/state` | `state` | Latest document state for external sync / 409 conflict rebase |
| `POST {documentId}/ops` | `ops` | Atomic patch operations with `base_version` optimistic concurrency |
| `POST {documentId}/publish` | `publish` | Publish the document draft |
| `PATCH theme-settings` | `theme-settings` | Persist global theme tokens and chrome sections |

The package also registers the public theme asset route:

- `GET /_theme/{digest}/assets/{path}` (`studio.theme-asset`) with immutable caching and path-traversal protection.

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

## Next Steps

- Configure package options in [Configuration](/php/configuration).
- Bind your application's repositories in [Host Contracts](/php/host-contracts).
- Expose domain objects to templates with [Custom Liquid Drops](/php/liquid-drops).
- Build your first theme with the [Theme Creation Guide](/php/themes).
