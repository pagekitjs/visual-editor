# pagekit-studio-laravel (Laravel Rust)

[Laravel Rust](https://laravel.com/rust) integration crate for Pagekit Studio.

Docs: https://laravel.com/rust/docs/packages

## Install

```bash
cargo add pagekit-studio-laravel
```

For local monorepo development:

```bash
cargo add --path ../pagekit-studio/packages/laravel-rust
```

## Optional Cargo features

`laravel-rust` is included with `default-features = false` so host applications are not forced to pull in Inertia, MiniJinja, or database layers unless requested:

- `inertia` — enables `laravel-rust/inertia`
- `minijinja` — enables `laravel-rust/minijinja`
- `database` — enables `laravel-rust/database`
