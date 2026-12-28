<script setup lang="ts">
import type { ComposeEditorPlugin, PagekitEditor } from '@pagekitjs/editor';
import { ref, useAttrs } from 'vue';
import PreviewProgressBar from './plugins/liquid-preview/PreviewProgressBar.vue';
import { useStudioSession } from './session/useStudioSession';
import type {
    BlockManifest,
    DynamicSourceCategory,
    FontOption,
    HeaderAction,
    LinkCategory,
    PageListItem,
    PageMeta,
    PickerRegistry,
    StudioBridge,
    StudioConfig,
    StudioFeatures,
    StudioRegionsMap,
    StudioUiOptions,
    ThemeMeta,
    ThemePreset,
    ValidationIssue,
} from './types';

/**
 * Reusable Liquid Theme Studio shell.
 *
 * Note: Remount this component via `:key="`${page.id}:${theme?.version_id ?? ''}`"`
 * when switching pages or theme versions.
 */
const props = withDefaults(
    defineProps<{
        bridge: StudioBridge;
        page: PageMeta;
        theme: ThemeMeta | null;
        manifest?: BlockManifest | null;
        regions?: StudioRegionsMap;
        themePresets?: ThemePreset[];
        pages?: PageListItem[];
        pickers?: PickerRegistry;
        linkCategories?: LinkCategory[];
        dynamicSourceCategories?: DynamicSourceCategory[];
        fonts?: FontOption[];
        plugins?: ComposeEditorPlugin[];
        headerActions?: HeaderAction[];
        config?: StudioConfig;
        features?: StudioFeatures;
        ui?: StudioUiOptions;
    }>(),
    {
        manifest: null,
        regions: () => ({}),
        themePresets: () => [],
        pages: () => [],
        pickers: () => ({}),
        linkCategories: () => [],
        dynamicSourceCategories: () => [],
        plugins: () => [],
        headerActions: () => [],
        config: () => ({}),
        features: () => ({}),
        ui: () => ({}),
    },
);

const emit = defineEmits<{
    ready: [editor: PagekitEditor];
    save: [payload: { versionNumber: number }];
    publish: [ok: boolean];
    conflict: [currentVersion: number | null];
    'validation-error': [issues: ValidationIssue[]];
    'preview-error': [error: unknown];
    back: [];
    'view-page': [url: string];
    'navigate-page': [url: string, page?: PageListItem];
}>();

const mountEl = ref<HTMLElement | null>(null);

const attrs = useAttrs();
const session = useStudioSession({
    mountEl,
    bridge: props.bridge,
    page: props.page,
    theme: props.theme,
    manifest: props.manifest,
    regions: props.regions,
    themePresets: props.themePresets,
    pages: props.pages,
    pickers: props.pickers,
    linkCategories: props.linkCategories,
    dynamicSourceCategories: props.dynamicSourceCategories,
    fonts: props.fonts,
    plugins: props.plugins,
    headerActions: props.headerActions,
    config: props.config,
    features: props.features,
    ui: props.ui,
    onReady: (editor) => emit('ready', editor),
    onSave: (payload) => emit('save', payload),
    onPublish: (ok) => emit('publish', ok),
    onConflict: (version) => emit('conflict', version),
    onValidationError: (issues) => emit('validation-error', issues),
    onPreviewError: (error) => emit('preview-error', error),
    onBack: () => emit('back'),
    onViewPage:
        typeof attrs.onViewPage === 'function'
            ? (url) => emit('view-page', url)
            : undefined,
    onNavigatePage: (url, page) => emit('navigate-page', url, page),
});

defineExpose({
    getEditor: session.getEditor,
    store: session.store,
    themeSettings: session.themeSettings,
    isPreviewRendering: session.isPreviewRendering,
    flushPending: session.flushPending,
});
</script>
<style lang="css" scoped>
.component-wrapper {
    background-color: var(--studio-bg-primary);
    height: 100dvh;
    width: 100dvw;
    overflow: hidden;
    position: relative;
}
</style>

<template>
    <div class="component-wrapper">
        <div ref="mountEl" class="h-full w-full" />
        <PreviewProgressBar :active="session.isPreviewRendering.value" />
    </div>
</template>
