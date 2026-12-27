# Configuration

## Artisan Installer Options

When running `php artisan pagekit-studio:install`, you can customize what gets published:

| Option | Default | Description |
|---|---|---|
| `--theme=default` | `default` | Starter theme stub folder inside the package to copy |
| `--theme-path=` | `resources/themes/{theme}` | Custom destination directory for the starter theme |
| `--without-theme` | `false` | Skip copying the starter theme stub |
| `--force` | `false` | Overwrite existing published config, assets, and theme directory |

## Configuration Reference (`config/pagekit-studio.php`)

After publishing `config/pagekit-studio.php`, you can tailor Pagekit Studio's runtime prefixes, fonts, theme storage, and Liquid drop providers:

| Key | Default | Purpose |
|---|---|---|
| `preview_script_path` | `'vendor/pagekit-studio/preview-client.js'` | Public path to the compiled preview runtime IIFE |
| `hash_prefix` | `'studio'` | URL hash prefix for iframe origin/session handshake |
| `event_prefix` | `'studio'` | DOM `CustomEvent` prefix (`<prefix>:section:load`, etc.) |
| `style_prefix` | `'studio-style-'` | `<style id="...">` prefix for per-section CSS |
| `theme_tokens_style_id` | `'studio-theme-tokens'` | `<style id="...">` for live theme token overrides (set to `'yp-theme-tokens'` when using the bundled `default` theme) |
| `css_var_prefix` | `'--theme-'` | Allowed CSS custom property prefix (set to `'--yp-'` when using the bundled `default` theme) |
| `default_title` | `null` | Fallback HTML `<title>` (defaults to `config('app.name')`) |
| `chrome_sections` | `['header', 'footer']` | Static global chrome region types |
| `fonts` | `[]` | Host font catalogue exposed to Liquid `font_face` filter |
| `platform_css` | `null` | Optional CSS appended to platform-owned blocks |
| `theme_storage` | `disk: local` | Multi-tenant theme storage driver config |
| `drop_providers` | `[]` | List of host `DropProvider` classes for custom Liquid drops |

::: tip Bundled Starter Theme Prefixes
If you use the bundled `default` starter theme, set `theme_tokens_style_id` to `'yp-theme-tokens'` and `css_var_prefix` to `'--yp-'` so live token updates match the starter theme's stylesheet variables.
:::

## Publishing Note

Composer/Packagist does not install directly from a monorepo subdirectory. When releasing `pagekit-studio/laravel-php`, `.github/workflows/split-laravel.yml` mirrors `packages/laravel-php/` to a read-only split repository.
