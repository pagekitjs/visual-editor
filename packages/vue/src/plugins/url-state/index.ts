import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import { getUrlParam, removeUrlParam, updateUrlParam } from '../../utils/urlState';

export interface UrlStatePluginOptions {
    /** Query param name for persisted selected block ID (default: 'block'). */
    blockParam?: string;
    /** Optional cleanup registrar invoked when the host unmounts the editor. */
    registerCleanup?: (disposer: () => void) => void;
}

/**
 * Syncs the selected block ID with the browser URL query string (`?block=...`)
 * using `history.replaceState` and restores selection on initial mount.
 */
export function createUrlStatePlugin(
    options: UrlStatePluginOptions = {},
): ComposeEditorPlugin {
    const paramKey = options.blockParam ?? 'block';

    return ({ editor }) => {
        const stopSelect = editor.events.on(
            'ui:block:select',
            ({ blockId }: { blockId: string }) => {
                if (blockId) {
                    updateUrlParam(paramKey, blockId);
                }
            },
        );

        const stopClear = editor.events.on('ui:block:clear-selection', () => {
            removeUrlParam(paramKey);
        });

        options.registerCleanup?.(() => {
            stopSelect();
            stopClear();
        });

        const initialBlockId = getUrlParam(paramKey);

        if (initialBlockId && editor.engine.getBlockById(initialBlockId)) {
            editor.ui.setSelectedBlock(initialBlockId);
        }
    };
}
