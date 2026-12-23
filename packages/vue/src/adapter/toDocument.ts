import type { Page } from '@pagekitjs/types';
import { MAIN_REGION_ID } from '../core/constants';
import type {
    StudioBlock,
    StudioDocument,
    StudioSection,
} from '../types';
import {
    extractLocalBlockType,
    sanitizeIdSegment,
    splitCompositeBlockId,
    stripSectionTypePrefix,
} from './ids';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

/**
 * Convert a Pagekit `Page` back into a Studio Document v2 payload,
 * preserving envelope metadata (`schema_version`, `kind`, `channel`, `layout`).
 */
export function pageToDocument(
    page: Page,
    base: StudioDocument,
): StudioDocument {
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
            settings: cloneJson(sectionBlock.properties ?? {}),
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
            const childBlocks: Record<string, StudioBlock> = {};
            const childOrder: string[] = [];

            for (const rawChildId of childIds) {
                const childBlock = page.blocks[rawChildId];

                if (!childBlock) {
                    continue;
                }

                const split = splitCompositeBlockId(rawChildId);
                const localId = sanitizeIdSegment(
                    split.blockId ?? rawChildId,
                    'b',
                );
                const localType = extractLocalBlockType(childBlock.type);
                const baseChild = baseSection?.blocks?.[localId];

                const docBlock: StudioBlock = {
                    type: localType,
                    settings: cloneJson(childBlock.properties ?? {}),
                };

                if (childBlock.disabled) {
                    docBlock.disabled = true;
                } else if (
                    baseChild &&
                    typeof baseChild.disabled === 'boolean'
                ) {
                    docBlock.disabled = false;
                }

                childBlocks[localId] = docBlock;
                childOrder.push(localId);
            }

            section.blocks = childBlocks;
            section.block_order = childOrder;
        }

        order.push(sectionId);
        sections[sectionId] = section;
    }

    return {
        schema_version: base.schema_version ?? '2.0',
        kind: base.kind,
        channel: base.channel,
        layout: base.layout,
        sections,
        order,
    };
}
