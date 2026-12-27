# Blocks & Sections

Pagekit Studio enforces the same **Section vs Block** hierarchy across PHP, Go, and Rust via `spec/manifest.schema.json`:

| Kind | Where It Lives | Where It Can Be Added |
|---|---|---|
| **Section** (`section:<type>`) | `sections/<type>/` | Root of a region (`main`) only; cannot nest inside other sections/blocks (`rejects: ['section:*']`) |
| **Public Block** (`<type>`) | `blocks/<type>/` | Inside any section that declares `{ "type": "@theme" }` (or lists it explicitly) |
| **Private Block** (`_<type>`) | `blocks/_<type>/` | Only inside sections that explicitly list `{ "type": "_<type>" }` |
| **Static Chrome** (`header`, `footer`) | `sections/header/`, `sections/footer/` | Dedicated chrome regions outside `main`; cannot be duplicated or deleted |

## Manifest Contract

Every backend package emits a `BlockManifest` matching `spec/manifest.schema.json` and `spec/fixtures/manifest.sample.json` so `@pagekitjs/visual-studio` renders the exact same picker, constraints, and property inspector regardless of backend runtime.

See [Spec Contracts](/shared/spec-contracts) for full schema details.
