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
    <div class="ps-lightbox" @click.self="emit('close')">
        <div class="ps-lightbox-header">
            <div class="ps-lightbox-meta">
                <span class="ps-lightbox-title" :title="item.label">
                    {{ item.label }}
                </span>
                <span v-if="item.size_bytes" class="ps-lightbox-size">
                    {{ formatBytes(item.size_bytes) }}
                </span>
            </div>
            <div class="ps-lightbox-actions">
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

        <div class="ps-lightbox-stage" @click.self="emit('close')">
            <video
                :src="item.url"
                controls
                autoplay
                playsinline
                class="ps-lightbox-video"
            />
        </div>
    </div>
</template>

<style scoped>
.ps-lightbox {
    position: absolute;
    inset: 0;
    z-index: 40;
    display: flex;
    flex-direction: column;
    padding: 1rem;
    background: rgba(15, 23, 42, 0.92);
    backdrop-filter: blur(4px);
}

.ps-lightbox-header {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.75rem;
}

.ps-lightbox-meta {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.5rem;
    color: #fff;
}

.ps-lightbox-title {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.875rem;
    font-weight: 500;
}

.ps-lightbox-size {
    flex-shrink: 0;
    font-size: 0.75rem;
    opacity: 0.7;
}

.ps-lightbox-actions {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.5rem;
}

.ps-lightbox-stage {
    display: flex;
    min-height: 0;
    flex: 1;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border-radius: 0.75rem;
    background: #000;
}

.ps-lightbox-video {
    max-width: 100%;
    max-height: 100%;
}
</style>
