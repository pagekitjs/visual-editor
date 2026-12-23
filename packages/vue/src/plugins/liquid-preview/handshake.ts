import type { PagekitEditor } from '@pagekitjs/editor';
import { buildHandshakeHash } from '../../protocol/handshake';
import { sendPreviewMessage } from '../../protocol/messages';
import type { StudioBridge } from '../../types';

export interface PreviewHandshakeOptions {
    bridge: StudioBridge;
    documentId: string;
    sessionKey: string;
    hashPrefix: string;
}

/**
 * Load the initial server-rendered Liquid preview frame with origin/session
 * handshake hash parameters and seed `PreviewClient`'s block cache once ready
 * via the official `pagekit.editor.updates` protocol message.
 */
export function wirePreviewHandshake(
    editor: PagekitEditor,
    options: PreviewHandshakeOptions,
): () => void {
    let active = true;

    editor.preview.onReady(() => {
        if (!active) {
            return;
        }

        const page = editor.engine.getPage();
        sendPreviewMessage(editor, 'pagekit.editor.updates', {
            blocks: page.blocks,
            regions: page.regions,
            changes: {
                added: [],
                updated: [],
                removed: [],
                moved: {},
            },
        });
    });

    const basePreviewUrl = options.bridge.getPreviewFrameUrl(
        options.documentId,
    );
    const hash = buildHandshakeHash(
        options.hashPrefix,
        typeof window !== 'undefined' ? window.location.origin : '',
        options.sessionKey,
    );
    editor.preview.loadUrl(`${basePreviewUrl}#${hash}`);

    return () => {
        active = false;
    };
}
