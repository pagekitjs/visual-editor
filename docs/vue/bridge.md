# HTTP Bridge & Media Library

`@pagekitjs/visual-studio` keeps all UI components strictly decoupled from HTTP transport through the `CustomizerBridge` interface. Every optional capability (`listMedia`, `uploadMedia`, `updateMedia`, `deleteMedia`) degrades gracefully when omitted.

## Configuring `createHttpBridge`

```ts
import { createHttpBridge } from '@pagekitjs/visual-studio';

const bridge = createHttpBridge({
  baseUrl: '/my-workspace/studio/api',
  endpoints: {
    listMedia: '/my-workspace/media',                 // GET  (?kind=&q=)  -> { data: UploadedMedia[] }
    uploadMedia: '/my-workspace/media/upload',        // POST (multipart)  -> { data: UploadedMedia }
    deleteMedia: (id) => `/my-workspace/media/${id}`, // DELETE            -> 200 OK
  },
});
```

## Required Studio Endpoints

| Action | Method & Path | Purpose |
|---|---|---|
| Load Manifest | `GET {documentId}/manifest` | Fetch `BlockManifest` with ETag support |
| Preview Frame | `GET {documentId}/preview-frame` | Initial CSP-nonced iframe HTML |
| Render Sections | `POST {documentId}/render-sections` | Incremental `{ html, css, js }` updates |
| Sync State | `GET {documentId}/state` | Rebase after `409 Conflict` |
| Apply Patch Ops | `POST {documentId}/ops` | Atomic mutations guarded by `base_version` |
| Publish | `POST {documentId}/publish` | Publish active draft |
| Theme Settings | `PATCH theme-settings` | Persist global tokens & chrome sections |

## Media Library Behavior

- Supports `image`, `video`, `audio`, and `file` media kinds.
- Preserves keyboard accessibility, drag-and-drop safety, and automatic object URL revocation on unmount.
- The **Delete** button appears only when `deleteMedia` is configured on the bridge.
