# Monorepo Architecture

Pagekit Studio is a standalone, contract-first monorepo providing a unified visual theme and document studio across the Laravel ecosystem.

## Package Boundaries

1. **Single Contract (`spec/`):**
   - `page.schema.json` — Page document shape (recursive nested blocks up to depth 8, static blocks).
   - `region.schema.json` — Shared multi-section regions (`header`, `footer`).
   - `patch-ops.schema.json` — Atomic document mutations with `parent_path` support.
   - `manifest.schema.json` — Compiled block manifest definitions (icons, previews, `provides`).
   - `theme.schema.json` — Theme package manifest (`theme.json` v3: `tokens.prefix`, `assets`, `lint`).
2. **Frontend Studio (`packages/vue`):** Owns the visual editor shell (`@pagekitjs/visual-studio`), plugins (`chrome`, `liquid-preview`, `theme-settings`, `url-state`, `properties`, `media`), HTTP bridge adapters, and the compiled `preview-runtime.iife.js` script.
3. **Laravel Backend Family:**
   - **`packages/laravel-php` (`pagekitjs/studio-php`):** Framework-free pure-PHP core (`src/Rendering/`, `src/Themes/`, `src/Pages/`, `src/Assets/`, `src/Services/`, `src/Contracts/`) cleanly separated from a thin Laravel adapter (`src/Laravel/`). Enforced by automated architecture tests (zero `Illuminate\*` imports in core).
     - **Single Styles Pipeline:** `ThemeStyles` compiles tokens + optional `snippets/theme-styles.liquid` identically for initial page render and live editor updates.
     - **Theme-Owned Assets:** `AssetCollector` merges theme manifest assets, per-section/per-block assets, and host `AssetContributor` hooks into `{{ content_for_header }}` and `{{ content_for_footer }}` with zero engine-injected platform CSS.
     - **Thin Host Ports:** Hosts bind `PageStore` and `ThemeSettingsStore` (plus optional `ThemeResolver`, `RenderContextProvider`, `MenuResolver`, `TenantContext`); `PageService`, `PreviewService`, and `EditorBootstrap` own concurrency, Draft vs. Strict validation, and rendering.
   - **`packages/laravel-go` & `packages/laravel-rust`:** Stubbed against `spec/` and pending parity for `spec/theme.schema.json` and v3 theme manifest features.
4. **Asset Sync:** Run `bun run sync:preview` after building `packages/vue` to copy `preview-runtime.iife.js` byte-identically into all three backend packages.

## Contract-First Parity

Any change to the document shape, patch operations, block manifest, theme manifest, or preview `postMessage` protocol starts in `spec/` (schema + fixtures) and propagates across `@pagekitjs/visual-studio`, `laravel-php`, `laravel-go`, and `laravel-rust`.
