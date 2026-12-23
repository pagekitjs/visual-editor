<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed, ref } from 'vue';
import { UNSAVED_CHANGES_MODAL_ID, useChromeContext } from './context';

const { editor, unsavedPrompt } = useChromeContext();
const busy = ref(false);

const prompt = computed(() => unsavedPrompt.value);

function handleCancel(): void {
    if (busy.value) {
        return;
    }

    unsavedPrompt.value = null;
    editor.ui.closeModal(UNSAVED_CHANGES_MODAL_ID);
}

async function handleDiscard(): Promise<void> {
    const current = unsavedPrompt.value;

    if (!current || busy.value) {
        return;
    }

    busy.value = true;
    try {
        unsavedPrompt.value = null;
        editor.ui.closeModal(UNSAVED_CHANGES_MODAL_ID);
        await current.onDiscard();
    } finally {
        busy.value = false;
    }
}

async function handleSaveAndContinue(): Promise<void> {
    const current = unsavedPrompt.value;

    if (!current?.onSaveAndContinue || busy.value) {
        return;
    }

    busy.value = true;
    try {
        const saved = await current.onSaveAndContinue();

        if (saved) {
            unsavedPrompt.value = null;
            editor.ui.closeModal(UNSAVED_CHANGES_MODAL_ID);
            await current.onDiscard();
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div v-if="prompt" class="flex flex-col gap-4 p-4">
        <p
            style="
                font-size: 13px;
                line-height: 1.5;
                color: var(--editor-ui-color-text-secondary);
            "
        >
            {{ prompt.message }}
        </p>

        <div class="flex items-center justify-end gap-2 pt-2">
            <Button
                variant="plain"
                size="sm"
                :disabled="busy"
                @click="handleCancel"
            >
                Cancel
            </Button>

            <Button
                variant="secondary"
                size="sm"
                :disabled="busy"
                @click="handleDiscard"
            >
                {{ prompt.confirmLabel }}
            </Button>

            <Button
                v-if="prompt.showSaveAction && prompt.onSaveAndContinue"
                variant="primary"
                size="sm"
                :disabled="busy"
                @click="handleSaveAndContinue"
            >
                {{ busy ? 'Saving…' : 'Save & Continue' }}
            </Button>
        </div>
    </div>
</template>
