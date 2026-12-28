# Vue 3 Studio Overview

`@pagekitjs/visual-studio` (`packages/vue`) is the standalone Vue 3.5+ visual theme & page studio shared across Laravel PHP, Laravel Go, and Laravel Rust backends.

## Source Layout

```text
packages/vue/src/
├── index.ts
├── types.ts                 # Shared domain & wire-contract types matching spec/
├── PagekitStudio.vue        # Main studio shell component
├── adapter/                 # Page <-> @pagekitjs/editor transforms & schema mapping
├── bridge/                  # HTTP bridge adapter (createHttpBridge)
├── composables/             # useStudioEditor, useBunnyFonts
├── core/                    # Store, patch ops, region sync, constraints, validation
├── preview/                 # Compiled preview-runtime.iife.js + Alpine/Livewire adapters
├── protocol/                # postMessage handshake & messages
├── session/                 # useStudioSession lifecycle orchestrator
├── plugins/
│   ├── chrome/              # Page switcher, navigation chrome & unsaved changes guard
│   ├── liquid-preview/      # Incremental section morphdom rendering
│   ├── theme-settings/      # Live CSS variable token overrides & presets
│   ├── url-state/           # Selection & viewport URL persistence
│   └── properties/
│       ├── fields/          # Pure *Field.vue property field renderers (LinkField, ListField, MediaField, ...)
│       ├── link/            # Shopify-style categorized Link picker popover & icons
│       ├── list/            # Reusable repeatable List items & dynamic backend source popover
│       └── media/           # Media library modal, cropper & uploader
└── __tests__/
```

## Mounting `<PagekitStudio>`

Import the studio component, its stylesheet, and `createHttpBridge` from `@pagekitjs/visual-studio`:

```vue
<script setup lang="ts">
import { PagekitStudio, createHttpBridge } from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
import { computed } from 'vue';

const props = defineProps<{ studio: Record<string, any> }>();

const bridge = computed(() =>
  createHttpBridge({
    baseUrl: props.studio.endpoints?.baseUrl ?? '/studio',
  }),
);
</script>

<template>
  <PagekitStudio
    :key="`${studio.page.id}:${studio.theme?.version_id ?? ''}`"
    :bridge="bridge"
    :page="studio.page"
    :theme="studio.theme"
    :manifest="studio.manifest ?? null"
    :regions="studio.regions ?? {}"
    :theme-presets="studio.themePresets ?? []"
    :pages="studio.pages ?? []"
    :pickers="studio.pickers ?? {}"
    :link-categories="studio.linkCategories ?? []"
    :dynamic-source-categories="studio.dynamicSourceCategories ?? []"
    :config="studio.config ?? {}"
  />
</template>
```

### `<PagekitStudio>` Props

| Prop | Type | Description |
|---|---|---|
| `bridge` | `StudioBridge` | **Required.** Transport adapter created via `createHttpBridge()` or a custom implementation |
| `page` | `PageMeta` | **Required.** Active page metadata, `version_number`, and `content` (`StudioPage`) |
| `theme` | `ThemeMeta \| null` | Active theme metadata, `settings_schema`, and `settings_values` |
| `manifest` | `BlockManifest \| null` | Compiled block manifest (when provided, replaces legacy `theme.sections`) |
| `regions` | `StudioRegionsMap` | Shared multi-section regions (e.g. `header`, `footer`) |
| `themePresets` | `ThemePreset[]` | Optional selectable theme setting presets |
| `pages` | `PageListItem[]` | Page list shown in the top-bar page switcher |
| `pickers` | `PickerRegistry` | Entity/media picker registry keyed by kind (`page`, `menu`, `media`, etc.) |
| `linkCategories` | `LinkCategory[]` | Categorized links with optional icons for the Shopify-style `LinkField` popover |
| `dynamicSourceCategories` | `DynamicSourceCategory[]` | Registered backend data source categories for `ListField`'s database icon picker |
| `fonts` | `FontOption[]` | Custom font list for `FontField` |
| `plugins` | `ComposeEditorPlugin[]` | Additional `@pagekitjs/editor` plugins |
| `headerActions` | `HeaderAction[]` | Extra buttons injected into the studio top bar |
| `config` | `StudioConfig` | Handshake prefix, style ID, preview debounce, device presets |
| `features` | `StudioFeatures` | Feature toggles (`urlState`, `bunnyFonts`, `externalSync`) |
| `ui` | `StudioUiOptions` | Editor color mode (`light`/`dark`), panel alignment, blocks display mode |

## Reusable Property Fields (`LinkField` & `ListField`)

`createPropertiesPlugin` registers all Studio property fields onto `@pagekitjs/editor`:

- **`link` (`LinkField`):** Single rounded input with left category/external icon, right `×` clear button, top-right open-in-new-tab action, two-level category drill-down popover (`← Back`, `N results`), live refresh via `bridge.listLinks()`, and direct external `https://...` link entry.
- **`list` (`ListField`):** Reusable, schema-driven repeatable item list. Each item card renders subfields through `@pagekitjs/editor/ui`'s `<PropertyField>`. In manifest-driven `item_schema` definitions, all supported canonical schema types (`text`, `url` → `LinkField`, `textarea`, `richtext`, `inline_richtext`, `number`, `range`, `select`, `checkbox`, `image`, `video`, `color`, `palette_color`, `gradient`, `spacing`, `font`, `entity`, `link_list`, etc.) are mapped automatically by `mapSettingToPropertyField`; when passing an already-mapped `itemSchema` directly to `ListField`, any custom plugin-registered property field renderer also works. When `dynamic_source` is enabled, a database icon in the header opens a live dynamic backend data picker (`bridge.listDynamicSources()`).

Both `LinkField` and `ListField` are exported from `@pagekitjs/visual-studio/plugins` so custom plugins can compose or extend them directly.

## Development & Verification

```bash
bun run test:vue
bun run types:vue
bun run build:vue
```
