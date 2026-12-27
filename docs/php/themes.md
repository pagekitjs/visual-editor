# Theme Creation Guide

A theme is a self-contained directory (or archive) compiled by `ThemeCompiler`.

## Directory Layout

```text
my-theme/
  theme.json                 # Theme metadata (slug, name, version)
  settings.schema.json       # Global theme settings (grouped accordions)
  layouts/
    page.liquid              # Outer HTML shell
  templates/
    home.json                # Initial document JSON presets
  fragments/
    section-appearance.json  # Reusable setting arrays via $include
    block-spacing.json
    typography.json
  snippets/
    section-shell.liquid     # Universal section wrapper
    spacing-style.liquid
    typography-style.liquid
    theme-styles.liquid
  assets/
    base.css                 # Served via {{ 'base.css' | asset_url }}
    theme.js                 # Loaded with CSP nonce
  blocks/
    heading/
      schema.json
      web.liquid
    _faq_item/               # Leading underscore = private block
      schema.json
      web.liquid
  sections/
    hero/
      schema.json
      web.liquid
    header/
      schema.json
      web.liquid
```

## Reusable Setting Fragments (`$include`)

Avoid duplicating common settings across sections and blocks by extracting them to `fragments/<name>.json` and including them in any `settings` array:

```json
{
  "settings": [
    { "$include": "fragments/typography", "defaults": { "typography_preset": "h2" } },
    { "$include": "fragments/block-spacing" }
  ]
}
```

Circular `$include` chains throw `ThemeCompileException` at compile time.

## Snippets & `section-shell`

Every section should capture its children with `{% blocks %}` and delegate outer styling to a shared snippet:

```liquid
{%- capture children -%}
  {%- blocks -%}
{%- endcapture -%}
{% render 'section-shell', section: section, theme: theme, children: children %}
```

In **Editor mode**, emit child-block comment markers so Pagekit's `RawHtmlRenderer` can insert, reorder, and morph child blocks accurately:

```liquid
{%- if section.editor_attributes != blank -%}<!-- BEGIN children: {{ section.id }} -->{%- endif -%}
{{ children }}
{%- if section.editor_attributes != blank -%}<!-- END children: {{ section.id }} -->{%- endif -%}
```

::: info Editor Attributes
Always output <code v-pre>{{ section.editor_attributes }}</code> on the section root and <code v-pre>{{ block.editor_attributes }}</code> on every block root so selection, drag-and-drop reordering, and inline text editing work in the preview iframe.
:::

## Linting Themes

Run `ThemeLinter` in CI or during theme upload:

```php
$issues = app(\PagekitStudio\Laravel\Themes\ThemeLinter::class)->lint($package);
```

`ThemeLinter` validates:

- All setting types are registered in `SettingTypeRegistry`.
- Required settings declare a non-empty `default`.
- All `css_var` values match your configured `css_var_prefix`.
- No `<script>` tags in section/block Liquid templates.
- Every block root emits `block.editor_attributes`.
