<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    PagekitStudio,
    createHttpBridge,
    type BlockManifest,
    type DynamicSourceCategory,
    type LinkCategory,
    type PageListItem,
    type PageMeta,
    type PickerRegistry,
    type StudioConfig,
    type StudioRegionsMap,
    type ThemeMeta,
    type ThemePreset,
} from '@pagekitjs/visual-studio';
import '@pagekitjs/visual-studio/style.css';
import { computed } from 'vue';

interface StudioBootstrapPayload {
    page: PageMeta;
    theme: ThemeMeta | null;
    manifest?: BlockManifest | null;
    themePresets?: ThemePreset[];
    regions?: StudioRegionsMap;
    pages?: PageListItem[];
    pickers?: PickerRegistry;
    linkCategories?: LinkCategory[];
    dynamicSourceCategories?: DynamicSourceCategory[];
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
    <Head :title="`${studio.page.name} — Visual Theme Studio`" />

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
        @back="handleBack"
        @navigate-page="handleNavigateDocument"
        @view-page="handleViewPage"
    />
</template>
