# Theme Manifest & Assets

Themes in Pagekit Studio are **self-contained packages**. A theme declares its own CSS custom-property prefix, stylesheets, scripts, and lint rules in `theme.json` (validated against `spec/theme.schema.json`), with zero engine-injected platform CSS.

## `theme.json` (v3)

```json
{
  "schema_version": 3,
  "id": "acme-editorial",
  "name": "Acme Editorial",
  "semver": "1.0.0",
  "tokens": {
    "prefix": "--acme-"
  },
  "assets": {
    "stylesheets": ["assets/theme.css"],
    "scripts": ["assets/theme.js"]
  },
  "lint": {
    "max_file_bytes": 262144,
    "allow_external_urls": false
  }
}
```

### Fields

- **`tokens.prefix`** *(optional, default `--theme-`)*: CSS custom property namespace used by `ThemeTokenCssGenerator`, `ColorDrop`, and `ThemeLinter`. Two themes with different prefixes (`--acme-` vs `--brutal-`) never collide.
- **`assets.stylesheets`** / **`assets.scripts`**: Theme-relative paths automatically emitted in `{{ content_for_header }}` and `{{ content_for_footer }}` with digest-busted immutable URLs.
- **`lint`**: Optional per-theme linter settings (`max_file_bytes`, `allow_external_urls`).

## Layout Contract: `content_for_header` & `content_for_footer`

Every layout template (`layouts/page.liquid`) only needs two injection points:

```liquid
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ page_title }}</title>
  {{ content_for_header }}
</head>
<body>
  {% region 'header' %}
  <main>{{ content_for_layout }}</main>
  {% region 'footer' %}
  {{ content_for_footer }}
</body>
</html>
```

- **`{{ content_for_header }}`** outputs the compiled `<style id="studio-theme-tokens">` block (token CSS variables + optional `snippets/theme-styles.liquid`), theme-level stylesheets declared in `theme.json`, deduplicated per-section/per-block CSS, and host `AssetContributor` styles.
- **`{{ content_for_footer }}`** outputs theme-level scripts, deduplicated per-section/per-block scripts, host `AssetContributor` footer scripts, and (in editor/preview mode) the preview runtime bridge script.

Every inline `<style>` and `<script>` tag automatically receives the active CSP `nonce` attribute when present.

## Bring Your Own CSS Architecture (Tailwind, Vite, Sass, Vanilla)

Pagekit Studio injects **zero** platform CSS or layout resets. Write your theme however you prefer:

- **Tailwind CSS / Vite / Sass:** Compile your bundle to `assets/theme.css` (or `assets/app.css`) and list it under `assets.stylesheets` in `theme.json`.
- **Per-Section & Per-Block Assets:** Place an optional `style.css` or `script.js` alongside any section (`sections/hero/style.css`) or block (`blocks/accordion/script.js`), or declare an `"assets"` array in its `schema.json`. Assets are loaded once per page and only when that section or block is actually rendered.
- **Pure Vanilla CSS & Custom Properties:** Use `theme.settings` and `snippets/theme-styles.liquid` to map palette colors and typography to your declared `tokens.prefix`.

## Theme-Scoped Asset Routes

`ThemeAssetController` serves static theme assets (CSS, JS, images, SVG, fonts, WebP/AVIF, JSON) under two routes:

1. **Immutable digest URLs:** `/_theme/{theme}/{digest}/assets/{path}` — `Cache-Control: public, max-age=31536000, immutable` (emitted automatically for `assets.stylesheets` and `assets.scripts`).
2. **Stable URLs:** `/_theme/{theme}/assets/{path}` — `Cache-Control: public, max-age=3600` with `ETag` and `304 Not Modified` support (ideal for default image URLs inside `schema.json` and Liquid templates).
