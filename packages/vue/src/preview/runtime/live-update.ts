import type { Block } from '@pagekitjs/types';
import { sanitizeLiveHtml } from './sanitize';

const DEFAULT_LIVE_UPDATE_TTL_MS = 2500;

export interface LiveUpdateTracker {
    hasRecentLiveUpdate: (el: HTMLElement) => boolean;
    clearForBlock: (blockId: string) => void;
    clearAll: () => void;
    applyPropertyUpdate: (data: {
        block: Block;
        key: string;
        value: unknown;
        oldValue?: unknown;
    }) => void;
}

/**
 * Handles 0ms `data-live-update-{blockId}.{key}` DOM updates inside the preview
 * iframe and tracks recently live-updated attributes with automatic TTL expiry
 * and explicit server-reconcile clearing so elements never get permanently stuck.
 */
export function createLiveUpdateTracker(
    ttlMs = DEFAULT_LIVE_UPDATE_TTL_MS,
): LiveUpdateTracker {
    const recentTimers = new Map<string, ReturnType<typeof setTimeout>>();

    function markAsLiveUpdated(attrName: string): void {
        const existing = recentTimers.get(attrName);

        if (existing) {
            clearTimeout(existing);
        }

        const timer = setTimeout(() => {
            recentTimers.delete(attrName);
        }, ttlMs);

        recentTimers.set(attrName, timer);
    }

    function clearAttr(attrName: string): void {
        const timer = recentTimers.get(attrName);

        if (timer) {
            clearTimeout(timer);
            recentTimers.delete(attrName);
        }
    }

    function clearForBlock(blockId: string): void {
        const prefix = `data-live-update-${blockId}.`;

        for (const attrName of Array.from(recentTimers.keys())) {
            if (attrName.startsWith(prefix)) {
                clearAttr(attrName);
            }
        }
    }

    function clearAll(): void {
        for (const timer of recentTimers.values()) {
            clearTimeout(timer);
        }

        recentTimers.clear();
    }

    function hasRecentLiveUpdate(el: HTMLElement): boolean {
        if (recentTimers.size === 0) {
            return false;
        }

        return Array.from(el.attributes).some((attr) =>
            recentTimers.has(attr.name),
        );
    }

    function applyPropertyUpdate(data: {
        block: Block;
        key: string;
        value: unknown;
        oldValue?: unknown;
    }): void {
        const { block, key, value } = data;
        const liveKey = [block.id, key].filter(Boolean).join('.');
        const attrName = `data-live-update-${liveKey}`;
        const escapedAttr =
            typeof CSS !== 'undefined' && typeof CSS.escape === 'function'
                ? CSS.escape(attrName)
                : attrName.replace(/([^\w-])/g, '\\$1');
        const elements = document.querySelectorAll(`[${escapedAttr}]`);

        if (!elements.length) {
            return;
        }

        markAsLiveUpdated(attrName);

        const strValue =
            typeof value === 'string'
                ? value
                : typeof value === 'number' || typeof value === 'boolean'
                  ? String(value)
                  : '';

        for (const el of elements) {
            const rawAttr = el.getAttribute(attrName);
            const [updateType, updateKey] = rawAttr?.split(/:(.+)/) ?? [
                'text',
                undefined,
            ];

            switch (updateType) {
                case 'text':
                    el.textContent = strValue;
                    break;
                case 'html':
                    el.innerHTML = sanitizeLiveHtml(strValue);
                    break;
                case 'outerHTML':
                    el.outerHTML = sanitizeLiveHtml(strValue);
                    break;
                case 'attr':
                    if (!updateKey) {
                        break;
                    }

                    if (!strValue) {
                        if (
                            el.tagName.toLowerCase() === 'img' &&
                            updateKey === 'src'
                        ) {
                            break;
                        }
                        el.removeAttribute(updateKey);
                    } else {
                        el.setAttribute(updateKey, strValue);
                    }
                    break;
                case 'style':
                    if (!updateKey) {
                        break;
                    }

                    if (!strValue) {
                        (el as HTMLElement).style.removeProperty(updateKey);
                    } else {
                        (el as HTMLElement).style.setProperty(
                            updateKey,
                            strValue,
                        );
                    }
                    break;
                case 'toggleClass':
                    if (updateKey) {
                        const shouldEnable =
                            typeof value === 'boolean'
                                ? value
                                : Boolean(
                                      value &&
                                      value !== 'false' &&
                                      value !== '0',
                                  );
                        el.classList.toggle(updateKey, shouldEnable);
                    }
                    break;
            }
        }
    }

    return {
        hasRecentLiveUpdate,
        clearForBlock,
        clearAll,
        applyPropertyUpdate,
    };
}
