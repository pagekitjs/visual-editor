# Pagekit Studio

Multi-framework monorepo for **Pagekit Studio** — a reusable, section-based visual theme Editor for the **Laravel ecosystem**: **Laravel PHP**, **Laravel Go**, and **Laravel Rust**, paired with a shared **Vue 3** studio UI and language-agnostic JSON Schema contract.

![Pagekit Studio Visual Theme Editor](docs/assets/editor-ui.png)

## Structure

```text
pagekit-studio/
├── AGENTS.md              # Agentic instructions, conventions & verification rules
├── spec/                  # Shared JSON Schemas & cross-language contract fixtures
├── packages/
│   ├── vue/               # npm: @pagekitjs/visual-studio
│   ├── laravel-php/       # Composer: pagekitjs/studio-php
│   ├── laravel-go/        # Go module: github.com/pagekit-studio/pagekit-studio/packages/laravel-go
│   └── laravel-rust/      # Cargo crate: pagekit-studio-laravel
├── docs/                  # Shared architecture & protocol documentation
├── scripts/               # Monorepo automation (preview runtime sync)
└── .github/workflows/     # CI & optional Packagist subtree-split workflow
```

## Packages

| Package | Registry / Module | Framework | Install Mechanism |
| --- | --- | --- | --- |
| [`packages/vue`](packages/vue) | `@pagekitjs/visual-studio` | Vue 3.5+ | `bun add @pagekitjs/visual-studio` |
| [`packages/laravel-php`](packages/laravel-php) | `pagekitjs/studio-php` | [Laravel PHP](https://laravel.com/php) | `composer require pagekitjs/studio-php` (auto-discovered `StudioServiceProvider`) |
| [`packages/laravel-go`](packages/laravel-go) | `github.com/pagekit-studio/pagekit-studio/packages/laravel-go` | [Laravel Go](https://laravel.com/go) (`github.com/laravel/go-framework`) | `go get` + register `studio.New()` in `laravel.Options.Packages` (`bootstrap/app.go`) |
| [`packages/laravel-rust`](packages/laravel-rust) | `pagekit-studio-laravel` | [Laravel Rust](https://laravel.com/rust) (`laravel-rust`) | `cargo add pagekit-studio-laravel` + register `StudioServiceProvider` |

## Conventions

- Directories use `kebab-case`.
- All three Laravel backend packages implement the exact same contract defined in [`spec/`](spec/).
- Built `preview-runtime.iife.js` from `packages/vue` is synced into all three backend packages via `bun run sync:preview`.
- **Publishing:** npm, Cargo, and Go work directly from this monorepo (tag Go releases as `packages/laravel-go/vX.Y.Z`). For Packagist/Composer, enable `.github/workflows/split-laravel.yml` to mirror `packages/laravel-php/` to a read-only repo.

## Docs & Contributing

- Documentation: [`docs/`](docs/) (Architecture: [`docs/shared/architecture.md`](docs/shared/architecture.md))
- Contributing guide (enforced for all PRs): [`CONTRIBUTING.md`](CONTRIBUTING.md)
- Agentic workflow & strict rules: [`AGENTS.md`](AGENTS.md)
