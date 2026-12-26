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
    <div class="ps-card">
        <div class="ps-card-frame">
            <div
                role="button"
                tabindex="0"
                class="ps-card-surface"
                :class="{ 'ps-card-surface--selected': selected }"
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
                    class="ps-card-img"
                    loading="lazy"
                />

                <!-- Video with native player + expand button -->
                <div
                    v-else-if="item.type === 'video'"
                    class="ps-card-video-wrap"
                >
                    <video
                        :src="item.url"
                        controls
                        preload="metadata"
                        class="ps-card-video"
                        @click.stop
                        @dblclick.stop
                    />
                    <button
                        type="button"
                        title="Expand video"
                        aria-label="Expand video"
                        class="ps-card-hover-btn ps-card-expand-btn"
                        :style="{ right: selected ? '34px' : '8px' }"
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
                            class="ps-icon-sm"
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
                    class="ps-card-audio"
                >
                    <div class="ps-card-audio-head">
                        <span class="ps-card-audio-icon">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="ps-icon-md"
                            >
                                <path d="M9 18V5l12-2v13" />
                                <circle cx="6" cy="18" r="3" />
                                <circle cx="18" cy="16" r="3" />
                            </svg>
                        </span>
                        <div class="ps-card-audio-meta">
                            <div class="ps-card-audio-ext">
                                {{ fileExtension(item.label || item.url) }}
                            </div>
                            <div
                                v-if="item.size_bytes"
                                class="ps-card-size"
                            >
                                {{ formatBytes(item.size_bytes) }}
                            </div>
                        </div>
                    </div>
                    <audio
                        :src="item.url"
                        controls
                        preload="metadata"
                        class="ps-card-audio-player"
                        @click.stop
                        @dblclick.stop
                    />
                </div>

                <!-- Interactive generic file card -->
                <div v-else class="ps-card-file">
                    <div
                        class="ps-card-file-icon"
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
                            class="ps-icon-lg"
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
                            class="ps-icon-lg"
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
                            class="ps-icon-lg"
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
                    <div class="ps-card-file-meta">
                        <span
                            class="ps-card-file-badge"
                            :style="{ background: meta.bg, color: meta.color }"
                        >
                            {{ meta.label }}
                        </span>
                        <span v-if="item.size_bytes" class="ps-card-size">
                            {{ formatBytes(item.size_bytes) }}
                        </span>
                    </div>
                    <a
                        :href="item.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="ps-card-file-open"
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
                            class="ps-icon-xs"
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
                <span v-if="selected" class="ps-card-check">✓</span>
            </div>

            <!-- Hover quick Edit button -->
            <button
                type="button"
                title="Edit, crop, rename or add alt text"
                aria-label="Edit media"
                class="ps-card-hover-btn ps-card-edit-btn"
                @click.stop="emit('edit', item)"
            >
                Edit
            </button>
        </div>

        <div class="ps-card-footer">
            <span class="ps-card-label" :title="item.label">
                {{ item.label }}
            </span>

            <template v-if="canDelete">
                <div v-if="confirmingDelete" class="ps-card-confirm">
                    <button
                        type="button"
                        :disabled="deleting"
                        class="ps-card-confirm-yes"
                        @click="emit('confirmDelete', item)"
                    >
                        {{ deleting ? 'Deleting…' : 'Confirm' }}
                    </button>
                    <button
                        type="button"
                        class="ps-card-confirm-no"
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
                    class="ps-card-delete-btn"
                    @click="emit('requestDelete', item.id)"
                >
                    Delete
                </button>
            </template>
        </div>
    </div>
</template>

<style scoped>
.ps-card {
    margin-bottom: 0.75rem;
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    break-inside: avoid;
    -webkit-column-break-inside: avoid;
    page-break-inside: avoid;
    text-align: left;
}

.ps-card-frame {
    position: relative;
    width: 100%;
}

.ps-card-surface {
    position: relative;
    display: block;
    width: 100%;
    overflow: hidden;
    border-radius: 0.75rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface-muted);
    text-align: left;
    cursor: pointer;
    transition: box-shadow 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card-surface--selected {
    border: 2px solid var(--editor-ui-color-selected);
}

.ps-card-img {
    display: block;
    width: 100%;
    height: auto;
    object-fit: cover;
}

.ps-card-video-wrap {
    position: relative;
    width: 100%;
    background: #000;
}

.ps-card-video {
    display: block;
    width: 100%;
    height: auto;
}

.ps-card-hover-btn {
    position: absolute;
    top: 0.5rem;
    background: rgba(15, 23, 42, 0.78);
    color: #fff;
    border: 0;
    border-radius: 0.375rem;
    box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    cursor: pointer;
    opacity: 0;
    transition: opacity 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card:hover .ps-card-hover-btn,
.ps-card-hover-btn:focus {
    opacity: 1;
}

.ps-card-expand-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.75rem;
    height: 1.75rem;
}

.ps-card-edit-btn {
    left: 0.5rem;
    padding: 0.25rem 0.5rem;
    font-size: 11px;
    font-weight: 500;
}

.ps-card-audio {
    display: flex;
    width: 100%;
    flex-direction: column;
    gap: 0.625rem;
    padding: 0.75rem;
}

.ps-card-audio-head {
    display: flex;
    align-items: center;
    gap: 0.625rem;
}

.ps-card-audio-icon {
    display: inline-flex;
    width: 2.25rem;
    height: 2.25rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 0.5rem;
    background: rgba(124, 58, 237, 0.12);
    color: #7c3aed;
    transition: transform 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card:hover .ps-card-audio-icon {
    transform: scale(1.05);
}

.ps-card-audio-meta {
    min-width: 0;
    flex: 1;
}

.ps-card-audio-ext {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    color: #7c3aed;
}

.ps-card-audio-player {
    width: 100%;
    height: 2rem;
}

.ps-card-file {
    display: flex;
    width: 100%;
    aspect-ratio: 4 / 3;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 1rem;
}

.ps-card-file-icon {
    display: flex;
    width: 3rem;
    height: 3rem;
    align-items: center;
    justify-content: center;
    border-radius: 0.75rem;
    transition: transform 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card:hover .ps-card-file-icon {
    transform: translateY(-2px) scale(1.1);
}

.ps-card-file-meta {
    display: flex;
    align-items: center;
    gap: 0.375rem;
}

.ps-card-file-badge {
    border-radius: 0.25rem;
    padding: 0.125rem 0.375rem;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.025em;
}

.ps-card-size {
    font-size: 10px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-card-file-open {
    margin-top: 0.125rem;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    border-radius: 0.375rem;
    padding: 0.125rem 0.5rem;
    font-size: 11px;
    font-weight: 500;
    text-decoration: none;
    opacity: 0;
    transition: opacity 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card:hover .ps-card-file-open,
.ps-card-file-open:focus {
    opacity: 1;
}

.ps-card-check {
    position: absolute;
    top: 8px;
    right: 8px;
    display: flex;
    width: 20px;
    height: 20px;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background: var(--editor-ui-color-selected);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
}

.ps-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.25rem;
    padding: 0 0.125rem;
}

.ps-card-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-card-confirm {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.25rem;
}

.ps-card-confirm-yes,
.ps-card-confirm-no,
.ps-card-delete-btn {
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 11px;
    cursor: pointer;
}

.ps-card-confirm-yes {
    font-weight: 600;
    color: var(--editor-ui-color-critical);
}

.ps-card-confirm-no {
    color: var(--editor-ui-color-text-secondary);
}

.ps-card-delete-btn {
    flex-shrink: 0;
    color: var(--editor-ui-color-critical);
    opacity: 0;
    transition: opacity 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-card:hover .ps-card-delete-btn,
.ps-card-delete-btn:focus {
    opacity: 1;
}

.ps-icon-xs {
    width: 0.75rem;
    height: 0.75rem;
}

.ps-icon-sm {
    width: 0.875rem;
    height: 0.875rem;
}

.ps-icon-md {
    width: 1.125rem;
    height: 1.125rem;
}

.ps-icon-lg {
    width: 1.5rem;
    height: 1.5rem;
}
</style>
