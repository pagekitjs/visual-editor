<script setup lang="ts">
import { asString } from '../styles';

defineProps<{
    field: Record<string, unknown>;
}>();
</script>

<template>
    <p
        class="Editor-UI-field__help"
        style="color: var(--editor-ui-color-text-secondary); line-height: 1.5"
    >
        {{ asString(field.label) }}
    </p>
</template>
