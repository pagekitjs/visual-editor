<script setup lang="ts">
import { FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { usePropertiesContext } from '../context';
import { asString } from '../styles';

export type PaletteColorValue = { palette: string } | string | null;

const DEFAULT_PALETTE: Record<string, string> = {
    background: '#ffffff',
    foreground: '#111827',
    color1: '#4f46e5',
    color2: '#10b981',
};

const props = withDefaults(
    defineProps<{
        field: Record<string, unknown>;
        modelValue?: PaletteColorValue;
    }>(),
    {
        modelValue: null,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: PaletteColorValue];
}>();

const { getPalette } = usePropertiesContext();

const palette = computed<Record<string, string>>(() => {
    const live = getPalette?.();

    return live && Object.keys(live).length > 0 ? live : DEFAULT_PALETTE;
});

const activePaletteKey = computed<string | null>(() => {
    if (
        props.modelValue &&
        typeof props.modelValue === 'object' &&
        'palette' in props.modelValue &&
        typeof props.modelValue.palette === 'string'
    ) {
        return props.modelValue.palette;
    }

    return null;
});

const resolvedHex = computed<string>(() => {
    if (activePaletteKey.value) {
        return palette.value[activePaletteKey.value] ?? '#111827';
    }

    if (
        typeof props.modelValue === 'string' &&
        props.modelValue.startsWith('#')
    ) {
        return props.modelValue;
    }

    return '#111827';
});

const statusLabel = computed<string>(() => {
    if (activePaletteKey.value) {
        return `Palette color: ${activePaletteKey.value}`;
    }

    if (typeof props.modelValue === 'string' && props.modelValue) {
        return `Custom: ${props.modelValue}`;
    }

    return 'Default';
});

function selectCustomColor(event: Event): void {
    emit('update:modelValue', (event.target as HTMLInputElement).value);
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Color')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <div class="w-full space-y-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    v-for="(hex, key) in palette"
                    :key="key"
                    type="button"
                    :title="`Palette: ${key} (${hex})`"
                    :aria-label="`Palette ${key}`"
                    :style="{
                        width: '24px',
                        height: '24px',
                        borderRadius: '9999px',
                        backgroundColor: hex,
                        border:
                            activePaletteKey === key
                                ? '2px solid var(--editor-ui-color-selected)'
                                : '1px solid var(--editor-ui-color-border-strong)',
                        boxShadow:
                            activePaletteKey === key
                                ? '0 0 0 2px var(--editor-ui-color-surface)'
                                : 'none',
                        cursor: 'pointer',
                    }"
                    @click="emit('update:modelValue', { palette: String(key) })"
                />

                <input
                    type="color"
                    :value="resolvedHex"
                    title="Custom color"
                    style="
                        width: 28px;
                        height: 24px;
                        cursor: pointer;
                        border-radius: var(--editor-ui-radius, 6px);
                        border: 1px solid var(--editor-ui-color-border-input);
                        background: var(--editor-ui-color-surface);
                    "
                    @input="selectCustomColor"
                />
            </div>

            <div
                style="
                    font-size: 11px;
                    color: var(--editor-ui-color-text-secondary);
                "
            >
                {{ statusLabel }}
            </div>
        </div>
    </FieldRow>
</template>
