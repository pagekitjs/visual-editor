import type { Page } from '@pagekitjs/types';
import { ref } from 'vue';
import { extractRegionsFromPage } from '../adapter/toEditorPage';
import type { StudioRegionsMap } from '../types';

export interface RegionSyncOptions {
    getBaseRegions?: () => StudioRegionsMap;
    onPersist: (payload: { regions: StudioRegionsMap }) => Promise<unknown> | void;
}

/**
 * Tracks edits to shared multi-section regions (e.g. `header`, `footer`, `sidebar`)
 * and queues them until explicitly flushed on Save (no auto-saving).
 */
export function createRegionSync(options: RegionSyncOptions) {
    const isDirty = ref(false);
    let pendingRegions: StudioRegionsMap | null = null;

    function hasRegionsChanged(prevPage: Page, nextPage: Page): boolean {
        const base = options.getBaseRegions?.();
        const prev = extractRegionsFromPage(prevPage, base);
        const next = extractRegionsFromPage(nextPage, base);

        return JSON.stringify(prev) !== JSON.stringify(next);
    }

    function syncIfChanged(prevPage: Page, nextPage: Page): void {
        if (!hasRegionsChanged(prevPage, nextPage)) {
            return;
        }

        const next = extractRegionsFromPage(
            nextPage,
            options.getBaseRegions?.(),
        );

        if (Object.keys(next).length > 0) {
            pendingRegions = next;
            isDirty.value = true;
        }
    }

    async function flush(): Promise<boolean> {
        if (!isDirty.value || !pendingRegions) {
            return true;
        }

        const regions = pendingRegions;

        try {
            const result = await options.onPersist({ regions });

            if (result === false) {
                return false;
            }

            pendingRegions = null;
            isDirty.value = false;

            return true;
        } catch {
            return false;
        }
    }

    function cancel(): void {
        pendingRegions = null;
        isDirty.value = false;
    }

    return {
        isDirty,
        hasRegionsChanged,
        syncIfChanged,
        flush,
        cancel,
    };
}
