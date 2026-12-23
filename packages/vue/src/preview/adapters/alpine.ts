import type { MorphAdapter } from '../runtime/morph';

interface AlpineGlobal {
    morph?: (
        fromEl: Element,
        toEl: Element,
        options?: Record<string, unknown>,
    ) => void;
}

/**
 * Optional morph adapter for Alpine.js interactive islands rendered inside
 * Liquid preview iframes.
 */
export function alpineMorphAdapter(): MorphAdapter {
    return {
        name: 'alpine',
        beforeUpdate(fromEl, toEl, helpers) {
            const alpine = (window as unknown as { Alpine?: AlpineGlobal })
                .Alpine;

            if (
                !('_x_dataStack' in fromEl) ||
                typeof alpine?.morph !== 'function'
            ) {
                return true;
            }

            alpine.morph(fromEl, toEl, {
                updating(
                    oldEl: Element,
                    newEl: Element,
                    childrenOnly: () => void,
                ) {
                    if (
                        oldEl instanceof HTMLElement &&
                        newEl instanceof HTMLElement
                    ) {
                        if (helpers.hasRecentLiveUpdate(oldEl)) {
                            return false;
                        }

                        if (oldEl.hasAttribute('wire:id')) {
                            return childrenOnly();
                        }
                    }
                },
            });

            return false;
        },
    };
}
