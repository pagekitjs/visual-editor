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
    <div ref="rootRef" class="relative shrink-0">
        <Button
            :variant="open || activeCount > 0 ? 'secondary' : 'plain'"
            size="sm"
            aria-label="Filter and sort media"
            :aria-expanded="open"
            @click.stop="open = !open"
        >
            <span class="inline-flex items-center gap-1.5">
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    class="h-3.5 w-3.5"
                >
                    <polygon
                        points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"
                    />
                </svg>
                <span>Filter</span>
                <span
                    v-if="activeCount > 0"
                    class="inline-flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-semibold"
                    style="
                        background: var(--editor-ui-color-selected);
                        color: #fff;
                    "
                >
                    {{ activeCount }}
                </span>
            </span>
        </Button>

        <div
            v-if="open"
            role="menu"
            class="absolute right-0 z-30 mt-2 w-60 rounded-xl border p-3 shadow-lg"
            style="
                border-color: var(--editor-ui-color-border);
                background: var(--editor-ui-color-surface);
            "
            @click.stop
        >
            <div class="space-y-3">
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span
                            class="text-[11px] font-semibold tracking-wide uppercase"
                            style="color: var(--editor-ui-color-text-secondary)"
                        >
                            Type
                        </span>
                        <button
                            v-if="activeCount > 0"
                            type="button"
                            class="text-[11px] font-medium"
                            style="
                                color: var(--editor-ui-color-selected);
                                cursor: pointer;
                            "
                            @click="emit('reset')"
                        >
                            Reset
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button
                            v-for="tab in DEFAULT_FILTER_TABS"
                            :key="tab.id"
                            type="button"
                            class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                            :style="{
                                background:
                                    filter === tab.id
                                        ? 'var(--editor-ui-color-selected)'
                                        : 'var(--editor-ui-color-surface-muted)',
                                color:
                                    filter === tab.id
                                        ? '#fff'
                                        : 'var(--editor-ui-color-text)',
                                cursor: 'pointer',
                            }"
                            @click="emit('update:filter', tab.id)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </div>

                <div
                    class="border-t pt-2.5"
                    style="border-color: var(--editor-ui-color-border)"
                >
                    <div
                        class="mb-1.5 text-[11px] font-semibold tracking-wide uppercase"
                        style="color: var(--editor-ui-color-text-secondary)"
                    >
                        Sort by
                    </div>
                    <div class="flex flex-col gap-1">
                        <button
                            type="button"
                            class="flex items-center justify-between rounded-md px-2.5 py-1.5 text-left text-xs font-medium"
                            :style="{
                                background:
                                    sort === 'newest'
                                        ? 'var(--editor-ui-color-surface-muted)'
                                        : 'transparent',
                                color: 'var(--editor-ui-color-text)',
                                cursor: 'pointer',
                            }"
                            @click="
                                emit('update:sort', 'newest');
                                open = false;
                            "
                        >
                            <span>Newest first</span>
                            <span
                                v-if="sort === 'newest'"
                                style="color: var(--editor-ui-color-selected)"
                            >
                                ✓
                            </span>
                        </button>
                        <button
                            type="button"
                            class="flex items-center justify-between rounded-md px-2.5 py-1.5 text-left text-xs font-medium"
                            :style="{
                                background:
                                    sort === 'name'
                                        ? 'var(--editor-ui-color-surface-muted)'
                                        : 'transparent',
                                color: 'var(--editor-ui-color-text)',
                                cursor: 'pointer',
                            }"
                            @click="
                                emit('update:sort', 'name');
                                open = false;
                            "
                        >
                            <span>Name (A–Z)</span>
                            <span
                                v-if="sort === 'name'"
                                style="color: var(--editor-ui-color-selected)"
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
