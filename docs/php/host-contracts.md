# Host Contracts

## Decoupled Ports & Package-Owned Services

Pagekit Studio keeps your host application thin and decoupled from the rendering engine, patch engine, and schema compilation. You implement **persistence ports**; the package owns **orchestration**:

- `PageService` owns optimistic concurrency (`base_version`), atomic `PatchEngine` application, and Draft vs. Strict validation.
- `PreviewService` builds `RenderRequest` in one place for editor preview frames, partial section re-renders, live theme styles, and public pages.
- `EditorBootstrap` (exposed via `Studio::editor($pageId)`) assembles the slim editor bootstrap payload (omitting duplicated section schemas when the block manifest is present).

Bind your persistence ports inside `AppServiceProvider::register()`:

```php
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;

public function register(): void
{
    // Serve themes from resources/themes/ (or use FilesystemThemeStorage / CompositeThemeStorage)
    $this->app->singleton(ThemeStorage::class, static fn (): ThemeStorage => new LocalDirectoryThemeStorage(
        resource_path('themes'),
    ));

    // Required persistence ports (typically ~30–60 lines each)
    $this->app->singleton(PageStore::class, EloquentPageStore::class);
    $this->app->singleton(ThemeSettingsStore::class, EloquentThemeSettingsStore::class);

    // Optional host ports
    $this->app->singleton(TenantContext::class, AppTenantContext::class);
    $this->app->singleton(RenderContextProvider::class, AppRenderContextProvider::class);
    $this->app->singleton(MenuResolver::class, AppMenuResolver::class);
}
```

## Opening the Editor & Serving Live Pages

Your controller stays minimal:

```php
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Services\PreviewService;

class StudioPageController extends Controller
{
    public function show(Page $page): InertiaResponse
    {
        return Inertia::render('Studio/Editor', [
            'studio' => Studio::editor((string) $page->id)->toArray(),
        ]);
    }

    public function publicPreview(Page $page, TenantContext $tenant, PreviewService $preview): Response
    {
        return response($preview->renderLivePage($tenant, (string) $page->id), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
```

## Contract Responsibilities

| Contract | Required | Default | Purpose |
|---|---|---|---|
| `PageStore` | Yes | — | `find`, `list`, row-locked `transaction`, `saveDraft`, `publish` returning immutable `StoredPage` DTOs |
| `ThemeSettingsStore` | Yes | — | `get` and `put` tenant-scoped global theme settings and region overrides |
| `ThemeResolver` | Optional | `StaticThemeResolver` | Resolves the active `ActiveTheme` (`themeId`, `version`, `filesPath`) for a tenant/page |
| `RenderContextProvider` | Optional | `NullRenderContextProvider` | Supplies domain facts (`context()`) for Liquid drops and editor entity `pickers()` |
| `TenantContext` | Optional | `SingleTenantContext` | Identifies the active tenant and checks authorization abilities (`can()`) |
| `MenuResolver` | Optional | `null` | Resolves `link_list` handles into `MenuDrop` trees |
| `ThemeStorage` | Optional | `FilesystemThemeStorage` | Reads/writes theme packages from local directories, Laravel disks, database, or composite layers |

## Draft vs. Strict Validation

`PageService` uses two validation modes via `PageValidator`:

- **Draft saves (`POST {pageId}/ops`):** `ValidationMode::Draft` blocks only structural or security hazards (unsafe `javascript:`/`data:` URLs, missing `sections`, unknown section types, nesting depth > 8). Soft content issues (e.g., an empty required field on a newly duplicated block) are returned as non-blocking `warnings` so editing never stalls.
- **Publishing (`POST {pageId}/publish`):** `ValidationMode::Strict` enforces full schema completeness before promoting draft content to published content.

::: warning Row Locking & Concurrency
Your `PageStore::transaction()` implementation must acquire a write lock on the page row (e.g. `lockForUpdate()`) before invoking the callback. `PageService` checks `base_version` inside that lock and returns HTTP `409 Conflict` on concurrent edits so the Vue studio can rebase cleanly.
:::
