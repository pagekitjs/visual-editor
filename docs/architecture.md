# Architecture

1. **Single contract (`spec/`):** Document schema, patch operations, and block manifest definitions are language-agnostic JSON Schemas. **Laravel PHP**, **Laravel Go**, **Laravel Rust**, and **Vue** all validate against the shared fixtures in `spec/fixtures/`.
2. **Frontend studio (`packages/vue`):** Owns the visual editor shell, plugins (`chrome`, `liquid-preview`, `theme-settings`, `url-state`, `properties`, `media`), HTTP bridge adapters, and the compiled `preview-runtime.iife.js` script.
3. **Laravel backend family:**
   - **`packages/laravel-php` (`Laravel PHP`):** Standard `Illuminate\Support\ServiceProvider` auto-discovery, publishes config and `resources/dist`.
   - **`packages/laravel-go` (`Laravel Go`):** Implements `laravel.Package` via `Register(r *laravel.Registrar)` and registers routes, middleware, views, assets, migrations, and commands through the registrar.
   - **`packages/laravel-rust` (`Laravel Rust`):** Depends on `laravel-rust` with `default-features = false` (opting into `inertia`, `minijinja`, `database` only via Cargo features) and registers integration hooks via `StudioServiceProvider`.
4. **Asset sync:** Run `bun run sync:preview` after building `packages/vue` to copy `preview-runtime.iife.js` into all three backend packages (`packages/laravel-php/resources/dist/`, `packages/laravel-go/assets/`, `packages/laravel-rust/assets/`).
