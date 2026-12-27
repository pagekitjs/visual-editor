import type { Page } from '@pagekitjs/types';
import { ref } from 'vue';
import { extractChromeSectionFromPage } from '../adapter/toEditorPage';
import type { StudioSection } from '../types';
import { DEFAULT_CHROME_REGION_IDS } from './constants';

export interface ChromeSyncOptions {
    regionIds?: readonly string[];
    onPersist: (
        payload: Record<string, StudioSection>,
    ) => Promise<unknown> | void;
}

/**
 * Tracks edits to static chrome regions (e.g. `header`, `footer`) and queues
 * them until explicitly flushed on Save (no auto-saving).
 */
export function createChromeSync(options: ChromeSyncOptions) {
    const regionIds = options.regionIds ?? DEFAULT_CHROME_REGION_IDS;
    const isDirty = ref(false);
    let pendingPayload: Record<string, StudioSection> | null = null;

    function hasChromeChanged(prevPage: Page, nextPage: Page): boolean {
        for (const regionId of regionIds) {
            const prev = extractChromeSectionFromPage(prevPage, regionId);
            const next = extractChromeSectionFromPage(nextPage, regionId);

            if (JSON.stringify(prev) !== JSON.stringify(next)) {
                return true;
            }
        }

        return false;
    }

    function extractChromePayload(
        page: Page,
    ): Record<string, StudioSection> {
        const payload: Record<string, StudioSection> = {};

        for (const regionId of regionIds) {
            const section = extractChromeSectionFromPage(page, regionId);

            if (section) {
                payload[`${regionId}_section`] = section;
            }
        }

        return payload;
    }

    function syncIfChanged(prevPage: Page, nextPage: Page): void {
        if (!hasChromeChanged(prevPage, nextPage)) {
            return;
        }

        const payload = extractChromePayload(nextPage);

        if (Object.keys(payload).length > 0) {
            pendingPayload = payload;
            isDirty.value = true;
        }
    }

    async function flush(): Promise<boolean> {
        if (!isDirty.value || !pendingPayload) {
            return true;
        }

        const payload = pendingPayload;

        try {
            await options.onPersist(payload);
            pendingPayload = null;
            isDirty.value = false;

            return true;
        } catch {
            return false;
        }
    }

    function cancel(): void {
        pendingPayload = null;
        isDirty.value = false;
    }

    return {
        isDirty,
        hasChromeChanged,
        extractChromePayload,
        syncIfChanged,
        flush,
        cancel,
    };
}
