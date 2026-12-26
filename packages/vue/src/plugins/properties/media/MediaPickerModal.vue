<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    MEDIA_PICKER_MODAL_ID,
    usePropertiesContext,
    type MediaLibraryItem,
} from '../context';
import { INPUT_CLASS, LABEL_CLASS } from '../styles';
import MediaCard from './MediaCard.vue';
import MediaEditView from './MediaEditView.vue';
import MediaFilterPopover from './MediaFilterPopover.vue';
import MediaUploadCard from './MediaUploadCard.vue';
import MediaUploadZone from './MediaUploadZone.vue';
import MediaVideoLightbox from './MediaVideoLightbox.vue';
import type {
    MediaFilterTab,
    MediaSortOrder,
    UploadProgressItem,
} from './types';
import {
    DEFAULT_ACCEPT_BY_KIND,
    DEFAULT_MASONRY_COLUMNS_CLASS,
    formatBytes,
    inferMediaKind,
} from './utils';

const {
    editor,
    bridge,
    mediaModalState,
    mediaItems,
    mediaLoaded,
    mediaOptions,
} = usePropertiesContext();

const activeFilter = ref<MediaFilterTab>('all');
const sortOrder = ref<MediaSortOrder>('newest');
const searchQuery = ref('');
const showUploadZone = ref(false);
const showUrlInput = ref(false);
const customUrlInput = ref('');
const selectedUrl = ref('');
const loadingList = ref(false);
const uploadError = ref<string | null>(null);
const deletingId = ref<string | null>(null);
const confirmDeleteId = ref<string | null>(null);
const fileInputEl = ref<HTMLInputElement | null>(null);
const filterPopoverRef = ref<InstanceType<typeof MediaFilterPopover> | null>(
    null,
);

const uploadQueue = ref<UploadProgressItem[]>([]);
const editingItem = ref<MediaLibraryItem | null>(null);
const editSaving = ref(false);
const editFeedback = ref<{ kind: 'success' | 'error'; text: string } | null>(
    null,
);
const editViewRef = ref<InstanceType<typeof MediaEditView> | null>(null);
const expandedVideo = ref<MediaLibraryItem | null>(null);

const acceptByKind = computed(() => ({
    ...DEFAULT_ACCEPT_BY_KIND,
    ...(mediaOptions.accept ?? {}),
}));
const acceptAttribute = computed(
    () => acceptByKind.value[activeFilter.value] ?? acceptByKind.value.all,
);
const customMasonryClass = computed(() => {
    const custom = mediaOptions.masonryColumnsClass?.trim();

    return custom && custom !== DEFAULT_MASONRY_COLUMNS_CLASS
        ? custom
        : undefined;
});
const enableCrop = computed(() => mediaOptions.enableCrop !== false);
const enableUrlInput = computed(() => mediaOptions.enableUrlInput !== false);
const enableRefresh = computed(() => mediaOptions.enableRefresh !== false);

const activeUploadCount = computed(
    () => uploadQueue.value.filter((item) => item.status === 'uploading').length,
);
const uploading = computed(() => activeUploadCount.value > 0);
const overallUploadPercent = computed(() => {
    const active = uploadQueue.value.filter(
        (item) => item.status === 'uploading',
    );

    if (active.length === 0) {
        return 0;
    }

    const total = active.reduce((sum, item) => sum + item.progress, 0);

    return Math.round(total / active.length);
});

watch(
    () => mediaModalState.value,
    (state) => {
        selectedUrl.value = state.currentUrl;
        customUrlInput.value = state.currentUrl;
        activeFilter.value = state.kind ?? 'all';
        confirmDeleteId.value = null;
        editingItem.value = null;
        editFeedback.value = null;
        expandedVideo.value = null;
    },
    { immediate: true },
);

function revokePreviewUrl(url?: string): void {
    if (url && typeof URL !== 'undefined') {
        URL.revokeObjectURL(url);
    }
}

function dismissUploadItem(id: string): void {
    const found = uploadQueue.value.find((item) => item.id === id);
    revokePreviewUrl(found?.previewUrl);
    uploadQueue.value = uploadQueue.value.filter((item) => item.id !== id);
}

function updateUploadItem(
    id: string,
    patch: Partial<UploadProgressItem>,
): void {
    uploadQueue.value = uploadQueue.value.map((item) =>
        item.id === id ? { ...item, ...patch } : item,
    );
}

function handleDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && expandedVideo.value) {
        event.stopPropagation();
        expandedVideo.value = null;
    }
}

onMounted(() => {
    if (bridge.listMedia && !mediaLoaded.value) {
        void refreshLibrary();
    }

    document.addEventListener('keydown', handleDocumentKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleDocumentKeydown);

    for (const item of uploadQueue.value) {
        revokePreviewUrl(item.previewUrl);
    }
});

async function refreshLibrary(): Promise<void> {
    if (!bridge.listMedia || loadingList.value) {
        return;
    }

    loadingList.value = true;
    try {
        const fetched = await bridge.listMedia();
        const mapped: MediaLibraryItem[] = fetched
            .filter((m) => Boolean(m.url))
            .map((m) => ({
                id: m.id ?? m.url,
                label: m.title || m.url.split('/').pop() || 'Media asset',
                title: m.title || m.url.split('/').pop() || 'Media asset',
                alt_text: m.alt_text ?? null,
                url: m.url,
                type: inferMediaKind(m, 'file'),
                mime_type: m.mime_type,
                size_bytes: m.size_bytes ?? null,
                created_at: m.created_at,
            }));

        if (mapped.length > 0) {
            mediaItems.value = mapped;
        }
        mediaLoaded.value = true;
    } finally {
        loadingList.value = false;
    }
}

const filteredMedia = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();
    let list = mediaItems.value.filter((item) => {
        if (activeFilter.value !== 'all' && item.type !== activeFilter.value) {
            return false;
        }

        if (
            query &&
            !item.label.toLowerCase().includes(query) &&
            !(item.alt_text ?? '').toLowerCase().includes(query)
        ) {
            return false;
        }

        return true;
    });

    if (sortOrder.value === 'name') {
        list = [...list].sort((a, b) => a.label.localeCompare(b.label));
    }

    return list;
});

const selectedItem = computed(
    () =>
        mediaItems.value.find((item) => item.url === selectedUrl.value) ?? null,
);

function resetFilters(): void {
    activeFilter.value = 'all';
    sortOrder.value = 'newest';
}

function triggerFileInput(): void {
    fileInputEl.value?.click();
}

function toggleUploadZone(): void {
    showUploadZone.value = !showUploadZone.value;

    if (showUploadZone.value) {
        showUrlInput.value = false;
        filterPopoverRef.value?.close();
    }
}

function toggleUrlInput(): void {
    showUrlInput.value = !showUrlInput.value;

    if (showUrlInput.value) {
        showUploadZone.value = false;
    }
}

function openEditor(item: MediaLibraryItem): void {
    selectedUrl.value = item.url;
    editingItem.value = item;
    editFeedback.value = null;
    confirmDeleteId.value = null;
}

function closeEditor(): void {
    editingItem.value = null;
    editFeedback.value = null;
    confirmDeleteId.value = null;
}

function prependUploadedAsset(item: MediaLibraryItem): void {
    const withoutDup = mediaItems.value.filter(
        (existing) => existing.id !== item.id && existing.url !== item.url,
    );
    mediaItems.value = [item, ...withoutDup];
    selectedUrl.value = item.url;
}

async function handleSaveMetadata(payload: {
    title: string;
    alt_text: string | null;
}): Promise<void> {
    const item = editingItem.value;

    if (!item || editSaving.value) {
        return;
    }

    editSaving.value = true;
    editFeedback.value = null;

    try {
        if (!bridge.updateMedia) {
            const localUpdated: MediaLibraryItem = {
                ...item,
                label: payload.title,
                title: payload.title,
                alt_text: payload.alt_text,
            };
            mediaItems.value = mediaItems.value.map((m) =>
                m.id === item.id ? localUpdated : m,
            );
            editingItem.value = localUpdated;
            editFeedback.value = { kind: 'success', text: 'Changes saved.' };

            return;
        }

        const updated = await bridge.updateMedia(item.id, payload);

        if (!updated) {
            editFeedback.value = {
                kind: 'error',
                text: 'Could not save changes. Please try again.',
            };

            return;
        }

        const merged: MediaLibraryItem = {
            ...item,
            ...updated,
            id: updated.id ?? item.id,
            label: updated.title || payload.title,
            title: updated.title || payload.title,
            alt_text:
                updated.alt_text !== undefined
                    ? updated.alt_text
                    : payload.alt_text,
            url: updated.url || item.url,
            type: inferMediaKind(updated, item.type),
        };

        mediaItems.value = mediaItems.value.map((m) =>
            m.id === item.id ? merged : m,
        );
        editingItem.value = merged;
        editFeedback.value = { kind: 'success', text: 'Changes saved.' };
    } catch {
        editFeedback.value = {
            kind: 'error',
            text: 'Could not save changes. Please try again.',
        };
    } finally {
        editSaving.value = false;
    }
}

async function handleSaveCropped(payload: {
    file: File;
    title: string;
    alt_text: string | null;
}): Promise<void> {
    if (!bridge.uploadMedia || editSaving.value) {
        if (!bridge.uploadMedia) {
            editFeedback.value = {
                kind: 'error',
                text: 'Uploading cropped images is not configured.',
            };
        }

        return;
    }

    editSaving.value = true;
    editFeedback.value = null;

    try {
        const croppedTitle = payload.title.endsWith('(cropped)')
            ? payload.title
            : `${payload.title} (cropped)`;
        const uploaded = await bridge.uploadMedia(payload.file, 'image', {
            title: croppedTitle,
            alt_text: payload.alt_text,
        });

        if (!uploaded?.url) {
            editFeedback.value = {
                kind: 'error',
                text: 'Failed to save cropped copy.',
            };

            return;
        }

        const newItem: MediaLibraryItem = {
            id: uploaded.id ?? uploaded.url,
            label: uploaded.title ?? croppedTitle,
            title: uploaded.title ?? croppedTitle,
            alt_text: uploaded.alt_text ?? payload.alt_text,
            url: uploaded.url,
            type: inferMediaKind(
                {
                    mime_type: uploaded.mime_type ?? payload.file.type,
                    type: uploaded.type ?? 'image',
                    url: uploaded.url,
                },
                'image',
            ),
            mime_type: uploaded.mime_type ?? payload.file.type,
            size_bytes: uploaded.size_bytes ?? payload.file.size,
            created_at: uploaded.created_at,
        };

        prependUploadedAsset(newItem);
        editingItem.value = newItem;
        editViewRef.value?.resetCrop();
        editFeedback.value = {
            kind: 'success',
            text: 'Cropped copy saved and selected.',
        };
    } catch {
        editFeedback.value = {
            kind: 'error',
            text: 'Could not save cropped copy. Please try again.',
        };
    } finally {
        editSaving.value = false;
    }
}

async function uploadFile(file: File): Promise<void> {
    if (!bridge.uploadMedia) {
        return;
    }

    if (
        mediaOptions.maxUploadBytes &&
        file.size > mediaOptions.maxUploadBytes
    ) {
        uploadError.value = `"${file.name}" exceeds the ${formatBytes(mediaOptions.maxUploadBytes)} upload limit.`;

        return;
    }

    const inferredKind = inferMediaKind(
        { mime_type: file.type, url: file.name },
        mediaModalState.value.kind ?? 'file',
    );
    const previewUrl =
        inferredKind === 'image' && typeof URL !== 'undefined'
            ? URL.createObjectURL(file)
            : undefined;
    const queueId = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

    uploadQueue.value = [
        {
            id: queueId,
            name: file.name,
            size: file.size,
            kind: inferredKind,
            previewUrl,
            progress: 0,
            status: 'uploading',
        },
        ...uploadQueue.value,
    ];
    uploadError.value = null;

    try {
        const uploaded = await bridge.uploadMedia(file, inferredKind, {
            onProgress: (percent) => {
                updateUploadItem(queueId, { progress: percent });
            },
        });

        if (uploaded?.url) {
            prependUploadedAsset({
                id: uploaded.id ?? uploaded.url,
                label: uploaded.title ?? file.name,
                title: uploaded.title ?? file.name,
                alt_text: uploaded.alt_text ?? null,
                url: uploaded.url,
                type: inferMediaKind(
                    {
                        mime_type: uploaded.mime_type ?? file.type,
                        type: uploaded.type ?? inferredKind,
                        url: uploaded.url,
                    },
                    inferredKind,
                ),
                mime_type: uploaded.mime_type ?? file.type,
                size_bytes: uploaded.size_bytes ?? file.size,
                created_at: uploaded.created_at,
            });
            dismissUploadItem(queueId);
        } else {
            updateUploadItem(queueId, {
                status: 'error',
                error: 'Upload failed',
            });
            uploadError.value = 'Upload failed. Please try another file.';
        }
    } catch {
        updateUploadItem(queueId, {
            status: 'error',
            error: 'Upload failed',
        });
        uploadError.value = 'Upload failed. Please try again.';
    }
}

function enqueueFiles(files: File[]): void {
    if (files.length === 0) {
        return;
    }

    void (async () => {
        for (const file of files) {
            await uploadFile(file);
        }
    })();
}

function handleFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    enqueueFiles(Array.from(input.files ?? []));
    input.value = '';
}

function handleGridDrop(event: DragEvent): void {
    event.preventDefault();
    enqueueFiles(Array.from(event.dataTransfer?.files ?? []));
}

async function handleDelete(item: MediaLibraryItem): Promise<void> {
    if (!bridge.deleteMedia || deletingId.value) {
        return;
    }

    deletingId.value = item.id;
    uploadError.value = null;

    try {
        const ok = await bridge.deleteMedia(item.id);

        if (ok) {
            mediaItems.value = mediaItems.value.filter((m) => m.id !== item.id);

            if (selectedUrl.value === item.url) {
                selectedUrl.value = '';
            }

            if (editingItem.value?.id === item.id) {
                closeEditor();
            }
            confirmDeleteId.value = null;
        } else {
            uploadError.value = 'Could not delete media item.';
        }
    } catch {
        uploadError.value = 'Could not delete media item.';
    } finally {
        deletingId.value = null;
    }
}

function confirmUrlInput(): void {
    const trimmed = customUrlInput.value.trim();

    if (trimmed) {
        selectedUrl.value = trimmed;
        showUrlInput.value = false;
    }
}

function handleCancel(): void {
    editor.ui.closeModal(MEDIA_PICKER_MODAL_ID);
}

function handleDone(): void {
    if (!selectedUrl.value) {
        return;
    }

    mediaModalState.value.onSelect?.(selectedUrl.value);
    editor.ui.closeModal(MEDIA_PICKER_MODAL_ID);
}
</script>

<template>
    <div class="ps-picker">
        <!-- Edit view -->
        <MediaEditView
            v-if="editingItem"
            ref="editViewRef"
            :item="editingItem"
            :enable-crop="enableCrop"
            :aspect-presets="mediaOptions.aspectPresets"
            :can-delete="Boolean(bridge.deleteMedia)"
            :deleting="deletingId === editingItem.id"
            :saving="editSaving"
            :feedback="editFeedback"
            :can-done="Boolean(selectedUrl)"
            @back="closeEditor"
            @done="handleDone"
            @delete="handleDelete"
            @save-metadata="handleSaveMetadata"
            @save-cropped="handleSaveCropped"
            @error="(msg) => (editFeedback = { kind: 'error', text: msg })"
        />

        <!-- Library view -->
        <template v-else>
            <!-- Sticky header -->
            <div class="ps-picker-header">
                <div class="ps-picker-toolbar">
                    <div class="ps-picker-search">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="ps-picker-search-icon"
                        >
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search files or alt text"
                            :class="INPUT_CLASS"
                            class="ps-picker-search-input"
                        />
                    </div>

                    <MediaFilterPopover
                        ref="filterPopoverRef"
                        v-model:filter="activeFilter"
                        v-model:sort="sortOrder"
                        @reset="resetFilters"
                    />

                    <Button
                        v-if="enableUrlInput"
                        :variant="showUrlInput ? 'secondary' : 'plain'"
                        size="sm"
                        title="Add from URL"
                        aria-label="Add from URL"
                        class="ps-picker-shrink"
                        @click="toggleUrlInput"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="ps-picker-icon"
                        >
                            <path
                                d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"
                            />
                            <path
                                d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"
                            />
                        </svg>
                    </Button>

                    <Button
                        v-if="enableRefresh && bridge.listMedia"
                        variant="plain"
                        size="sm"
                        :disabled="loadingList"
                        title="Refresh library"
                        aria-label="Refresh library"
                        class="ps-picker-shrink"
                        @click="refreshLibrary"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            class="ps-picker-icon"
                            :class="{ 'ps-picker-spin': loadingList }"
                        >
                            <path
                                d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"
                            />
                            <path d="M21 3v5h-5" />
                        </svg>
                    </Button>

                    <Button
                        v-if="bridge.uploadMedia"
                        :variant="showUploadZone ? 'primary' : 'secondary'"
                        size="sm"
                        :disabled="uploading"
                        class="ps-picker-shrink"
                        @click="toggleUploadZone"
                    >
                        <span class="ps-picker-upload-label">
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                class="ps-picker-icon-sm"
                            >
                                <path
                                    d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"
                                />
                                <polyline points="17 8 12 3 7 8" />
                                <line x1="12" y1="3" x2="12" y2="15" />
                            </svg>
                            <span>{{
                                uploading
                                    ? `Uploading ${overallUploadPercent}%…`
                                    : 'Upload files'
                            }}</span>
                        </span>
                    </Button>
                </div>

                <MediaUploadZone
                    v-if="bridge.uploadMedia && showUploadZone"
                    :uploading="uploading"
                    :overall-percent="overallUploadPercent"
                    @close="showUploadZone = false"
                    @browse="triggerFileInput"
                    @drop-files="enqueueFiles"
                />

                <div v-if="showUrlInput" class="ps-picker-url-box">
                    <div class="ps-picker-url-field">
                        <label :class="LABEL_CLASS">External media URL</label>
                        <input
                            v-model="customUrlInput"
                            type="url"
                            placeholder="https://example.com/file.png"
                            :class="INPUT_CLASS"
                            @keydown.enter.prevent="confirmUrlInput"
                        />
                    </div>
                    <Button variant="primary" size="sm" @click="confirmUrlInput">
                        Select URL
                    </Button>
                </div>

                <p v-if="uploadError" class="ps-picker-error">
                    {{ uploadError }}
                </p>

                <input
                    ref="fileInputEl"
                    type="file"
                    multiple
                    :accept="acceptAttribute"
                    :disabled="uploading"
                    class="ps-picker-hidden"
                    @change="handleFileChange"
                />
            </div>

            <!-- Scrollable masonry grid ONLY -->
            <div
                class="Editor-UI-scrollbar-thin ps-picker-body"
                @dragover.prevent
                @drop="handleGridDrop"
            >
                <div
                    v-if="filteredMedia.length > 0 || uploadQueue.length > 0"
                    :class="[DEFAULT_MASONRY_COLUMNS_CLASS, customMasonryClass]"
                >
                    <MediaUploadCard
                        v-for="upload in uploadQueue"
                        :key="`upload-${upload.id}`"
                        :item="upload"
                        @dismiss="dismissUploadItem"
                    />

                    <MediaCard
                        v-for="item in filteredMedia"
                        :key="item.id"
                        :item="item"
                        :selected="selectedUrl === item.url"
                        :can-delete="Boolean(bridge.deleteMedia)"
                        :confirming-delete="confirmDeleteId === item.id"
                        :deleting="deletingId === item.id"
                        :file-type-overrides="mediaOptions.fileTypes"
                        @select="(url) => (selectedUrl = url)"
                        @confirm-select="
                            (url) => {
                                selectedUrl = url;
                                handleDone();
                            }
                        "
                        @edit="openEditor"
                        @expand-video="(video) => (expandedVideo = video)"
                        @request-delete="(id) => (confirmDeleteId = id)"
                        @cancel-delete="confirmDeleteId = null"
                        @confirm-delete="handleDelete"
                    />
                </div>

                <div v-else class="ps-picker-empty">
                    <p class="ps-picker-empty-text">
                        No matching media files found. Drag and drop files here
                        to upload.
                    </p>
                    <Button
                        v-if="bridge.uploadMedia"
                        variant="secondary"
                        size="sm"
                        :disabled="uploading"
                        @click="triggerFileInput"
                    >
                        {{ uploading ? 'Uploading…' : 'Upload files' }}
                    </Button>
                </div>
            </div>

            <!-- Sticky footer -->
            <div class="ps-picker-footer">
                <div class="ps-picker-footer-left">
                    <span
                        v-if="selectedItem"
                        class="ps-picker-selected"
                        :title="selectedItem.label"
                    >
                        Selected:
                        <strong class="ps-picker-selected-name">
                            {{ selectedItem.label }}
                        </strong>
                    </span>
                    <Button
                        v-if="selectedItem"
                        variant="secondary"
                        size="sm"
                        @click="openEditor(selectedItem)"
                    >
                        Edit details & crop
                    </Button>
                </div>

                <div class="ps-picker-footer-actions">
                    <Button variant="secondary" size="sm" @click="handleCancel">
                        Cancel
                    </Button>
                    <Button
                        variant="primary"
                        size="sm"
                        :disabled="!selectedUrl"
                        @click="handleDone"
                    >
                        Done
                    </Button>
                </div>
            </div>
        </template>

        <MediaVideoLightbox
            v-if="expandedVideo"
            :item="expandedVideo"
            @close="expandedVideo = null"
            @select="
                (url) => {
                    selectedUrl = url;
                    expandedVideo = null;
                }
            "
        />
    </div>
</template>

<style scoped>
.ps-picker {
    position: relative;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    height: min(76vh, 720px);
    max-height: calc(100vh - 120px);
    background: var(--editor-ui-color-surface);
}

.ps-picker-header {
    display: flex;
    flex-shrink: 0;
    flex-direction: column;
    gap: 0.625rem;
    border-bottom: 1px solid var(--editor-ui-color-border);
    padding: 0.75rem 1.25rem;
}

.ps-picker-toolbar {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.ps-picker-search {
    position: relative;
    min-width: 0;
    flex: 1;
}

.ps-picker-search-icon {
    pointer-events: none;
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 1rem;
    height: 1rem;
    color: var(--editor-ui-color-text-secondary);
}

.ps-picker-search-input {
    padding-left: 36px;
    border-radius: 9999px;
}

.ps-picker-shrink {
    flex-shrink: 0;
}

.ps-picker-icon {
    width: 1rem;
    height: 1rem;
}

.ps-picker-icon-sm {
    width: 0.875rem;
    height: 0.875rem;
}

.ps-picker-upload-label {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

@keyframes ps-spin {
    to {
        transform: rotate(360deg);
    }
}

.ps-picker-spin {
    animation: ps-spin 1s linear infinite;
}

.ps-picker-url-box {
    display: flex;
    align-items: flex-end;
    gap: 0.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface-muted);
    padding: 0.75rem;
}

.ps-picker-url-field {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 0.25rem;
}

.ps-picker-error {
    margin: 0;
    font-size: 12px;
    color: var(--editor-ui-color-critical);
}

.ps-picker-hidden {
    display: none;
}

.ps-picker-body {
    min-height: 0;
    flex: 1;
    overflow-y: auto;
    padding: 1rem 1.25rem;
}

.ps-picker-empty {
    display: flex;
    height: 100%;
    min-height: 240px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    border-radius: 0.75rem;
    border: 1px dashed var(--editor-ui-color-border-strong);
    background: var(--editor-ui-color-surface-muted);
    padding: 3rem 1.5rem;
    text-align: center;
}

.ps-picker-empty-text {
    margin: 0;
    font-size: 13px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-picker-footer {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    border-top: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface);
    padding: 0.75rem 1.25rem;
}

.ps-picker-footer-left {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.5rem;
}

.ps-picker-selected {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.75rem;
    color: var(--editor-ui-color-text-secondary);
}

.ps-picker-selected-name {
    color: var(--editor-ui-color-text);
}

.ps-picker-footer-actions {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}
</style>

<style>
/*
 * Low-specificity base rule so default masonry columns always apply even when
 * a host app passes uncompiled Tailwind utility classes via
 * `media.masonryColumnsClass`, while still letting real custom classes override.
 */
:where(.ps-media-masonry) {
    display: block;
    width: 100%;
    column-count: 2;
    column-gap: 0.75rem;
}

@media (min-width: 640px) {
    :where(.ps-media-masonry) {
        column-count: 3;
    }
}

@media (min-width: 768px) {
    :where(.ps-media-masonry) {
        column-count: 4;
    }
}

@media (min-width: 1024px) {
    :where(.ps-media-masonry) {
        column-count: 5;
    }
}
</style>
