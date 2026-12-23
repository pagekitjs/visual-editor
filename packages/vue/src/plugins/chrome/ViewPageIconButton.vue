<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { computed } from 'vue';
import { useChromeContext } from './context';

const chrome = useChromeContext();
const url = computed(() => chrome.viewPageUrl ?? null);

function openPage(): void {
    if (!url.value) {
        return;
    }

    if (chrome.onViewPage) {
        chrome.onViewPage(url.value);

        return;
    }

    if (typeof window !== 'undefined') {
        window.open(url.value, '_blank', 'noopener,noreferrer');
    }
}
</script>

<template>
    <Button
        v-if="url"
        variant="plain"
        size="sm"
        square
        tooltip="View live page"
        aria-label="View live page"
        @click="openPage"
    >
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            class="h-4 w-4"
        >
            <path
                d="M15 3h6v6"
            />
            <path
                d="M10 14 21 3"
            />
            <path
                d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"
            />
        </svg>
    </Button>
</template>
