# @pagekitjs/visual-studio

Standalone Vue 3.5+ visual theme & page studio package for Pagekit Studio, built on `@pagekitjs/editor`.

## Quick Start

```vue
<script setup lang="ts">
import {
    PagekitStudio,
    createHttpBridge,
    type PageListItem,
} from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
import { computed } from 'vue';

const props = defineProps<{ studio: Record<string, any> }>();

const bridge = computed(() =>
    createHttpBridge({
        baseUrl: props.studio.endpoints?.baseUrl ?? '/studio',
    }),
);

function handleNavigatePage(page: PageListItem): void {
    if (page.edit_url) {
        window.location.assign(page.edit_url);
    }
}

function handleBack(): void {
    window.location.assign('/dashboard');
}
</script>

<template>
    <PagekitStudio
        :key="`${studio.page.id}:${studio.theme?.version_id ?? ''}`"
        :bridge="bridge"
        :page="studio.page"
        :theme="studio.theme"
        :manifest="studio.manifest ?? null"
        :theme-presets="studio.themePresets ?? []"
        :regions="studio.regions ?? {}"
        :pages="studio.pages ?? []"
        :pickers="studio.pickers ?? {}"
        :link-categories="studio.linkCategories ?? []"
        :dynamic-source-categories="studio.dynamicSourceCategories ?? []"
        :config="studio.config ?? {}"
        @navigate-page="handleNavigatePage"
        @back="handleBack"
    />
</template>
```

## Source Layout

```text
src/
├── index.ts
├── types.ts                 # Shared domain & wire-contract types matching spec/
├── PagekitStudio.vue        # Main studio shell component
├── adapter/                 # Page <-> @pagekitjs/editor transforms & schema mapping
├── bridge/                  # HTTP bridge adapter (createHttpBridge)
├── composables/             # useStudioEditor, useBunnyFonts
├── core/                    # Store, patch ops, region sync, constraints, validation
├── preview/                 # Compiled preview-runtime.iife.js + adapters
├── protocol/                # postMessage handshake & messages
├── session/                 # useStudioSession lifecycle
├── plugins/
│   ├── chrome/              # Page switcher, header actions, unsaved changes guard
│   ├── liquid-preview/      # Incremental section morphdom rendering
│   ├── theme-settings/      # Live CSS variable token overrides & presets
│   ├── url-state/           # Selection & viewport URL persistence
│   └── properties/
│       ├── fields/          # Pure *Field.vue renderers (LinkField, ListField, MediaField, ...)
│       ├── link/            # Categorized Shopify-style Link picker popover & icons
│       ├── list/            # Reusable repeatable List items & dynamic backend source popover
│       └── media/           # Media library modal, cropper & uploader
└── __tests__/
```

## Documentation

Full documentation lives under [`docs/vue/`](../../docs/vue/overview.md).
