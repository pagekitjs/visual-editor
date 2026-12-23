import type { PagekitEditor } from '@pagekitjs/editor';
import type { Block, UpdatesEvent } from '@pagekitjs/types';
import {
    extractChromeSectionFromPage,
    pageToDocument,
    splitCompositeBlockId,
} from '../../adapter';
import {
    determineBlocksToProcess,
    hasUpdatesChanges,
} from '../../core/updateResolution';
import { sendPreviewMessage, toPlainData } from '../../protocol/messages';
import type {
    StudioBridge,
    StudioDocument,
    StudioSection,
} from '../../types';

export interface SectionRenderOptions {
    bridge: StudioBridge;
    documentId: string;
    getBaseDocument: () => StudioDocument;
    getBaseVersion?: () => number;
    getThemeSettings?: () => Record<string, unknown>;
    chromeRegionIds: readonly string[];
    onRenderError?: (error: unknown) => void;
    onRenderStateChange?: (isRendering: boolean) => void;
}

function findRootSectionId(
    blockId: string,
    allBlocks: Record<string, Block>,
    positions?: UpdatesEvent['changes']['positions'],
): string | null {
    const startParentId = positions?.[blockId]?.parentId;
    let current = allBlocks[blockId] ?? (startParentId ? allBlocks[startParentId] : undefined);
    const visited = new Set<string>();

    while (current) {
        if (visited.has(current.id)) {
            return null;
        }
        visited.add(current.id);

        if (!current.parentId) {
            return current.id;
        }

        current = allBlocks[current.parentId];
    }

    const { sectionId } = splitCompositeBlockId(blockId);

    return sectionId && allBlocks[sectionId] ? sectionId : null;
}

export function collectAffectedSectionIds(
    updates: UpdatesEvent,
    allBlocks: Record<string, Block>,
): string[] {
    const dirty = [
        ...(updates.changes.added ?? []),
        ...(updates.changes.updated ?? []),
    ];

    const resolvedIds = determineBlocksToProcess(dirty, allBlocks);
    const ids = new Set<string>();
    const positions = updates.changes.positions;

    for (const blockId of resolvedIds) {
        const rootId = findRootSectionId(blockId, allBlocks, positions);

        if (rootId) {
            ids.add(rootId);
        }
    }

    for (const blockId of [
        ...(updates.changes.removed ?? []),
        ...Object.keys(updates.changes.moved ?? {}),
    ]) {
        const rootId = findRootSectionId(blockId, allBlocks, positions);

        if (rootId && allBlocks[rootId]) {
            ids.add(rootId);
        }
    }

    return Array.from(ids);
}

/**
 * Subscribe to debounced `updates` events, cancel stale in-flight renders via
 * `AbortController`, POST affected sections to `/render-sections`, and push the
 * resulting morphdom effects to the preview iframe while reporting real
 * in-flight render state for the Shopify-style header progress bar.
 */
export function wireSectionRenderUpdates(
    editor: PagekitEditor,
    options: SectionRenderOptions,
): { dispose: () => void; renderNow: (sectionIds: string[]) => void } {
    let latestRequestSeq = 0;
    let inFlightCount = 0;
    let activeController: AbortController | null = null;
    let lastErrorToastAt = 0;
    let pendingRetryIds: string[] | null = null;

    const setRendering = (delta: number): void => {
        inFlightCount = Math.max(0, inFlightCount + delta);
        options.onRenderStateChange?.(inFlightCount > 0);
    };

    const notifyError = (error: unknown): void => {
        options.onRenderError?.(error);
        const now = Date.now();

        if (now - lastErrorToastAt > 4000) {
            lastErrorToastAt = now;
            editor.ui.toast({
                title: 'Preview update failed',
                description:
                    'Could not render updated section. Retrying on next edit.',
                type: 'error',
            });
        }
    };

    const executeRender = (
        sectionIds: string[],
        updates?: UpdatesEvent,
    ): void => {
        const uniqueIds = Array.from(new Set(sectionIds.filter(Boolean)));

        if (uniqueIds.length === 0) {
            return;
        }

        const currentPage = editor.engine.getPage();
        activeController?.abort();
        const controller = new AbortController();
        activeController = controller;

        const seq = ++latestRequestSeq;
        setRendering(1);

        const currentDoc = pageToDocument(
            currentPage,
            options.getBaseDocument(),
        );
        const partialSections: Record<string, StudioSection> = {};

        for (const sid of uniqueIds) {
            if (currentDoc.sections[sid]) {
                partialSections[sid] = currentDoc.sections[sid];
            }
        }

        const liveSettings: Record<string, unknown> = {
            ...options.getThemeSettings?.(),
        };

        for (const regionId of options.chromeRegionIds) {
            const section = extractChromeSectionFromPage(currentPage, regionId);

            if (section) {
                liveSettings[`${regionId}_section`] = section;
            }
        }

        void options.bridge
            .renderSections(
                {
                    documentId: options.documentId,
                    sectionIds: uniqueIds,
                    content: {
                        schema_version: currentDoc.schema_version,
                        kind: currentDoc.kind,
                        channel: currentDoc.channel,
                        layout: currentDoc.layout,
                        order: currentDoc.order,
                        sections: partialSections,
                    },
                    baseVersion: options.getBaseVersion?.(),
                    settings: liveSettings,
                    mode: 'editor',
                },
                { signal: controller.signal },
            )
            .then((effects) => {
                if (!effects || seq !== latestRequestSeq) {
                    return;
                }

                pendingRetryIds = null;

                const mergedBlocks: Record<string, Block> = {
                    ...toPlainData(updates?.blocks ?? currentPage.blocks),
                };

                const addedSet = new Set(updates?.changes.added ?? []);
                const updatedSet = new Set(updates?.changes.updated ?? []);

                for (const sid of uniqueIds) {
                    const secBlock = currentPage.blocks[sid];

                    if (secBlock) {
                        mergedBlocks[sid] = toPlainData(secBlock);
                    }

                    if (effects.html[sid] && !addedSet.has(sid)) {
                        updatedSet.add(sid);
                    }
                }

                sendPreviewMessage(editor, 'updates.effects', {
                    blocks: mergedBlocks,
                    regions: updates?.regions ?? currentPage.regions,
                    changes: {
                        added: updates?.changes.added ?? [],
                        removed: updates?.changes.removed ?? [],
                        moved: updates?.changes.moved ?? {},
                        positions: updates?.changes.positions,
                        updated: Array.from(updatedSet),
                    },
                    effects,
                });
            })
            .catch((error: unknown) => {
                if (
                    controller.signal.aborted ||
                    (error instanceof DOMException &&
                        error.name === 'AbortError')
                ) {
                    return;
                }

                if (
                    typeof document !== 'undefined' &&
                    document.visibilityState === 'hidden'
                ) {
                    pendingRetryIds = uniqueIds;

                    return;
                }

                notifyError(error);
            })
            .finally(() => {
                setRendering(-1);
            });
    };

    const unsubscribe = editor.events.on('updates', (updates: UpdatesEvent) => {
        if (!hasUpdatesChanges(updates)) {
            return;
        }

        const currentPage = editor.engine.getPage();
        const sectionIds = collectAffectedSectionIds(
            updates,
            currentPage.blocks,
        );

        if (sectionIds.length === 0) {
            sendPreviewMessage(editor, 'pagekit.editor.updates', updates);

            return;
        }

        executeRender(sectionIds, updates);
    });

    const handleVisibilityChange = (): void => {
        if (typeof document === 'undefined') {
            return;
        }

        if (document.visibilityState === 'visible') {
            options.onRenderStateChange?.(inFlightCount > 0);

            if (pendingRetryIds && pendingRetryIds.length > 0) {
                const retry = pendingRetryIds;
                pendingRetryIds = null;
                executeRender(retry);
            }
        }
    };

    if (typeof document !== 'undefined') {
        document.addEventListener('visibilitychange', handleVisibilityChange);
    }

    return {
        renderNow: (sectionIds: string[]) => executeRender(sectionIds),
        dispose: () => {
            if (typeof document !== 'undefined') {
                document.removeEventListener(
                    'visibilitychange',
                    handleVisibilityChange,
                );
            }
            activeController?.abort();
            activeController = null;
            unsubscribe();
        },
    };
}
