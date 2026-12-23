import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import { DEFAULT_CHROME_REGION_IDS } from '../../core/constants';
import type { StudioBridge, StudioDocument } from '../../types';
import { pushPreviewStyleEffect } from './effects';
import { wirePreviewHandshake } from './handshake';
import { wireLivePropertyUpdates } from './liveProperty';
import {
    collectAffectedSectionIds,
    wireSectionRenderUpdates,
} from './sectionRender';

export interface LiquidPreviewPluginOptions {
    bridge: StudioBridge;
    documentId: string;
    getBaseDocument: () => StudioDocument;
    getBaseVersion?: () => number;
    getThemeSettings?: () => Record<string, unknown>;
    sessionKey: string;
    /** Hash parameter prefix matching the preview runtime (default: 'studio'). */
    hashPrefix?: string;
    /** Chrome region IDs whose live state should be included in section render settings. */
    chromeRegionIds?: readonly string[];
    /** Optional cleanup registrar invoked when the host unmounts the editor. */
    registerCleanup?: (disposer: () => void) => void;
    /** Optional error callback invoked when section rendering fails. */
    onRenderError?: (error: unknown) => void;
    /** Optional callback reporting real in-flight server render state for progress UI. */
    onRenderStateChange?: (isRendering: boolean) => void;
    /** Optional registrar exposing a manual `renderSections(ids)` trigger. */
    onRegisterRenderNow?: (fn: (sectionIds: string[]) => void) => void;
}

/**
 * Composes the Liquid preview handshake, 0ms live property forwarding, and
 * abortable partial-section server rendering into a single `@pagekitjs/editor` plugin.
 */
export function createLiquidPreviewPlugin(
    options: LiquidPreviewPluginOptions,
): ComposeEditorPlugin {
    const hashPrefix = options.hashPrefix ?? 'studio';
    const chromeRegionIds =
        options.chromeRegionIds && options.chromeRegionIds.length > 0
            ? options.chromeRegionIds
            : DEFAULT_CHROME_REGION_IDS;

    return ({ editor }) => {
        const sectionRender = wireSectionRenderUpdates(editor, {
            bridge: options.bridge,
            documentId: options.documentId,
            getBaseDocument: options.getBaseDocument,
            getBaseVersion: options.getBaseVersion,
            getThemeSettings: options.getThemeSettings,
            chromeRegionIds,
            onRenderError: options.onRenderError,
            onRenderStateChange: options.onRenderStateChange,
        });

        options.onRegisterRenderNow?.(sectionRender.renderNow);

        const disposers = [
            wirePreviewHandshake(editor, {
                bridge: options.bridge,
                documentId: options.documentId,
                sessionKey: options.sessionKey,
                hashPrefix,
            }),
            wireLivePropertyUpdates(editor),
            sectionRender.dispose,
        ];

        options.registerCleanup?.(() => {
            for (const dispose of disposers) {
                dispose();
            }
        });
    };
}

export { collectAffectedSectionIds, pushPreviewStyleEffect };
