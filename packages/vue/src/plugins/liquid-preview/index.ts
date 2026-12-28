import type { ComposeEditorPlugin } from '@pagekitjs/editor';
import type { StudioBridge, StudioPage, StudioRegionsMap } from '../../types';
import { pushPreviewStyleEffect } from './effects';
import { wirePreviewHandshake } from './handshake';
import { wireLivePropertyUpdates } from './liveProperty';
import {
    collectAffectedSectionIds,
    wireSectionRenderUpdates,
} from './sectionRender';

export interface LiquidPreviewPluginOptions {
    bridge: StudioBridge;
    pageId: string;
    getBasePage: () => StudioPage;
    getBaseRegions?: () => StudioRegionsMap;
    getBaseVersion?: () => number;
    getThemeSettings?: () => Record<string, unknown>;
    sessionKey: string;
    /** Hash parameter prefix matching the preview runtime (default: 'studio'). */
    hashPrefix?: string;
    /** `<style id="...">` for canonical server-compiled theme tokens (default: 'studio-theme-tokens'). */
    themeTokensStyleId?: string;
    /** Optional cleanup registrar invoked when the host unmounts the editor. */
    registerCleanup?: (disposer: () => void) => void;
    /** Optional error callback invoked when section rendering fails. */
    onRenderError?: (error: unknown) => void;
    /** Optional callback reporting real in-flight server render state for progress UI. */
    onRenderStateChange?: (isRendering: boolean) => void;
    /** Optional registrar exposing a manual `renderSections(ids)` trigger. */
    onRegisterRenderNow?: (fn: (sectionIds: string[]) => void) => void;
    /** Optional registrar exposing a debounced server-side theme styles refresh trigger. */
    onRegisterRenderThemeStyles?: (fn: () => void) => void;
}

/**
 * Composes the Liquid preview handshake, 0ms live property forwarding, and
 * abortable partial-section server rendering into a single `@pagekitjs/editor` plugin.
 */
export function createLiquidPreviewPlugin(
    options: LiquidPreviewPluginOptions,
): ComposeEditorPlugin {
    const hashPrefix = options.hashPrefix ?? 'studio';

    return ({ editor }) => {
        const sectionRender = wireSectionRenderUpdates(editor, {
            bridge: options.bridge,
            pageId: options.pageId,
            getBasePage: options.getBasePage,
            getBaseRegions: options.getBaseRegions,
            getBaseVersion: options.getBaseVersion,
            getThemeSettings: options.getThemeSettings,
            themeTokensStyleId: options.themeTokensStyleId,
            onRenderError: options.onRenderError,
            onRenderStateChange: options.onRenderStateChange,
        });

        options.onRegisterRenderNow?.(sectionRender.renderNow);
        options.onRegisterRenderThemeStyles?.(sectionRender.renderThemeStyles);

        const disposers = [
            wirePreviewHandshake(editor, {
                bridge: options.bridge,
                pageId: options.pageId,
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
