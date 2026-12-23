import type { PreviewClient } from '@pagekitjs/preview-client';
import type { Block } from '@pagekitjs/types';
import {
    isCompositeChildBlockId,
    splitCompositeBlockId,
} from '../../adapter/ids';

export function dispatchDomEvent(
    target: EventTarget | undefined,
    eventName: string,
    detail: unknown,
): void {
    (target ?? document).dispatchEvent(
        new CustomEvent(eventName, {
            bubbles: true,
            detail,
        }),
    );
}

interface LifecyclePayload {
    blockId?: string;
    block?: Block;
    blockType?: string;
    element?: HTMLElement;
}

/**
 * Bridge `@pagekitjs/preview-client` lifecycle events to Shopify-style DOM
 * CustomEvents (`{prefix}:section:load`, `{prefix}:block:select`, etc.).
 */
export function wireLifecycleEvents(
    client: PreviewClient,
    prefix: string,
): void {
    const emitLifecycle = (
        payload: LifecyclePayload,
        blockEvent: string,
        sectionEvent?: string,
    ): void => {
        const sectionId = payload.blockId
            ? splitCompositeBlockId(payload.blockId).sectionId
            : undefined;
        const detail = {
            ...payload,
            sectionId,
            section: payload.block,
        };

        dispatchDomEvent(payload.element, `${prefix}:${blockEvent}`, detail);

        if (
            sectionEvent &&
            !isCompositeChildBlockId(payload.blockId) &&
            !payload.block?.parentId
        ) {
            dispatchDomEvent(
                payload.element,
                `${prefix}:${sectionEvent}`,
                detail,
            );
        }
    };

    client.on('block.insert.before', (data) =>
        emitLifecycle(data, 'block:adding', 'section:adding'),
    );
    client.on('block.insert.after', (data) => {
        emitLifecycle(data, 'block:added', 'section:added');
        emitLifecycle(data, 'block:load', 'section:load');
    });
    client.on('block.remove.before', (data) =>
        emitLifecycle(data, 'block:removing', 'section:removing'),
    );
    client.on('block.remove.after', (data) => {
        emitLifecycle(data, 'block:removed', 'section:removed');
        emitLifecycle(data, 'block:unload', 'section:unload');
    });
    client.on('block.move.before', (data) =>
        emitLifecycle(data, 'block:moving', 'section:moving'),
    );
    client.on('block.move.after', (data) =>
        emitLifecycle(data, 'block:moved', 'section:moved'),
    );
    client.on('block.update.before', (data) => {
        emitLifecycle(data, 'block:updating', 'section:updating');
        emitLifecycle(data, 'block:unload', 'section:unload');
    });
    client.on('block.update.after', (data) => {
        emitLifecycle(data, 'block:updated', 'section:updated');
        emitLifecycle(data, 'block:load', 'section:load');
    });
    client.on('block.select', (data) => {
        if (isCompositeChildBlockId(data.blockId)) {
            emitLifecycle(data, 'block:select');
        } else {
            emitLifecycle(data, 'block:select', 'section:select');
        }
    });
    client.on('block.deselect', (data) => {
        if (isCompositeChildBlockId(data.blockId)) {
            emitLifecycle(data, 'block:deselect');
        } else {
            emitLifecycle(data, 'block:deselect', 'section:deselect');
        }
    });
}
