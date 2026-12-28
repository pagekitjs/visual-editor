import type { Block, BlockSchema, Page } from '@pagekitjs/types';
import { describe, expect, it } from 'bun:test';
import { mapSettingToPropertyField } from '../adapter/schemas';
import { createHttpBridge } from '../bridge/createHttpBridge';
import { createBlockFilter } from '../core/blockConstraints';
import { createRegionSync } from '../core/regionSync';
import { determineBlocksToProcess } from '../core/updateResolution';
import {
    normalizeThemeSettingsSchema,
    useThemeSettings,
} from '../core/useThemeSettings';
import { mapValidationIssuesToBlocks } from '../core/validationBridge';
import { collectAffectedSectionIds } from '../plugins/liquid-preview/sectionRender';
import type { StudioBridge, SectionSchema } from '../types';
import { matchesCondition, matchPattern } from '../utils/patternMatcher';

describe('@pagekitjs/studio core utilities', () => {
    it('enforces section limit, max_blocks, enabledOn regions, and maxBlockDepth in createBlockFilter', () => {
        const schemas: Record<string, SectionSchema> = {
            hero: {
                type: 'hero',
                name: 'Hero',
                limit: 1,
                max_blocks: 2,
            },
            faq: {
                type: 'faq',
                name: 'FAQ',
            },
        };

        const page: Page = {
            regions: [{ id: 'main', name: 'Template', blocks: ['sec_1'] }],
            blocks: {
                sec_1: {
                    id: 'sec_1',
                    type: 'section:hero',
                    name: 'Hero',
                    properties: {},
                    children: ['sec_1.b1', 'sec_1.b2'],
                },
                'sec_1.b1': {
                    id: 'sec_1.b1',
                    type: 'group',
                    parentId: 'sec_1',
                    properties: {},
                    children: ['sec_1.b1_inner'],
                },
                'sec_1.b1_inner': {
                    id: 'sec_1.b1_inner',
                    type: 'group',
                    parentId: 'sec_1.b1',
                    properties: {},
                    children: [],
                },
            },
        };

        const filter = createBlockFilter({
            getPage: () => page,
            getSectionSchemas: () => schemas,
            maxBlockDepth: 2,
        });

        expect(
            filter(
                {
                    type: 'section:header',
                    meta: { isSection: true, enabledOn: { regions: ['header'] } },
                } as BlockSchema,
                { regionId: 'main' },
            ),
        ).toBe(false);
        expect(
            filter(
                {
                    type: 'section:header',
                    meta: { isSection: true, enabledOn: { regions: ['header'] } },
                } as BlockSchema,
                { regionId: 'header' },
            ),
        ).toBe(true);
        expect(filter({ type: 'section:hero' } as BlockSchema, {})).toBe(false);
        expect(filter({ type: 'section:faq' } as BlockSchema, {})).toBe(true);
        expect(
            filter({ type: 'cta' } as BlockSchema, {
                parentBlockId: 'sec_1',
            }),
        ).toBe(false);
        // Depth 3 exceeds maxBlockDepth = 2
        expect(
            filter({ type: 'cta' } as BlockSchema, {
                parentBlockId: 'sec_1.b1_inner',
            }),
        ).toBe(false);
    });

    it('maps JSON pointer validation issues to Craftile section and composite block IDs', () => {
        const mapped = mapValidationIssuesToBlocks([
            {
                path: '/sections/sec_hero/settings/headline',
                rule: 'required',
                message: 'Headline is required',
            },
            {
                path: '/sections/sec_hero/blocks/b_cta1/settings/url',
                rule: 'url',
                message: 'Invalid URL',
            },
            {
                path: '/layout',
                rule: 'invalid',
                message: 'Document-level issue',
            },
        ]);

        expect(mapped.get('sec_hero')?.length).toBe(1);
        expect(mapped.get('sec_hero.b_cta1')?.length).toBe(1);
        expect(mapped.size).toBe(2);
    });

    it('normalizes grouped, flat, and keyed theme settings schemas', () => {
        const grouped = normalizeThemeSettingsSchema([
            {
                name: 'Colors',
                settings: [{ id: 'color_bg', type: 'color', label: 'Bg' }],
            },
        ]);
        expect(grouped).toHaveLength(1);
        expect(grouped[0]?.name).toBe('Colors');

        const flat = normalizeThemeSettingsSchema([
            { id: 'color_bg', type: 'color', label: 'Bg' },
        ]);
        expect(flat).toHaveLength(1);
        expect(flat[0]?.settings[0]?.id).toBe('color_bg');

        const keyed = normalizeThemeSettingsSchema({
            Typography: [{ id: 'font_body', type: 'font', label: 'Body' }],
        });
        expect(keyed).toHaveLength(1);
        expect(keyed[0]?.name).toBe('Typography');
    });

    it('builds standard Laravel bridge URLs and sends CSRF headers', async () => {
        const calls: Array<{ url: string; init?: RequestInit }> = [];
        const mockFetch = (async (
            input: RequestInfo | URL,
            init?: RequestInit,
        ) => {
            const url =
                typeof input === 'string'
                    ? input
                    : input instanceof URL
                      ? input.toString()
                      : input.url;
            calls.push({ url, init });

            return new Response(
                JSON.stringify({
                    html: { sec_1: '<section/>' },
                    css: [],
                    js: [],
                }),
                {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' },
                },
            );
        }) as typeof fetch;

        const bridge = createHttpBridge({
            baseUrl: '/acme/studio',
            getCsrfToken: () => 'test-csrf',
            fetchImpl: mockFetch,
        });

        expect(bridge.getPreviewFrameUrl('page-1')).toBe(
            '/acme/studio/page-1/preview-frame',
        );

        const effects = await bridge.renderSections({
            pageId: 'page-1',
            sectionIds: ['sec_1'],
            content: {
                schema_version: '2.0',
                layout: 'page',
                sections: {},
                order: [],
            },
        });

        expect(effects?.html.sec_1).toBe('<section/>');
        expect(calls[0]?.url).toBe('/acme/studio/page-1/render-sections');
        const headers = calls[0]?.init?.headers as
            | Record<string, string>
            | undefined;
        expect(headers?.['X-CSRF-TOKEN']).toBe('test-csrf');
    });

    it('evaluates glob patterns and enabledOn/disabledOn conditions accurately', () => {
        expect(matchPattern('products/shoes', 'products/*')).toBe(true);
        expect(matchPattern('accounts/login', '*/login')).toBe(true);
        expect(matchPattern('blog/post', 'products/*')).toBe(false);
        expect(
            matchesCondition(
                { regions: ['main'], templates: ['products/*'] },
                { region: 'main', template: 'products/hoodie' },
            ),
        ).toBe(true);
        expect(
            matchesCondition(
                { regions: ['footer'] },
                { region: 'main', template: 'page' },
            ),
        ).toBe(false);
    });

    it('escalates ghost and repeated blocks to parent in determineBlocksToProcess', () => {
        const blocks: Record<string, Block> = {
            sec_1: {
                id: 'sec_1',
                type: 'section:hero',
                properties: {},
                children: ['sec_1.ghost_child', 'sec_1.rep_list'],
            },
            'sec_1.ghost_child': {
                id: 'sec_1.ghost_child',
                type: 'hero.meta',
                parentId: 'sec_1',
                ghost: true,
                properties: {},
                children: [],
            },
            'sec_1.rep_list': {
                id: 'sec_1.rep_list',
                type: 'hero.list',
                parentId: 'sec_1',
                repeated: true,
                properties: {},
                children: ['sec_1.rep_item'],
            },
            'sec_1.rep_item': {
                id: 'sec_1.rep_item',
                type: 'hero.item',
                parentId: 'sec_1.rep_list',
                properties: {},
                children: [],
            },
        };

        expect(
            determineBlocksToProcess(
                ['sec_1.ghost_child', 'sec_1.rep_item'],
                blocks,
            ),
        ).toEqual(['sec_1']);
    });

    it('queues theme settings and chrome edits as dirty without auto-saving until explicit save/flush', async () => {
        const persistedPayloads: Array<Record<string, unknown>> = [];
        const stubBridge = {
            getPreviewFrameUrl: () => '/preview',
            renderSections: async () => null,
            applyOps: async () => ({ ok: true, status: 200 }),
            updateThemeSettings: async (payload: Record<string, unknown>) => {
                persistedPayloads.push(payload);

                return { ok: true };
            },
        } as unknown as StudioBridge;

        const themeSettings = useThemeSettings({
            bridge: stubBridge,
            settingsSchema: [
                {
                    name: 'Colors',
                    settings: [
                        {
                            id: 'brand_color',
                            type: 'color',
                            label: 'Brand',
                            default: '#111111',
                        },
                    ],
                },
            ],
        });

        expect(themeSettings.isDirty.value).toBe(false);
        themeSettings.updateSetting('brand_color', '#ff0000');
        expect(themeSettings.isDirty.value).toBe(true);
        expect(persistedPayloads).toHaveLength(0);

        const saved = await themeSettings.save();
        expect(saved).toBe(true);
        expect(themeSettings.isDirty.value).toBe(false);
        expect(persistedPayloads).toHaveLength(1);
        expect(persistedPayloads[0]?.brand_color).toBe('#ff0000');

        const regionPayloads: Array<Record<string, unknown>> = [];
        const regionSync = createRegionSync({
            onPersist: (payload) => {
                regionPayloads.push(payload);
            },
        });

        const prevPage: Page = {
            regions: [{ id: 'header', name: 'Header', blocks: ['header_1'] }],
            blocks: {
                header_1: {
                    id: 'header_1',
                    type: 'section:header',
                    properties: { sticky: false },
                    children: [],
                },
            },
        };
        const nextPage: Page = {
            regions: [{ id: 'header', name: 'Header', blocks: ['header_1'] }],
            blocks: {
                header_1: {
                    id: 'header_1',
                    type: 'section:header',
                    properties: { sticky: true },
                    children: [],
                },
            },
        };

        regionSync.syncIfChanged(prevPage, nextPage);
        expect(regionSync.isDirty.value).toBe(true);
        expect(regionPayloads).toHaveLength(0);

        const flushed = await regionSync.flush();
        expect(flushed).toBe(true);
        expect(regionSync.isDirty.value).toBe(false);
        expect(regionPayloads).toHaveLength(1);
    });

    it('resolves duplicated UUID child blocks (no dot) to their root section via parentId', () => {
        const blocks: Record<string, Block> = {
            hero_1: {
                id: 'hero_1',
                type: 'section:hero',
                properties: {},
                children: ['hero_1.b1', '9f3a2c1e-4b5d-4000-8000-111111111111'],
            },
            'hero_1.b1': {
                id: 'hero_1.b1',
                type: 'heading',
                parentId: 'hero_1',
                properties: { text: 'Original' },
                children: [],
            },
            '9f3a2c1e-4b5d-4000-8000-111111111111': {
                id: '9f3a2c1e-4b5d-4000-8000-111111111111',
                type: 'heading',
                parentId: 'hero_1',
                properties: { text: 'Duplicated' },
                children: [],
            },
        };

        const sectionIds = collectAffectedSectionIds(
            {
                blocks,
                regions: [{ id: 'main', name: 'Template', blocks: ['hero_1'] }],
                changes: {
                    added: ['9f3a2c1e-4b5d-4000-8000-111111111111'],
                    updated: [],
                    removed: [],
                    moved: {},
                },
            },
            blocks,
        );

        expect(sectionIds).toEqual(['hero_1']);
    });

    it('deep-clones setting defaults so reactive objects do not leak into BlockSchema', () => {
        const sourceDefault = {
            margin: { top: 0, right: 0, bottom: 0, left: 0 },
            padding: { top: 16, right: 16, bottom: 16, left: 16 },
            unit: 'px',
        };
        const field = mapSettingToPropertyField({
            id: 'spacing',
            type: 'spacing',
            label: 'Spacing',
            default: sourceDefault,
        });

        expect(field.default).toEqual(sourceDefault);
        expect(field.default).not.toBe(sourceDefault);
    });

    it('extracts Laravel 422 { message, errors } into ValidationIssue[] and normalizes fetchPageState version_number', async () => {
        const bridge = createHttpBridge({
            baseUrl: '/studio/api',
            getCsrfToken: () => 'tok',
            fetchImpl: (async (url: string | URL | Request) => {
                const href = String(url);

                if (href.endsWith('/ops')) {
                    return new Response(
                        JSON.stringify({
                            message: 'The base version field is required.',
                            errors: {
                                base_version: [
                                    'The base version field is required.',
                                ],
                            },
                        }),
                        {
                            status: 422,
                            headers: { 'Content-Type': 'application/json' },
                        },
                    );
                }

                return new Response(
                    JSON.stringify({
                        data: {
                            id: 'doc-1',
                            title: 'Home',
                            status: 'published',
                            version: 5,
                            content: {
                                schema_version: '2.0',
                                layout: 'page',
                                sections: {},
                                order: [],
                            },
                        },
                    }),
                    {
                        status: 200,
                        headers: { 'Content-Type': 'application/json' },
                    },
                );
            }) as typeof fetch,
        });

        const failed = await bridge.applyOps('doc-1', 1, [
            { op: 'set', path: '/sections/hero/settings/x', value: 1 },
        ]);
        expect(failed.status).toBe(422);
        expect(failed.issues).toEqual([
            {
                path: '/base_version',
                rule: 'request_validation',
                message: 'The base version field is required.',
            },
        ]);

        const state = await bridge.fetchPageState?.('doc-1');
        expect(state?.version_number).toBe(5);
        expect(state?.name).toBe('Home');
    });
});
