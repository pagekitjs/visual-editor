<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    type CSSProperties,
} from 'vue';
import type { DynamicSourceItem, DynamicSourceRef } from '../../../types';
import { usePropertiesContext } from '../context';
import { LinkIcon } from '../link';
import {
    computeFixedPopoverPosition,
    resolvePopoverTeleportTarget,
} from '../popoverPosition';
import type {
    NormalizedDynamicSourceCategory,
    NormalizedDynamicSourceConfig,
} from './types';
import { buildDynamicSourceCategories } from './utils';

const props = defineProps<{
    config: NormalizedDynamicSourceConfig;
    currentSource: string | null;
    anchorEl: HTMLElement | null;
}>();

const emit = defineEmits<{
    select: [ref: DynamicSourceRef];
    close: [];
}>();

const { bridge, getPickers, getDynamicSourceCategories, dynamicSourcesCache } =
    usePropertiesContext();

const rootRef = ref<HTMLDivElement | null>(null);
const view = ref<'categories' | 'items'>('categories');
const activeCategoryId = ref<string | null>(null);
const query = ref('');
const loading = ref(false);
const fetchedItems = ref<DynamicSourceItem[] | null>(null);
const popoverStyle = ref<CSSProperties>({});

const teleportTarget = computed(() =>
    resolvePopoverTeleportTarget(props.anchorEl),
);

function updatePosition(): void {
    if (!props.anchorEl || typeof window === 'undefined') {
        return;
    }

    const { style } = computeFixedPopoverPosition(
        props.anchorEl.getBoundingClientRect(),
        { width: window.innerWidth, height: window.innerHeight },
        { width: 248, align: 'right', estimatedHeight: 290 },
    );
    popoverStyle.value = style;
}

let activeController: AbortController | null = null;
let searchTimer: ReturnType<typeof setTimeout> | null = null;

const categories = computed<NormalizedDynamicSourceCategory[]>(() =>
    buildDynamicSourceCategories(
        getDynamicSourceCategories(),
        getPickers(),
        props.config,
        dynamicSourcesCache.value,
    ),
);

const activeCategory = computed<NormalizedDynamicSourceCategory | null>(() => {
    if (!activeCategoryId.value) {
        return null;
    }

    return (
        categories.value.find((c) => c.id === activeCategoryId.value) ?? null
    );
});

const displayedItems = computed<DynamicSourceItem[]>(() => {
    const base = fetchedItems.value ?? activeCategory.value?.items ?? [];
    const needle = query.value.trim().toLowerCase();

    if (!needle) {
        return base;
    }

    return base.filter(
        (item) =>
            item.label.toLowerCase().includes(needle) ||
            item.source.toLowerCase().includes(needle) ||
            (item.description?.toLowerCase().includes(needle) ?? false),
    );
});

const resultsLabel = computed(() => {
    if (loading.value) {
        return 'Loading…';
    }

    const count = displayedItems.value.length;

    return `${count} ${count === 1 ? 'result' : 'results'}`;
});

function abortPending(): void {
    if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
    }

    if (activeController) {
        activeController.abort();
        activeController = null;
    }

    loading.value = false;
}

async function fetchCategorySources(
    categoryId: string,
    q = '',
): Promise<void> {
    if (!bridge.listDynamicSources) {
        return;
    }

    abortPending();
    const controller = new AbortController();
    activeController = controller;
    loading.value = true;

    try {
        const res = await bridge.listDynamicSources({
            category: categoryId,
            kind: props.config.kind,
            query: q.trim() || undefined,
            signal: controller.signal,
        });

        if (controller.signal.aborted) {
            return;
        }

        const items = Array.isArray(res)
            ? res
            : Array.isArray(res?.items)
              ? res.items
              : null;

        if (items !== null) {
            fetchedItems.value = items;

            if (q.trim() === '') {
                dynamicSourcesCache.value = {
                    ...dynamicSourcesCache.value,
                    [categoryId]: items,
                };
            }
        }
    } catch (error) {
        if (!(error instanceof Error && error.name === 'AbortError')) {
            // Gracefully retain cached/initial items
        }
    } finally {
        if (activeController === controller) {
            activeController = null;
            loading.value = false;
        }
    }
}

function selectCategory(cat: NormalizedDynamicSourceCategory): void {
    activeCategoryId.value = cat.id;
    view.value = 'items';
    query.value = '';
    fetchedItems.value = null;
    void fetchCategorySources(cat.id);
}

function goBack(): void {
    abortPending();
    view.value = 'categories';
    activeCategoryId.value = null;
    query.value = '';
    fetchedItems.value = null;
}

function handleSearchInput(event: Event): void {
    const val = (event.target as HTMLInputElement).value;
    if (val === query.value) {
        return;
    }

    abortPending();
    query.value = val;
    fetchedItems.value = null;

    if (activeCategoryId.value && bridge.listDynamicSources) {
        const categoryId = activeCategoryId.value;
        searchTimer = setTimeout(() => {
            void fetchCategorySources(categoryId, val);
        }, 180);
    }
}

function handleSelectItem(item: DynamicSourceItem): void {
    emit('select', {
        $source: item.source,
        label: item.label,
        category: item.category,
    });
}

function handleClickOutside(event: MouseEvent): void {
    const target = event.target as Node | null;

    if (
        target &&
        (rootRef.value?.contains(target) || props.anchorEl?.contains(target))
    ) {
        return;
    }

    emit('close');
}

function handleEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.stopPropagation();

        if (view.value === 'items' && categories.value.length > 1) {
            goBack();
        } else {
            emit('close');
        }
    }
}

watch(
    () => props.anchorEl,
    () => {
        updatePosition();
    },
);

onMounted(() => {
    updatePosition();

    // If only a single category matches (e.g. kind: 'menu'), open straight into it and refresh live
    if (categories.value.length === 1) {
        selectCategory(categories.value[0]!);
    }

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    window.addEventListener('resize', updatePosition);
    window.addEventListener('scroll', updatePosition, true);
});

onBeforeUnmount(() => {
    abortPending();
    document.removeEventListener('mousedown', handleClickOutside);
    document.removeEventListener('keydown', handleEscape);
    window.removeEventListener('resize', updatePosition);
    window.removeEventListener('scroll', updatePosition, true);
});
</script>

<template>
    <Teleport :to="teleportTarget">
        <div
            ref="rootRef"
            class="pk-ds-popover"
            :style="popoverStyle"
            role="dialog"
            aria-label="Connect dynamic source"
        >
        <div class="pk-ds-popover__header">
            <template v-if="view === 'items' && categories.length > 1">
                <button
                    type="button"
                    class="pk-ds-popover__back"
                    @click="goBack"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        class="pk-ds-popover__back-icon"
                    >
                        <path d="m12 19-7-7 7-7" />
                        <path d="M19 12H5" />
                    </svg>
                    <span>Back</span>
                </button>
                <span class="pk-ds-popover__meta">{{ resultsLabel }}</span>
            </template>
            <template v-else-if="view === 'items' && activeCategory">
                <span class="pk-ds-popover__title">
                    {{ activeCategory.label }}
                </span>
                <span class="pk-ds-popover__meta">{{ resultsLabel }}</span>
            </template>
            <template v-else>
                <span class="pk-ds-popover__title">Dynamic data</span>
                <span class="pk-ds-popover__meta">
                    {{ categories.length }}
                    {{ categories.length === 1 ? 'source' : 'sources' }}
                </span>
            </template>
        </div>

        <div v-if="view === 'items'" class="pk-ds-popover__search">
            <input
                type="text"
                :value="query"
                :placeholder="`Search ${(activeCategory?.label ?? 'sources').toLowerCase()}…`"
                class="pk-ds-popover__search-input"
                @input="handleSearchInput"
            />
        </div>

        <div class="pk-ds-popover__list Editor-UI-scrollbar-thin">
            <template v-if="view === 'categories'">
                <button
                    v-for="cat in categories"
                    :key="cat.id"
                    type="button"
                    class="pk-ds-popover__row"
                    @click="selectCategory(cat)"
                >
                    <LinkIcon
                        :icon="cat.icon"
                        :category="cat.id"
                        :size="16"
                        class="pk-ds-popover__icon"
                    />
                    <span class="pk-ds-popover__label">{{ cat.label }}</span>
                </button>

                <div
                    v-if="categories.length === 0"
                    class="pk-ds-popover__empty"
                >
                    No dynamic data sources registered.
                </div>
            </template>

            <template v-else>
                <div
                    v-if="loading && displayedItems.length === 0"
                    class="pk-ds-popover__empty"
                >
                    Loading sources…
                </div>

                <button
                    v-for="item in displayedItems"
                    :key="item.source"
                    type="button"
                    class="pk-ds-popover__row"
                    :class="{
                        'pk-ds-popover__row--active':
                            item.source === currentSource,
                    }"
                    @click="handleSelectItem(item)"
                >
                    <LinkIcon
                        :icon="item.icon ?? activeCategory?.icon"
                        :category="item.category"
                        :size="16"
                        class="pk-ds-popover__icon"
                    />
                    <span class="pk-ds-popover__text">
                        <span class="pk-ds-popover__label">{{
                            item.label
                        }}</span>
                        <span
                            v-if="item.description"
                            class="pk-ds-popover__desc"
                        >
                            {{ item.description }}
                        </span>
                    </span>
                </button>

                <div
                    v-if="!loading && displayedItems.length === 0"
                    class="pk-ds-popover__empty"
                >
                    No matching sources found.
                </div>
            </template>
        </div>
        </div>
    </Teleport>
</template>

<style scoped>
.pk-ds-popover {
    position: fixed;
    z-index: 9999;
    width: 248px;
    display: flex;
    flex-direction: column;
    border-radius: 12px;
    border: 1px solid var(--editor-ui-color-border, #e5e7eb);
    background: var(--editor-ui-color-surface, #ffffff);
    box-shadow:
        0 10px 25px -5px rgba(0, 0, 0, 0.14),
        0 4px 10px -4px rgba(0, 0, 0, 0.08);
    overflow: hidden;
}

.pk-ds-popover__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--editor-ui-color-border, #e5e7eb);
}

.pk-ds-popover__title {
    font-size: 12px;
    font-weight: 600;
    color: var(--editor-ui-color-text, #111827);
}

.pk-ds-popover__meta {
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}

.pk-ds-popover__back {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    border: 0;
    background: transparent;
    padding: 2px 4px;
    margin: -2px -4px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 500;
    color: var(--editor-ui-color-text-secondary, #6b7280);
    cursor: pointer;
}

.pk-ds-popover__back:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-ds-popover__back-icon {
    width: 13px;
    height: 13px;
}

.pk-ds-popover__search {
    padding: 8px 8px 4px;
}

.pk-ds-popover__search-input {
    width: 100%;
    border-radius: 8px;
    border: 1px solid var(--editor-ui-color-border-input, #d1d5db);
    background: var(--editor-ui-color-surface, #ffffff);
    padding: 6px 8px;
    font-size: 12px;
    color: var(--editor-ui-color-text, #111827);
    outline: none;
}

.pk-ds-popover__search-input:focus {
    border-color: var(--editor-ui-color-selected, #2563eb);
}

.pk-ds-popover__list {
    flex: 1 1 auto;
    min-height: 0;
    max-height: 220px;
    overflow-y: auto;
    padding: 6px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.pk-ds-popover__row {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 8px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    padding: 7px 8px;
    text-align: left;
    font-size: 13px;
    color: var(--editor-ui-color-text, #111827);
    cursor: pointer;
    transition: background-color 120ms ease;
}

.pk-ds-popover__row:hover,
.pk-ds-popover__row--active {
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-ds-popover__row--active {
    font-weight: 500;
}

.pk-ds-popover__icon {
    color: var(--editor-ui-color-icon, #4b5563);
}

.pk-ds-popover__text {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}

.pk-ds-popover__label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pk-ds-popover__desc {
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pk-ds-popover__empty {
    padding: 14px 8px;
    text-align: center;
    font-size: 12px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}
</style>
