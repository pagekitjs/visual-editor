# Schema Reference

Every setting is declared **once** in `schema.json` (or a fragment). `ThemeCompiler` normalizes and validates it through `SettingTypeRegistry`; `@pagekitjs/visual-studio` maps it 1:1 to a Pagekit `PropertyField`. **Unknown setting types fail loudly at compile time.**

## Common Setting Attributes

| Attribute | Type | Description |
|---|---|---|
| `id` | `string` | **Required.** Key stored under `settings[id]` |
| `type` | `string` | **Required.** Registered setting type name |
| `label` | `string` | Label displayed in the Properties panel |
| `default` | `mixed` | Default value (required for any setting with `required: true`) |
| `group` | `string` | Collapsible accordion group name (e.g. `Content`, `Typography`, `Appearance`, `Layout`, `Spacing`) |
| `info` | `string` | Helper text beneath the control |
| `placeholder` | `string` | Input placeholder text |
| `visible_if` | `object` | Conditional visibility rule (`equals`, `not_equals`, `in`, `not_in`, `truthy`, `falsy`, `and`/`or`) |
| `responsive` | `bool` | Enables per-breakpoint values (`_default`, `tablet`, `mobile`) |
| `inline` | `bool` | Enables double-click inline editing on `[data-edit="<id>"]` in the preview iframe |
| `multiline` | `bool` | Allows Enter to insert newlines during inline editing |
| `css_var` | `string` | For theme settings: emits into `:root` matching `config('pagekit-studio.css_var_prefix')` |

## Registered Setting Types

| Type | Editor Control | Notes |
|---|---|---|
| `text` | Single-line text input | Supports `max_length`, `inline` |
| `textarea` | Plain multi-line textarea | Uses Pagekit `variant: 'plain'` |
| `richtext` / `inline_richtext` | Pagekit native rich-text editor | Sanitized by `RichTextSanitizer`; supports `inline: true` floating toolbar and inline text editing in the preview |
| `number` | Numeric input | Supports `min`, `max`, `step`, `unit` |
| `range` | Slider + numeric input | Supports `min`, `max`, `step`, `unit` |
| `checkbox` | Switch toggle | Boolean |
| `select` | Dropdown or segmented control | Set `variant: "segment"` for pill segmented control |
| `text_alignment` | Alignment control | Unified replacement for legacy `align`/`alignment` |
| `typography_preset` | Select | Maps to `.yp-type-*` preset classes |
| `color` | Color swatch + hex input | Standard RGBA picker |
| `palette_color` | Palette swatches + custom color | Stores `{ "palette": "color1" }` or hex |
| `color_palette` | Multi-color palette editor | Theme settings group editor |
| `gradient` | Linear/radial gradient builder | Structured gradient object |
| `image` | Media Library picker (`image/*`) | Opens the persistent Media Library modal |
| `video` | Media Library picker (`video/*`) | Supports MP4/WebM/MOV |
| `url` | Text input + internal link picker | Validated by `UrlSettingValidator` |
| `link_list` | Menu entity picker | Resolves handle to `MenuDrop` via `MenuResolver` |
| `entity` | Entity picker | Set `entity_kind` (e.g. `page`, `product`, `form`, `menu`) |
| `font` | Font picker | Optional Bunny Fonts / host catalogue |
| `spacing` | Box-model spacing inspector | Margin/padding + unit (`px`/`rem`/`em`/`%`) |
| `header` | Section sub-heading | Layout-only entry in `settings.schema.json` |
| `paragraph` | Explanatory note | Layout-only entry in `settings.schema.json` |
