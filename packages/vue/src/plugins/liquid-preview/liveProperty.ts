import type { PagekitEditor } from '@pagekitjs/editor';
import { sendPreviewMessage } from '../../protocol/messages';

interface PropertySetPayload {
    blockId: string;
    key: string;
    value: unknown;
    oldValue: unknown;
}

/**
 * Forward instant `block:property:set` mutations to the preview iframe for
 * 0ms `data-live-update-*` DOM patching.
 */
export function wireLivePropertyUpdates(editor: PagekitEditor): () => void {
    const handler = (payload: PropertySetPayload): void => {
        const block = editor.engine.getBlockById(payload.blockId);

        if (!block) {
            return;
        }

        sendPreviewMessage(editor, 'block.property.updated', {
            block,
            key: payload.key,
            value: payload.value,
            oldValue: payload.oldValue,
        });
    };

    return editor.engine.on('block:property:set', handler);
}
