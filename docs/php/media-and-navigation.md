# Links, Media, Navigation & Security

## Categorized Link Picker (`TenantLinkProvider`)

Every `url` setting renders the Shopify-style `LinkField` in the editor: clicking the input opens a category popover (`Pages`, `Collections`, `Products`, `Blogs`, `Blog posts`, `Policies`, etc.); clicking a category triggers a live `GET {prefix}/links?category=<id>` refresh to fetch up-to-date tenant records; typing any `https://...` URL lets users enter external links directly.

By default, `StudioServiceProvider` binds `PagekitStudio\Support\LinkProvider` as `TenantLinkProvider`, which automatically serves pages from `PageStore` and mirrors any link-bearing categories from `RenderContextProvider::pickers()`.

To supply custom categories (Collections, Products, Blogs, Policies, etc.) and custom icons, bind your own `TenantLinkProvider` in `AppServiceProvider::register()`:

```php
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;
use PagekitStudio\Data\StoredPage;

final class AppTenantLinkProvider implements TenantLinkProvider
{
    public function categories(TenantContext $tenant, ?StoredPage $page = null): array
    {
        return [
            new LinkCategory(id: 'collections', label: 'Collections', icon: 'collection'),
            new LinkCategory(id: 'products', label: 'Products', icon: 'product'),
            new LinkCategory(id: 'pages', label: 'Pages', icon: 'page'),
            new LinkCategory(id: 'blogs', label: 'Blogs', icon: 'blog'),
            new LinkCategory(id: 'blog_posts', label: 'Blog posts', icon: 'blog_post'),
            new LinkCategory(id: 'policies', label: 'Policies', icon: 'policy'),
        ];
    }

    public function links(TenantContext $tenant, string $category, string $query = '', ?StoredPage $page = null): array
    {
        return match ($category) {
            'pages' => Page::query()
                ->where('tenant_id', $tenant->id())
                ->when($query !== '', fn ($q) => $q->where('title', 'like', "%{$query}%"))
                ->get()
                ->map(fn ($p) => new LinkItem(
                    id: (string) $p->id,
                    label: $p->title,
                    url: '/' . ltrim($p->slug, '/'),
                    category: 'pages',
                    icon: 'page',
                ))
                ->all(),
            default => [],
        };
    }
}
```

### Supported Built-in Link Icons

Omit `icon` to let Pagekit Studio pick a default icon automatically from the category ID, or pass any built-in icon name (`collection`, `product`, `page`, `blog`, `blog_post`, `policy`, `menu`, `home`, `external`, `link`, `tag`, `folder`, `file`) or safe inline `<svg>` markup (sanitized in the frontend before rendering).

## Navigation & Menus (`list` + `MenuResolver`)

Navigation menus in the default theme use the reusable `list` field (`menu_handle`) with `dynamic_source: { "allow": true, "kind": "menu" }`:

- **Manual items:** Editors manage links directly inside the block (each item has `label`, `url` powered by the Shopify-style `LinkField`, and `new_tab`, with `#` placeholders by default).
- **Dynamic backend menus:** Editors click the **database icon** in the top-right of `Menu handle` to bind the block dynamically to a tenant menu (stored as `{ "$source": "menu:main-menu", "label": "Main Menu", "category": "menu" }`).

Implement `PagekitStudio\Contracts\MenuResolver` to resolve menu handles into `MenuDrop` trees at render time, and list available menu handles in `RenderContextProvider::pickers()['menu']` (or register a custom `DynamicSourceProvider` for category `'menu'`):

```liquid
{% for item in block.settings.menu_handle %}
  <a
    href="{{ item.url | default: '#' | escape }}"
    {% if item.current %}aria-current="page"{% endif %}
    {% if item.new_tab %}target="_blank" rel="noopener noreferrer"{% endif %}
  >
    {{ item.label | default: item.title | escape }}
  </a>
{% endfor %}
```

Themes using legacy `link_list` settings remain fully supported — `MediaAndLinkSettingType::hydrate()` continues to hydrate `link_list` handles directly into `MenuDrop`.

## Media Library Integration

The frontend Media Library modal is completely **storage-agnostic**. Host apps opt into features via `StudioBridge` / `createHttpBridge`:

```ts
createHttpBridge({
  baseUrl: '/my-workspace/studio/api',
  endpoints: {
    listMedia: '/my-workspace/media',                  // GET    (?kind=&q=)  -> { data: UploadedMedia[] }
    uploadMedia: '/my-workspace/media/upload',         // POST   (multipart)  -> { data: UploadedMedia }
    updateMedia: (id) => `/my-workspace/media/${id}`,  // PATCH  (JSON)       -> { data: UploadedMedia }
    deleteMedia: (id) => `/my-workspace/media/${id}`,  // DELETE              -> 200 OK
  },
});
```

Supported media kinds: `image`, `video`, `audio`, and `file`. Uploaded items persist in session state across modal open/close cycles automatically, and the Delete button appears only when `deleteMedia` is configured.

## Security Guarantees

- **Strict Preview CSP:** Every `preview-frame` response attaches a fresh cryptographic nonce (`script-src 'nonce-...'`) and `frame-ancestors`.
- **Sandboxed Liquid (`0x15f/liquid`):** Uses `TemplatePolicy` with an explicit read-only Drop allowlist and `ResourceLimits` (time, render score, assign score, collection size).
- **Recursive List, Rich Text & URL Sanitization:** `RichTextSanitizer` strips scripts/event handlers; `UrlSettingValidator` enforces `http`, `https`, `mailto`, `tel`, relative paths, and `#` (rejecting `javascript:`, `data:`, and `//`). `ListSettingType` and `PageSanitizer` apply these checks recursively to every subfield inside every list item and validate dynamic `$source` references against a strict identifier pattern.
- **CSS Variable Validation:** `ThemeTokenCssGenerator` and `ThemeCompiler` validate `css_var` names against the theme's `tokens.prefix` and reject `;`, `{`, `}`, `<`, `>`, `url(`, and `expression(`.
- **No Raw Liquid in Saved Data:** Palette references (`{ "palette": "color1" }`) and dynamic list bindings (`{ "$source": "menu:main-menu" }`) store structured JSON instead of raw Liquid expressions.

See [Security Invariants](/shared/security) for the full cross-framework security contract.
