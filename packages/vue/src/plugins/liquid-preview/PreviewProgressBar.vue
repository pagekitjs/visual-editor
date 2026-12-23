<script setup lang="ts">
defineProps<{
    active: boolean;
}>();
</script>

<template>
    <div
        v-show="active"
        class="studio-progress-bar"
        role="progressbar"
        aria-label="Updating preview"
        aria-busy="true"
    >
        <div class="studio-progress-bar__indicator" />
    </div>
</template>

<style scoped>
.studio-progress-bar {
    position: absolute;
    top: var(--editor-ui-header-height, 48px);
    left: 0;
    right: 0;
    height: 3px;
    overflow: hidden;
    background: color-mix(
        in srgb,
        var(--editor-ui-color-selected, #4f46e5) 18%,
        transparent
    );
    pointer-events: none;
    z-index: 60;
}

.studio-progress-bar__indicator {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 38%;
    border-radius: 9999px;
    background: var(--editor-ui-color-selected, #4f46e5);
    will-change: transform;
    animation: studio-progress-slide 1.15s cubic-bezier(0.4, 0, 0.2, 1)
        infinite;
}

@keyframes studio-progress-slide {
    0% {
        transform: translateX(-110%);
    }
    55% {
        transform: translateX(130%);
    }
    100% {
        transform: translateX(280%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .studio-progress-bar__indicator {
        width: 100%;
        animation: none;
        opacity: 0.7;
    }
}
</style>
