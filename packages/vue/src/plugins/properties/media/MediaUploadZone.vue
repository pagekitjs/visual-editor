<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { ref } from 'vue';

defineProps<{
    uploading: boolean;
    overallPercent: number;
}>();

const emit = defineEmits<{
    close: [];
    browse: [];
    dropFiles: [files: File[]];
}>();

const isDragging = ref(false);

function handleDragLeave(event: DragEvent): void {
    const current = event.currentTarget as HTMLElement | null;
    const related = event.relatedTarget as Node | null;

    if (current && related && current.contains(related)) {
        return;
    }

    isDragging.value = false;
}

function handleDrop(event: DragEvent): void {
    event.preventDefault();
    isDragging.value = false;
    const files = Array.from(event.dataTransfer?.files ?? []);

    if (files.length > 0) {
        emit('dropFiles', files);
    }
}
</script>

<template>
    <div
        class="ps-upload-zone"
        :class="{ 'ps-upload-zone--dragging': isDragging }"
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="handleDragLeave"
        @drop="handleDrop"
    >
        <button
            type="button"
            aria-label="Close upload area"
            class="ps-upload-zone-close"
            @click="emit('close')"
        >
            ✕
        </button>

        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
            class="ps-upload-zone-icon"
        >
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
            <polyline points="17 8 12 3 7 8" />
            <line x1="12" y1="3" x2="12" y2="15" />
        </svg>

        <div class="ps-upload-zone-copy">
            <p class="ps-upload-zone-title">
                {{
                    isDragging
                        ? 'Drop files to upload'
                        : 'Drag and drop files here'
                }}
            </p>
            <p class="ps-upload-zone-subtitle">
                Images, videos, audio, or documents
            </p>
        </div>

        <Button
            variant="secondary"
            size="sm"
            :disabled="uploading"
            @click="emit('browse')"
        >
            {{
                uploading
                    ? `Uploading ${overallPercent}%…`
                    : 'Browse computer'
            }}
        </Button>
    </div>
</template>

<style scoped>
.ps-upload-zone {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 0.75rem;
    border: 1px dashed var(--editor-ui-color-border-strong);
    background: var(--editor-ui-color-surface-muted);
    padding: 1.5rem;
    text-align: center;
    transition:
        background-color 150ms cubic-bezier(0.4, 0, 0.2, 1),
        border-color 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-upload-zone--dragging {
    border-color: #3b82f6;
    background: rgba(59, 130, 246, 0.12);
}

.ps-upload-zone-close {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    border: 0;
    border-radius: 0.25rem;
    background: transparent;
    padding: 0.25rem;
    font-size: 0.75rem;
    line-height: 1;
    color: var(--editor-ui-color-text-secondary);
    cursor: pointer;
}

.ps-upload-zone-icon {
    width: 1.5rem;
    height: 1.5rem;
    color: var(--editor-ui-color-text-secondary);
    transition: color 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-upload-zone--dragging .ps-upload-zone-icon {
    color: #2563eb;
}

.ps-upload-zone-copy {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.ps-upload-zone-title {
    margin: 0;
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--editor-ui-color-text);
    transition: color 150ms cubic-bezier(0.4, 0, 0.2, 1);
}

.ps-upload-zone--dragging .ps-upload-zone-title {
    color: #1d4ed8;
}

.ps-upload-zone-subtitle {
    margin: 0;
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-upload-zone--dragging .ps-upload-zone-subtitle {
    color: #2563eb;
}
</style>
