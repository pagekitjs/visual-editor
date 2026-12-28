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
| `css_var` | `string` | For theme settings: emits into `:root` matching the theme's `tokens.prefix` in `theme.json` |

## Registered Setting Types

| Type | Editor Control | Notes |
|---|---|---|
| `text` | Single-line text input | Supports `max_length`, `inline` |
| `textarea` | Plain multi-line textarea | Uses Pagekit `variant: 'plain'`, supports `rows` |
| `richtext` / `inline_richtext` | Pagekit native rich-text editor | Sanitized by `RichTextSanitizer`; supports `inline: true` floating toolbar and inline text editing |
| `number` | Numeric input | Supports `min`, `max`, `step`, `unit` |
| `range` | Slider + numeric input | Supports `min`, `max`, `step`, `unit` |
| `checkbox` | Switch toggle | Boolean |
| `select` | Dropdown or segmented control | Set `variant: "segment"` for pill segmented control |
| `text_alignment` | Alignment control | Unified replacement for legacy `align`/`alignment` |
| `typography_preset` | Select | Maps to theme typography preset values |
| `color` | Color swatch + hex input | Standard RGBA picker |
| `palette_color` | Palette swatches + custom color | Stores `{ "palette": "color1" }` or hex; hydrates to `ColorDrop` |
| `color_palette` | Multi-color palette editor | Theme settings group editor (`min`, `max`) |
| `gradient` | Linear/radial gradient builder | Structured gradient object |
| `image` | Media Library picker (`image/*`) | Opens the persistent Media Library modal |
| `video` | Media Library picker (`video/*`) | Supports MP4/WebM/MOV |
| `url` | Shopify-style Link picker (`LinkField`) | Categorized popover with live refresh (`TenantLinkProvider`), icons, clear `×`, and custom `https://...` entry; validated by `UrlSettingValidator` |
| `list` | Reusable repeatable list (`ListField`) | Composes any registered Pagekit Editor fields via `item_schema` and supports dynamic backend data binding via `dynamic_source` |
| `link_list` | Menu entity picker | Resolves handle to `MenuDrop` via `MenuResolver` |
| `entity` | Entity picker | Set `entity_kind` (e.g. `page`, `product`, `form`, `space`, `menu`) |
| `font` | Font picker | Optional Bunny Fonts / host `FontCatalog` |
| `spacing` | Box-model spacing inspector | Margin/padding + unit (`px`/`rem`/`em`/`%`) |
| `header` | Section sub-heading | Layout-only entry in `settings.schema.json` |
| `paragraph` | Explanatory note | Layout-only entry in `settings.schema.json` |

## The `list` Setting Type

The `list` type provides a reusable, schema-driven repeatable item editor with optional dynamic backend data binding (triggered via the **database icon** in the top-right of the field header).

### `list` Attributes

| Attribute | Type | Description |
|---|---|---|
| `item_schema` | `SettingSchema[]` | Subfields rendered inside each item card via `@pagekitjs/editor/ui`'s `<PropertyField>`. Any registered setting type except nested `list` is supported (`text`, `url`, `textarea`, `richtext`, `select`, `checkbox`, `image`, `color`, custom plugin fields, etc.) |
| `item_label` | `string` | Subfield ID whose value is displayed in the collapsed item header (e.g. `"label"` or `"question"`) |
| `add_label` | `string` | Custom button text for adding a new item (defaults to `"Add item"`) |
| `min_items` | `integer` | Minimum item count (`>= 0`) |
| `max_items` | `integer` | Maximum item count (`1..100`) |
| `dynamic_source` | `bool \| object` | Enables the top-right database icon. Pass `true` for all registered dynamic sources or `{ "allow": true, "kind": "menu", "categories": ["menu"] }` to filter |

### Example 1: Navigation Links with Dynamic Menu Binding

```json
{
  "id": "menu_handle",
  "type": "list",
  "label": "Menu handle",
  "group": "Content",
  "item_label": "label",
  "add_label": "Add link",
  "max_items": 20,
  "dynamic_source": { "allow": true, "kind": "menu" },
  "item_schema": [
    { "id": "label", "type": "text", "label": "Label", "placeholder": "Label", "default": "Link" },
    { "id": "url", "type": "url", "label": "Link", "placeholder": "#", "default": "#" },
    { "id": "new_tab", "type": "checkbox", "label": "Open in new tab", "default": false }
  ],
  "default": [
    { "label": "Home", "url": "#" },
    { "label": "About", "url": "#" }
  ]
}
```

### Example 2: Repeatable FAQ List (Text + Textarea)

```json
{
  "id": "faqs",
  "type": "list",
  "label": "Questions",
  "item_label": "question",
  "add_label": "Add question",
  "dynamic_source": { "allow": true, "kind": "faq" },
  "item_schema": [
    { "id": "question", "type": "text", "label": "Question", "placeholder": "Enter question" },
    { "id": "answer", "type": "textarea", "label": "Answer", "rows": 3 }
  ],
  "default": []
}
```

### Persisted Value & Liquid Usage

- **Manual mode** stores a JSON array of item objects:
  ```json
  [
    { "label": "Home", "url": "/home", "new_tab": false },
    { "label": "Docs", "url": "https://example.com/docs", "new_tab": true }
  ]
  ```
- **Connected dynamic source mode** stores a structured reference object:
  ```json
  {
    "$source": "menu:main-menu",
    "label": "Main Menu",
    "category": "menu"
  }
  ```

At render time, `ListSettingType::hydrate()` resolves both shapes into a normalized array of item maps so your Liquid template stays identical regardless of whether the user entered manual items or connected a backend source:

```liquid
<ul>
  {% for item in block.settings.menu_handle %}
    <li>
      <a href="{{ item.url | default: '#' | escape }}"{% if item.new_tab %} target="_blank" rel="noopener noreferrer"{% endif %}>
        {{ item.label | default: item.title | escape }}
      </a>
    </li>
  {% endfor %}
</ul>
```
