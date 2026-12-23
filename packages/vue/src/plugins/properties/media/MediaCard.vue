<script setup lang="ts">
import { computed } from 'vue';
import type { MediaLibraryItem } from '../context';
import type { FileTypeMeta } from './types';
import { fileExtension, formatBytes, resolveFileTypeMeta } from './utils';

const props = defineProps<{
    item: MediaLibraryItem;
    selected: boolean;
    canDelete: boolean;
    confirmingDelete: boolean;
    deleting: boolean;
    fileTypeOverrides?: Record<string, Partial<FileTypeMeta>>;
}>();

const emit = defineEmits<{
    select: [url: string];
    confirmSelect: [url: string];
    edit: [item: MediaLibraryItem];
    expandVideo: [item: MediaLibraryItem];
    requestDelete: [id: string];
    cancelDelete: [];
    confirmDelete: [item: MediaLibraryItem];
}>();

const meta = computed(() =>
    resolveFileTypeMeta(
        props.item.label || props.item.url,
        props.fileTypeOverrides,
    ),
);
</script>

<template>
    <div class="group mb-3 flex break-inside-avoid flex-col gap-1.5 text-left">
        <div class="relative w-full">
            <div
                role="button"
                tabindex="0"
                class="relative block w-full overflow-hidden rounded-xl text-left transition-shadow"
                :style="{
                    border: selected
                        ? '2px solid var(--editor-ui-color-selected)'
                        : '1px solid var(--editor-ui-color-border)',
                    background: 'var(--editor-ui-color-surface-muted)',
                    cursor: 'pointer',
                }"
                @click="emit('select', item.url)"
                @dblclick="emit('confirmSelect', item.url)"
                @keydown.enter.prevent="emit('select', item.url)"
                @keydown.space.prevent="emit('select', item.url)"
            >
                <!-- Image -->
                <img
                    v-if="item.type === 'image'"
                    :src="item.url"
                    :alt="item.alt_text || item.label"
                    class="block h-auto w-full object-cover"
                    loading="lazy"
                />

                <!-- Video with native player + expand button -->
                <div
                    v-else-if="item.type === 'video'"
                    class="relative w-full bg-black"
                >
                    <video
                        :src="item.url"
                        controls
                        preload="metadata"
                        class="block h-auto w-full"
                        @click.stop
                        @dblclick.stop
                    />
                    <button
                        type="button"
                        title="Expand video"
                        aria-label="Expand video"
                        class="absolute top-2 inline-flex h-7 w-7 items-center justify-center rounded-md opacity-0 shadow-sm transition-opacity group-hover:opacity-100 focus:opacity-100"
                        :style="{
                            background: 'rgba(15, 23, 42, 0.78)',
                            color: '#fff',
                            cursor: 'pointer',
                            right: selected ? '34px' : '8px',
                        }"
                        @click.stop="emit('expandVideo', item)"
                        @dblclick.stop
                    >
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
                            <polyline points="15 3 21 3 21 9" />
                            <polyline points="9 21 3 21 3 15" />
                            <line x1="21" y1="3" x2="14" y2="10" />
                            <line x1="3" y1="21" x2="10" y2="14" />
                        </svg>
                    </button>
                </div>

                <!-- Audio with native player -->
                <div
                    v-else-if="item.type === 'audio'"
                    class="flex w-full flex-col gap-2.5 p-3"
                >
                    <div class="flex items-center gap-2.5">
                        <span
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition-transform duration-150 group-hover:scale-105"
                            style="
                                background: rgba(124, 58, 237, 0.12);
                                color: #7c3aed;
                            "
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="h-4.5 w-4.5"
                            >
                                <path d="M9 18V5l12-2v13" />
                                <circle cx="6" cy="18" r="3" />
                                <circle cx="18" cy="16" r="3" />
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div
                                class="text-[11px] font-semibold uppercase"
                                style="color: #7c3aed"
                            >
                                {{ fileExtension(item.label || item.url) }}
                            </div>
                            <div
                                v-if="item.size_bytes"
                                class="text-[10px]"
                                style="
                                    color: var(
                                        --editor-ui-color-text-secondary
                                    );
                                "
                            >
                                {{ formatBytes(item.size_bytes) }}
                            </div>
                        </div>
                    </div>
                    <audio
                        :src="item.url"
                        controls
                        preload="metadata"
                        class="h-8 w-full"
                        @click.stop
                        @dblclick.stop
                    />
                </div>

                <!-- Interactive generic file card -->
                <div
                    v-else
                    class="flex aspect-4/3 w-full flex-col items-center justify-center gap-2 p-4"
                >
                    <div
                        class="flex h-12 w-12 items-center justify-center rounded-xl transition-transform duration-150 group-hover:scale-110 group-hover:-translate-y-0.5"
                        :style="{ background: meta.bg, color: meta.color }"
                    >
                        <svg
                            v-if="meta.kind === 'archive'"
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="h-6 w-6"
                        >
                            <rect width="20" height="5" x="2" y="3" rx="1" />
                            <path
                                d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"
                            />
                            <path d="M10 12h4" />
                        </svg>
                        <svg
                            v-else-if="meta.kind === 'sheet'"
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="h-6 w-6"
                        >
                            <path
                                d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"
                            />
                            <path d="M14 2v4a2 2 0 0 0 2 2h4" />
                            <path d="M8 13h2" />
                            <path d="M14 13h2" />
                            <path d="M8 17h2" />
                            <path d="M14 17h2" />
                        </svg>
                        <svg
                            v-else
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="h-6 w-6"
                        >
                            <path
                                d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"
                            />
                            <path d="M14 2v4a2 2 0 0 0 2 2h4" />
                            <path d="M10 9H8" />
                            <path d="M16 13H8" />
                            <path d="M16 17H8" />
                        </svg>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span
                            class="rounded px-1.5 py-0.5 text-[10px] font-bold tracking-wide"
                            :style="{ background: meta.bg, color: meta.color }"
                        >
                            {{ meta.label }}
                        </span>
                        <span
                            v-if="item.size_bytes"
                            class="text-[10px]"
                            style="color: var(--editor-ui-color-text-secondary)"
                        >
                            {{ formatBytes(item.size_bytes) }}
                        </span>
                    </div>
                    <a
                        :href="item.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-0.5 inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-medium opacity-0 transition-opacity group-hover:opacity-100 focus:opacity-100"
                        :style="{ color: meta.color, background: meta.bg }"
                        @click.stop
                        @dblclick.stop
                    >
                        <span>Open</span>
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="h-3 w-3"
                        >
                            <path d="M15 3h6v6" />
                            <path d="M10 14 21 3" />
                            <path
                                d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"
                            />
                        </svg>
                    </a>
                </div>

                <!-- Selected checkmark -->
                <span
                    v-if="selected"
                    style="
                        position: absolute;
                        top: 8px;
                        right: 8px;
                        width: 20px;
                        height: 20px;
                        border-radius: 9999px;
                        background: var(--editor-ui-color-selected);
                        color: #fff;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        font-size: 11px;
                        font-weight: 700;
                    "
                >
                    ✓
                </span>
            </div>

            <!-- Hover quick Edit button -->
            <button
                type="button"
                title="Edit, crop, rename or add alt text"
                aria-label="Edit media"
                class="absolute top-2 left-2 rounded-md px-2 py-1 text-[11px] font-medium opacity-0 shadow-sm transition-opacity group-hover:opacity-100 focus:opacity-100"
                style="
                    background: rgba(15, 23, 42, 0.78);
                    color: #fff;
                    cursor: pointer;
                "
                @click.stop="emit('edit', item)"
            >
                Edit
            </button>
        </div>

        <div class="flex items-center justify-between gap-1 px-0.5">
            <span
                class="truncate"
                style="
                    font-size: 12px;
                    color: var(--editor-ui-color-text-secondary);
                "
                :title="item.label"
            >
                {{ item.label }}
            </span>

            <template v-if="canDelete">
                <div
                    v-if="confirmingDelete"
                    class="flex shrink-0 items-center gap-1"
                >
                    <button
                        type="button"
                        :disabled="deleting"
                        style="
                            font-size: 11px;
                            font-weight: 600;
                            color: var(--editor-ui-color-critical);
                            cursor: pointer;
                        "
                        @click="emit('confirmDelete', item)"
                    >
                        {{ deleting ? 'Deleting…' : 'Confirm' }}
                    </button>
                    <button
                        type="button"
                        style="
                            font-size: 11px;
                            color: var(--editor-ui-color-text-secondary);
                            cursor: pointer;
                        "
                        @click="emit('cancelDelete')"
                    >
                        No
                    </button>
                </div>
                <button
                    v-else
                    type="button"
                    title="Delete media"
                    aria-label="Delete media"
                    class="shrink-0 opacity-0 transition-opacity group-hover:opacity-100"
                    style="
                        font-size: 11px;
                        color: var(--editor-ui-color-critical);
                        cursor: pointer;
                    "
                    @click="emit('requestDelete', item.id)"
                >
                    Delete
                </button>
            </template>
        </div>
    </div>
</template>
