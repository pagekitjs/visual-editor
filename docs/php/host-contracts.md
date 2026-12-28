# Host Contracts

## Decoupled Ports & Package-Owned Services

Pagekit Studio keeps your host application thin and decoupled from the rendering engine, patch engine, and schema compilation. You implement **persistence ports**; the package owns **orchestration**:

- `PageService` owns optimistic concurrency (`base_version`), atomic `PatchEngine` application, and configurable validation/sanitization modes.
- `PreviewService` builds `RenderRequest` in one place for editor preview frames, partial section re-renders, live theme styles, and public pages.
- `EditorBootstrap` (exposed via `Studio::editor($pageId)`) assembles the slim editor bootstrap payload — including `manifest`, `regions`, `pages`, `pickers`, `linkCategories`, and `dynamicSourceCategories`.

Bind your persistence ports inside `AppServiceProvider::register()`:

```php
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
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
    $this->app->singleton(TenantLinkProvider::class, AppTenantLinkProvider::class);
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
| `TenantLinkProvider` | Optional | `LinkProvider` | Supplies categorized links (`Pages`, `Blogs`, `Collections`, etc.) and live category refresh for `LinkField` |
| `DynamicSourceProvider` | Optional | `MenuDynamicSourceProvider` | Registers tenant-scoped backend data sources bindable to `list` fields via the database icon |
| `MenuResolver` | Optional | `null` | Resolves menu handles into `MenuDrop` trees for `link_list` and dynamic `menu:<handle>` list bindings |
| `ThemeStorage` | Optional | `FilesystemThemeStorage` | Reads/writes theme packages from local directories, Laravel disks, database, or composite layers |

## Configurable Validation Modes

`PageService` supports four configurable modes via `config('pagekit-studio.validation.draft_mode')` and `publish_mode`:

- **`sanitize` *(default for draft saves)*:** Never blocks visual editing saves with HTTP 422 on authoring quirks — repairs minor structural drift (`order` mismatches, missing `settings` maps), sanitizes unsafe HTML/URLs/CSS in-place (including nested `list` item subfields) via `PageSanitizer`, and returns non-blocking `warnings`.
- **`draft`:** Blocks structural corruption and security hazards (`unsafe_url`, `disallowed_markup`, `unsafe_css`) with 422; schema authoring rules emit non-blocking `warnings`.
- **`strict`:** Enforces full theme schema completeness (useful for CI, AI/API writes, or `publish_mode => 'strict'`).
- **`off` (or `false`):** Skips `PageValidator`/`PageSanitizer` on saves (Liquid still sandboxes and escapes output at render time).

::: warning Row Locking & Concurrency
Your `PageStore::transaction()` implementation must acquire a write lock on the page row (e.g. `lockForUpdate()`) before invoking the callback. `PageService` checks `base_version` inside that lock and returns HTTP `409 Conflict` on concurrent edits so the Vue studio can rebase cleanly.
:::
