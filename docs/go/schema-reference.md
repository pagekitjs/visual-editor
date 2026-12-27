# Schema Reference

Every setting is declared **once** in `schema.json` (or a reusable fragment) and validated against the shared `spec/manifest.schema.json` contract. `@pagekitjs/visual-studio` maps each setting type 1:1 to a studio property field.

## Common Setting Attributes

| Attribute | Type | Description |
|---|---|---|
| `id` | `string` | **Required.** Key stored under `settings[id]` |
| `type` | `string` | **Required.** Registered setting type name |
| `label` | `string` | Label displayed in the Properties panel |
| `default` | `mixed` | Default value (required for any setting with `required: true`) |
| `group` | `string` | Collapsible accordion group name (`Content`, `Typography`, `Appearance`, `Layout`, `Spacing`) |
| `visible_if` | `object` | Conditional visibility rule (`equals`, `not_equals`, `in`, `not_in`, `truthy`, `falsy`, `and`/`or`) |
| `responsive` | `bool` | Enables per-breakpoint values (`_default`, `tablet`, `mobile`) |
| `inline` | `bool` | Enables double-click inline editing on `[data-edit="<id>"]` in the preview iframe |
| `css_var` | `string` | For theme settings: emits into `:root` matching the configured CSS variable prefix |

## Supported Setting Types

See the full 22-type table in [Laravel PHP Schema Reference](/php/schema-reference#registered-setting-types) — all setting types are shared across PHP, Go, Rust, and `@pagekitjs/visual-studio`.
