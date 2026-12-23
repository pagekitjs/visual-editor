<script setup lang="ts">
import { Button, FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { asString } from '../styles';

const props = withDefaults(
    defineProps<{
        field: Record<string, unknown>;
        modelValue?: Record<string, string> | null;
    }>(),
    {
        modelValue: null,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: Record<string, string>];
}>();

const entries = computed<Record<string, string>>(() => {
    if (props.modelValue && typeof props.modelValue === 'object') {
        return props.modelValue;
    }

    return {
        background: '#ffffff',
        foreground: '#111827',
        color1: '#4f46e5',
        color2: '#10b981',
    };
});

const maxColors = computed(() =>
    typeof props.field.max === 'number' ? props.field.max : 8,
);

const canAddColor = computed(
    () => Object.keys(entries.value).length < maxColors.value,
);

function updateColor(key: string, event: Event): void {
    const hex = (event.target as HTMLInputElement).value;
    emit('update:modelValue', { ...entries.value, [key]: hex });
}

function addColor(): void {
    const keys = Object.keys(entries.value);

    if (keys.length >= maxColors.value) {
        return;
    }

    let idx = 1;
    while (entries.value[`color${idx}`]) {
        idx++;
    }

    emit('update:modelValue', {
        ...entries.value,
        [`color${idx}`]: '#6366f1',
    });
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Color palette')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <div class="w-full space-y-2">
            <div
                v-for="(hex, key) in entries"
                :key="key"
                style="
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                "
            >
                <span
                    style="
                        font-size: 12px;
                        color: var(--editor-ui-color-text);
                        text-transform: capitalize;
                    "
                >
                    {{ String(key).replaceAll('_', ' ') }}
                </span>

                <div class="flex items-center gap-1.5">
                    <span
                        style="
                            font-size: 11px;
                            font-family: monospace;
                            color: var(--editor-ui-color-text-secondary);
                        "
                    >
                        {{ hex }}
                    </span>
                    <input
                        type="color"
                        :value="hex"
                        style="
                            width: 32px;
                            height: 24px;
                            cursor: pointer;
                            border-radius: var(--editor-ui-radius, 6px);
                            border: 1px solid
                                var(--editor-ui-color-border-input);
                            background: var(--editor-ui-color-surface);
                        "
                        @input="updateColor(String(key), $event)"
                    />
                </div>
            </div>

            <Button
                v-if="canAddColor"
                variant="secondary"
                size="sm"
                @click="addColor"
            >
                + Add palette color
            </Button>
        </div>
    </FieldRow>
</template>
