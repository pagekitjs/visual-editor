import type { BlockSchema, Page } from '@pagekitjs/types';
import { stripSectionTypePrefix } from '../adapter/ids';
import type { SectionSchema } from '../types';
import {
    matchesCondition,
    type VisibilityCondition,
} from '../utils/patternMatcher';
import { DEFAULT_CHROME_REGION_IDS } from './constants';

export interface BlockFilterOptions {
    getPage: () => Page | null;
    getBlockSchemas?: () => BlockSchema[];
    getSectionSchemas?: () => Record<string, SectionSchema>;
    getTemplateName?: () => string | undefined;
    /** Section types managed as static chrome regions (not insertable into main). */
    staticSectionTypes?: readonly string[];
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

/**
 * Build a `@pagekitjs/editor` `blockFilterFunction` enforcing Shopify's
 * Section vs Block placement contract:
 * - At the region root (`!parentId`), only Sections (`meta.isSection === true`) may be added
 * - Inside a Section or container (`parentId` set), Sections cannot be nested
 * - `disabledOn` / `enabledOn` region & template glob rules
 * - static chrome exclusions (`header`, `footer`, or `meta.static === true`)
 * - section `limit` and `maxBlocks`
 */
export function createBlockFilter(options: BlockFilterOptions) {
    const staticSet = new Set<string>(
        options.staticSectionTypes ?? DEFAULT_CHROME_REGION_IDS,
    );

    return (blockSchema: BlockSchema, context: BlockFilterContext): boolean => {
        const page = options.getPage();

        if (!page) {
            return true;
        }

        const pageContext = {
            template: options.getTemplateName?.(),
            region: context.regionName ?? context.regionId,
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

            const secType = stripSectionTypePrefix(blockSchema.type);

            if (staticSet.has(secType) || meta?.static === true) {
                return false;
            }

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

        return true;
    };
}
