import type { BlockSchema, Page } from '@pagekitjs/types';
import { stripSectionTypePrefix } from '../adapter/ids';
import type { SectionSchema } from '../types';
import {
    matchesCondition,
    type VisibilityCondition,
} from '../utils/patternMatcher';
import { MAX_BLOCK_DEPTH } from './constants';

export interface BlockFilterOptions {
    getPage: () => Page | null;
    getBlockSchemas?: () => BlockSchema[];
    getSectionSchemas?: () => Record<string, SectionSchema>;
    getTemplateName?: () => string | undefined;
    maxBlockDepth?: number;
}

export interface BlockFilterContext {
    parentId?: string;
    parentBlockId?: string;
    regionId?: string;
    regionName?: string;
}

interface StudioBlockMeta {
    disabledOn?: VisibilityCondition;
    enabledOn?: VisibilityCondition;
    static?: boolean;
    isSection?: boolean;
    limit?: number;
    maxBlocks?: number;
}

function getBlockDepth(page: Page, blockId: string): number {
    let depth = 0;
    let current = page.blocks[blockId];
    const visited = new Set<string>();

    while (current?.parentId) {
        if (visited.has(current.id)) {
            break;
        }
        visited.add(current.id);
        depth++;
        current = page.blocks[current.parentId];
    }

    return depth;
}

/**
 * Build a `@pagekitjs/editor` `blockFilterFunction` enforcing Pagekit Studio's
 * Section vs Block placement contract:
 * - At any region root (`!parentId`), only Sections (`meta.isSection === true`) may be added
 * - Inside a Section or container Block (`parentId` set), Sections cannot be nested
 * - `disabledOn` / `enabledOn` region & template glob rules
 * - Nested container depth cap (`maxBlockDepth`, default 8)
 * - Per-section / per-container `limit` and `maxBlocks`
 */
export function createBlockFilter(options: BlockFilterOptions) {
    const maxDepth = options.maxBlockDepth ?? MAX_BLOCK_DEPTH;

    return (blockSchema: BlockSchema, context: BlockFilterContext): boolean => {
        const page = options.getPage();

        if (!page) {
            return true;
        }

        const pageContext = {
            template: options.getTemplateName?.(),
            region: context.regionId ?? context.regionName,
        };

        const meta = blockSchema.meta as StudioBlockMeta | undefined;
        const isSection =
            meta?.isSection ?? blockSchema.type.startsWith('section:');

        if (
            meta?.disabledOn &&
            matchesCondition(meta.disabledOn, pageContext)
        ) {
            return false;
        }

        const hasEnabledOn =
            (meta?.enabledOn?.regions?.length ?? 0) > 0 ||
            (meta?.enabledOn?.templates?.length ?? 0) > 0;

        if (
            hasEnabledOn &&
            meta?.enabledOn &&
            !matchesCondition(meta.enabledOn, pageContext)
        ) {
            return false;
        }

        const sectionSchemas = options.getSectionSchemas?.() ?? {};
        const parentBlockId = context.parentId ?? context.parentBlockId;

        if (!parentBlockId) {
            if (!isSection) {
                return false;
            }

            if (meta?.static === true) {
                return false;
            }

            const secType = stripSectionTypePrefix(blockSchema.type);
            const limit =
                typeof meta?.limit === 'number'
                    ? meta.limit
                    : sectionSchemas[secType]?.limit;

            if (typeof limit === 'number' && limit > 0) {
                const count = Object.values(page.blocks).filter(
                    (b) => !b.parentId && b.type === blockSchema.type,
                ).length;

                if (count >= limit) {
                    return false;
                }
            }

            return true;
        }

        if (isSection) {
            return false;
        }

        const parent = page.blocks[parentBlockId];

        if (!parent) {
            return true;
        }

        // Enforce maximum nesting depth (1 = direct child of section, up to maxDepth)
        const nextDepth = getBlockDepth(page, parentBlockId) + 1;

        if (nextDepth > maxDepth) {
            return false;
        }

        const parentBlockSchema = options
            .getBlockSchemas?.()
            .find((s) => s.type === parent.type);
        const parentMeta = parentBlockSchema?.meta as
            | StudioBlockMeta
            | undefined;
        const parentSecType = stripSectionTypePrefix(parent.type);
        const maxBlocks =
            typeof parentMeta?.maxBlocks === 'number'
                ? parentMeta.maxBlocks
                : sectionSchemas[parentSecType]?.max_blocks;

        if (
            typeof maxBlocks === 'number' &&
            parent.children.length >= maxBlocks
        ) {
            return false;
        }

        if (typeof meta?.limit === 'number' && meta.limit > 0) {
            const siblingCount = parent.children
                .map((id) => page.blocks[id])
                .filter((b) => b && b.type === blockSchema.type).length;

            if (siblingCount >= meta.limit) {
                return false;
            }
        }

        return true;
    };
}
