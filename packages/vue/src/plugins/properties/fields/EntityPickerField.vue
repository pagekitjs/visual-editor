<script setup lang="ts">
import { FieldRow } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { usePropertiesContext } from '../context';
import { asString, INPUT_CLASS } from '../styles';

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

const { getPickers } = usePropertiesContext();

const kind = computed(() => asString(props.field.entityKind, 'item'));
const items = computed(() => getPickers()[kind.value] ?? []);

function handleChange(event: Event): void {
    emit('update:modelValue', (event.target as HTMLSelectElement).value);
}
</script>

<template>
    <FieldRow
        :label="asString(field.label, 'Select item')"
        :help="asString(field.info) || undefined"
        stacked
    >
        <select
            :value="asString(modelValue)"
            :class="INPUT_CLASS"
            @change="handleChange"
        >
            <option value="">Select {{ kind }}…</option>
            <option v-for="item in items" :key="item.id" :value="item.id">
                {{ item.label }}
            </option>
        </select>
    </FieldRow>
</template>
