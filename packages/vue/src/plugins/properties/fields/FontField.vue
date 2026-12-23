<script setup lang="ts">
import { FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { useBunnyFonts } from '../../../composables/useBunnyFonts';
import type { FontOption } from '../../../types';
import { usePropertiesContext } from '../context';
import { asString, INPUT_CLASS } from '../styles';

const props = withDefaults(
    defineProps<{
        field: Record<string, unknown>;
        modelValue?: string;
    }>(),
    {
        modelValue: 'Inter',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const { fonts } = usePropertiesContext();
const { fonts: bunnyFonts } = useBunnyFonts();

const mergedFonts = computed<FontOption[]>(() => {
    if (bunnyFonts.value.length === 0) {
        return fonts;
    }

    const seen = new Set(fonts.map((f) => f.label.toLowerCase()));
    const extras: FontOption[] = [];

    for (const bf of bunnyFonts.value.slice(0, 60)) {
        if (!seen.has(bf.name.toLowerCase())) {
            extras.push({ label: bf.name, value: bf.name });
        }
    }

    return [...fonts, ...extras];
});

const selectedValue = computed(() =>
    asString(props.modelValue, fonts[0]?.value ?? 'Inter'),
);

function handleChange(event: Event): void {
    emit('update:modelValue', (event.target as HTMLSelectElement).value);
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Font')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <select
            :value="selectedValue"
            :class="INPUT_CLASS"
            @change="handleChange"
        >
            <option
                v-for="font in mergedFonts"
                :key="font.value"
                :value="font.value"
            >
                {{ font.label }}
            </option>
        </select>
    </FieldRow>
</template>
