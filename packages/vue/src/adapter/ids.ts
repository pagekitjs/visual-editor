import { SECTION_TYPE_PREFIX } from '../core/constants';

export {
    MAIN_REGION_ID,
    MAX_BLOCK_DEPTH,
    SECTION_TYPE_PREFIX,
} from '../core/constants';

export function makeCompositeBlockId(
    sectionId: string,
    blockId: string,
): string {
    return `${sectionId}.${blockId}`;
}

export function splitCompositeBlockId(compositeId: string): {
    sectionId: string;
    blockId: string | null;
} {
    const dotIndex = compositeId.indexOf('.');

    if (dotIndex === -1) {
        return { sectionId: compositeId, blockId: null };
    }

    return {
        sectionId: compositeId.slice(0, dotIndex),
        blockId: compositeId.slice(dotIndex + 1),
    };
}

export function isCompositeChildBlockId(blockId?: string): boolean {
    if (!blockId) {
        return false;
    }

    return splitCompositeBlockId(blockId).blockId !== null;
}

export function sanitizeIdSegment(raw: string, prefix = 'b'): string {
    const cleaned = raw
        .replaceAll('.', '_')
        .replace(/[^a-zA-Z0-9_-]/g, '_')
        .slice(0, 64);

    if (cleaned.length > 0) {
        return cleaned;
    }

    const alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
    let out = `${prefix}_`;

    for (let i = 0; i < 8; i++) {
        out += alphabet[Math.floor(Math.random() * alphabet.length)];
    }

    return out;
}

export function stripSectionTypePrefix(blockType: string): string {
    return blockType.startsWith(SECTION_TYPE_PREFIX)
        ? blockType.slice(SECTION_TYPE_PREFIX.length)
        : blockType;
}

export function extractLocalBlockType(blockType: string): string {
    const dotIndex = blockType.indexOf('.');

    return dotIndex === -1 ? blockType : blockType.slice(dotIndex + 1);
}
