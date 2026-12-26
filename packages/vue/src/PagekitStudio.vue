<script setup lang="ts">
import type { ComposeEditorPlugin, PagekitEditor } from '@pagekitjs/editor';
import { ref, useAttrs } from 'vue';
import PreviewProgressBar from './plugins/liquid-preview/PreviewProgressBar.vue';
import { useStudioSession } from './session/useStudioSession';
import type {
    BlockManifest,
    ChromeSectionsMap,
    StudioBridge,
    StudioConfig,
    DocumentMeta,
    StudioFeatures,
    HeaderAction,
    ThemeMeta,
    StudioUiOptions,
    DocumentListItem,
    FontOption,
    PickerRegistry,
    ThemePreset,
    ValidationIssue,
} from './types';

/**
 * Reusable Liquid Theme Studio shell.
 *
 * Note: Remount this component via `:key="`${document.id}:${theme?.version_id ?? ''}`"`
 * when switching documents or theme versions.
 */
const props = withDefaults(
    defineProps<{
        bridge: StudioBridge;
        document: DocumentMeta;
        theme: ThemeMeta | null;
        manifest?: BlockManifest | null;
        chromeSections?: ChromeSectionsMap;
        themePresets?: ThemePreset[];
        documents?: DocumentListItem[];
        pickers?: PickerRegistry;
        fonts?: FontOption[];
        plugins?: ComposeEditorPlugin[];
        headerActions?: HeaderAction[];
        config?: StudioConfig;
        features?: StudioFeatures;
        ui?: StudioUiOptions;
    }>(),
    {
        manifest: null,
        chromeSections: () => ({}),
        themePresets: () => [],
        documents: () => [],
        pickers: () => ({}),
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
    'navigate-document': [url: string, doc?: DocumentListItem];
}>();

const mountEl = ref<HTMLElement | null>(null);

const attrs = useAttrs();
const session = useStudioSession({
    mountEl,
    bridge: props.bridge,
    document: props.document,
    theme: props.theme,
    manifest: props.manifest,
    chromeSections: props.chromeSections,
    themePresets: props.themePresets,
    documents: props.documents,
    pickers: props.pickers,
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
    onNavigateDocument: (url, doc) => emit('navigate-document', url, doc),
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
