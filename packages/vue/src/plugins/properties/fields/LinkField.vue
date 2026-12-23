<script setup lang="ts">
import { FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { usePropertiesContext } from '../context';
import { asString, INPUT_CLASS, SUBTLE_SELECT_CLASS } from '../styles';

const props = defineProps<{
    field: Record<string, unknown>;
    modelValue?: unknown;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const { getPickers } = usePropertiesContext();

const current = computed(() => asString(props.modelValue));
const placeholder = computed(
    () => asString(props.field.placeholder) || 'https://... or /page-slug',
);

const linkOptions = computed<Array<{ label: string; value: string }>>(() => {
    const pickers = getPickers();
    const options: Array<{ label: string; value: string }> = [];

    for (const [kind, items] of Object.entries(pickers)) {
        if (kind === 'media') {
            continue;
        }

        for (const item of items) {
            const url = item.url ?? item.value;

            if (url) {
                const prefix = kind.charAt(0).toUpperCase() + kind.slice(1);
                options.push({
                    label: `${prefix}: ${item.label}`,
                    value: url,
                });
            }
        }
    }

    return options;
});

function handleInput(event: Event): void {
    emit('update:modelValue', (event.target as HTMLInputElement).value);
}

function handleSelect(event: Event): void {
    const val = (event.target as HTMLSelectElement).value;

    if (val) {
        emit('update:modelValue', val);
    }
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Link')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <div class="w-full space-y-1.5">
            <input
                type="text"
                :value="current"
                :placeholder="placeholder"
                :class="INPUT_CLASS"
                @input="handleInput"
            />

            <select
                v-if="linkOptions.length > 0"
                :class="SUBTLE_SELECT_CLASS"
                value=""
                @change="handleSelect"
            >
                <option value="">Pick internal link…</option>
                <option
                    v-for="opt in linkOptions"
                    :key="opt.value"
                    :value="opt.value"
                >
                    {{ opt.label }}
                </option>
            </select>
        </div>
    </FieldRow>
</template>
