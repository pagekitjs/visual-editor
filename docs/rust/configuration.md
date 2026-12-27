# Configuration

## `StudioServiceProvider`

Following the official [Laravel Rust package conventions](https://laravel.com/rust/docs/packages), `StudioServiceProvider` registers:

- **Routes & Middleware:** Studio API endpoints (`/manifest`, `/preview-frame`, `/render-sections`, `/state`, `/ops`, `/publish`, `/theme-settings`) with host authentication and tenant scoping.
- **Assets:** Serves the synced `preview-runtime.iife.js` embedded from `packages/laravel-rust/assets/`.
- **Optional Integrations:** Guarded behind Cargo features (`inertia`, `minijinja`, `database`).

## Preview Runtime Sync

Whenever `packages/vue/src/preview/**` changes, rebuild and run `bun run sync:preview` so `packages/laravel-rust/assets/preview-runtime.iife.js` stays byte-identical with PHP and Go:

```bash
bun run build:vue
bun run sync:preview
```

## Verification

Run formatting, Clippy lints, and tests inside `packages/laravel-rust`:

```bash
cd packages/laravel-rust
cargo fmt --check
cargo clippy --all-targets
cargo test
cargo test --all-features
```
