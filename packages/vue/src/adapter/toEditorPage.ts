import type { Block, Page } from '@pagekitjs/types';
import {
    FOOTER_REGION_ID,
    HEADER_REGION_ID,
    MAIN_REGION_ID,
    SECTION_TYPE_PREFIX,
} from '../core/constants';
import type {
    ChromeSectionsMap,
    SectionSchema,
    StudioBlock,
    StudioPage,
    StudioSection,
} from '../types';
import {
    extractLocalBlockType,
    makeCompositeBlockId,
    sanitizeIdSegment,
    splitCompositeBlockId,
} from './ids';

export type ChromeSectionsInput = ChromeSectionsMap;

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

const UUID_PATTERN =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

function populateSectionIntoBlocksMap(
    sectionId: string,
    section: StudioSection,
    schemas: Record<string, SectionSchema>,
    blocks: Record<string, Block>,
    forceStatic = false,
): void {
    const schema = schemas[section.type];
    const childCompositeIds: string[] = [];

    if (section.blocks && section.block_order) {
        for (const localBlockId of section.block_order) {
            const child = section.blocks[localBlockId];

            if (!child) {
                continue;
            }

            const compositeId = UUID_PATTERN.test(localBlockId)
                ? localBlockId
                : makeCompositeBlockId(sectionId, localBlockId);
            childCompositeIds.push(compositeId);

            const childSchema = schema?.blocks?.find(
                (b) => b.type === child.type,
            );

            blocks[compositeId] = {
                id: compositeId,
                type: child.type,
                name: childSchema?.name ?? child.type,
                properties: cloneJson(child.settings ?? {}),
                children: [],
                parentId: sectionId,
                ...(child.disabled ? { disabled: true } : {}),
            };
        }
    }

    const isUnknownType =
        Object.keys(schemas).length > 0 && schema === undefined;

    blocks[sectionId] = {
        id: sectionId,
        type: `${SECTION_TYPE_PREFIX}${section.type}`,
        name: schema?.name ?? section.type,
        properties: cloneJson(section.settings ?? {}),
        children: childCompositeIds,
        ...(section.disabled ? { disabled: true } : {}),
        ...(isUnknownType || forceStatic ? { static: true, ghost: false } : {}),
    };
}

/**
 * Convert a Studio Page v2 JSON into a Pagekit `Page` (flat blocks map + regions).
 */
export function studioPageToEditorPage(
    studioPage: StudioPage,
    schemas: Record<string, SectionSchema> = {},
    chrome?: ChromeSectionsInput,
): Page {
    const blocks: Record<string, Block> = {};
    const regions: Page['regions'] = [];

    if (
        chrome?.header &&
        (Object.keys(schemas).length === 0 || schemas.header)
    ) {
        populateSectionIntoBlocksMap(
            'header',
            chrome.header,
            schemas,
            blocks,
            true,
        );
        regions.push({
            id: HEADER_REGION_ID,
            name: 'Header',
            blocks: ['header'],
        });
    }

    const mainOrder: string[] = [];

    for (const sectionId of studioPage.order ?? []) {
        const section = studioPage.sections[sectionId];

        if (!section) {
            continue;
        }

        mainOrder.push(sectionId);
        populateSectionIntoBlocksMap(sectionId, section, schemas, blocks);
    }

    regions.push({
        id: MAIN_REGION_ID,
        name: 'Template',
        blocks: mainOrder,
    });

    if (
        chrome?.footer &&
        (Object.keys(schemas).length === 0 || schemas.footer)
    ) {
        populateSectionIntoBlocksMap(
            'footer',
            chrome.footer,
            schemas,
            blocks,
            true,
        );
        regions.push({
            id: FOOTER_REGION_ID,
            name: 'Footer',
            blocks: ['footer'],
        });
    }

    return {
        blocks,
        regions,
    };
}

/**
 * Extract a static chrome section (e.g. `header`, `footer`) from a Pagekit `Page`
 * so it can be persisted on the workspace theme settings.
 */
export function extractChromeSectionFromPage(
    page: Page,
    chromeId: string,
): StudioSection | null {
    const block = page.blocks[chromeId];

    if (!block) {
        return null;
    }

    const childBlocks: Record<string, StudioBlock> = {};
    const childOrder: string[] = [];

    for (const rawChildId of block.children ?? []) {
        const child = page.blocks[rawChildId];

        if (!child) {
            continue;
        }

        const split = splitCompositeBlockId(rawChildId);
        const localId = sanitizeIdSegment(split.blockId ?? rawChildId, 'b');

        childBlocks[localId] = {
            type: extractLocalBlockType(child.type),
            settings: cloneJson(child.properties ?? {}),
            ...(child.disabled ? { disabled: true } : {}),
        };
        childOrder.push(localId);
    }

    return {
        type: chromeId,
        settings: cloneJson(block.properties ?? {}),
        ...(block.disabled ? { disabled: true } : {}),
        blocks: childBlocks,
        block_order: childOrder,
    };
}
