# Pagekit Studio Spec

Canonical JSON Schemas and shared test fixtures validated by **Vue**, **Laravel**, **Go**, and **Rust**.

- `document.schema.json` — Versioned document structure (sections, blocks, order, metadata).
- `patch-ops.schema.json` — Optimistic-concurrency patch operations (`set`, `add_section`, `add_block`, `move`, `remove`, `toggle_disabled`, `replace_all`).
- `manifest.schema.json` — Block & section manifest contract exposed to the studio UI.
- `fixtures/` — Cross-language contract test inputs and expected outputs.
