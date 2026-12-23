import type { PagekitEditor } from '@pagekitjs/editor';
import type { Block, Region, UpdatesEvent } from '@pagekitjs/types';
import { toRaw } from 'vue';
import type { PreviewEffects } from '../types';

/**
 * Typed message map for all studio messages exchanged between the host editor
 * and the preview iframe.
 */
export interface PreviewMessageMap {
    'pagekit.editor.updates': UpdatesEvent;
    'block.property.updated': {
        block: Block;
        key: string;
        value: unknown;
        oldValue?: unknown;
    };
    'updates.effects': {
        blocks: Record<string, Block>;
        regions: Region[];
        changes: UpdatesEvent['changes'];
        effects: PreviewEffects;
    };
    'page.refresh': {
        html: string;
    };
}

export type PreviewMessageType = keyof PreviewMessageMap;

/**
 * Unwrap Vue reactive proxies and produce a structured-clone-safe plain value
 * suitable for `window.postMessage`.
 */
export function toPlainData<T>(value: T): T {
    const raw = toRaw(value);

    try {
        return structuredClone(raw);
    } catch {
        return JSON.parse(JSON.stringify(raw)) as T;
    }
}

/**
 * Send a strictly typed message to the preview iframe via `@pagekitjs/editor`.
 */
export function sendPreviewMessage<K extends PreviewMessageType>(
    editor: PagekitEditor,
    type: K,
    payload: PreviewMessageMap[K],
): void {
    const send = editor.preview.sendMessage as (
        event: K,
        data: PreviewMessageMap[K],
    ) => void;
    send.call(editor.preview, type, toPlainData(payload));
}
