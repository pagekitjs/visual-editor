import type { Page, UpdatesEvent } from '@pagekitjs/types';
import type { StudioPage, StudioPatchOp } from '../types';
import { editorPageToStudioPage } from './toStudioPage';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

function deepEqual(a: unknown, b: unknown): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

/**
 * Compute minimal, valid `StudioPatchOp[]` between `prev` and `next` Pagekit `Page` states.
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

    // 4. Per-surviving-section settings, disabled flag, and child blocks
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

        const prevBlocks = prevSec.blocks ?? {};
        const nextBlocks = nextSec.blocks ?? {};
        const prevBlockOrder = [...(prevSec.block_order ?? [])];
        const nextBlockOrder = [...(nextSec.block_order ?? [])];
        const simulatedBlockOrder = [...prevBlockOrder];

        for (const blockId of prevBlockOrder) {
            if (!nextBlocks[blockId]) {
                ops.push({ op: 'remove', section: secId, block: blockId });
                const rmIdx = simulatedBlockOrder.indexOf(blockId);

                if (rmIdx !== -1) {
                    simulatedBlockOrder.splice(rmIdx, 1);
                }
            }
        }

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

            if (prevNeighbor && simulatedBlockOrder.includes(prevNeighbor)) {
                ops.push({
                    op: 'add_block',
                    section: secId,
                    id: blockId,
                    type: nextBlock.type,
                    settings: cloneJson(nextBlock.settings ?? {}),
                    ...(nextBlock.disabled ? { disabled: true } : {}),
                    after: prevNeighbor,
                });
                const neighborIdx = simulatedBlockOrder.indexOf(prevNeighbor);
                simulatedBlockOrder.splice(neighborIdx + 1, 0, blockId);
            } else {
                ops.push({
                    op: 'add_block',
                    section: secId,
                    id: blockId,
                    type: nextBlock.type,
                    settings: cloneJson(nextBlock.settings ?? {}),
                    ...(nextBlock.disabled ? { disabled: true } : {}),
                    index: 0,
                });
                simulatedBlockOrder.unshift(blockId);
            }
        }

        if (!deepEqual(simulatedBlockOrder, nextBlockOrder)) {
            for (let i = 0; i < nextBlockOrder.length; i++) {
                const blockId = nextBlockOrder[i];

                if (!blockId || simulatedBlockOrder[i] === blockId) {
                    continue;
                }

                ops.push({
                    op: 'move',
                    section: secId,
                    block: blockId,
                    index: i,
                });
                const currentIdx = simulatedBlockOrder.indexOf(blockId);

                if (currentIdx !== -1) {
                    simulatedBlockOrder.splice(currentIdx, 1);
                }

                simulatedBlockOrder.splice(i, 0, blockId);
            }
        }

        for (const blockId of nextBlockOrder) {
            const prevBlock = prevBlocks[blockId];
            const nextBlock = nextBlocks[blockId];

            if (!prevBlock || !nextBlock) {
                continue;
            }

            if (Boolean(prevBlock.disabled) !== Boolean(nextBlock.disabled)) {
                ops.push({
                    op: 'toggle_disabled',
                    section: secId,
                    block: blockId,
                    disabled: Boolean(nextBlock.disabled),
                });
            }

            const blockKeys = new Set([
                ...Object.keys(prevBlock.settings ?? {}),
                ...Object.keys(nextBlock.settings ?? {}),
            ]);

            for (const key of blockKeys) {
                const oldVal = prevBlock.settings?.[key];
                const newVal = nextBlock.settings?.[key];

                if (!deepEqual(oldVal, newVal)) {
                    ops.push({
                        op: 'set',
                        path: `/sections/${secId}/blocks/${blockId}/settings/${key}`,
                        value: newVal ?? null,
                        ...(newVal === undefined
                            ? { unset_on_null: true }
                            : {}),
                    });
                }
            }
        }
    }

    return ops;
}
