# Monorepo Architecture

Pagekit Studio is a standalone, contract-first monorepo providing a unified visual theme and document studio across the Laravel ecosystem.

## Package Boundaries

1. **Single Contract (`spec/`):** Document schema, patch operations, and block manifest definitions are language-agnostic JSON Schemas. **Laravel PHP**, **Laravel Go**, **Laravel Rust**, and **Vue** all validate against the shared fixtures in `spec/fixtures/`.
2. **Frontend Studio (`packages/vue`):** Owns the visual editor shell (`@pagekitjs/visual-studio`), plugins (`chrome`, `liquid-preview`, `theme-settings`, `url-state`, `properties`, `media`), HTTP bridge adapters, and the compiled `preview-runtime.iife.js` script.
3. **Laravel Backend Family:**
   - **`packages/laravel-php` (`pagekitjs/studio-php`):** Standard `Illuminate\Support\ServiceProvider` auto-discovery, Artisan installer, sandboxed Liquid renderer, and `Route::studio()` macro.
   - **`packages/laravel-go` (`github.com/pagekit-studio/pagekit-studio/packages/laravel-go`):** Implements `laravel.Package` via `Register(r *laravel.Registrar)` and registers routes, middleware, views, assets, migrations, and commands through the registrar.
   - **`packages/laravel-rust` (`pagekit-studio-laravel`):** Depends on `laravel-rust` with `default-features = false` (opting into `inertia`, `minijinja`, and `database` only via Cargo features) and registers integration hooks via `StudioServiceProvider`.
4. **Asset Sync:** Run `bun run sync:preview` after building `packages/vue` to copy `preview-runtime.iife.js` byte-identically into all three backend packages.

## Contract-First Parity

Any change to the document shape, patch operations, block manifest, or preview `postMessage` protocol starts in `spec/` (schema + golden fixture) and propagates across `@pagekitjs/visual-studio`, `laravel-php`, `laravel-go`, and `laravel-rust`.
