import type { Page, UpdatesEvent } from '@pagekitjs/types';
import type { StudioBlock, StudioPage, StudioPatchOp } from '../types';
import { editorPageToStudioPage } from './toStudioPage';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

function deepEqual(a: unknown, b: unknown): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

function buildBlockPointerPrefix(
    sectionId: string,
    parentPath: string[],
    blockId: string,
): string {
    const segments = ['sections', sectionId];

    for (const ancestor of parentPath) {
        segments.push('blocks', ancestor);
    }

    segments.push('blocks', blockId);

    return `/${segments.join('/')}`;
}

function diffBlocksRecursive(
    sectionId: string,
    parentPath: string[],
    prevBlocks: Record<string, StudioBlock>,
    prevBlockOrder: string[],
    nextBlocks: Record<string, StudioBlock>,
    nextBlockOrder: string[],
    ops: StudioPatchOp[],
): void {
    const simulatedOrder = [...prevBlockOrder];
    const pathProp =
        parentPath.length > 0 ? { parent_path: [...parentPath] } : {};

    // 1. Removed blocks
    for (const blockId of prevBlockOrder) {
        if (!nextBlocks[blockId]) {
            ops.push({
                op: 'remove',
                section: sectionId,
                ...pathProp,
                block: blockId,
            });
            const rmIdx = simulatedOrder.indexOf(blockId);

            if (rmIdx !== -1) {
                simulatedOrder.splice(rmIdx, 1);
            }
        }
    }

    // 2. Added blocks
    for (let i = 0; i < nextBlockOrder.length; i++) {
        const blockId = nextBlockOrder[i];

        if (!blockId || prevBlocks[blockId]) {
            continue;
        }

        const nextBlock = nextBlocks[blockId];

        if (!nextBlock) {
            continue;
        }

        const prevNeighbor = i > 0 ? nextBlockOrder[i - 1] : undefined;
        const baseAdd = {
            op: 'add_block' as const,
            section: sectionId,
            ...pathProp,
            id: blockId,
            type: nextBlock.type,
            settings: cloneJson(nextBlock.settings ?? {}),
            ...(nextBlock.blocks
                ? { blocks: cloneJson(nextBlock.blocks) }
                : {}),
            ...(nextBlock.block_order
                ? { block_order: [...nextBlock.block_order] }
                : {}),
            ...(nextBlock.disabled ? { disabled: true } : {}),
            ...(nextBlock.static ? { static: true } : {}),
        };

        if (prevNeighbor && simulatedOrder.includes(prevNeighbor)) {
            ops.push({ ...baseAdd, after: prevNeighbor });
            const neighborIdx = simulatedOrder.indexOf(prevNeighbor);
            simulatedOrder.splice(neighborIdx + 1, 0, blockId);
        } else {
            ops.push({ ...baseAdd, index: 0 });
            simulatedOrder.unshift(blockId);
        }
    }

    // 3. Reordered blocks
    if (!deepEqual(simulatedOrder, nextBlockOrder)) {
        for (let i = 0; i < nextBlockOrder.length; i++) {
            const blockId = nextBlockOrder[i];

            if (!blockId || simulatedOrder[i] === blockId) {
                continue;
            }

            ops.push({
                op: 'move',
                section: sectionId,
                ...pathProp,
                block: blockId,
                index: i,
            });
            const currentIdx = simulatedOrder.indexOf(blockId);

            if (currentIdx !== -1) {
                simulatedOrder.splice(currentIdx, 1);
            }

            simulatedOrder.splice(i, 0, blockId);
        }
    }

    // 4. Surviving block disabled flags, settings, and nested children
    for (const blockId of nextBlockOrder) {
        const prevBlock = prevBlocks[blockId];
        const nextBlock = nextBlocks[blockId];

        if (!prevBlock || !nextBlock) {
            continue;
        }

        if (Boolean(prevBlock.disabled) !== Boolean(nextBlock.disabled)) {
            ops.push({
                op: 'toggle_disabled',
                section: sectionId,
                ...pathProp,
                block: blockId,
                disabled: Boolean(nextBlock.disabled),
            });
        }

        const blockKeys = new Set([
            ...Object.keys(prevBlock.settings ?? {}),
            ...Object.keys(nextBlock.settings ?? {}),
        ]);
        const pointerPrefix = buildBlockPointerPrefix(
            sectionId,
            parentPath,
            blockId,
        );

        for (const key of blockKeys) {
            const oldVal = prevBlock.settings?.[key];
            const newVal = nextBlock.settings?.[key];

            if (!deepEqual(oldVal, newVal)) {
                ops.push({
                    op: 'set',
                    path: `${pointerPrefix}/settings/${key}`,
                    value: newVal ?? null,
                    ...(newVal === undefined ? { unset_on_null: true } : {}),
                });
            }
        }

        if (
            prevBlock.blocks ||
            nextBlock.blocks ||
            prevBlock.block_order ||
            nextBlock.block_order
        ) {
            diffBlocksRecursive(
                sectionId,
                [...parentPath, blockId],
                prevBlock.blocks ?? {},
                prevBlock.block_order ?? [],
                nextBlock.blocks ?? {},
                nextBlock.block_order ?? [],
                ops,
            );
        }
    }
}

/**
 * Compute minimal, valid `StudioPatchOp[]` between `prev` and `next` Pagekit `Page` states,
 * supporting arbitrary nested container blocks via `parent_path`.
 */
export function pageDiffToOps(
    _updates: UpdatesEvent | null,
    prev: Page,
    next: Page,
    base: StudioPage,
): StudioPatchOp[] {
    const prevDoc = editorPageToStudioPage(prev, base);
    const nextDoc = editorPageToStudioPage(next, base);
    const ops: StudioPatchOp[] = [];

    const prevOrder = [...(prevDoc.order ?? [])];
    const nextOrder = [...(nextDoc.order ?? [])];
    const simulatedSectionOrder = [...prevOrder];

    // 1. Removed sections
    for (const secId of prevOrder) {
        if (!nextDoc.sections[secId]) {
            ops.push({ op: 'remove', section: secId });
            const rmIdx = simulatedSectionOrder.indexOf(secId);

            if (rmIdx !== -1) {
                simulatedSectionOrder.splice(rmIdx, 1);
            }
        }
    }

    // 2. Added sections
    for (let i = 0; i < nextOrder.length; i++) {
        const secId = nextOrder[i];

        if (!secId || prevDoc.sections[secId]) {
            continue;
        }

        const nextSec = nextDoc.sections[secId];

        if (!nextSec) {
            continue;
        }

        const prevNeighbor = i > 0 ? nextOrder[i - 1] : undefined;

        if (prevNeighbor && simulatedSectionOrder.includes(prevNeighbor)) {
            ops.push({
                op: 'add_section',
                id: secId,
                type: nextSec.type,
                settings: cloneJson(nextSec.settings ?? {}),
                ...(nextSec.blocks
                    ? { blocks: cloneJson(nextSec.blocks) }
                    : {}),
                ...(nextSec.block_order
                    ? { block_order: [...nextSec.block_order] }
                    : {}),
                ...(nextSec.disabled ? { disabled: true } : {}),
                after: prevNeighbor,
            });
            const neighborIdx = simulatedSectionOrder.indexOf(prevNeighbor);
            simulatedSectionOrder.splice(neighborIdx + 1, 0, secId);
        } else {
            ops.push({
                op: 'add_section',
                id: secId,
                type: nextSec.type,
                settings: cloneJson(nextSec.settings ?? {}),
                ...(nextSec.blocks
                    ? { blocks: cloneJson(nextSec.blocks) }
                    : {}),
                ...(nextSec.block_order
                    ? { block_order: [...nextSec.block_order] }
                    : {}),
                ...(nextSec.disabled ? { disabled: true } : {}),
                index: 0,
            });
            simulatedSectionOrder.unshift(secId);
        }
    }

    // 3. Section order changes
    if (!deepEqual(simulatedSectionOrder, nextOrder)) {
        for (let i = 0; i < nextOrder.length; i++) {
            const secId = nextOrder[i];

            if (!secId || simulatedSectionOrder[i] === secId) {
                continue;
            }

            ops.push({ op: 'move', section: secId, index: i });
            const currentIdx = simulatedSectionOrder.indexOf(secId);

            if (currentIdx !== -1) {
                simulatedSectionOrder.splice(currentIdx, 1);
            }

            simulatedSectionOrder.splice(i, 0, secId);
        }
    }

    // 4. Per-surviving-section settings, disabled flag, and recursive child blocks
    for (const secId of nextOrder) {
        const prevSec = prevDoc.sections[secId];
        const nextSec = nextDoc.sections[secId];

        if (!prevSec || !nextSec) {
            continue;
        }

        if (Boolean(prevSec.disabled) !== Boolean(nextSec.disabled)) {
            ops.push({
                op: 'toggle_disabled',
                section: secId,
                disabled: Boolean(nextSec.disabled),
            });
        }

        const sectionSettingKeys = new Set([
            ...Object.keys(prevSec.settings ?? {}),
            ...Object.keys(nextSec.settings ?? {}),
        ]);

        for (const key of sectionSettingKeys) {
            const oldVal = prevSec.settings?.[key];
            const newVal = nextSec.settings?.[key];

            if (!deepEqual(oldVal, newVal)) {
                ops.push({
                    op: 'set',
                    path: `/sections/${secId}/settings/${key}`,
                    value: newVal ?? null,
                    ...(newVal === undefined ? { unset_on_null: true } : {}),
                });
            }
        }

        diffBlocksRecursive(
            secId,
            [],
            prevSec.blocks ?? {},
            prevSec.block_order ?? [],
            nextSec.blocks ?? {},
            nextSec.block_order ?? [],
            ops,
        );
    }

    return ops;
}
