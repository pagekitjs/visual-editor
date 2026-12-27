import { Engine } from '@pagekitjs/core';
import { describe, expect, it } from 'bun:test';
import {
    FOOTER_REGION_ID,
    HEADER_REGION_ID,
    editorPageToStudioPage,
    extractChromeSectionFromPage,
    pageDiffToOps,
    studioPageToEditorPage,
    themeToBlockSchemas,
} from '../adapter';
import { applyOpsOptimistically } from '../core/patchOps';
import type { SectionSchema, StudioPage } from '../types';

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

    it('maps theme schemas to BlockSchemas, hiding chrome sections and using global block types', () => {
        const blockSchemas = themeToBlockSchemas(sampleSchemas);
        const types = blockSchemas.map((s) => s.type);

        expect(types).toContain('section:hero');
        expect(types).toContain('cta');
        expect(types).toContain('section:faq');
        expect(types).toContain('item');
        expect(types).not.toContain('section:header');

        const childSchema = blockSchemas.find((s) => s.type === 'cta');
        expect(childSchema?.accepts).toEqual([]);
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

    it('supports header and footer chrome regions with child blocks and extracts chrome payloads cleanly', () => {
        const schemasWithChrome: Record<string, SectionSchema> = {
            ...sampleSchemas,
            header: {
                type: 'header',
                name: 'Header',
                settings: [
                    {
                        id: 'sticky',
                        type: 'checkbox',
                        label: 'Sticky',
                        default: false,
                    },
                ],
                blocks: [
                    {
                        type: 'nav_link',
                        name: 'Nav link',
                        settings: [
                            {
                                id: 'label',
                                type: 'text',
                                label: 'Label',
                                default: 'Home',
                            },
                            {
                                id: 'url',
                                type: 'url',
                                label: 'URL',
                                default: '/',
                            },
                        ],
                    },
                ],
            },
            footer: {
                type: 'footer',
                name: 'Footer',
                settings: [
                    {
                        id: 'copyright',
                        type: 'text',
                        label: 'Copyright',
                        default: '© Acme',
                    },
                ],
                blocks: [
                    {
                        type: 'nav_link',
                        name: 'Footer link',
                        settings: [
                            {
                                id: 'label',
                                type: 'text',
                                label: 'Label',
                                default: 'Privacy',
                            },
                            {
                                id: 'url',
                                type: 'url',
                                label: 'URL',
                                default: '/privacy',
                            },
                        ],
                    },
                ],
            },
        };

        const blockSchemas = themeToBlockSchemas(schemasWithChrome, {
            includeChrome: true,
        });
        const headerSchema = blockSchemas.find(
            (s) => s.type === 'section:header',
        );
        expect(headerSchema?.private).toBe(true);
        expect(headerSchema?.accepts).toContain('nav_link');

        const studioPage = makeSamplePage();
        const page = studioPageToEditorPage(studioPage, schemasWithChrome, {
            header: {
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
            footer: {
                type: 'footer',
                settings: { copyright: '© Pagekit Studio' },
                blocks: {
                    f1: {
                        type: 'nav_link',
                        settings: { label: 'Terms', url: '/terms' },
                    },
                },
                block_order: ['f1'],
            },
        });

        expect(page.regions.map((r) => r.id)).toEqual([
            HEADER_REGION_ID,
            'main',
            FOOTER_REGION_ID,
        ]);
        expect(page.blocks.header?.static).toBe(true);
        expect(page.blocks['header.h1']?.properties.label).toBe('Pricing');

        // editorPageToStudioPage only serializes the main region
        expect(editorPageToStudioPage(page, studioPage)).toEqual(studioPage);

        // extractChromeSectionFromPage round-trips header & footer
        const extractedHeader = extractChromeSectionFromPage(page, 'header');
        expect(extractedHeader).toEqual({
            type: 'header',
            settings: { sticky: true },
            blocks: {
                h1: {
                    type: 'nav_link',
                    settings: { label: 'Pricing', url: '/pricing' },
                },
            },
            block_order: ['h1'],
        });

        const extractedFooter = extractChromeSectionFromPage(page, 'footer');
        expect(extractedFooter).toEqual({
            type: 'footer',
            settings: { copyright: '© Pagekit Studio' },
            blocks: {
                f1: {
                    type: 'nav_link',
                    settings: { label: 'Terms', url: '/terms' },
                },
            },
            block_order: ['f1'],
        });
    });
});
