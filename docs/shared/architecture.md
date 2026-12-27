# Monorepo Architecture

Pagekit Studio is a standalone, contract-first monorepo providing a unified visual theme and document studio across the Laravel ecosystem.

## Package Boundaries

1. **Single Contract (`spec/`):** Document schema (`page.schema.json`, supporting recursive nested blocks up to depth 8 and static blocks), shared multi-section regions (`region.schema.json`), patch operations (`patch-ops.schema.json` with `parent_path`), and block manifest definitions (`manifest.schema.json` with schema-driven icons, previews, and `provides`) are language-agnostic JSON Schemas.
2. **Frontend Studio (`packages/vue`):** Owns the visual editor shell (`@pagekitjs/visual-studio`), plugins (`chrome`, `liquid-preview`, `theme-settings`, `url-state`, `properties`, `media`), HTTP bridge adapters, and the compiled `preview-runtime.iife.js` script.
3. **Laravel Backend Family:**
   - **`packages/laravel-php` (`pagekitjs/studio-php`):** Standard `Illuminate\Support\ServiceProvider` auto-discovery, Artisan installer, sandboxed Liquid renderer (`{% region %}`, `{% content_for 'block' %}`, `{% content_for 'blocks' %}`, `@path.to.value` dynamic sources), and `Route::studio()` macro.
   - **`packages/laravel-go` & `packages/laravel-rust`:** Stubbed against `spec/` and deferred until `packages/laravel-php` reaches stable.
4. **Asset Sync:** Run `bun run sync:preview` after building `packages/vue` to copy `preview-runtime.iife.js` byte-identically into all three backend packages.

## Contract-First Parity

Any change to the document shape, patch operations, block manifest, or preview `postMessage` protocol starts in `spec/` (schema + golden fixture) and propagates across `@pagekitjs/visual-studio`, `laravel-php`, `laravel-go`, and `laravel-rust`.
