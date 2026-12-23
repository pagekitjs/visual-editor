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
        class="relative flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-6 py-6 text-center transition-colors duration-150"
        :style="{
            borderColor: isDragging
                ? '#3b82f6'
                : 'var(--editor-ui-color-border-strong)',
            background: isDragging
                ? 'rgba(59, 130, 246, 0.12)'
                : 'var(--editor-ui-color-surface-muted)',
        }"
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="handleDragLeave"
        @drop="handleDrop"
    >
        <button
            type="button"
            aria-label="Close upload area"
            class="absolute top-2 right-2 rounded p-1 text-xs"
            style="
                color: var(--editor-ui-color-text-secondary);
                cursor: pointer;
            "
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
            class="h-6 w-6 transition-colors duration-150"
            :style="{
                color: isDragging
                    ? '#2563eb'
                    : 'var(--editor-ui-color-text-secondary)',
            }"
        >
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
            <polyline points="17 8 12 3 7 8" />
            <line x1="12" y1="3" x2="12" y2="15" />
        </svg>

        <div class="space-y-0.5">
            <p
                class="text-xs font-medium transition-colors duration-150"
                :style="{
                    color: isDragging
                        ? '#1d4ed8'
                        : 'var(--editor-ui-color-text)',
                }"
            >
                {{
                    isDragging
                        ? 'Drop files to upload'
                        : 'Drag and drop files here'
                }}
            </p>
            <p
                class="text-[11px]"
                :style="{
                    color: isDragging
                        ? '#2563eb'
                        : 'var(--editor-ui-color-text-secondary)',
                }"
            >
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
