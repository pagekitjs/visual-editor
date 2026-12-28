# Spec Contracts

All wire formats between `@pagekitjs/visual-studio` and the backend packages (`laravel-php`, `laravel-go`, `laravel-rust`) are defined as language-agnostic JSON Schemas in `spec/`.

All JSON Schemas and golden fixtures are published directly on GitHub Pages under `https://pagekitjs.github.io/visual-editor/spec/` whenever `spec/` or `docs/` changes on `main`.

## Schema Files

| File | Hosted URL | Purpose |
|---|---|---|
| `spec/page.schema.json` | [page.schema.json](https://pagekitjs.github.io/visual-editor/spec/page.schema.json) | Canonical Page Schema v2.0 shape (sections, recursive blocks, `block_order`, `disabled`, `settings`, `layout`, and `x-setting-types` including `list`) |
| `spec/region.schema.json` | [region.schema.json](https://pagekitjs.github.io/visual-editor/spec/region.schema.json) | Multi-section shared region layout contract (header, footer, announcement bars, etc.) |
| `spec/theme.schema.json` | [theme.schema.json](https://pagekitjs.github.io/visual-editor/spec/theme.schema.json) | Theme Manifest v3 contract (`tokens`, `assets`, `lint`, `semver`, `schema_version`) |
| `spec/manifest.schema.json` | [manifest.schema.json](https://pagekitjs.github.io/visual-editor/spec/manifest.schema.json) | `BlockManifest`, `ManifestBlockDefinition`, `SettingSchema` (including `list` `item_schema` & `dynamic_source`), `SectionPreset`, and `ManifestIssue` |
| `spec/patch-ops.schema.json` | [patch-ops.schema.json](https://pagekitjs.github.io/visual-editor/spec/patch-ops.schema.json) | Atomic mutation operations (`set`, `add_section`, `add_block`, `move`, `remove`, `toggle_disabled`, `replace_all`) |

### IDE Validation Example

Theme authors can point `$schema` in their `theme.json` or page JSON files directly at the hosted schema URL:

```json
{
  "$schema": "https://pagekitjs.github.io/visual-editor/spec/theme.schema.json",
  "name": "My Theme",
  "slug": "my-theme",
  "semver": "1.0.0",
  "schema_version": "2.0",
  "min_platform_version": "2.0.0"
}
```

## Shared Golden Fixtures

Every backend test suite and the Vue package test against the same fixtures in `spec/fixtures/` (also reachable under `https://pagekitjs.github.io/visual-editor/spec/fixtures/`):

- [page.valid.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/page.valid.json) — Valid page payload
- [page.invalid.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/page.invalid.json) — Invalid page cases that must be rejected
- [region.valid.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/region.valid.json) — Valid multi-section region payload
- [theme.valid.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/theme.valid.json) — Valid Theme Manifest v3 payload
- [theme.invalid.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/theme.invalid.json) — Invalid theme manifest cases and expected lint rules
- [patch-ops.roundtrip.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/patch-ops.roundtrip.json) — Deterministic patch-op round-trip expectations
- [manifest.sample.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/manifest.sample.json) — Complete section & block manifest example
- [security.sanitization.json](https://pagekitjs.github.io/visual-editor/spec/fixtures/security.sanitization.json) — XSS, `javascript:` URL, and `</style>` breakout payloads that must be neutralized
