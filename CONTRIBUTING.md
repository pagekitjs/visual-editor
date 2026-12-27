# Contributing to Pagekit Studio

Thank you for contributing to **Pagekit Studio** (`pagekitjs/visual-editor`)! This guide outlines our monorepo workflow, coding standards, Changesets release process, and verification requirements. All contributors (human and AI) are expected to follow these rules.

---

## 1. Monorepo Layout

```text
├── spec/                  # Language-agnostic JSON Schemas & golden fixtures
├── packages/
│   ├── vue/               # npm: @pagekitjs/visual-studio
│   ├── laravel-php/       # Packagist: pagekitjs/studio-php (Namespace: PagekitStudio\)
│   ├── laravel-go/        # Go module (Laravel Go)
│   └── laravel-rust/      # Cargo crate: pagekit-studio-laravel (Laravel Rust)
├── docs/                  # Unified VitePress documentation site
├── playgrounds/           # Reference host applications (e.g., php-demo)
├── scripts/               # Preview runtime sync & npm Trusted Publishing script
└── .changeset/            # Changesets release management
```

---

## 2. Development Setup

### Prerequisites
- **Bun** (`>= 1.2`) and **Node.js** (`>= 20`, Node 24 used in CI)
- **PHP** (`>= 8.3`) and **Composer** (for `packages/laravel-php`)
- **Go** (`>= 1.23`, for `packages/laravel-go`)
- **Rust / Cargo** (for `packages/laravel-rust`)

### Install Dependencies

```bash
# Root workspace (Vue studio, VitePress docs, Changesets)
bun install

# Laravel PHP package
cd packages/laravel-php && composer install
```

### Run Local Docs

```bash
bun run docs:dev
```

---

## 3. Core Rules & Standards

### Contract-First Parity (`spec/`)
- Any change to the page/document schema, patch operations, block manifest, or preview `postMessage` protocol **must start in `spec/`** (update the JSON Schema and corresponding golden fixture in `spec/fixtures/`).
- Update all affected packages (`vue`, `laravel-php`, `laravel-go`, `laravel-rust`) in the same PR, or explicitly note which backend packages are tracked in a follow-up issue.

### Keep Packages Self-Contained
- Never couple any package to a specific host application. Use contracts/interfaces, configuration, and bridge adapters.
- Do not add unnecessary runtime dependencies to `packages/vue`.
- In `packages/laravel-rust/Cargo.toml`, always keep `laravel-rust` with `default-features = false` and gate optional integrations (`inertia`, `minijinja`, `database`) behind Cargo features.

### Preview Runtime Sync
Whenever you modify `packages/vue/src/preview/**`, rebuild and sync the compiled IIFE bundle so all backend packages stay byte-identical:

```bash
bun run build:vue
bun run sync:preview
```

### Security Invariants (Non-Negotiable)
- Sanitize all HTML and CSS injected into the live preview iframe (block `<script>`, inline event handlers, `javascript:`/`data:` URLs, and `</style>` breakouts).
- Verify origin and session handshake tokens on every `postMessage` exchange.
- Enforce tenant scoping and authorization checks on all backend bridge and media endpoints.
- Validate all page mutations server-side with optimistic concurrency (`base_version`).

### Naming & Code Style
- **Directories:** `kebab-case` (except PSR-4 PHP namespaces under `packages/laravel-php/src/`, which use `PascalCase`).
- **Vue components:** `PascalCase.vue` prefixed by domain (`MediaCard.vue`, `MediaUploadZone.vue`).
- **PHP (`packages/laravel-php`):** PSR-4 `PagekitStudio\`, formatted with Laravel Pint, clean PHPStan analysis, explicit parameter and return types.
- **Go / Rust:** `snake_case.go` / `snake_case.rs`, idiomatic doc comments on exported APIs.

---

## 4. Commit Conventions

We follow [Conventional Commits](https://www.conventionalcommits.org/):

```text
<type>(<scope>): <concise imperative summary>
```

Common types: `feat`, `fix`, `docs`, `refactor`, `test`, `chore`, `ci`.  
Common scopes: `vue`, `laravel-php`, `laravel-go`, `laravel-rust`, `spec`, `docs`, `release`.

Examples:
- `feat(vue): add focal point selector to MediaCard`
- `fix(laravel-php): reject invalid css_var prefixes in ThemeCompiler`
- `docs: document custom Liquid drop providers`

Keep commits atomic and focused by concern.

---

## 5. Versioning & Releases (Changesets)

We use **Changesets** and **GitHub Actions OIDC Trusted Publishing** (`.github/workflows/release.yml`) on `main` for npm releases (`@pagekitjs/visual-studio`).

When your PR includes user-facing changes to `@pagekitjs/visual-studio`, add a changeset before opening the PR:

```bash
bun run changeset
```

Follow the prompts to choose the bump type (`patch`, `minor`, `major`) and write a clear changelog summary, then commit the generated `.changeset/*.md` file with your PR.

- Merging to `main` automatically opens or updates the **Version Packages** release PR.
- Merging the release PR publishes to npm via Trusted Publishing with provenance and creates GitHub Releases + git tags automatically.
- **Do not** manually bump `version` in `packages/vue/package.json` or run `npm publish` locally.

---

## 6. Mandatory Verification Before Opening a PR

Run the checks for every package you touched and confirm they pass:

### Vue (`packages/vue`)
```bash
bun run test:vue
bun run types:vue
bun run build:vue
bun run sync:preview   # required if packages/vue/src/preview/** changed
```

### Docs (`docs/`)
```bash
bun run docs:build
```

### Laravel PHP (`packages/laravel-php`)
```bash
cd packages/laravel-php
composer test
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse
```

### Laravel Go (`packages/laravel-go`)
```bash
cd packages/laravel-go
go vet ./...
go test ./...
```

### Laravel Rust (`packages/laravel-rust`)
```bash
cd packages/laravel-rust
cargo fmt --check
cargo clippy --all-targets
cargo test
cargo test --all-features
```

---

## 7. Pull Request Guidelines

- Target the `main` branch.
- Fill out the PR checklist completely and include exact verification results.
- Never commit secrets, `.env` files, build caches (`docs/.vitepress/cache/`), or unrelated changes.
- Update documentation in `docs/` whenever public APIs, configuration keys, or schema types change.
