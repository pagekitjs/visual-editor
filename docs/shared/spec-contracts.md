# Spec Contracts

All wire formats between `@pagekit-studio/vue` and the backend packages (`laravel-php`, `laravel-go`, `laravel-rust`) are defined as language-agnostic JSON Schemas in `spec/`.

## Schema Files

| File | Purpose |
|---|---|
| `spec/page.schema.json` | Canonical document shape (sections, blocks, `block_order`, `disabled`, `settings`, `schema_version`, `channel`, `kind`, `layout`) |
| `spec/patch-ops.schema.json` | Atomic mutation operations (`set`, `add_section`, `add_block`, `move`, `remove`, `toggle_disabled`, `replace_all`) |
| `spec/manifest.schema.json` | `BlockManifest`, `ManifestBlockDefinition`, `SettingSchema`, `SectionPreset`, and `ManifestIssue` |

## Shared Golden Fixtures

Every backend test suite and the Vue package test against the same fixtures in `spec/fixtures/`:

- `page.valid.json` — Valid document payload
- `page.invalid.json` — Invalid document cases that must be rejected
- `patch-ops.roundtrip.json` — Deterministic patch-op round-trip expectations
- `manifest.sample.json` — Complete section & block manifest example
- `security.sanitization.json` — XSS, `javascript:` URL, and `</style>` breakout payloads that must be neutralized
