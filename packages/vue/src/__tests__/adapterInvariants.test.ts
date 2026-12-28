import { Engine } from '@pagekitjs/core';
import { describe, expect, it } from 'bun:test';
import {
    MAIN_REGION_ID,
    editorPageToStudioPage,
    extractRegionsFromPage,
    manifestToBlockSchemas,
    pageDiffToOps,
    studioPageToEditorPage,
    themeToBlockSchemas,
} from '../adapter';
import { applyOpsOptimistically } from '../core/patchOps';
import type { SectionSchema, StudioPage, StudioRegionsMap } from '../types';

const sampleSchemas: Record<string, SectionSchema> = {
    hero: {
        type: 'hero',
        name: 'Hero',
        settings: [
            { id: 'headline', type: 'text', label: 'Headline', default: 'Hi' },
            {
                id: 'align',
                type: 'text_alignment',
                label: 'Align',
                default: 'left',
            },
        ],
        blocks: [
            {
                type: 'cta',
                name: 'Button',
                settings: [
                    {
                        id: 'label',
                        type: 'text',
                        label: 'Label',
                        default: 'Go',
                    },
                    { id: 'url', type: 'url', label: 'URL', default: '#' },
                ],
            },
        ],
        presets: [
            {
                name: 'Default Hero',
                settings: { headline: 'Welcome', align: 'center' },
                blocks: [
                    { type: 'cta', settings: { label: 'Start', url: '/go' } },
                ],
            },
        ],
    },
    faq: {
        type: 'faq',
        name: 'FAQ',
        settings: [
            { id: 'title', type: 'text', label: 'Title', default: 'FAQ' },
        ],
        blocks: [
            {
                type: 'item',
                name: 'Question',
                settings: [
                    { id: 'q', type: 'text', label: 'Question', default: 'Q?' },
                    {
                        id: 'a',
                        type: 'textarea',
                        label: 'Answer',
                        default: 'A.',
                    },
                ],
            },
        ],
    },
    header: {
        type: 'header',
        name: 'Header',
        settings: [],
    },
};

function makeSamplePage(): StudioPage {
    return {
        schema_version: '2.0',
        layout: 'page',
        sections: {
            sec_hero: {
                type: 'hero',
                settings: { headline: 'Hello World', align: 'center' },
                blocks: {
                    b_cta1: {
                        type: 'cta',
                        settings: { label: 'Buy now', url: '/buy' },
                    },
                    b_cta2: {
                        type: 'cta',
                        settings: { label: 'Learn more', url: '/more' },
                    },
                },
                block_order: ['b_cta1', 'b_cta2'],
            },
            sec_faq: {
                type: 'faq',
                settings: { title: 'Questions' },
                blocks: {
                    b_q1: {
                        type: 'item',
                        settings: { q: 'How?', a: 'Easy.' },
                    },
                },
                block_order: ['b_q1'],
            },
        },
        order: ['sec_hero', 'sec_faq'],
    };
}

describe('Pagekit Studio Adapter Hard Invariants', () => {
    it('satisfies exact round-trip: editorPageToStudioPage(studioPageToEditorPage(p)) == p', () => {
        const studioPage = makeSamplePage();
        const editorPage = studioPageToEditorPage(studioPage, sampleSchemas);
        const back = editorPageToStudioPage(editorPage, studioPage);

        expect(back).toEqual(studioPage);
    });

    it('preserves unknown section types as locked static placeholders instead of dropping them', () => {
        const studioPage = makeSamplePage();
        studioPage.sections.sec_legacy = {
            type: 'removed_custom_section',
            settings: { foo: 'bar' },
        };
        studioPage.order.push('sec_legacy');

        const editorPage = studioPageToEditorPage(studioPage, sampleSchemas);

        expect(editorPage.blocks.sec_legacy?.static).toBe(true);
        expect(editorPage.blocks.sec_legacy?.ghost).toBe(false);
        expect(editorPageToStudioPage(editorPage, studioPage).order).toContain(
            'sec_legacy',
        );
    });

    it('maps theme schemas to BlockSchemas with global block types and zero hardcoded chrome filtering', () => {
        const blockSchemas = themeToBlockSchemas(sampleSchemas);
        const types = blockSchemas.map((s) => s.type);

        expect(types).toContain('section:hero');
        expect(types).toContain('cta');
        expect(types).toContain('section:faq');
        expect(types).toContain('item');
        expect(types).toContain('section:header');

        const childSchema = blockSchemas.find((s) => s.type === 'cta');
        expect(childSchema?.accepts).toEqual([]);
    });

    it('round-trips recursive nested container blocks, static blocks, and emits parent_path patch ops', () => {
        const nestedPage: StudioPage = {
            schema_version: '2.0',
            layout: 'page',
            sections: {
                sec_hero: {
                    type: 'hero',
                    settings: { headline: 'Nested', align: 'center' },
                    blocks: {
                        b_title: {
                            type: 'cta',
                            static: true,
                            settings: { label: 'Fixed', url: '/' },
                        },
                        b_group: {
                            type: 'group',
                            settings: { direction: 'row' },
                            blocks: {
                                b_inner: {
                                    type: 'cta',
                                    settings: { label: 'Inner', url: '/go' },
                                },
                            },
                            block_order: ['b_inner'],
                        },
                    },
                    block_order: ['b_title', 'b_group'],
                },
            },
            order: ['sec_hero'],
        };

        const editorPage = studioPageToEditorPage(nestedPage, sampleSchemas);
        expect(editorPage.blocks['sec_hero.b_title']?.static).toBe(true);
        expect(editorPage.blocks['sec_hero.b_group']?.children).toEqual([
            'sec_hero.b_inner',
        ]);
        expect(editorPageToStudioPage(editorPage, nestedPage)).toEqual(
            nestedPage,
        );

        const nextEditorPage = JSON.parse(JSON.stringify(editorPage));
        nextEditorPage.blocks['sec_hero.b_inner'].properties.label =
            'Updated Inner';
        nextEditorPage.blocks['sec_hero.b_inner2'] = {
            id: 'sec_hero.b_inner2',
            type: 'cta',
            parentId: 'sec_hero.b_group',
            properties: { label: 'Second', url: '/two' },
            children: [],
        };
        nextEditorPage.blocks['sec_hero.b_group'].children.push(
            'sec_hero.b_inner2',
        );

        const ops = pageDiffToOps(null, editorPage, nextEditorPage, nestedPage);
        expect(
            ops.some(
                (o) =>
                    o.op === 'add_block' &&
                    o.parent_path?.[0] === 'b_group' &&
                    o.id === 'b_inner2',
            ),
        ).toBe(true);
        expect(
            ops.some(
                (o) =>
                    o.op === 'set' &&
                    o.path ===
                        '/sections/sec_hero/blocks/b_group/blocks/b_inner/settings/label',
            ),
        ).toBe(true);

        const applied = applyOpsOptimistically(nestedPage, ops);
        expect(applied).toEqual(
            editorPageToStudioPage(nextEditorPage, nestedPage),
        );
    });

    it('forwards schema-driven icon, description, previewImageUrl, and nested preset children in manifestToBlockSchemas', () => {
        const schemas = manifestToBlockSchemas({
            version: 1,
            digest: 'd1',
            blocks: [
                {
                    type: 'section:hero',
                    kind: 'section',
                    name: 'Hero',
                    description: 'Opening hero',
                    icon: '<svg data-custom="hero"/>',
                    preview_image: '/assets/hero.png',
                    preview: { settings: { headline: 'Preview' } },
                    settings: [],
                    accepts: ['group', 'cta'],
                    presets: [
                        {
                            name: 'Hero with Group',
                            description: 'Preset desc',
                            icon: '<svg data-preset="1"/>',
                            preview_image: '/assets/preset.png',
                            blocks: [
                                {
                                    type: 'group',
                                    blocks: [{ type: 'cta', settings: { label: 'Go' } }],
                                },
                            ],
                        },
                    ],
                },
            ],
        });

        expect(schemas[0]?.meta?.icon).toBe('<svg data-custom="hero"/>');
        expect(schemas[0]?.meta?.description).toBe('Opening hero');
        expect(schemas[0]?.meta?.previewImageUrl).toBe('/assets/hero.png');
        expect(schemas[0]?.presets?.[0]?.previewImageUrl).toBe(
            '/assets/preset.png',
        );
        expect(schemas[0]?.presets?.[0]?.children?.[0]?.children?.[0]?.type).toBe(
            'cta',
        );
    });

    it('satisfies applyOps(p, pageDiffToOps(prev, next)) == editorPageToStudioPage(next) across all Engine commands', () => {
        const basePage = makeSamplePage();
        const blockSchemas = themeToBlockSchemas(sampleSchemas);
        const engine = new Engine({
            page: studioPageToEditorPage(basePage, sampleSchemas),
            blockSchemas,
        });

        const assertCommandSync = (label: string, fn: () => void) => {
            const prevPage = engine.getPage();
            const prevStudioPage = editorPageToStudioPage(prevPage, basePage);
            fn();
            const nextPage = engine.getPage();
            const ops = pageDiffToOps(null, prevPage, nextPage, basePage);
            const applied = applyOpsOptimistically(prevStudioPage, ops);
            const expected = editorPageToStudioPage(nextPage, basePage);

            expect(applied, `Mismatch after command: ${label}`).toEqual(
                expected,
            );
        };

        // 1. Set section property
        assertCommandSync('setBlockProperty (section)', () => {
            engine.setBlockProperty('sec_hero', 'headline', 'Updated Headline');
        });

        // 2. Set child block property
        assertCommandSync('setBlockProperty (child)', () => {
            engine.setBlockProperty('sec_hero.b_cta1', 'label', 'Get started');
        });

        // 3. Toggle disabled
        assertCommandSync('toggleBlock', () => {
            engine.toggleBlock('sec_faq', true);
        });

        // 4. Insert section from preset (with child blocks)
        let insertedHeroId = '';
        assertCommandSync('insertBlockFromPreset', () => {
            insertedHeroId = engine.insertBlockFromPreset('section:hero', 0, {
                regionId: 'main',
                index: 1,
            });
        });

        // 5. Move section
        assertCommandSync('moveBlock (section)', () => {
            engine.moveBlock('sec_faq', {
                targetRegionId: 'main',
                targetIndex: 0,
            });
        });

        // 6. Move child block within same parent
        assertCommandSync('moveBlock (child same parent)', () => {
            engine.moveBlock('sec_hero.b_cta2', {
                targetParentId: 'sec_hero',
                targetIndex: 0,
            });
        });

        // 7. Cross-section child block move (hero -> insertedHero)
        assertCommandSync('moveBlock (cross-section)', () => {
            engine.moveBlock('sec_hero.b_cta2', {
                targetParentId: insertedHeroId,
                targetIndex: 0,
            });
        });

        // 8. Duplicate block
        assertCommandSync('duplicateBlock', () => {
            engine.duplicateBlock('sec_hero.b_cta1');
        });

        // 9. Remove block
        assertCommandSync('removeBlock', () => {
            engine.removeBlock(insertedHeroId);
        });

        // 10. Undo
        assertCommandSync('undo', () => {
            engine.undo();
        });

        // 11. setPage (clears history, non-undoable)
        const remotePage = makeSamplePage();
        remotePage.sections.sec_hero.settings.headline = 'Agent Edited';
        engine.setPage(studioPageToEditorPage(remotePage, sampleSchemas));
        expect(engine.canUndo()).toBe(false);
        expect(engine.getBlockById('sec_hero')?.properties.headline).toBe(
            'Agent Edited',
        );
    });

    it('maintains order stability across 100 consecutive reorders with zero dots in generated IDs', () => {
        const basePage = makeSamplePage();
        const blockSchemas = themeToBlockSchemas(sampleSchemas);
        const engine = new Engine({
            page: studioPageToEditorPage(basePage, sampleSchemas),
            blockSchemas,
        });

        const s3 = engine.insertBlock('section:faq', { regionId: 'main' });
        const s4 = engine.insertBlock('section:hero', { regionId: 'main' });

        expect(s3).not.toContain('.');
        expect(s4).not.toContain('.');

        let currentStudioPage = editorPageToStudioPage(
            engine.getPage(),
            basePage,
        );

        for (let i = 0; i < 100; i++) {
            const prevPage = engine.getPage();
            const regionBlocks = prevPage.regions[0]!.blocks;
            const pick = regionBlocks[i % regionBlocks.length]!;
            const targetIdx = (i * 3 + 1) % regionBlocks.length;

            engine.moveBlock(pick, {
                targetRegionId: 'main',
                targetIndex: targetIdx,
            });

            const nextPage = engine.getPage();
            const ops = pageDiffToOps(null, prevPage, nextPage, basePage);
            currentStudioPage = applyOpsOptimistically(currentStudioPage, ops);

            expect(currentStudioPage.order).toEqual(nextPage.regions[0]!.blocks);
        }
    });

    it('rejects unknown setting types and required settings without defaults instead of inventing fake URLs', () => {
        const missingDefaultSchema: Record<string, SectionSchema> = {
            callout: {
                type: 'callout',
                name: 'Callout',
                settings: [
                    {
                        id: 'headline',
                        type: 'text',
                        label: 'Headline',
                        required: true,
                    },
                ],
                blocks: [],
            },
        };

        expect(() => themeToBlockSchemas(missingDefaultSchema)).toThrow(
            'Required setting "headline"',
        );

        const unknownTypeSchema: Record<string, SectionSchema> = {
            callout: {
                type: 'callout',
                name: 'Callout',
                settings: [
                    {
                        id: 'mystery',
                        type: 'not_a_real_type',
                        label: 'Mystery',
                    },
                ],
                blocks: [],
            },
        };

        expect(() => themeToBlockSchemas(unknownTypeSchema)).toThrow(
            'Unregistered setting type "not_a_real_type"',
        );
    });

    it('supports multi-section shared regions and extracts regions cleanly', () => {
        const schemasWithRegions: Record<string, SectionSchema> = {
            ...sampleSchemas,
            announcement: {
                type: 'announcement',
                name: 'Announcement',
                settings: [{ id: 'text', type: 'text', default: 'Sale!' }],
            },
            header: {
                type: 'header',
                name: 'Header',
                settings: [{ id: 'sticky', type: 'checkbox', default: false }],
                blocks: [
                    {
                        type: 'nav_link',
                        name: 'Nav link',
                        settings: [
                            { id: 'label', type: 'text', default: 'Home' },
                            { id: 'url', type: 'url', default: '/' },
                        ],
                    },
                ],
            },
            footer: {
                type: 'footer',
                name: 'Footer',
                settings: [
                    { id: 'copyright', type: 'text', default: '© Acme' },
                ],
            },
        };

        const regionsInput: StudioRegionsMap = {
            header: {
                id: 'header',
                name: 'Header',
                sections: {
                    promo_1: {
                        type: 'announcement',
                        settings: { text: 'Launch week!' },
                    },
                    main_header: {
                        type: 'header',
                        settings: { sticky: true },
                        blocks: {
                            h1: {
                                type: 'nav_link',
                                settings: { label: 'Pricing', url: '/pricing' },
                            },
                        },
                        block_order: ['h1'],
                    },
                },
                order: ['promo_1', 'main_header'],
            },
            footer: {
                id: 'footer',
                name: 'Footer',
                sections: {
                    main_footer: {
                        type: 'footer',
                        settings: { copyright: '© Pagekit Studio' },
                    },
                },
                order: ['main_footer'],
            },
        };

        const studioPage = makeSamplePage();
        const page = studioPageToEditorPage(
            studioPage,
            schemasWithRegions,
            regionsInput,
        );

        expect(page.regions.map((r) => r.id)).toEqual([
            'header',
            MAIN_REGION_ID,
            'footer',
        ]);
        expect(page.regions[0]?.blocks).toEqual(['promo_1', 'main_header']);
        expect(page.blocks['main_header.h1']?.properties.label).toBe('Pricing');

        // editorPageToStudioPage only serializes the main region
        expect(editorPageToStudioPage(page, studioPage)).toEqual(studioPage);

        // extractRegionsFromPage round-trips all non-main regions
        expect(extractRegionsFromPage(page, regionsInput)).toEqual(
            regionsInput,
        );
    });
});
