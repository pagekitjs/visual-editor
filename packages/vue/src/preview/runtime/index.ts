import { PreviewClient } from '@pagekitjs/preview-client';
import RawHtmlRenderer from '@pagekitjs/preview-client-html';
import type { Block } from '@pagekitjs/types';
import morphdom from 'morphdom';
import {
    isAllowedMessageOrigin,
    parseHandshakeHash,
} from '../../protocol/handshake';
import { dispatchDomEvent, wireLifecycleEvents } from './lifecycle';
import { createLiveUpdateTracker } from './live-update';
import { createMorphHandler, type MorphAdapter } from './morph';

export interface PreviewRuntimeOptions {
    /** DOM CustomEvent prefix (e.g. 'studio' -> 'studio:section:load'). */
    eventPrefix?: string;
    /** URL hash parameter prefix matching the host editor (default: 'studio'). */
    hashPrefix?: string;
    /** Optional morph adapters (e.g. Theme JS SDK, Alpine, Livewire). */
    morphAdapters?: MorphAdapter[];
    /** Safety TTL (ms) before a live-updated element allows morphdom reconciliation again. */
    liveUpdateTtlMs?: number;
    /** Arbitrary host/theme SDK context bag accessible on `window.PagekitPreview.context`. */
    context?: Record<string, unknown>;
}

export interface PagekitPreviewApi {
    client: PreviewClient;
    renderer: RawHtmlRenderer;
    /** Expected parent origin & session parsed from the iframe URL hash. */
    readonly handshake: {
        origin: string | null;
        session: string | null;
    };
    /** Extensible context bag for Theme JS SDKs (e.g. backend data, auth state). */
    context: Record<string, unknown>;
    /** Register a custom morphdom adapter at runtime (returns an unregister function). */
    registerMorphAdapter: (adapter: MorphAdapter) => () => void;
    on: (event: string, handler: (data: unknown) => void) => () => void;
    off: (event: string, handler: (data: unknown) => void) => void;
    emit: (event: string, data?: unknown) => void;
    handleLiveUpdate: (blockId: string, key: string, value: unknown) => void;
    reload: () => void;
}

declare global {
    interface Window {
        PagekitPreview?: PagekitPreviewApi;
    }
}

/**
 * Pure, side-effect-free entry point to boot the preview runtime inside a
 * Liquid preview iframe. Safe to import in SSR / unit tests without auto-booting.
 */
export function bootPreviewRuntime(
    options: PreviewRuntimeOptions = {},
): PagekitPreviewApi {
    if (typeof window !== 'undefined' && window.PagekitPreview) {
        return window.PagekitPreview;
    }

    const prefix = options.eventPrefix ?? 'studio';
    const hashPrefix = options.hashPrefix ?? 'studio';
    const handshake = parseHandshakeHash(
        typeof window !== 'undefined' ? window.location.hash : '',
        hashPrefix,
    );

    const adapters: MorphAdapter[] = [...(options.morphAdapters ?? [])];
    const tracker = createLiveUpdateTracker(options.liveUpdateTtlMs);
    const client = new PreviewClient();
    const directEdit = (
        client as unknown as {
            directEdit?: { isElementLocked?: (el: Element) => boolean };
        }
    ).directEdit;
    const onBeforeElUpdated = createMorphHandler(adapters, {
        hasRecentLiveUpdate: tracker.hasRecentLiveUpdate,
        isElementLocked: (el) => directEdit?.isElementLocked?.(el) ?? false,
    });
    const renderer = RawHtmlRenderer.init(client, {
        morphdom: {
            onBeforeElUpdated,
        },
    });

    // Clear live-update skip flags once the server-rendered morphdom update arrives
    client.on('block.update.before', (data: { blockId?: string }) => {
        if (data?.blockId) {
            tracker.clearForBlock(data.blockId);
        }
    });

    // Guard direct postMessage events against untrusted origins when a handshake origin is set
    if (typeof window !== 'undefined') {
        window.addEventListener(
            'message',
            (event: MessageEvent) => {
                if (!isAllowedMessageOrigin(event.origin, handshake.origin)) {
                    event.stopImmediatePropagation();
                }
            },
            true,
        );
    }

    // Full page refresh (e.g. theme-wide updates) morphing head & body separately
    client.on('page.refresh', (data: { html?: string }) => {
        if (!data?.html) {
            return;
        }

        tracker.clearAll();
        const parser = new DOMParser();
        const newDoc = parser.parseFromString(data.html, 'text/html');

        morphdom(document.head, newDoc.head, { childrenOnly: true });
        morphdom(document.body, newDoc.body, {
            childrenOnly: true,
            onBeforeElUpdated,
        });
    });

    client.on('block.property.updated', (data) => {
        tracker.applyPropertyUpdate(data);
        dispatchDomEvent(document, `${prefix}:block:setting:updated`, data);

        if (data?.block && !data.block.parentId) {
            dispatchDomEvent(
                document,
                `${prefix}:section:setting:updated`,
                data,
            );
        }
    });

    wireLifecycleEvents(client, prefix);

    const api: PagekitPreviewApi = {
        client,
        renderer,
        handshake,
        context: { ...options.context },
        registerMorphAdapter(adapter: MorphAdapter): () => void {
            const existingIdx = adapters.findIndex(
                (a) => a.name === adapter.name,
            );

            if (existingIdx !== -1) {
                adapters.splice(existingIdx, 1, adapter);
            } else {
                adapters.push(adapter);
            }

            return () => {
                const idx = adapters.indexOf(adapter);
                if (idx !== -1) {
                    adapters.splice(idx, 1);
                }
            };
        },
        on(event: string, handler: (data: unknown) => void): () => void {
            const listener = ((e: CustomEvent) => {
                handler(e.detail);
            }) as EventListener;

            document.addEventListener(event, listener);

            return () => {
                document.removeEventListener(event, listener);
            };
        },
        off(event: string, handler: (data: unknown) => void): void {
            document.removeEventListener(event, handler as EventListener);
        },
        emit(event: string, data?: unknown): void {
            dispatchDomEvent(document, event, data);
        },
        handleLiveUpdate(blockId: string, key: string, value: unknown): void {
            tracker.applyPropertyUpdate({
                block: { id: blockId } as Block,
                key,
                value,
            });
        },
        reload(): void {
            window.location.reload();
        },
    };

    if (typeof window !== 'undefined') {
        window.PagekitPreview = api;
    }

    return api;
}

export { sanitizeLiveHtml } from './sanitize';
export { createLiveUpdateTracker, type LiveUpdateTracker } from './live-update';
export {
    createMorphHandler,
    type MorphAdapter,
    type MorphAdapterHelpers,
} from './morph';
