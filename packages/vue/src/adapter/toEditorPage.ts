import type { Block, Page } from '@pagekitjs/types';
import {
    MAIN_REGION_ID,
    MAX_BLOCK_DEPTH,
    SECTION_TYPE_PREFIX,
} from '../core/constants';
import type {
    BlockSchemaDefinition,
    SectionSchema,
    StudioBlock,
    StudioPage,
    StudioRegion,
    StudioRegionsMap,
    StudioSection,
} from '../types';
import {
    extractLocalBlockType,
    makeCompositeBlockId,
    sanitizeIdSegment,
    splitCompositeBlockId,
    stripSectionTypePrefix,
} from './ids';

function cloneSettings(value: unknown): Record<string, unknown> {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return {};
    }

    return cloneJson(value as Record<string, unknown>);
}

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

const UUID_PATTERN =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

function populateBlocksRecursive(
    sectionId: string,
    parentId: string,
    blocksMap: Record<string, StudioBlock> | undefined,
    blockOrder: string[] | undefined,
    blockSchemaIndex: Map<string, BlockSchemaDefinition>,
    blocks: Record<string, Block>,
    depth: number,
): string[] {
    if (!blocksMap || !blockOrder || depth > MAX_BLOCK_DEPTH) {
        return [];
    }

    const childCompositeIds: string[] = [];

    for (const localBlockId of blockOrder) {
        const child = blocksMap[localBlockId];

        if (!child) {
            continue;
        }

        const compositeId = UUID_PATTERN.test(localBlockId)
            ? localBlockId
            : makeCompositeBlockId(sectionId, localBlockId);
        childCompositeIds.push(compositeId);

        const nestedChildIds = populateBlocksRecursive(
            sectionId,
            compositeId,
            child.blocks,
            child.block_order,
            blockSchemaIndex,
            blocks,
            depth + 1,
        );

        const childSchema = blockSchemaIndex.get(child.type);

        blocks[compositeId] = {
            id: compositeId,
            type: child.type,
            name: childSchema?.name ?? child.type,
            properties: cloneSettings(child.settings),
            children: nestedChildIds,
            parentId,
            ...(child.disabled ? { disabled: true } : {}),
            ...(child.static ? { static: true } : {}),
        };
    }

    return childCompositeIds;
}

function buildBlockSchemaIndex(
    schemas: Record<string, SectionSchema>,
): Map<string, BlockSchemaDefinition> {
    const map = new Map<string, BlockSchemaDefinition>();

    for (const section of Object.values(schemas)) {
        for (const b of section.blocks ?? []) {
            if (!map.has(b.type)) {
                map.set(b.type, b);
            }
        }
    }

    return map;
}

function populateSectionIntoBlocksMap(
    sectionId: string,
    section: StudioSection,
    schemas: Record<string, SectionSchema>,
    blockSchemaIndex: Map<string, BlockSchemaDefinition>,
    blocks: Record<string, Block>,
): void {
    const schema = schemas[section.type];
    const childCompositeIds = populateBlocksRecursive(
        sectionId,
        sectionId,
        section.blocks,
        section.block_order,
        blockSchemaIndex,
        blocks,
        1,
    );

    const isUnknownType =
        Object.keys(schemas).length > 0 && schema === undefined;

    blocks[sectionId] = {
        id: sectionId,
        type: `${SECTION_TYPE_PREFIX}${section.type}`,
        name: schema?.name ?? section.type,
        properties: cloneSettings(section.settings),
        children: childCompositeIds,
        ...(section.disabled ? { disabled: true } : {}),
        ...(isUnknownType ? { static: true, ghost: false } : {}),
    };
}

/**
 * Convert a Studio Page v2 JSON + shared multi-section `regions` into a
 * `@pagekitjs/types` `Page` (flat blocks map + ordered regions).
 */
export function studioPageToEditorPage(
    studioPage: StudioPage,
    schemas: Record<string, SectionSchema> = {},
    regionsInput?: StudioRegionsMap,
): Page {
    const blocks: Record<string, Block> = {};
    const regions: Page['regions'] = [];
    const blockSchemaIndex = buildBlockSchemaIndex(schemas);

    const addSharedRegion = (region: StudioRegion): void => {
        const sectionIds: string[] = [];

        for (const sectionId of region.order ?? []) {
            const section = region.sections[sectionId];

            if (!section) {
                continue;
            }

            sectionIds.push(sectionId);
            populateSectionIntoBlocksMap(
                sectionId,
                section,
                schemas,
                blockSchemaIndex,
                blocks,
            );
        }

        regions.push({
            id: region.id,
            name: region.name || region.id,
            blocks: sectionIds,
        });
    };

    const allSharedRegions = Object.values(regionsInput ?? {});
    const beforeMain = allSharedRegions.filter((r) => r.id === 'header');
    const afterMain = allSharedRegions.filter((r) => r.id !== 'header');

    for (const region of beforeMain) {
        addSharedRegion(region);
    }

    const mainOrder: string[] = [];

    for (const sectionId of studioPage.order ?? []) {
        const section = studioPage.sections[sectionId];

        if (!section) {
            continue;
        }

        mainOrder.push(sectionId);
        populateSectionIntoBlocksMap(
            sectionId,
            section,
            schemas,
            blockSchemaIndex,
            blocks,
        );
    }

    regions.push({
        id: MAIN_REGION_ID,
        name: 'Template',
        blocks: mainOrder,
    });

    for (const region of afterMain) {
        addSharedRegion(region);
    }

    return {
        blocks,
        regions,
    };
}

function serializeChildBlocksRecursive(
    page: Page,
    childIds: string[],
    baseBlocks?: Record<string, StudioBlock>,
): { blocks: Record<string, StudioBlock>; block_order: string[] } {
    const outBlocks: Record<string, StudioBlock> = {};
    const outOrder: string[] = [];

    for (const rawChildId of childIds) {
        const child = page.blocks[rawChildId];

        if (!child) {
            continue;
        }

        const split = splitCompositeBlockId(rawChildId);
        const localId = sanitizeIdSegment(split.blockId ?? rawChildId, 'b');
        const baseChild = baseBlocks?.[localId];

        const studioBlock: StudioBlock = {
            type: extractLocalBlockType(child.type),
            settings: cloneJson(child.properties ?? {}),
        };

        if (child.disabled) {
            studioBlock.disabled = true;
        } else if (baseChild && typeof baseChild.disabled === 'boolean') {
            studioBlock.disabled = false;
        }

        if (child.static) {
            studioBlock.static = true;
        }

        const grandChildIds = child.children ?? [];

        if (
            grandChildIds.length > 0 ||
            baseChild?.blocks !== undefined ||
            baseChild?.block_order !== undefined
        ) {
            const nested = serializeChildBlocksRecursive(
                page,
                grandChildIds,
                baseChild?.blocks,
            );
            studioBlock.blocks = nested.blocks;
            studioBlock.block_order = nested.block_order;
        }

        outBlocks[localId] = studioBlock;
        outOrder.push(localId);
    }

    return { blocks: outBlocks, block_order: outOrder };
}

/**
 * Extract all non-`main` shared regions from a Pagekit `Page` into `StudioRegionsMap`.
 */
export function extractRegionsFromPage(
    page: Page,
    baseRegions?: StudioRegionsMap,
): StudioRegionsMap {
    const out: StudioRegionsMap = {};

    for (const region of page.regions) {
        const regionId = region.id || region.name;

        if (!regionId || regionId === MAIN_REGION_ID) {
            continue;
        }

        const baseRegion = baseRegions?.[regionId];
        const sections: Record<string, StudioSection> = {};
        const order: string[] = [];

        for (const rawSectionId of region.blocks ?? []) {
            const sectionBlock = page.blocks[rawSectionId];

            if (!sectionBlock) {
                continue;
            }

            const sectionId = sanitizeIdSegment(rawSectionId, 'sec');
            const baseSection = baseRegion?.sections?.[sectionId];

            const section: StudioSection = {
                type: stripSectionTypePrefix(sectionBlock.type),
                settings: cloneJson(sectionBlock.properties ?? {}),
            };

            if (sectionBlock.disabled) {
                section.disabled = true;
            } else if (
                baseSection &&
                typeof baseSection.disabled === 'boolean'
            ) {
                section.disabled = false;
            }

            const childIds = sectionBlock.children ?? [];

            if (
                childIds.length > 0 ||
                baseSection?.blocks !== undefined ||
                baseSection?.block_order !== undefined
            ) {
                const nested = serializeChildBlocksRecursive(
                    page,
                    childIds,
                    baseSection?.blocks,
                );
                section.blocks = nested.blocks;
                section.block_order = nested.block_order;
            }

            sections[sectionId] = section;
            order.push(sectionId);
        }

        out[regionId] = {
            id: regionId,
            name: region.name || baseRegion?.name || regionId,
            sections,
            order,
        };
    }

    return out;
}
