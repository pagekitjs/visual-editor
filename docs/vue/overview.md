# Vue 3 Studio Overview

`@pagekitjs/visual-studio` (`packages/vue`) is the standalone Vue 3.5+ visual editor shell shared across Laravel PHP, Laravel Go, and Laravel Rust backends.

## Source Layout

```text
packages/vue/src/
├── index.ts
├── types.ts                 # Shared domain & wire-contract types matching spec/
├── ThemeCustomizer.vue      # Main studio shell
├── adapter/                 # Document <-> @pagekitjs/editor transforms
├── bridge/                  # HTTP bridge adapters (createHttpBridge)
├── core/                    # Store, patch ops, constraints, validation
├── preview/                 # Compiled preview-runtime.iife.js + adapters
├── protocol/                # postMessage handshake & messages
├── plugins/
│   ├── chrome/              # Static header/footer chrome editing
│   ├── liquid-preview/      # Incremental section morphdom rendering
│   ├── theme-settings/      # Live CSS variable token overrides
│   ├── url-state/           # Selection & viewport URL persistence
│   └── properties/
│       ├── fields/          # Pure *Field.vue renderers
│       └── media/           # Media library, cropper, uploader
└── __tests__/
```

## Mounting `<PagekitStudio>`

Import the studio component, its stylesheet, and the HTTP bridge factory from the root package export:

```vue
<script setup lang="ts">
import { PagekitStudio, createHttpBridge } from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
import { computed } from 'vue';

const props = defineProps<{ studio: Record<string, any> }>();

const bridge = computed(() =>
  createHttpBridge({
    baseUrl: props.studio.endpoints?.baseUrl ?? '/studio/api',
  }),
);
</script>

<template>
  <PagekitStudio
    :key="`${studio.document.id}:${studio.theme?.version_id ?? ''}`"
    :bridge="bridge"
    :document="studio.document"
    :theme="studio.theme"
    :manifest="studio.manifest ?? null"
    :chrome-sections="studio.chromeSections ?? {}"
    :documents="studio.documents ?? []"
    :pickers="studio.pickers ?? {}"
    :config="studio.config ?? {}"
  />
</template>
```

## Development & Verification

```bash
bun run test:vue
bun run types:vue
bun run build:vue
```
