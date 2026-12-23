<script setup lang="ts">
import { Button } from '@pagekitjs/editor/ui';
import { useChromeContext } from './context';

const chrome = useChromeContext();
</script>

<template>
    <Button
        variant="plain"
        size="sm"
        square
        tooltip="Back"
        @click="chrome.onBack?.()"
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
            <path d="m15 18-6-6 6-6" />
        </svg>
    </Button>
</template>
