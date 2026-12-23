import { makeCompositeBlockId } from '../adapter/ids';
import type { ValidationIssue } from '../types';

/**
 * Group server-side JSON-pointer validation issues (`/sections/{secId}/blocks/{blockId}/...`)
 * by their Craftile block ID (`secId` or `secId.blockId`).
 */
export function mapValidationIssuesToBlocks(
    issues: ValidationIssue[],
): Map<string, ValidationIssue[]> {
    const byBlock = new Map<string, ValidationIssue[]>();

    for (const issue of issues) {
        const parts = issue.path.split('/').filter(Boolean);
        let targetId: string | null = null;

        if (parts[0] === 'sections' && parts[1]) {
            if (parts[2] === 'blocks' && parts[3]) {
                targetId = makeCompositeBlockId(parts[1], parts[3]);
            } else {
                targetId = parts[1];
            }
        }

        if (targetId) {
            const list = byBlock.get(targetId) ?? [];
            list.push(issue);
            byBlock.set(targetId, list);
        }
    }

    return byBlock;
}
