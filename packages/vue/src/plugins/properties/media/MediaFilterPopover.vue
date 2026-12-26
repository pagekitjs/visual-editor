<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { MediaFilterTab, MediaSortOrder } from './types';
import { DEFAULT_FILTER_TABS } from './utils';

const props = defineProps<{
    filter: MediaFilterTab;
    sort: MediaSortOrder;
}>();

const emit = defineEmits<{
    'update:filter': [value: MediaFilterTab];
    'update:sort': [value: MediaSortOrder];
    reset: [];
}>();

const open = ref(false);
const rootRef = ref<HTMLDivElement | null>(null);

const activeCount = computed(() => {
    let count = 0;

    if (props.filter !== 'all') {
        count += 1;
    }

    if (props.sort !== 'newest') {
        count += 1;
    }

    return count;
});

function handleClickOutside(event: MouseEvent): void {
    if (
        open.value &&
        rootRef.value &&
        !rootRef.value.contains(event.target as Node)
    ) {
        open.value = false;
    }
}

function handleEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && open.value) {
        event.stopPropagation();
        open.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleEscape);
});

function close(): void {
    open.value = false;
}

defineExpose({ open, close });
</script>

<template>
    <div ref="rootRef" class="ps-filter">
        <Button
            :variant="open || activeCount > 0 ? 'secondary' : 'plain'"
            size="sm"
            aria-label="Filter and sort media"
            :aria-expanded="open"
            @click.stop="open = !open"
        >
            <span class="ps-filter-trigger">
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="ps-filter-icon"
                >
                    <polygon
                        points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"
                    />
                </svg>
                <span>Filter</span>
                <span v-if="activeCount > 0" class="ps-filter-badge">
                    {{ activeCount }}
                </span>
            </span>
        </Button>

        <div v-if="open" role="menu" class="ps-filter-menu" @click.stop>
            <div class="ps-filter-body">
                <div class="ps-filter-section">
                    <div class="ps-filter-row">
                        <span class="ps-filter-heading">Type</span>
                        <button
                            v-if="activeCount > 0"
                            type="button"
                            class="ps-filter-reset"
                            @click="emit('reset')"
                        >
                            Reset
                        </button>
                    </div>
                    <div class="ps-filter-chips">
                        <button
                            v-for="tab in DEFAULT_FILTER_TABS"
                            :key="tab.id"
                            type="button"
                            class="ps-filter-chip"
                            :class="{
                                'ps-filter-chip--active': filter === tab.id,
                            }"
                            @click="emit('update:filter', tab.id)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </div>

                <div class="ps-filter-divider">
                    <div class="ps-filter-heading ps-filter-heading--spaced">
                        Sort by
                    </div>
                    <div class="ps-filter-sort-list">
                        <button
                            type="button"
                            class="ps-filter-sort-item"
                            :class="{
                                'ps-filter-sort-item--active':
                                    sort === 'newest',
                            }"
                            @click="
                                emit('update:sort', 'newest');
                                open = false;
                            "
                        >
                            <span>Newest first</span>
                            <span
                                v-if="sort === 'newest'"
                                class="ps-filter-check"
                            >
                                ✓
                            </span>
                        </button>
                        <button
                            type="button"
                            class="ps-filter-sort-item"
                            :class="{
                                'ps-filter-sort-item--active': sort === 'name',
                            }"
                            @click="
                                emit('update:sort', 'name');
                                open = false;
                            "
                        >
                            <span>Name (A–Z)</span>
                            <span
                                v-if="sort === 'name'"
                                class="ps-filter-check"
                            >
                                ✓
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ps-filter {
    position: relative;
    flex-shrink: 0;
}

.ps-filter-trigger {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

.ps-filter-icon {
    width: 0.875rem;
    height: 0.875rem;
}

.ps-filter-badge {
    display: inline-flex;
    min-width: 1rem;
    height: 1rem;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    padding: 0 0.25rem;
    font-size: 10px;
    font-weight: 600;
    background: var(--editor-ui-color-selected);
    color: #fff;
}

.ps-filter-menu {
    position: absolute;
    right: 0;
    z-index: 30;
    margin-top: 0.5rem;
    width: 15rem;
    border-radius: 0.75rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface);
    padding: 0.75rem;
    box-shadow:
        0 10px 15px -3px rgba(0, 0, 0, 0.1),
        0 4px 6px -4px rgba(0, 0, 0, 0.1);
}

.ps-filter-body {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.ps-filter-section {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.ps-filter-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.ps-filter-heading {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.025em;
    text-transform: uppercase;
    color: var(--editor-ui-color-text-secondary);
}

.ps-filter-heading--spaced {
    margin-bottom: 0.375rem;
}

.ps-filter-reset {
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 11px;
    font-weight: 500;
    color: var(--editor-ui-color-selected);
    cursor: pointer;
}

.ps-filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
}

.ps-filter-chip {
    border: 0;
    border-radius: 0.375rem;
    padding: 0.25rem 0.625rem;
    font-size: 0.75rem;
    font-weight: 500;
    background: var(--editor-ui-color-surface-muted);
    color: var(--editor-ui-color-text);
    cursor: pointer;
    transition:
        background-color 150ms cubic-bezier(0.4, 0, 0.2, 1),
        color 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-filter-chip--active {
    background: var(--editor-ui-color-selected);
    color: #fff;
}

.ps-filter-divider {
    border-top: 1px solid var(--editor-ui-color-border);
    padding-top: 0.625rem;
}

.ps-filter-sort-list {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.ps-filter-sort-item {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    border: 0;
    border-radius: 0.375rem;
    padding: 0.375rem 0.625rem;
    text-align: left;
    font-size: 0.75rem;
    font-weight: 500;
    background: transparent;
    color: var(--editor-ui-color-text);
    cursor: pointer;
}

.ps-filter-sort-item--active {
    background: var(--editor-ui-color-surface-muted);
}

.ps-filter-check {
    color: var(--editor-ui-color-selected);
}
</style>
