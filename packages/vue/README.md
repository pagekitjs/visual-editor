# @pagekitjs/visual-studio

Vue 3 visual studio package for Pagekit Studio.

## Source layout

```text
src/
├── index.ts
├── types.ts
├── ThemeCustomizer.vue
├── adapter/                 # Document <-> @pagekitjs/editor transforms
├── bridge/                  # HTTP bridge adapters
├── core/                    # Store, patch ops, constraints, validation
├── preview/                 # IIFE runtime + adapters
├── protocol/                # postMessage handshake & messages
├── plugins/
│   ├── chrome/
│   ├── liquid-preview/
│   ├── theme-settings/
│   ├── url-state/
│   └── properties/
│       ├── fields/          # Pure *Field.vue renderers
│       └── media/           # Media library, cropper, uploader
└── __tests__/
```
