<script setup lang="ts">
import { asString } from '../styles';

defineProps<{
    field: Record<string, unknown>;
}>();
</script>

<template>
    <h4
        style="
            border-top: 1px solid var(--editor-ui-color-border);
            padding-top: 8px;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--editor-ui-color-text-secondary);
        "
    >
        {{ asString(field.label) }}
    </h4>
</template>
