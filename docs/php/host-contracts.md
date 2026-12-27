# Host Contracts

## Decoupled Architecture

Pagekit Studio stays completely decoupled from your database schema, tenancy model, and authentication. Bind your application's contract implementations inside `AppServiceProvider::register()`:

```php
use PagekitStudio\Laravel\Contracts\MenuResolver;
use PagekitStudio\Laravel\Contracts\PageRepository;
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

    // Optional: bind TenantContext only if your application is multi-tenant
    $this->app->singleton(TenantContext::class, AppTenantContext::class);
    $this->app->singleton(SectionSchemaRepository::class, AppSectionSchemaRepository::class);
    $this->app->singleton(PageRepository::class, AppPageRepository::class);
    $this->app->singleton(ThemeSettingsRepository::class, AppThemeSettingsRepository::class);
    $this->app->singleton(SectionRenderer::class, AppSectionRenderer::class);
    $this->app->singleton(MenuResolver::class, AppMenuResolver::class);
}
```

## Contract Responsibilities

| Contract | Required | Purpose |
|---|---|---|
| `TenantContext` | Optional | Defaults to `SingleTenantContext`; bind your own for multi-tenant isolation |
| `SectionSchemaRepository` | Yes | Returns compiled section schemas for a given `$themeVersion` |
| `PageRepository` | For `Route::studio()` | Loads state, validates & applies `PatchEngine` ops with `base_version` concurrency, publishes drafts |
| `ThemeSettingsRepository` | For `Route::studio()` | Persists global theme tokens and chrome section (`header_section`, `footer_section`) overrides |
| `SectionRenderer` | For `Route::studio()` | Delegates full preview frame, incremental section renders, and live token CSS to `WebLiquidRenderer` |
| `MenuResolver` | Optional | Resolves `link_list` handles into `MenuDrop` trees |
| `ThemeStorage` | Optional | Defaults to `FilesystemThemeStorage`; swap to `LocalDirectoryThemeStorage` or `CompositeThemeStorage` |

::: warning Optimistic Concurrency
Your `PageRepository` implementation must verify `base_version` on every `POST {documentId}/ops` mutation and return HTTP `409 Conflict` when the document has been modified concurrently. The Vue studio automatically rebases via `GET {documentId}/state`.
:::
