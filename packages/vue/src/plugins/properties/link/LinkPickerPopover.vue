<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
    type CSSProperties,
} from 'vue';
import type { LinkItem } from '../../../types';
import {
    computeFixedPopoverPosition,
    resolvePopoverTeleportTarget,
} from '../popoverPosition';
import LinkIcon from './LinkIcon.vue';
import type { LinkPickerView, NormalizedLinkCategory } from './types';
import {
    isExternalUrl,
    isLikelyCustomUrl,
    normalizeCustomUrl,
} from './utils';

const props = defineProps<{
    categories: NormalizedLinkCategory[];
    view: LinkPickerView;
    activeCategory: NormalizedLinkCategory | null;
    items: LinkItem[];
    loading: boolean;
    query: string;
    currentUrl: string;
    anchorEl: HTMLElement | null;
}>();

const emit = defineEmits<{
    'select-category': [category: NormalizedLinkCategory];
    'select-item': [item: LinkItem];
    'select-custom': [url: string];
    back: [];
}>();

const highlightedIndex = ref(-1);
const popoverEl = ref<HTMLDivElement | null>(null);
const listRef = ref<HTMLDivElement | null>(null);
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
        { matchAnchorWidth: true, align: 'left', estimatedHeight: 280 },
    );
    popoverStyle.value = style;
}

function containsNode(node: Node | null): boolean {
    return Boolean(node && popoverEl.value?.contains(node));
}

const trimmedQuery = computed(() => props.query.trim());

const customUrlCandidate = computed<string | null>(() => {
    if (!isLikelyCustomUrl(trimmedQuery.value)) {
        return null;
    }

    const normalized = normalizeCustomUrl(trimmedQuery.value);

    return normalized && normalized.length > 0 ? normalized : null;
});

const searchMatches = computed<LinkItem[]>(() => {
    const q = trimmedQuery.value.toLowerCase();

    if (props.view === 'items') {
        if (!q) {
            return props.items;
        }

        return props.items.filter(
            (item) =>
                item.label.toLowerCase().includes(q) ||
                item.url.toLowerCase().includes(q),
        );
    }

    if (!q) {
        return [];
    }

    const matches: LinkItem[] = [];
    const seen = new Set<string>();

    for (const cat of props.categories) {
        for (const item of cat.items) {
            if (
                !seen.has(item.url) &&
                (item.label.toLowerCase().includes(q) ||
                    item.url.toLowerCase().includes(q))
            ) {
                seen.add(item.url);
                matches.push(item);
            }
        }
    }

    return matches;
});

const isRootSearching = computed(
    () => props.view === 'categories' && trimmedQuery.value.length > 0,
);

const resultsCountLabel = computed(() => {
    if (props.loading) {
        return 'Loading…';
    }

    const count = searchMatches.value.length;

    return `${count} ${count === 1 ? 'result' : 'results'}`;
});

watch(
    () => [props.view, props.activeCategory?.id, props.query],
    () => {
        highlightedIndex.value = -1;
    },
);

function getRowCount(): number {
    if (props.view === 'categories' && !isRootSearching.value) {
        return props.categories.length;
    }

    return (
        searchMatches.value.length + (customUrlCandidate.value ? 1 : 0)
    );
}

function moveHighlight(delta: number): void {
    const total = getRowCount();

    if (total === 0) {
        highlightedIndex.value = -1;

        return;
    }

    if (highlightedIndex.value < 0) {
        highlightedIndex.value = delta > 0 ? 0 : total - 1;
    } else {
        highlightedIndex.value =
            (highlightedIndex.value + delta + total) % total;
    }

    void nextTick(() => {
        const rows =
            listRef.value?.querySelectorAll<HTMLElement>('[role="option"]');
        rows?.[highlightedIndex.value]?.scrollIntoView?.({
            block: 'nearest',
        });
    });
}

function confirmHighlighted(): boolean {
    const idx = highlightedIndex.value;

    if (props.view === 'categories' && !isRootSearching.value) {
        const cat = props.categories[idx];

        if (cat) {
            emit('select-category', cat);

            return true;
        }

        return false;
    }

    const offset = customUrlCandidate.value ? 1 : 0;

    if (customUrlCandidate.value && idx === 0) {
        emit('select-custom', customUrlCandidate.value);

        return true;
    }

    const item = searchMatches.value[idx - offset];

    if (item) {
        emit('select-item', item);

        return true;
    }

    if (customUrlCandidate.value) {
        emit('select-custom', customUrlCandidate.value);

        return true;
    }

    return false;
}

watch(
    () => props.anchorEl,
    () => {
        updatePosition();
    },
);

onMounted(() => {
    updatePosition();
    window.addEventListener('resize', updatePosition);
    window.addEventListener('scroll', updatePosition, true);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', updatePosition);
    window.removeEventListener('scroll', updatePosition, true);
});

defineExpose({
    moveHighlight,
    confirmHighlighted,
    containsNode,
    updatePosition,
});
</script>

<template>
    <Teleport :to="teleportTarget">
        <div
            ref="popoverEl"
            class="pk-link-popover"
            :style="popoverStyle"
            role="listbox"
            @mousedown.prevent
        >
        <!-- Category drill-down header (Back + N results) -->
        <div v-if="view === 'items'" class="pk-link-popover__header">
            <button
                type="button"
                class="pk-link-popover__back"
                @click="emit('back')"
            >
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="pk-link-popover__back-arrow"
                >
                    <path d="m12 19-7-7 7-7" />
                    <path d="M19 12H5" />
                </svg>
                <span>Back</span>
            </button>
            <span class="pk-link-popover__count">
                {{ resultsCountLabel }}
            </span>
        </div>

        <div ref="listRef" class="pk-link-popover__list Editor-UI-scrollbar-thin">
            <!-- Custom URL action when user types a link -->
            <button
                v-if="customUrlCandidate && (isRootSearching || view === 'items')"
                type="button"
                role="option"
                class="pk-link-popover__row pk-link-popover__row--custom"
                :class="{
                    'pk-link-popover__row--highlighted': highlightedIndex === 0,
                }"
                @click="emit('select-custom', customUrlCandidate)"
            >
                <LinkIcon
                    :icon="isExternalUrl(customUrlCandidate) ? 'external' : 'link'"
                    :size="16"
                    class="pk-link-popover__icon"
                />
                <span class="pk-link-popover__label">
                    {{ customUrlCandidate }}
                </span>
            </button>

            <!-- Level 1: Link categories -->
            <template v-if="view === 'categories' && !isRootSearching">
                <button
                    v-for="(cat, idx) in categories"
                    :key="cat.id"
                    type="button"
                    role="option"
                    class="pk-link-popover__row"
                    :class="{
                        'pk-link-popover__row--highlighted':
                            highlightedIndex === idx,
                    }"
                    @click="emit('select-category', cat)"
                >
                    <LinkIcon
                        :icon="cat.icon"
                        :category="cat.id"
                        :size="16"
                        class="pk-link-popover__icon"
                    />
                    <span class="pk-link-popover__label">{{ cat.label }}</span>
                </button>

                <div
                    v-if="categories.length === 0"
                    class="pk-link-popover__empty"
                >
                    Type a URL (e.g. https://example.com or /about)
                </div>
            </template>

            <!-- Level 2: Category items OR root search matches -->
            <template v-else>
                <div
                    v-if="loading && searchMatches.length === 0"
                    class="pk-link-popover__empty"
                >
                    Loading links…
                </div>

                <button
                    v-for="(item, idx) in searchMatches"
                    :key="`${item.category ?? ''}:${item.id}:${item.url}`"
                    type="button"
                    role="option"
                    :aria-selected="item.url === currentUrl"
                    class="pk-link-popover__row"
                    :class="{
                        'pk-link-popover__row--active':
                            item.url === currentUrl,
                        'pk-link-popover__row--highlighted':
                            highlightedIndex ===
                            idx + (customUrlCandidate ? 1 : 0),
                    }"
                    @click="emit('select-item', item)"
                >
                    <LinkIcon
                        :icon="item.icon ?? activeCategory?.icon"
                        :category="item.category ?? activeCategory?.id"
                        :size="16"
                        class="pk-link-popover__icon"
                    />
                    <span class="pk-link-popover__label">{{ item.label }}</span>
                </button>

                <div
                    v-if="
                        !loading &&
                        searchMatches.length === 0 &&
                        !customUrlCandidate
                    "
                    class="pk-link-popover__empty"
                >
                    No links found
                </div>
            </template>
        </div>
        </div>
    </Teleport>
</template>

<style scoped>
.pk-link-popover {
    position: fixed;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    border-radius: 12px;
    border: 1px solid var(--editor-ui-color-border, #e5e7eb);
    background: var(--editor-ui-color-surface, #ffffff);
    box-shadow:
        0 10px 25px -5px rgba(0, 0, 0, 0.12),
        0 4px 10px -4px rgba(0, 0, 0, 0.06);
    overflow: hidden;
}

.pk-link-popover__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 12px;
    border-bottom: 1px solid var(--editor-ui-color-border, #e5e7eb);
}

.pk-link-popover__back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: 0;
    background: transparent;
    padding: 2px 4px;
    margin: -2px -4px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    color: var(--editor-ui-color-text-secondary, #6b7280);
    cursor: pointer;
    transition: color 120ms ease, background-color 120ms ease;
}

.pk-link-popover__back:hover {
    color: var(--editor-ui-color-text, #111827);
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-link-popover__back-arrow {
    width: 14px;
    height: 14px;
}

.pk-link-popover__count {
    font-size: 12px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}

.pk-link-popover__list {
    flex: 1 1 auto;
    min-height: 0;
    max-height: 240px;
    overflow-y: auto;
    padding: 6px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.pk-link-popover__row {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 10px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    padding: 8px 10px;
    text-align: left;
    font-size: 13px;
    color: var(--editor-ui-color-text, #111827);
    cursor: pointer;
    transition: background-color 120ms ease;
}

.pk-link-popover__row:hover,
.pk-link-popover__row--highlighted {
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
}

.pk-link-popover__row--active {
    background: var(--editor-ui-color-surface-muted, #f3f4f6);
    font-weight: 500;
}

.pk-link-popover__icon {
    color: var(--editor-ui-color-icon, #4b5563);
}

.pk-link-popover__label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pk-link-popover__empty {
    padding: 14px 10px;
    text-align: center;
    font-size: 12px;
    color: var(--editor-ui-color-text-secondary, #6b7280);
}
</style>
