# HTTP Bridge, Links, Dynamic Sources & Media

`@pagekitjs/visual-studio` keeps all UI components strictly decoupled from HTTP transport through the `StudioBridge` interface. Every optional capability (`listLinks`, `listDynamicSources`, `listMedia`, `uploadMedia`, `updateMedia`, `deleteMedia`, `createPage`) degrades gracefully when omitted or unavailable.

## Configuring `createHttpBridge`

```ts
import { createHttpBridge } from '@pagekitjs/visual-studio';

const bridge = createHttpBridge({
  baseUrl: '/my-workspace/studio/api',
  endpoints: {
    // Optional overrides — `links` and `dynamicSources` default to `${baseUrl}/links` and `${baseUrl}/dynamic-sources`
    links: '/my-workspace/studio/api/links',
    dynamicSources: '/my-workspace/studio/api/dynamic-sources',

    // Optional Media Library & page creation endpoints
    listMedia: '/my-workspace/media',                  // GET    (?kind=&q=)  -> { data: UploadedMedia[] }
    uploadMedia: '/my-workspace/media/upload',         // POST   (multipart)  -> { data: UploadedMedia }
    updateMedia: (id) => `/my-workspace/media/${id}`,  // PATCH  (JSON)       -> { data: UploadedMedia }
    deleteMedia: (id) => `/my-workspace/media/${id}`,  // DELETE              -> 200 OK
    createPage: '/my-workspace/pages',                 // POST   ({ name })   -> { data: PageListItem }
  },
});
```

## Studio API Endpoints

| Action | Method & Path | Purpose |
|---|---|---|
| Load Manifest | `GET {pageId}/manifest` | Fetch `BlockManifest` with `ETag` support |
| Preview Frame | `GET {pageId}/preview-frame` | Initial CSP-nonced iframe HTML |
| Render Sections | `POST {pageId}/render-sections` | Incremental `{ html, css, js }` morphdom updates |
| Sync State | `GET {pageId}/state` | Rebase after `409 Conflict` or external edits |
| Apply Patch Ops | `POST {pageId}/ops` | Atomic mutations guarded by `base_version` |
| Publish | `POST {pageId}/publish` | Publish active draft |
| Theme Settings | `PATCH theme-settings` | Persist global tokens & shared region overrides |
| Link Picker | `GET links` | Return `categories` or refreshed `items` for `?category=...&q=...` |
| Dynamic Sources | `GET dynamic-sources` | Return dynamic list `categories` or `items` for `?category=...&kind=...&q=...` |

## Links Interface (`LinkField` + `bridge.listLinks`)

The `LinkField` displays a single rounded input with a left icon (matched category icon or external-link icon) and a right `×` clear button.

1. **First Popover (Categories):** Shows categories supplied via `:link-categories` (plus any link-bearing entries from legacy `:pickers` as a backwards-compatible fallback). Each category accepts an optional `icon` (a built-in icon name such as `'collection'`, `'product'`, `'page'`, `'blog'`, `'blog_post'`, `'policy'`, `'menu'`, `'home'`, `'external'`, `'link'`, `'folder'`, `'file'`, or sanitized custom `<svg>` markup). When omitted, sensible Shopify-style default icons are selected automatically from the category ID.
2. **Category Drill-Down & Live Refresh:** Clicking a category (e.g., **Pages**) transitions into a `← Back` / `N results` view, shows any cached items immediately, and calls `bridge.listLinks({ category, query, signal })` to refresh items live in case backend records changed since the editor opened.
3. **Custom External URLs:** Typing any `https://...`, `http://...`, `mailto:`, `tel:`, `/path`, `#anchor`, or bare domain (auto-prefixed with `https://`) lets users apply a custom link directly. Disallowed schemes (`javascript:`, `data:`, `//`) are rejected.

### `GET links` Response Shape

```json
// GET /studio/links (categories)
{
  "categories": [
    { "id": "pages", "label": "Pages", "icon": "page" },
    { "id": "collections", "label": "Collections", "icon": "collection" },
    { "id": "blogs", "label": "Blogs", "icon": "blog" }
  ]
}

// GET /studio/links?category=pages&q=contact (refreshed items)
{
  "category": "pages",
  "items": [
    { "id": "contact", "label": "Contact", "url": "/contact", "category": "pages", "icon": "page" },
    { "id": "privacy", "label": "Your Privacy Choices", "url": "/privacy", "category": "pages", "icon": "page" }
  ]
}
```

## Dynamic Backend Sources (`ListField` + `bridge.listDynamicSources`)

When a `list` field declares `dynamic_source` in its schema, a **database icon** appears in the top-right of the field header. Clicking it opens a popover backed by `:dynamic-source-categories` and live refreshes via `bridge.listDynamicSources({ category, kind, query, signal })`.

Selecting a source binds the `list` setting to a structured dynamic reference:

```json
{
  "$source": "menu:main-menu",
  "label": "Main Menu",
  "category": "menu"
}
```

Disconnecting the source via the `×` button switches the field back to manual item editing.

## Media Library Behavior

- Supports `image`, `video`, `audio`, and `file` media kinds.
- Preserves keyboard accessibility, drag-and-drop safety, and automatic object URL revocation on unmount.
- The **Delete** button appears only when `deleteMedia` is configured on the bridge.
