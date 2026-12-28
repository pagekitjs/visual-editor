<script setup lang="ts">
import { computed } from 'vue';
import { resolveLinkIconSvg } from './icons';

const props = withDefaults(
    defineProps<{
        icon?: string | null;
        category?: string;
        size?: number;
    }>(),
    {
        icon: null,
        category: undefined,
        size: 16,
    },
);

const svgMarkup = computed(() =>
    resolveLinkIconSvg(props.icon, props.category),
);
</script>

<template>
    <span
        class="pk-link-icon"
        :style="{ width: `${size}px`, height: `${size}px` }"
        aria-hidden="true"
        v-html="svgMarkup"
    />
</template>

<style scoped>
.pk-link-icon {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    color: currentColor;
}

.pk-link-icon :deep(svg) {
    width: 100%;
    height: 100%;
    display: block;
}
</style>
