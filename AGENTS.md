# AGENTS.md — Pagekit Studio

Canonical rules, architectural boundaries, and verification requirements for AI coding agents working in **pagekit-studio**. All human and AI contributions must also adhere to [CONTRIBUTING.md](./CONTRIBUTING.md) (Conventional Commits, Changesets for user-facing `@pagekitjs/visual-studio` changes, and PR verification gates).

---

## 1. Context & Scope

**Pagekit Studio** is a standalone, multi-framework monorepo providing a reusable visual theme & document studio for the **Laravel ecosystem**:

- **`packages/vue`** (`@pagekitjs/visual-studio`) — Vue 3.5+ studio UI, plugins, media library, HTTP bridge adapters, and compiled `preview-runtime.iife.js`.
- **`packages/laravel-php`** (`pagekitjs/studio-php`) — [Laravel PHP](https://laravel.com/php) integration (`StudioServiceProvider`, Composer).
- **`packages/laravel-go`** (`github.com/pagekit-studio/pagekit-studio/packages/laravel-go`) — [Laravel Go](https://laravel.com/go) integration (`github.com/laravel/go-framework`, implements `laravel.Package`).
- **`packages/laravel-rust`** (`pagekit-studio-laravel`) — [Laravel Rust](https://laravel.com/rust) integration (`laravel-rust` crate with `default-features = false` + `StudioServiceProvider`).
- **`spec/`** — Language-agnostic JSON Schemas (`document`, `patch-ops`, `manifest`) and shared contract fixtures.

---

## 2. Hard Rules (Strict Follow-Through)

1. **Contract-First Parity:**
   - Any change to the document shape, patch operations, block manifest, or preview `postMessage` protocol **MUST** start in `spec/` (schema + fixture in `spec/fixtures/`).
   - Update all affected packages (`vue`, `laravel-php`, `laravel-go`, `laravel-rust`) in the same task — or explicitly record which backend packages remain pending if the user scoped the task to one package.
2. **Keep Packages Self-Contained:**
   - Do **not** couple any package to a specific host app (e.g., Yaapages). Use bridge contracts, config, interfaces/traits, and plugin options.
   - Do **not** add unnecessary external runtime dependencies to `packages/vue`.
   - In `packages/laravel-rust/Cargo.toml`, **always keep `default-features = false`** on `laravel-rust`; expose `inertia`, `minijinja`, and `database` as opt-in features only.
3. **Preview Runtime Sync:**
   - Whenever `packages/vue/src/preview/**` changes, rebuild and run `bun run sync:preview` so `preview-runtime.iife.js` stays byte-identical across `laravel-php/resources/dist/`, `laravel-go/assets/`, and `laravel-rust/assets/`.
4. **Security Invariants (Non-Negotiable):**
   - Sanitize all HTML/CSS injected into the live preview iframe (block `<script>`, inline event handlers, `javascript:` URLs, `</style>` breakouts).
   - Verify origin and session handshake tokens for every `postMessage` exchange.
   - Enforce strict tenant scoping and authorization checks on all backend bridge and media endpoints.
   - Validate all document mutations and patch ops server-side with optimistic concurrency (`base_version`).
5. **File, Type & Naming Conventions:**
   - Directories: `kebab-case` (except PHP PSR-4 namespaces under `packages/laravel-php/src/`, which use `PascalCase`).
   - Vue components: `PascalCase.vue`, prefixed by domain (`MediaCard.vue`, `MediaUploadZone.vue`).
   - **Boundary-based types:**
     - Shared domain & wire-contract types matching `spec/` (`Document`, `Section`, `Block`, `PatchOp`, `BlockManifest`, `CustomizerBridge`, `MediaKind`, `UploadedMedia`, `PickerItem`, `FontOption`) belong in `packages/vue/src/types.ts`.
     - Feature-only UI/config types (`UploadProgressItem`, `MediaSortOrder`, `MediaFilterTab`, `CropAspectPreset`, `FileTypeMeta`, `MediaPickerOptions`) belong in `<feature>/types.ts`, re-exported through the plugin's `index.ts` if public.
   - Feature modules inside `packages/vue/src/plugins/properties/` own their own `index.ts`, `types.ts`, and `utils.ts`. Keep `fields/` strictly for pure `*Field.vue` renderers.
   - Pure TS modules & composables: `camelCase.ts`.
   - Go files: `snake_case.go`; Rust files: `snake_case.rs`; PHP files: PSR-4 `PascalCase.php`.
6. **Clean, Usable & Well-Commented Code:**
   - Write small, readable, single-responsibility files and functions with clear names and explicit types.
   - Add concise, meaningful doc comments (PHPDoc, JSDoc/TSDoc, Go doc comments, Rust `///` doc comments) on exported APIs, public options, contracts, and non-obvious logic — explain *why* (invariants, browser quirks, trade-offs), not redundant line-by-line narration.
   - Prefer clean public ergonomics (sensible defaults, typed options, actionable error messages) over clever abstractions.

---

## 3. Framework-Specific Implementation Rules

### `packages/vue`
- Import only from explicit package exports; never rely on internal paths.
- Keep UI components decoupled from HTTP transport via `CustomizerBridge` (all optional methods like `listMedia`, `uploadMedia`, `updateMedia`, `deleteMedia` must degrade gracefully).
- Any upload/media UI change must preserve keyboard accessibility, drag-and-drop safety, and object URL revocation on unmount.

### `packages/laravel-php`
- Follow PSR-4 (`PagekitStudio\`) and standard Laravel service provider conventions.
- Keep host-app dependencies behind interfaces in `src/Contracts/`.
- Format with Pint; keep PHPStan clean with explicit parameter and return types.

### `packages/laravel-go`
- Follow official [Laravel Go package conventions](https://laravel.com/go/docs/main/packages).
- Register routes, middleware, views, assets, migrations, and commands exclusively through `*laravel.Registrar` in `Register(r *laravel.Registrar)`.
- Keep exported APIs doc-commented for `pkg.go.dev`.
- Release tags follow `packages/laravel-go/vX.Y.Z`.

### `packages/laravel-rust`
- Follow official [Laravel Rust package conventions](https://laravel.com/rust/docs/packages).
- Keep `laravel-rust = { default-features = false }` and guard optional integrations behind Cargo feature flags.
- Register routes, views, assets, and migrations through `StudioServiceProvider`.

---

## 4. Mandatory Testing & Verification Gates

Never claim a task is complete without running the relevant checks for every package you touched and reporting exit results honestly:

### Shared Spec
- Validate modified JSON Schemas in `spec/` are valid JSON and fixtures match schema rules.

### `packages/vue`
```bash
bun run test:vue
bun run types:vue
bun run build:vue
bun run sync:preview   # required when preview runtime changes
```

### `packages/laravel-php`
```bash
cd packages/laravel-php
composer test          # or vendor/bin/phpunit
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse
```

### `packages/laravel-go`
```bash
cd packages/laravel-go
go vet ./...
go test ./...
```

### `packages/laravel-rust`
```bash
cd packages/laravel-rust
cargo fmt --check
cargo clippy --all-targets
cargo test
cargo test --all-features
```

### Reporting Format
When finishing a task, report:
1. Summary of changes (with clickable file links).
2. Exact verification commands run and pass/fail status.
3. Anything **not** checked (e.g., live browser rendering, unconfigured external registry).

---

## 5. Git & Publishing Safety

- Never commit secrets, tokens, `.env` files, or built artifacts outside the intended synced `preview-runtime.iife.js`.
- Never push, publish to npm/Packagist/crates.io, or enable `.github/workflows/split-laravel.yml` without explicit user approval.
- Keep commits/PRs atomic across `spec/` and affected packages.
