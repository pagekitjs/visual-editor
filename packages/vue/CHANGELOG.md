# @pagekitjs/visual-studio

## 0.1.0

### Minor Changes

- d78859a: Support recursive nested container blocks (up to depth 8 with `parent_path` patch ops), multi-section shared `regions` (replacing hardcoded `chromeSections` / `createChromeSync`), Shopify-idiomatic `static` blocks, and schema-driven block/preset icons and preview metadata (removing hardcoded icon dictionaries).

### Patch Changes

- 3e344d4: Keep server-compiled theme styles intact while editing theme settings via a separate live CSS variable overlay and background `renderThemeStyles` refresh, parse Laravel 422 validation errors into `ValidationIssue[]`, cap sanitized node IDs to 64 characters, and make `MediaField` preview thumbnails self-styled.
