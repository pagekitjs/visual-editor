<script setup lang="ts">
import { FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { asString, SUBTLE_SELECT_CLASS } from '../styles';

interface GradientValue {
    type: 'linear' | 'radial';
    angle: number;
    from: string;
    to: string;
}

const props = withDefaults(
    defineProps<{
        field: Record<string, unknown>;
        modelValue?: string | Partial<GradientValue> | null;
    }>(),
    {
        modelValue: null,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: GradientValue];
}>();

const state = computed<GradientValue>(() => {
    if (
        props.modelValue &&
        typeof props.modelValue === 'object' &&
        !Array.isArray(props.modelValue)
    ) {
        return {
            type: props.modelValue.type === 'radial' ? 'radial' : 'linear',
            angle: Number(props.modelValue.angle ?? 90),
            from: asString(props.modelValue.from, '#111827'),
            to: asString(props.modelValue.to, '#6366f1'),
        };
    }

    return {
        type: 'linear',
        angle: 90,
        from: '#111827',
        to: '#6366f1',
    };
});

const preview = computed(() =>
    state.value.type === 'radial'
        ? `radial-gradient(circle, ${state.value.from}, ${state.value.to})`
        : `linear-gradient(${state.value.angle}deg, ${state.value.from}, ${state.value.to})`,
);

function patch(next: Partial<GradientValue>): void {
    emit('update:modelValue', { ...state.value, ...next });
}

function onTypeChange(event: Event): void {
    patch({
        type: (event.target as HTMLSelectElement).value as 'linear' | 'radial',
    });
}

function onAngleInput(event: Event): void {
    patch({ angle: Number((event.target as HTMLInputElement).value) });
}

function onFromInput(event: Event): void {
    patch({ from: (event.target as HTMLInputElement).value });
}

function onToInput(event: Event): void {
    patch({ to: (event.target as HTMLInputElement).value });
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Gradient')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <div class="w-full space-y-2">
            <div
                :style="{
                    height: '32px',
                    width: '100%',
                    borderRadius: 'var(--editor-ui-radius, 6px)',
                    border: '1px solid var(--editor-ui-color-border)',
                    background: preview,
                }"
            />

            <div class="grid grid-cols-2 gap-1.5">
                <select
                    :value="state.type"
                    :class="SUBTLE_SELECT_CLASS"
                    @change="onTypeChange"
                >
                    <option value="linear">Linear</option>
                    <option value="radial">Radial</option>
                </select>

                <input
                    v-if="state.type === 'linear'"
                    type="number"
                    min="0"
                    max="360"
                    :value="state.angle"
                    :class="SUBTLE_SELECT_CLASS"
                    @input="onAngleInput"
                />
                <div v-else />
            </div>

            <div class="flex items-center gap-2">
                <input
                    type="color"
                    :value="state.from"
                    style="
                        height: 28px;
                        flex: 1;
                        cursor: pointer;
                        border-radius: var(--editor-ui-radius, 6px);
                        border: 1px solid var(--editor-ui-color-border-input);
                        background: var(--editor-ui-color-surface);
                    "
                    @input="onFromInput"
                />
                <input
                    type="color"
                    :value="state.to"
                    style="
                        height: 28px;
                        flex: 1;
                        cursor: pointer;
                        border-radius: var(--editor-ui-radius, 6px);
                        border: 1px solid var(--editor-ui-color-border-input);
                        background: var(--editor-ui-color-surface);
                    "
                    @input="onToInput"
                />
            </div>
        </div>
    </FieldRow>
</template>
