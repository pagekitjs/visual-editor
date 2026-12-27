<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    PagekitStudio,
    createHttpBridge,
    type BlockManifest,
    type ChromeSectionsMap,
    type DocumentListItem,
    type DocumentMeta,
    type PickerRegistry,
    type StudioConfig,
    type ThemeMeta,
    type ThemePreset,
} from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
import { computed } from 'vue';

interface StudioBootstrapPayload {
    document: DocumentMeta;
    theme: ThemeMeta | null;
    manifest?: BlockManifest | null;
    themePresets?: ThemePreset[];
    chromeSections?: ChromeSectionsMap;
    documents?: DocumentListItem[];
    pickers?: PickerRegistry;
    endpoints?: {
        baseUrl?: string;
    };
    config?: StudioConfig;
}

const props = defineProps<{
    studio: StudioBootstrapPayload;
}>();

const bridge = computed(() =>
    createHttpBridge({
        baseUrl: props.studio.endpoints?.baseUrl ?? '/studio/api',
    }),
);

function handleBack(): void {
    router.visit('/');
}

function handleNavigateDocument(url: string): void {
    router.visit(url);
}

function handleViewPage(url: string): void {
    window.open(url, '_blank', 'noopener,noreferrer');
}
</script>

<template>
    <Head :title="`${studio.document.name} — Visual Theme Studio`" />

    <PagekitStudio
        :key="`${studio.document.id}:${studio.theme?.version_id ?? ''}`"
        :bridge="bridge"
        :document="studio.document"
        :theme="studio.theme"
        :manifest="studio.manifest ?? null"
        :chrome-sections="studio.chromeSections ?? {}"
        :theme-presets="studio.themePresets ?? []"
        :documents="studio.documents ?? []"
        :pickers="studio.pickers ?? {}"
        :config="studio.config ?? {}"
        @back="handleBack"
        @navigate-document="handleNavigateDocument"
        @view-page="handleViewPage"
    />
</template>
