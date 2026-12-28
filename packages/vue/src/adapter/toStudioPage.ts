import type { Page } from '@pagekitjs/types';
import { MAIN_REGION_ID } from '../core/constants';
import type { StudioBlock, StudioPage, StudioSection } from '../types';
import {
    extractLocalBlockType,
    sanitizeIdSegment,
    splitCompositeBlockId,
    stripSectionTypePrefix,
} from './ids';

function cloneSettings(value: unknown): Record<string, unknown> {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return {};
    }

    return JSON.parse(JSON.stringify(value)) as Record<string, unknown>;
}

function serializeBlocksRecursive(
    page: Page,
    childIds: string[],
    baseBlocks?: Record<string, StudioBlock>,
): { blocks: Record<string, StudioBlock>; block_order: string[] } {
    const childBlocks: Record<string, StudioBlock> = {};
    const childOrder: string[] = [];

    for (const rawChildId of childIds) {
        const childBlock = page.blocks[rawChildId];

        if (!childBlock) {
            continue;
        }

        const split = splitCompositeBlockId(rawChildId);
        const localId = sanitizeIdSegment(split.blockId ?? rawChildId, 'b');
        const localType = extractLocalBlockType(childBlock.type);
        const baseChild = baseBlocks?.[localId];

        const studioBlock: StudioBlock = {
            type: localType,
            settings: cloneSettings(childBlock.properties),
        };

        if (childBlock.disabled) {
            studioBlock.disabled = true;
        } else if (baseChild && typeof baseChild.disabled === 'boolean') {
            studioBlock.disabled = false;
        }

        if (childBlock.static) {
            studioBlock.static = true;
        }

        const nestedChildIds = childBlock.children ?? [];

        if (
            nestedChildIds.length > 0 ||
            baseChild?.blocks !== undefined ||
            baseChild?.block_order !== undefined
        ) {
            const nested = serializeBlocksRecursive(
                page,
                nestedChildIds,
                baseChild?.blocks,
            );
            studioBlock.blocks = nested.blocks;
            studioBlock.block_order = nested.block_order;
        }

        childBlocks[localId] = studioBlock;
        childOrder.push(localId);
    }

    return { blocks: childBlocks, block_order: childOrder };
}

/**
 * Convert a Pagekit `Page` back into a Studio Page v2 payload,
 * preserving envelope metadata (`schema_version`, `layout`) and recursive nested blocks.
 */
export function editorPageToStudioPage(
    page: Page,
    base: StudioPage,
): StudioPage {
    const mainRegion =
        page.regions.find((r) => (r.id || r.name) === MAIN_REGION_ID) ??
        page.regions[0];
    const order: string[] = [];
    const sections: Record<string, StudioSection> = {};

    for (const rawSectionId of mainRegion?.blocks ?? []) {
        const sectionBlock = page.blocks[rawSectionId];

        if (!sectionBlock) {
            continue;
        }

        const sectionId = sanitizeIdSegment(rawSectionId, 'sec');
        const sectionType = stripSectionTypePrefix(sectionBlock.type);
        const baseSection = base.sections[sectionId];

        const section: StudioSection = {
            type: sectionType,
            settings: cloneSettings(sectionBlock.properties),
        };

        if (sectionBlock.disabled) {
            section.disabled = true;
        } else if (baseSection && typeof baseSection.disabled === 'boolean') {
            section.disabled = false;
        }

        const childIds = sectionBlock.children ?? [];

        if (
            childIds.length > 0 ||
            baseSection?.blocks !== undefined ||
            baseSection?.block_order !== undefined
        ) {
            const serialized = serializeBlocksRecursive(
                page,
                childIds,
                baseSection?.blocks,
            );
            section.blocks = serialized.blocks;
            section.block_order = serialized.block_order;
        }

        order.push(sectionId);
        sections[sectionId] = section;
    }

    return {
        schema_version: base.schema_version ?? '2.0',
        layout: base.layout,
        sections,
        order,
    };
}
