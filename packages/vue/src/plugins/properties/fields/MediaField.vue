<script setup lang="ts">
import { Button, FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import type { MediaKind } from '../../../types';
import {
    inferMediaKind,
    MEDIA_PICKER_MODAL_ID,
    usePropertiesContext,
} from '../context';
import { asString } from '../styles';

const props = withDefaults(
    defineProps<{
        field: Record<string, unknown>;
        modelValue?: string;
    }>(),
    {
        modelValue: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const { editor, mediaModalState } = usePropertiesContext();

const fieldKind = computed<MediaKind>(() => {
    const declared = props.field.mediaKind;

    if (
        declared === 'image' ||
        declared === 'video' ||
        declared === 'audio' ||
        declared === 'file'
    ) {
        return declared;
    }

    return inferMediaKind({ url: asString(props.modelValue) }, 'image');
});

const current = computed(() => asString(props.modelValue));

const defaultLabel = computed(() => {
    switch (fieldKind.value) {
        case 'video':
            return 'Video';
        case 'audio':
            return 'Audio';
        case 'file':
            return 'File';
        default:
            return 'Image';
    }
});

const emptyLabel = computed(() => {
    switch (fieldKind.value) {
        case 'video':
            return 'Choose or upload video';
        case 'audio':
            return 'Choose or upload audio';
        case 'file':
            return 'Choose or upload file';
        default:
            return 'Choose or upload image';
    }
});

function openModal(): void {
    mediaModalState.value = {
        kind: fieldKind.value,
        currentUrl: current.value,
        onSelect: (url: string) => emit('update:modelValue', url),
    };
    editor.ui.openModal(MEDIA_PICKER_MODAL_ID);
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, defaultLabel)"
        :help="asString(field.info) || undefined"
        stacked
    >
        <div
            v-if="current"
            style="
                width: 100%;
                overflow: hidden;
                border-radius: var(--editor-ui-radius, 6px);
                border: 1px solid var(--editor-ui-color-border);
                background: var(--editor-ui-color-surface-muted);
            "
        >
            <img
                v-if="fieldKind === 'image'"
                :src="current"
                alt=""
                style="
                    display: block;
                    width: 100%;
                    height: 96px;
                    object-fit: cover;
                "
            />
            <video
                v-else-if="fieldKind === 'video'"
                :src="current"
                preload="metadata"
                muted
                style="
                    display: block;
                    width: 100%;
                    height: 96px;
                    object-fit: cover;
                "
            />
            <div
                v-else
                style="
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    padding: 12px 10px;
                    font-size: 12px;
                    color: var(--editor-ui-color-text);
                "
            >
                <span style="font-weight: 600; text-transform: uppercase">
                    {{ fieldKind }}
                </span>
                <span class="truncate" style="opacity: 0.75">
                    {{ current.split('/').pop() || current }}
                </span>
            </div>

            <div
                style="
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    padding: 4px 8px;
                    border-top: 1px solid var(--editor-ui-color-border);
                    background: var(--editor-ui-color-surface);
                "
            >
                <Button variant="plain" size="sm" @click="openModal">
                    Change
                </Button>
                <Button
                    variant="plain"
                    size="sm"
                    @click="emit('update:modelValue', '')"
                >
                    Remove
                </Button>
            </div>
        </div>

        <button
            v-else
            type="button"
            style="
                display: flex;
                width: 100%;
                align-items: center;
                justify-content: center;
                padding: 14px 12px;
                border-radius: var(--editor-ui-radius, 6px);
                border: 1px dashed var(--editor-ui-color-border-strong);
                background: var(--editor-ui-color-surface-muted);
                font-size: 12px;
                font-weight: 500;
                color: var(--editor-ui-color-text-secondary);
                cursor: pointer;
            "
            @click="openModal"
        >
            {{ emptyLabel }}
        </button>
    </FieldRow>
</template>
