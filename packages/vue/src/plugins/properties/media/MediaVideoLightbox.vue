<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import type { MediaLibraryItem } from '../context';
import { formatBytes } from './utils';

defineProps<{
    item: MediaLibraryItem;
}>();

const emit = defineEmits<{
    close: [];
    select: [url: string];
}>();
</script>

<template>
    <div
        class="absolute inset-0 z-40 flex flex-col p-4"
        style="
            background: rgba(15, 23, 42, 0.92);
            backdrop-filter: blur(4px);
        "
        @click.self="emit('close')"
    >
        <div class="flex shrink-0 items-center justify-between gap-3 pb-3">
            <div class="flex min-w-0 items-center gap-2 text-white">
                <span class="truncate text-sm font-medium" :title="item.label">
                    {{ item.label }}
                </span>
                <span
                    v-if="item.size_bytes"
                    class="shrink-0 text-xs opacity-70"
                >
                    {{ formatBytes(item.size_bytes) }}
                </span>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Button
                    variant="primary"
                    size="sm"
                    @click="emit('select', item.url)"
                >
                    Select video
                </Button>
                <Button variant="secondary" size="sm" @click="emit('close')">
                    Close
                </Button>
            </div>
        </div>

        <div
            class="flex min-h-0 flex-1 items-center justify-center overflow-hidden rounded-xl bg-black"
            @click.self="emit('close')"
        >
            <video
                :src="item.url"
                controls
                autoplay
                playsinline
                class="max-h-full max-w-full"
            />
        </div>
    </div>
</template>
