export interface MorphAdapterHelpers {
    hasRecentLiveUpdate: (el: HTMLElement) => boolean;
    isElementLocked?: (el: HTMLElement) => boolean;
}

/**
 * Pluggable hook invoked before morphdom updates an element.
 * Return `false` if the adapter handled the update itself and morphdom should skip it.
 * Return `true` or `void` to let subsequent adapters / morphdom proceed.
 */
export interface MorphAdapter {
    name: string;
    beforeUpdate: (
        fromEl: Element,
        toEl: Element,
        helpers: MorphAdapterHelpers,
    ) => boolean | void;
}

/**
 * Compose a morphdom `onBeforeElUpdated` handler from a live-update tracker,
 * native v1.4 `directEdit` element locking, and registered `MorphAdapter`s.
 */
export function createMorphHandler(
    adapters: MorphAdapter[],
    helpers: MorphAdapterHelpers,
): (fromEl: Element, toEl: Element) => boolean {
    return function onBeforeElUpdated(fromEl: Element, toEl: Element): boolean {
        if (fromEl instanceof HTMLElement) {
            if (helpers.isElementLocked?.(fromEl)) {
                return false;
            }

            if (helpers.hasRecentLiveUpdate(fromEl)) {
                return false;
            }
        }

        for (const adapter of adapters) {
            const result = adapter.beforeUpdate(fromEl, toEl, helpers);

            if (result === false) {
                return false;
            }
        }

        return true;
    };
}
