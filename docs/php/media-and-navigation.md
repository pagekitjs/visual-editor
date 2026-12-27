# Media, Navigation & Security

## Media Library Integration

The frontend Media Library modal is completely **storage-agnostic**. Host apps opt into features via `CustomizerBridge` / `createHttpBridge`:

```ts
createHttpBridge({
  baseUrl: '/my-workspace/documents',
  endpoints: {
    listMedia: '/my-workspace/media',                 // GET  (?kind=&q=)  -> { data: UploadedMedia[] }
    uploadMedia: '/my-workspace/media/upload',        // POST (multipart)  -> { data: UploadedMedia }
    deleteMedia: (id) => `/my-workspace/media/${id}`, // DELETE            -> 200 OK
  },
});
```

Supported media kinds: `image`, `video`, `audio`, and `file`. Uploaded items persist in session state across modal open/close cycles automatically, and the Delete button appears only when `deleteMedia` is configured.

## Navigation & Menus (`MenuResolver`)

Implement `PagekitStudio\Laravel\Contracts\MenuResolver` to resolve `link_list` setting handles (e.g. `main-menu`) into `MenuDrop` objects before Liquid renders:

```liquid
{% for link in block.settings.menu.links %}
  <a href="{{ link.url }}" {% if link.current %}aria-current="page"{% endif %}>
    {{ link.title | escape }}
  </a>
{% endfor %}
```

## Security Guarantees

- **Strict Preview CSP:** Every `preview-frame` response attaches a fresh cryptographic nonce (`script-src 'nonce-...'`) and `frame-ancestors`.
- **Sandboxed Liquid (`0x15f/liquid`):** Uses `TemplatePolicy` with an explicit read-only Drop allowlist and `ResourceLimits` (time, render score, assign score, collection size).
- **Rich Text & URL Sanitization:** `RichTextSanitizer` strips scripts/event handlers; `UrlSettingValidator` enforces `http`, `https`, `mailto`, `tel`, relative paths, and `#` (rejecting `javascript:` and `data:`).
- **CSS Variable Validation:** `ThemeTokenCssGenerator` and `ThemeCompiler` validate `css_var` names against `config('pagekit-studio.css_var_prefix')` and reject `;`, `{`, `}`, `<`, `>`, `url(`, and `expression(`.
- **No Raw Liquid in Saved Data:** Palette references store structured JSON (`{ "palette": "color1" }`) instead of Liquid strings.

See [Security Invariants](/shared/security) for the full cross-framework security contract.
