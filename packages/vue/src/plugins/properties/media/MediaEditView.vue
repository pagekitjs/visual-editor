<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, ref, watch } from 'vue';
import type { MediaLibraryItem } from '../context';
import { INPUT_CLASS, LABEL_CLASS } from '../styles';
import MediaCropEditor from './MediaCropEditor.vue';
import type { CropAspectPreset } from './types';
import { fileExtension, formatBytes } from './utils';

const props = withDefaults(
    defineProps<{
        item: MediaLibraryItem;
        enableCrop?: boolean;
        aspectPresets?: CropAspectPreset[];
        canDelete: boolean;
        deleting: boolean;
        saving: boolean;
        feedback: { kind: 'success' | 'error'; text: string } | null;
        canDone: boolean;
    }>(),
    {
        enableCrop: true,
    },
);

const emit = defineEmits<{
    back: [];
    done: [];
    delete: [item: MediaLibraryItem];
    saveMetadata: [payload: { title: string; alt_text: string | null }];
    saveCropped: [
        payload: {
            file: File;
            title: string;
            alt_text: string | null;
        },
    ];
    error: [message: string];
}>();

const editTitle = ref('');
const editAltText = ref('');
const hasCrop = ref(false);
const confirmingDelete = ref(false);
const copiedUrl = ref(false);
const cropEditorRef = ref<InstanceType<typeof MediaCropEditor> | null>(null);

watch(
    () => props.item,
    (item) => {
        editTitle.value = item.title ?? item.label;
        editAltText.value = item.alt_text ?? '';
        hasCrop.value = false;
        confirmingDelete.value = false;
        copiedUrl.value = false;
    },
    { immediate: true },
);

const hasMetadataChanges = computed(
    () =>
        editTitle.value.trim() !==
            (props.item.title ?? props.item.label).trim() ||
        editAltText.value.trim() !== (props.item.alt_text ?? '').trim(),
);

async function copyUrl(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.item.url);
        copiedUrl.value = true;
        window.setTimeout(() => {
            copiedUrl.value = false;
        }, 1800);
    } catch {
        copiedUrl.value = false;
    }
}

async function handleSave(): Promise<void> {
    if (props.saving) {
        return;
    }

    const baseTitle =
        editTitle.value.trim() || props.item.title || props.item.label;
    const nextAlt = editAltText.value.trim() || null;

    if (props.enableCrop && hasCrop.value && props.item.type === 'image') {
        const croppedFile =
            await cropEditorRef.value?.exportCroppedFile(baseTitle);

        if (!croppedFile) {
            emit(
                'error',
                'Could not export cropped image. If this is an external image, CORS may block editing.',
            );

            return;
        }

        emit('saveCropped', {
            file: croppedFile,
            title: baseTitle,
            alt_text: nextAlt,
        });

        return;
    }

    if (!hasMetadataChanges.value) {
        return;
    }

    emit('saveMetadata', {
        title: baseTitle,
        alt_text: nextAlt,
    });
}

function resetCrop(): void {
    hasCrop.value = false;
    cropEditorRef.value?.resetAll();
}

defineExpose({ resetCrop });
</script>

<template>
    <div class="flex h-full min-h-0 flex-col">
        <!-- Sticky Edit Header -->
        <div
            class="flex shrink-0 items-center justify-between gap-3 border-b px-5 py-3"
            style="border-color: var(--editor-ui-color-border)"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <Button variant="secondary" size="sm" @click="emit('back')">
                    ← Back
                </Button>
                <span
                    class="truncate text-sm font-medium"
                    style="color: var(--editor-ui-color-text)"
                    :title="item.label"
                >
                    {{ item.label }}
                </span>
            </div>

            <span
                class="shrink-0 rounded px-2 py-0.5 text-[11px] font-medium uppercase"
                style="
                    background: var(--editor-ui-color-surface-muted);
                    color: var(--editor-ui-color-text-secondary);
                "
            >
                {{ item.type }}
            </span>
        </div>

        <!-- Body -->
        <div
            class="grid min-h-0 flex-1 grid-cols-1 gap-0 overflow-hidden lg:grid-cols-12"
        >
            <!-- Preview / Cropper -->
            <div
                class="flex min-h-0 flex-col overflow-y-auto p-5 lg:col-span-8"
                style="background: var(--editor-ui-color-surface)"
            >
                <MediaCropEditor
                    v-if="enableCrop && item.type === 'image'"
                    ref="cropEditorRef"
                    :src="item.url"
                    :alt="editAltText || item.label"
                    :mime-type="item.mime_type"
                    :aspect-presets="aspectPresets"
                    @change="hasCrop = $event"
                />

                <div
                    v-else-if="item.type === 'image'"
                    class="flex h-full items-center justify-center rounded-xl border p-4"
                    style="
                        border-color: var(--editor-ui-color-border);
                        background: var(--editor-ui-color-surface-muted);
                    "
                >
                    <img
                        :src="item.url"
                        :alt="editAltText || item.label"
                        class="max-h-full max-w-full rounded-lg object-contain"
                    />
                </div>

                <div
                    v-else-if="item.type === 'video'"
                    class="flex h-full items-center justify-center rounded-xl border p-4"
                    style="
                        border-color: var(--editor-ui-color-border);
                        background: var(--editor-ui-color-surface-muted);
                    "
                >
                    <video
                        :src="item.url"
                        controls
                        class="max-h-full max-w-full rounded-lg"
                    />
                </div>

                <div
                    v-else
                    class="flex h-full flex-col items-center justify-center gap-3 rounded-xl border p-8 text-center"
                    style="
                        border-color: var(--editor-ui-color-border);
                        background: var(--editor-ui-color-surface-muted);
                        color: var(--editor-ui-color-text-secondary);
                    "
                >
                    <span
                        class="rounded-md border px-3 py-1.5 text-sm font-bold"
                        style="
                            border-color: var(--editor-ui-color-border);
                            background: var(--editor-ui-color-surface);
                        "
                    >
                        {{
                            item.type === 'audio'
                                ? 'AUDIO'
                                : fileExtension(item.label || item.url)
                        }}
                    </span>
                    <audio
                        v-if="item.type === 'audio'"
                        :src="item.url"
                        controls
                        class="w-full max-w-md"
                    />
                    <p class="text-xs">
                        Visual cropping is available for image files. You can
                        rename this asset and update its description on the
                        right.
                    </p>
                </div>
            </div>

            <!-- Metadata Inspector -->
            <div
                class="flex min-h-0 flex-col gap-4 overflow-y-auto border-t p-5 lg:col-span-4 lg:border-t-0 lg:border-l"
                style="
                    border-color: var(--editor-ui-color-border);
                    background: var(--editor-ui-color-surface-muted);
                "
            >
                <div class="space-y-1.5">
                    <label for="media-edit-title" :class="LABEL_CLASS">
                        File name / title
                    </label>
                    <input
                        id="media-edit-title"
                        v-model="editTitle"
                        type="text"
                        placeholder="e.g. Hero banner"
                        :class="INPUT_CLASS"
                    />
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label for="media-edit-alt" :class="LABEL_CLASS">
                            Alt text
                        </label>
                        <span
                            class="text-[11px]"
                            style="color: var(--editor-ui-color-text-secondary)"
                        >
                            {{ editAltText.length }}/500
                        </span>
                    </div>
                    <textarea
                        id="media-edit-alt"
                        v-model="editAltText"
                        rows="4"
                        maxlength="500"
                        placeholder="Describe what's in this image for screen readers and SEO"
                        :class="INPUT_CLASS"
                        style="
                            resize: vertical;
                            padding-top: 8px;
                            padding-bottom: 8px;
                        "
                    />
                    <p
                        class="text-[11px] leading-snug"
                        style="color: var(--editor-ui-color-text-secondary)"
                    >
                        Good alt text is short and descriptive. Leave blank for
                        purely decorative images.
                    </p>
                </div>

                <div
                    class="space-y-2 rounded-lg border p-3 text-xs"
                    style="
                        border-color: var(--editor-ui-color-border);
                        background: var(--editor-ui-color-surface);
                    "
                >
                    <div
                        class="font-medium"
                        style="color: var(--editor-ui-color-text)"
                    >
                        File details
                    </div>
                    <div
                        v-if="item.mime_type"
                        class="flex justify-between gap-2"
                        style="color: var(--editor-ui-color-text-secondary)"
                    >
                        <span>Type</span>
                        <span class="truncate">{{ item.mime_type }}</span>
                    </div>
                    <div
                        v-if="item.size_bytes"
                        class="flex justify-between gap-2"
                        style="color: var(--editor-ui-color-text-secondary)"
                    >
                        <span>Size</span>
                        <span>{{ formatBytes(item.size_bytes) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 pt-1">
                        <span
                            class="truncate text-[11px]"
                            style="color: var(--editor-ui-color-text-secondary)"
                            :title="item.url"
                        >
                            {{ item.url }}
                        </span>
                        <Button variant="secondary" size="sm" @click="copyUrl">
                            {{ copiedUrl ? 'Copied' : 'Copy' }}
                        </Button>
                    </div>
                </div>

                <div v-if="canDelete" class="mt-auto pt-2">
                    <div
                        v-if="confirmingDelete"
                        class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2"
                        style="
                            border-color: var(--editor-ui-color-critical);
                            background: var(--editor-ui-color-surface);
                        "
                    >
                        <span
                            class="text-xs font-medium"
                            style="color: var(--editor-ui-color-critical)"
                        >
                            Delete permanently?
                        </span>
                        <div class="flex items-center gap-1.5">
                            <Button
                                variant="secondary"
                                size="sm"
                                @click="confirmingDelete = false"
                            >
                                Cancel
                            </Button>
                            <Button
                                variant="primary"
                                size="sm"
                                :disabled="deleting"
                                @click="emit('delete', item)"
                            >
                                {{ deleting ? 'Deleting…' : 'Delete' }}
                            </Button>
                        </div>
                    </div>
                    <Button
                        v-else
                        variant="plain"
                        size="sm"
                        @click="confirmingDelete = true"
                    >
                        <span style="color: var(--editor-ui-color-critical)">
                            Delete file
                        </span>
                    </Button>
                </div>
            </div>
        </div>

        <!-- Sticky Edit Footer -->
        <div
            class="flex shrink-0 items-center justify-between gap-3 border-t px-5 py-3"
            style="
                border-color: var(--editor-ui-color-border);
                background: var(--editor-ui-color-surface);
            "
        >
            <div class="min-w-0">
                <span
                    v-if="feedback"
                    class="text-xs font-medium"
                    :style="{
                        color:
                            feedback.kind === 'error'
                                ? 'var(--editor-ui-color-critical)'
                                : 'var(--editor-ui-color-selected)',
                    }"
                >
                    {{ feedback.text }}
                </span>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <Button variant="secondary" size="sm" @click="emit('back')">
                    Back
                </Button>
                <Button
                    variant="primary"
                    size="sm"
                    :disabled="saving || (!hasCrop && !hasMetadataChanges)"
                    @click="handleSave"
                >
                    {{
                        saving
                            ? 'Saving…'
                            : hasCrop
                              ? 'Save copy'
                              : 'Save'
                    }}
                </Button>
                <Button
                    variant="secondary"
                    size="sm"
                    :disabled="!canDone"
                    @click="emit('done')"
                >
                    Done
                </Button>
            </div>
        </div>
    </div>
</template>
