import type { Block, UpdatesEvent } from '@pagekitjs/types';

export function hasUpdatesChanges(updates: UpdatesEvent): boolean {
    return (
        (updates.changes.added?.length ?? 0) > 0 ||
        (updates.changes.updated?.length ?? 0) > 0 ||
        (updates.changes.removed?.length ?? 0) > 0 ||
        Object.keys(updates.changes.moved ?? {}).length > 0
    );
}

export function findRepeatedAncestor(
    blockId: string,
    allBlocks: Record<string, Block>,
): string | null {
    let currentId = blockId;

    while (allBlocks[currentId]?.parentId) {
        const parentId = allBlocks[currentId]!.parentId!;
        const parent = allBlocks[parentId];

        if (!parent) {
            break;
        }

        if (parent.repeated === true) {
            return parentId;
        }

        currentId = parentId;
    }

    return null;
}

/**
 * Determine the minimal set of block/section IDs that must be re-rendered on the server:
 * - Skips children whose parent is already being re-rendered.
 * - Escalates `ghost: true` blocks to their parent.
 * - Escalates blocks inside a `repeated: true` ancestor to that ancestor's parent.
 */
export function determineBlocksToProcess(
    blockIds: string[],
    allBlocks: Record<string, Block>,
): string[] {
    const blocksToProcess: string[] = [];

    for (const blockId of blockIds) {
        const block = allBlocks[blockId];

        if (!block) {
            continue;
        }

        if (block.parentId && blockIds.includes(block.parentId)) {
            continue;
        }

        const repeatedAncestor = findRepeatedAncestor(blockId, allBlocks);

        if (repeatedAncestor) {
            const parentOfRepeated = allBlocks[repeatedAncestor]?.parentId;

            if (parentOfRepeated) {
                blocksToProcess.push(parentOfRepeated);
            } else {
                blocksToProcess.push(repeatedAncestor);
            }
            continue;
        }

        if (block.ghost === true && block.parentId) {
            blocksToProcess.push(block.parentId);
            continue;
        }

        blocksToProcess.push(blockId);
    }

    return Array.from(new Set(blocksToProcess));
}
