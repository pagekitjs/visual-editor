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
    <div class="ps-edit">
        <!-- Sticky Edit Header -->
        <div class="ps-edit-header">
            <div class="ps-edit-header-left">
                <Button variant="secondary" size="sm" @click="emit('back')">
                    ← Back
                </Button>
                <span class="ps-edit-title" :title="item.label">
                    {{ item.label }}
                </span>
            </div>

            <span class="ps-edit-type-badge">
                {{ item.type }}
            </span>
        </div>

        <!-- Body -->
        <div class="ps-edit-body">
            <!-- Preview / Cropper -->
            <div class="ps-edit-preview">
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
                    class="ps-edit-media-frame"
                >
                    <img
                        :src="item.url"
                        :alt="editAltText || item.label"
                        class="ps-edit-media-img"
                    />
                </div>

                <div
                    v-else-if="item.type === 'video'"
                    class="ps-edit-media-frame"
                >
                    <video
                        :src="item.url"
                        controls
                        class="ps-edit-media-video"
                    />
                </div>

                <div v-else class="ps-edit-generic">
                    <span class="ps-edit-generic-badge">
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
                        class="ps-edit-audio"
                    />
                    <p class="ps-edit-generic-note">
                        Visual cropping is available for image files. You can
                        rename this asset and update its description on the
                        right.
                    </p>
                </div>
            </div>

            <!-- Metadata Inspector -->
            <div class="ps-edit-inspector">
                <div class="ps-edit-field">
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

                <div class="ps-edit-field">
                    <div class="ps-edit-field-head">
                        <label for="media-edit-alt" :class="LABEL_CLASS">
                            Alt text
                        </label>
                        <span class="ps-edit-counter">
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
                        class="ps-edit-textarea"
                    />
                    <p class="ps-edit-hint">
                        Good alt text is short and descriptive. Leave blank for
                        purely decorative images.
                    </p>
                </div>

                <div class="ps-edit-details">
                    <div class="ps-edit-details-title">File details</div>
                    <div v-if="item.mime_type" class="ps-edit-detail-row">
                        <span>Type</span>
                        <span class="ps-edit-truncate">{{
                            item.mime_type
                        }}</span>
                    </div>
                    <div v-if="item.size_bytes" class="ps-edit-detail-row">
                        <span>Size</span>
                        <span>{{ formatBytes(item.size_bytes) }}</span>
                    </div>
                    <div class="ps-edit-url-row">
                        <span class="ps-edit-url" :title="item.url">
                            {{ item.url }}
                        </span>
                        <Button variant="secondary" size="sm" @click="copyUrl">
                            {{ copiedUrl ? 'Copied' : 'Copy' }}
                        </Button>
                    </div>
                </div>

                <div v-if="canDelete" class="ps-edit-delete-wrap">
                    <div v-if="confirmingDelete" class="ps-edit-confirm">
                        <span class="ps-edit-confirm-label">
                            Delete permanently?
                        </span>
                        <div class="ps-edit-confirm-actions">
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
                        <span class="ps-edit-critical-text">Delete file</span>
                    </Button>
                </div>
            </div>
        </div>

        <!-- Sticky Edit Footer -->
        <div class="ps-edit-footer">
            <div class="ps-edit-feedback-wrap">
                <span
                    v-if="feedback"
                    class="ps-edit-feedback"
                    :class="{
                        'ps-edit-feedback--error': feedback.kind === 'error',
                    }"
                >
                    {{ feedback.text }}
                </span>
            </div>

            <div class="ps-edit-footer-actions">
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

<style scoped>
.ps-edit {
    display: flex;
    height: 100%;
    min-height: 0;
    flex-direction: column;
}

.ps-edit-header {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    border-bottom: 1px solid var(--editor-ui-color-border);
    padding: 0.75rem 1.25rem;
}

.ps-edit-header-left {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.625rem;
}

.ps-edit-title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--editor-ui-color-text);
}

.ps-edit-type-badge {
    flex-shrink: 0;
    border-radius: 0.25rem;
    padding: 0.125rem 0.5rem;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
    background: var(--editor-ui-color-surface-muted);
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-body {
    display: grid;
    min-height: 0;
    flex: 1;
    grid-template-columns: minmax(0, 1fr);
    gap: 0;
    overflow: hidden;
}

.ps-edit-preview {
    display: flex;
    min-height: 0;
    flex-direction: column;
    overflow-y: auto;
    padding: 1.25rem;
    background: var(--editor-ui-color-surface);
}

.ps-edit-media-frame {
    display: flex;
    height: 100%;
    align-items: center;
    justify-content: center;
    border-radius: 0.75rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface-muted);
    padding: 1rem;
}

.ps-edit-media-img {
    max-width: 100%;
    max-height: 100%;
    border-radius: 0.5rem;
    object-fit: contain;
}

.ps-edit-media-video {
    max-width: 100%;
    max-height: 100%;
    border-radius: 0.5rem;
}

.ps-edit-generic {
    display: flex;
    height: 100%;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    border-radius: 0.75rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface-muted);
    padding: 2rem;
    text-align: center;
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-generic-badge {
    border-radius: 0.375rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface);
    padding: 0.375rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 700;
}

.ps-edit-audio {
    width: 100%;
    max-width: 28rem;
}

.ps-edit-generic-note {
    margin: 0;
    font-size: 0.75rem;
}

.ps-edit-inspector {
    display: flex;
    min-height: 0;
    flex-direction: column;
    gap: 1rem;
    overflow-y: auto;
    border-top: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface-muted);
    padding: 1.25rem;
}

@media (min-width: 1024px) {
    .ps-edit-body {
        grid-template-columns: repeat(12, minmax(0, 1fr));
    }

    .ps-edit-preview {
        grid-column: span 8 / span 8;
    }

    .ps-edit-inspector {
        grid-column: span 4 / span 4;
        border-top: 0;
        border-left: 1px solid var(--editor-ui-color-border);
    }
}

.ps-edit-field {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.ps-edit-field-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.ps-edit-counter {
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-textarea {
    resize: vertical;
    padding-top: 8px;
    padding-bottom: 8px;
}

.ps-edit-hint {
    margin: 0;
    font-size: 11px;
    line-height: 1.375;
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-details {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface);
    padding: 0.75rem;
    font-size: 0.75rem;
}

.ps-edit-details-title {
    font-weight: 500;
    color: var(--editor-ui-color-text);
}

.ps-edit-detail-row {
    display: flex;
    justify-content: space-between;
    gap: 0.5rem;
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ps-edit-url-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding-top: 0.25rem;
}

.ps-edit-url {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 11px;
    color: var(--editor-ui-color-text-secondary);
}

.ps-edit-delete-wrap {
    margin-top: auto;
    padding-top: 0.5rem;
}

.ps-edit-confirm {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    border-radius: 0.5rem;
    border: 1px solid var(--editor-ui-color-critical);
    background: var(--editor-ui-color-surface);
    padding: 0.5rem 0.75rem;
}

.ps-edit-confirm-label {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--editor-ui-color-critical);
}

.ps-edit-confirm-actions {
    display: flex;
    align-items: center;
    gap: 0.375rem;
}

.ps-edit-critical-text {
    color: var(--editor-ui-color-critical);
}

.ps-edit-footer {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    border-top: 1px solid var(--editor-ui-color-border);
    background: var(--editor-ui-color-surface);
    padding: 0.75rem 1.25rem;
}

.ps-edit-feedback-wrap {
    min-width: 0;
}

.ps-edit-feedback {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--editor-ui-color-selected);
}

.ps-edit-feedback--error {
    color: var(--editor-ui-color-critical);
}

.ps-edit-footer-actions {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}
</style>
