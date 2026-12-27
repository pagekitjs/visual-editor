# Theme Creation Guide

Themes in Pagekit Studio are **framework-agnostic** directories validated against the shared JSON Schemas in `spec/`. A theme authored for Laravel PHP uses the exact same directory layout, `theme.json`, `settings.schema.json`, and `schema.json` definitions in Laravel Rust.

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
  snippets/
    section-shell.liquid     # Universal section wrapper
  assets/
    base.css
    theme.js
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
```

## Contract Parity

For the complete guide to setting fragments (`$include`), editor comment markers, and theme linting rules, see [Laravel PHP Theme Creation](/php/themes) and [Spec Contracts](/shared/spec-contracts).
