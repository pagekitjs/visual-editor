import { Engine } from '@pagekitjs/core';
import { describe, expect, it } from 'bun:test';
import {
    FOOTER_REGION_ID,
    HEADER_REGION_ID,
    documentToPage,
    extractChromeSectionFromPage,
    pageDiffToOps,
    pageToDocument,
    themeToBlockSchemas,
} from '../adapter';
import { applyOpsOptimistically } from '../core/patchOps';
import type { StudioDocument, SectionSchema } from '../types';

const sampleSchemas: Record<string, SectionSchema> = {
    hero: {
        type: 'hero',
        name: 'Hero',
        channels: ['web'],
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
        channels: ['web'],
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
        channels: ['web'],
        settings: [],
    },
};

function makeSampleDoc(): StudioDocument {
    return {
        schema_version: '2.0',
        kind: 'page',
        channel: 'web',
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

describe('Craftile Adapter Hard Invariants (Section 4.5)', () => {
    it('satisfies exact round-trip: pageToDocument(documentToPage(d)) == d', () => {
        const doc = makeSampleDoc();
        const page = documentToPage(doc, sampleSchemas);
        const back = pageToDocument(page, doc);

        expect(back).toEqual(doc);
    });

    it('preserves unknown section types as locked static placeholders instead of dropping them', () => {
        const doc = makeSampleDoc();
        doc.sections.sec_legacy = {
            type: 'removed_custom_section',
            settings: { foo: 'bar' },
        };
        doc.order.push('sec_legacy');

        const page = documentToPage(doc, sampleSchemas);

        expect(page.blocks.sec_legacy?.static).toBe(true);
        expect(page.blocks.sec_legacy?.ghost).toBe(false);
        expect(pageToDocument(page, doc).order).toContain('sec_legacy');
    });

    it('maps theme schemas to BlockSchemas, hiding chrome sections and using global block types', () => {
        const blockSchemas = themeToBlockSchemas(sampleSchemas, {
            channel: 'web',
        });
        const types = blockSchemas.map((s) => s.type);

        expect(types).toContain('section:hero');
        expect(types).toContain('cta');
        expect(types).toContain('section:faq');
        expect(types).toContain('item');
        expect(types).not.toContain('section:header');

        const childSchema = blockSchemas.find((s) => s.type === 'cta');
        expect(childSchema?.accepts).toEqual([]);
    });

    it('satisfies applyOps(d, pageDiffToOps(prev, next)) == pageToDocument(next) across all Craftile Engine commands', () => {
        const baseDoc = makeSampleDoc();
        const blockSchemas = themeToBlockSchemas(sampleSchemas, {
            channel: 'web',
        });
        const engine = new Engine({
            page: documentToPage(baseDoc, sampleSchemas),
            blockSchemas,
        });

        const assertCommandSync = (label: string, fn: () => void) => {
            const prevPage = engine.getPage();
            const prevDoc = pageToDocument(prevPage, baseDoc);
            fn();
            const nextPage = engine.getPage();
            const ops = pageDiffToOps(null, prevPage, nextPage, baseDoc);
            const applied = applyOpsOptimistically(prevDoc, ops);
            const expected = pageToDocument(nextPage, baseDoc);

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
        const remoteDoc = makeSampleDoc();
        remoteDoc.sections.sec_hero.settings.headline = 'Agent Edited';
        engine.setPage(documentToPage(remoteDoc, sampleSchemas));
        expect(engine.canUndo()).toBe(false);
        expect(engine.getBlockById('sec_hero')?.properties.headline).toBe(
            'Agent Edited',
        );
    });

    it('maintains order stability across 100 consecutive reorders with zero dots in generated IDs', () => {
        const baseDoc = makeSampleDoc();
        const blockSchemas = themeToBlockSchemas(sampleSchemas, {
            channel: 'web',
        });
        const engine = new Engine({
            page: documentToPage(baseDoc, sampleSchemas),
            blockSchemas,
        });

        const s3 = engine.insertBlock('section:faq', { regionId: 'main' });
        const s4 = engine.insertBlock('section:hero', { regionId: 'main' });

        expect(s3).not.toContain('.');
        expect(s4).not.toContain('.');

        let currentDoc = pageToDocument(engine.getPage(), baseDoc);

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
            const ops = pageDiffToOps(null, prevPage, nextPage, baseDoc);
            currentDoc = applyOpsOptimistically(currentDoc, ops);

            expect(currentDoc.order).toEqual(nextPage.regions[0]!.blocks);
        }
    });

    it('rejects unknown setting types and required settings without defaults instead of inventing fake URLs', () => {
        const missingDefaultSchema: Record<string, SectionSchema> = {
            callout: {
                type: 'callout',
                name: 'Callout',
                channels: ['web'],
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

        expect(() =>
            themeToBlockSchemas(missingDefaultSchema, { channel: 'web' }),
        ).toThrow('Required setting "headline"');

        const unknownTypeSchema: Record<string, SectionSchema> = {
            callout: {
                type: 'callout',
                name: 'Callout',
                channels: ['web'],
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

        expect(() =>
            themeToBlockSchemas(unknownTypeSchema, { channel: 'web' }),
        ).toThrow('Unregistered setting type "not_a_real_type"');
    });

    it('supports header and footer chrome regions with child blocks and extracts chrome payloads cleanly', () => {
        const schemasWithChrome: Record<string, SectionSchema> = {
            ...sampleSchemas,
            header: {
                type: 'header',
                name: 'Header',
                channels: ['web'],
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
                channels: ['web'],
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
            channel: 'web',
            includeChrome: true,
        });
        const headerSchema = blockSchemas.find(
            (s) => s.type === 'section:header',
        );
        expect(headerSchema?.private).toBe(true);
        expect(headerSchema?.accepts).toContain('nav_link');

        const doc = makeSampleDoc();
        const page = documentToPage(doc, schemasWithChrome, {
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

        // pageToDocument only serializes the main region
        expect(pageToDocument(page, doc)).toEqual(doc);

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
