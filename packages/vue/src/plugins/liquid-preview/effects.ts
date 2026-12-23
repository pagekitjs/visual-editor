import type { PagekitEditor } from '@pagekitjs/editor';
import { serializeThemeTokenStyleTag } from '../../core/styleSerializer';
import { sendPreviewMessage } from '../../protocol/messages';

/**
 * Safely push a live `<style>` tag (e.g. updated theme CSS custom properties)
 * directly into the preview iframe via `@pagekitjs/editor`'s `updates.effects` channel.
 */
export function pushPreviewStyleEffect(
    editor: PagekitEditor,
    styleId: string,
    cssVars: Record<string, string>,
): void {
    const styleTag = serializeThemeTokenStyleTag(styleId, cssVars);

    if (!styleTag) {
        return;
    }

    sendPreviewMessage(editor, 'updates.effects', {
        blocks: {},
        regions: editor.engine.getPage().regions,
        changes: {
            added: [],
            updated: [],
            removed: [],
            moved: {},
            positions: {},
        },
        effects: {
            html: {},
            css: [styleTag],
            js: [],
        },
    });
}
