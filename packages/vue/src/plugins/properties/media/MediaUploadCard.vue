<script setup lang="ts">
import type { UploadProgressItem } from './types';
import { formatBytes } from './utils';

const RING_RADIUS = 24;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

defineProps<{
    item: UploadProgressItem;
}>();

const emit = defineEmits<{
    dismiss: [id: string];
}>();

function ringDashOffset(progress: number): number {
    const clamped = Math.min(100, Math.max(0, progress));

    return RING_CIRCUMFERENCE * (1 - clamped / 100);
}
</script>

<template>
    <div class="mb-3 flex break-inside-avoid flex-col gap-1.5 text-left">
        <div
            class="relative flex aspect-square w-full items-center justify-center overflow-hidden rounded-xl border"
            :style="{
                borderColor:
                    item.status === 'error'
                        ? 'var(--editor-ui-color-critical)'
                        : 'var(--editor-ui-color-border)',
                background: 'var(--editor-ui-color-surface-muted)',
            }"
        >
            <img
                v-if="item.previewUrl"
                :src="item.previewUrl"
                :alt="item.name"
                class="h-full w-full object-cover opacity-35 blur-[1px]"
            />

            <div
                v-if="item.status === 'uploading'"
                class="yp-media-shimmer pointer-events-none absolute inset-0"
            />

            <div
                class="absolute inset-0 flex flex-col items-center justify-center gap-1.5"
            >
                <template v-if="item.status === 'uploading'">
                    <div
                        class="relative flex h-16 w-16 items-center justify-center rounded-full shadow-sm"
                        style="
                            background: rgba(255, 255, 255, 0.9);
                            backdrop-filter: blur(4px);
                        "
                    >
                        <svg viewBox="0 0 60 60" class="h-16 w-16 -rotate-90">
                            <circle
                                cx="30"
                                cy="30"
                                :r="RING_RADIUS"
                                fill="none"
                                stroke="rgba(59, 130, 246, 0.2)"
                                stroke-width="4"
                            />
                            <circle
                                cx="30"
                                cy="30"
                                :r="RING_RADIUS"
                                fill="none"
                                stroke="#2563eb"
                                stroke-width="4"
                                stroke-linecap="round"
                                :stroke-dasharray="RING_CIRCUMFERENCE"
                                :stroke-dashoffset="
                                    ringDashOffset(item.progress)
                                "
                                style="transition: stroke-dashoffset 150ms ease"
                            />
                        </svg>
                        <span
                            class="absolute text-xs font-semibold tabular-nums"
                            style="color: #1e3a8a"
                        >
                            {{ item.progress }}%
                        </span>
                    </div>
                </template>

                <template v-else>
                    <span
                        class="rounded-full px-2.5 py-1 text-[11px] font-semibold"
                        style="
                            background: rgba(220, 38, 38, 0.12);
                            color: var(--editor-ui-color-critical);
                        "
                    >
                        {{ item.error || 'Failed' }}
                    </span>
                    <button
                        type="button"
                        class="rounded px-2 py-0.5 text-[11px] font-medium"
                        style="
                            background: var(--editor-ui-color-surface);
                            border: 1px solid var(--editor-ui-color-border);
                            color: var(--editor-ui-color-text);
                            cursor: pointer;
                        "
                        @click="emit('dismiss', item.id)"
                    >
                        Dismiss
                    </button>
                </template>
            </div>
        </div>

        <div class="flex items-center justify-between gap-1 px-0.5">
            <span
                class="truncate"
                style="
                    font-size: 12px;
                    color: var(--editor-ui-color-text-secondary);
                "
                :title="item.name"
            >
                {{ item.name }}
            </span>
            <span
                v-if="item.size"
                class="shrink-0 text-[10px]"
                style="color: var(--editor-ui-color-text-secondary)"
            >
                {{ formatBytes(item.size) }}
            </span>
        </div>
    </div>
</template>

<style scoped>
.yp-media-shimmer {
    background: linear-gradient(
        110deg,
        rgba(255, 255, 255, 0) 20%,
        rgba(255, 255, 255, 0.55) 45%,
        rgba(255, 255, 255, 0) 70%
    );
    background-size: 200% 100%;
    animation: yp-media-shimmer-sweep 1.35s linear infinite;
}

@keyframes yp-media-shimmer-sweep {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}
</style>
