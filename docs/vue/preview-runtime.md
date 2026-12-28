# Preview Runtime

The live preview iframe runs a self-contained IIFE bundle (`preview-runtime.iife.js`) compiled from `packages/vue/src/preview/**`.

## How It Works

1. The backend renders `GET {pageId}/preview-frame` with a cryptographic CSP nonce and injects `preview-runtime.iife.js`.
2. The parent studio window and iframe complete an origin- and session-token-verified `postMessage` handshake (configured via `hash_prefix`).
3. When a user edits a setting, reorders blocks, or updates theme tokens:
   - Live CSS token changes apply immediately to `<style id="studio-theme-tokens-live">` while canonical server-compiled styles refresh `#studio-theme-tokens`.
   - Structural or Liquid changes call `POST {pageId}/render-sections` and morph the affected section DOM in place with `morphdom`.
   - Inline text edits sync back to the studio store via `[data-edit="<id>"]` attributes.

## Syncing Across Backends

Whenever `packages/vue/src/preview/**` changes, rebuild the Vue package and sync the compiled IIFE so all three backend packages ship byte-identical assets:

```bash
bun run build:vue
bun run sync:preview
```

`sync:preview` copies `preview-runtime.iife.js` into:

- `packages/laravel-php/resources/dist/preview-runtime.iife.js`
- `packages/laravel-go/assets/preview-runtime.iife.js`
- `packages/laravel-rust/assets/preview-runtime.iife.js`
