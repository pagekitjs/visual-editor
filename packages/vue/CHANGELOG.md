# @pagekitjs/visual-studio

## 0.1.3

### Patch Changes

- 36169f8: Rename default theme references from Bricknet to Astra, add editor UI showcase imagery to docs and README, and auto-sync the docs header version from `packages/vue/package.json`.

## 0.1.2

### Patch Changes

- ce2617b: Teleport `DynamicSourcePopover` and `LinkPickerPopover` into the `.__pagekit` editor root with viewport-clamped `position: fixed` positioning so field popovers always float above adjacent accordion field groups without clipping.

## 0.1.1

### Patch Changes

- bd7bd86: Add Shopify-style categorized `LinkField` with live category refresh (`bridge.listLinks`), built-in/custom SVG icons, clear button, and custom external URL support, plus a reusable schema-driven `ListField` (`list` setting type) composing any Pagekit Editor property field with dynamic backend data binding (`bridge.listDynamicSources`).

## 0.1.0

### Minor Changes

- d78859a: Support recursive nested container blocks (up to depth 8 with `parent_path` patch ops), multi-section shared `regions` (replacing hardcoded `chromeSections` / `createChromeSync`), Shopify-idiomatic `static` blocks, and schema-driven block/preset icons and preview metadata (removing hardcoded icon dictionaries).

### Patch Changes

- 3e344d4: Keep server-compiled theme styles intact while editing theme settings via a separate live CSS variable overlay and background `renderThemeStyles` refresh, parse Laravel 422 validation errors into `ValidationIssue[]`, cap sanitized node IDs to 64 characters, and make `MediaField` preview thumbnails self-styled.
