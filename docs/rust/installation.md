# Installation

## Meet Pagekit Studio for Laravel Rust

::: warning Preview Status
Pagekit Studio for Laravel Rust (`pagekit-studio-laravel`) is currently in early preview. Releases before `1.0` may include breaking changes to APIs and configuration. All document, patch-op, and manifest contracts strictly follow the shared `spec/` JSON Schemas.
:::

`pagekit-studio-laravel` is the native [Laravel Rust](https://laravel.com/rust/docs/packages) integration crate for Pagekit Studio. It registers routes, views, assets, and migrations through `StudioServiceProvider` while keeping `laravel-rust` configured with `default-features = false` so host applications only opt into the integrations they need.

## Installing the Crate

Add the crate with Cargo:

```bash
cargo add pagekit-studio-laravel
```

For local monorepo development:

```bash
cargo add --path ../pagekit-studio/packages/laravel-rust
```

## Optional Cargo Features

`laravel-rust` is depended on with `default-features = false` so your application is never forced to pull in Inertia, MiniJinja, or database layers unless requested:

| Feature | Description |
|---|---|
| `inertia` | Enables `laravel-rust/inertia` integration |
| `minijinja` | Enables `laravel-rust/minijinja` template rendering integration |
| `database` | Enables `laravel-rust/database` persistence layer |

Enable only the features your application uses in `Cargo.toml`:

```toml
[dependencies]
pagekit-studio-laravel = { version = "0.1", features = ["inertia", "minijinja"] }
```

## Frontend Studio (`@pagekitjs/visual-studio`)

Install the Vue 3 visual editor package in your frontend workspace:

```bash
npm install @pagekitjs/visual-studio
```

See the [Vue Studio Overview](/vue/overview) for mounting `<PagekitStudio>` and configuring `createHttpBridge`.
