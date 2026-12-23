import type { Block, BlockSchema } from '@pagekitjs/types';
import { describe, expect, it } from 'bun:test';
import { manifestToBlockSchemas, themeToBlockSchemas } from '../adapter';
import { defaultBlockLabel } from '../core/blockLabel';
import {
    sanitizeCssVarValue,
    serializeThemeTokenStyleTag,
} from '../core/styleSerializer';
import { sanitizeLiveHtml } from '../preview/runtime/sanitize';
import {
    buildHandshakeHash,
    isAllowedMessageOrigin,
    parseHandshakeHash,
} from '../protocol/handshake';
import type { BlockManifest, SectionSchema } from '../types';

describe('Studio security, protocol & manifest parity', () => {
    it('blocks </style><script> injection and invalid style IDs in serializeThemeTokenStyleTag', () => {
        const tag = serializeThemeTokenStyleTag('yp-theme-tokens', {
            '--yp-color-bg': '#fff</style><script>alert(1)</script>',
            '--yp-valid': '#112233',
            'not-a-css-var': 'red',
        });

        expect(tag).not.toBeNull();
        expect(tag).toContain('--yp-valid: #112233;');
        expect(tag).not.toContain('</style><script>');
        expect(tag).not.toContain('not-a-css-var');

        expect(sanitizeCssVarValue('red; } body { display:none')).toBe(
            'red  body  display:none',
        );

        expect(() =>
            serializeThemeTokenStyleTag('bad"><script>', {
                '--yp-a': '1px',
            }),
        ).toThrow();
    });

    it('sanitizes dangerous tags, event handlers, and javascript: URLs in live HTML', () => {
        const dirty =
            '<p onclick="alert(1)">Hello <strong>world</strong><script>evil()</script><a href="javascript:alert(1)">bad</a><a href="https://example.com">ok</a></p>';
        const clean = sanitizeLiveHtml(dirty);

        expect(clean).toContain('Hello');
        expect(clean).toContain('<strong>world</strong>');
        expect(clean).not.toContain('<script>');
        expect(clean).not.toContain('onclick');
        expect(clean).not.toContain('javascript:');
        expect(clean).toContain('https://example.com');
    });

    it('parses and verifies origin/session handshake hashes', () => {
        const hash = buildHandshakeHash(
            'yp',
            'https://app.pagekit-studio.test',
            'sess-123',
        );
        const parsed = parseHandshakeHash(`#${hash}`, 'yp');

        expect(parsed).toEqual({
            origin: 'https://app.pagekit-studio.test',
            session: 'sess-123',
        });

        expect(
            isAllowedMessageOrigin(
                'https://app.pagekit-studio.test',
                parsed.origin,
                'https://other.test',
            ),
        ).toBe(true);
        expect(
            isAllowedMessageOrigin(
                'https://evil.test',
                parsed.origin,
                'https://app.pagekit-studio.test',
            ),
        ).toBe(false);
    });

    it('prioritizes image alt text in defaultBlockLabel even when schema has no text property', () => {
        const imageBlock: Block = {
            id: 'sec_1.img1',
            type: 'image',
            properties: { alt: 'Product hero shot', src: '/img.png' },
            children: [],
        };
        const imageSchema: BlockSchema = {
            type: 'image',
            properties: [{ id: 'src', type: 'media', label: 'Image' }],
        };

        expect(defaultBlockLabel(imageBlock, imageSchema)).toBe(
            'Product hero shot',
        );

        const textBlock: Block = {
            id: 'sec_1.txt1',
            type: 'text',
            properties: { heading: '<b>Launch Day</b>' },
            children: [],
        };
        const textSchema: BlockSchema = {
            type: 'text',
            properties: [{ id: 'heading', type: 'text', label: 'Heading' }],
        };

        expect(defaultBlockLabel(textBlock, textSchema)).toBe('Launch Day');
    });

    it('produces equivalent BlockSchema[] from manifestToBlockSchemas and themeToBlockSchemas', () => {
        const sections: Record<string, SectionSchema> = {
            hero: {
                type: 'hero',
                name: 'Hero',
                category: 'Landing',
                limit: 1,
                max_blocks: 3,
                settings: [
                    {
                        id: 'headline',
                        type: 'text',
                        label: 'Headline',
                        default: 'Hi',
                    },
                ],
                blocks: [
                    {
                        type: 'badge',
                        name: 'Badge',
                        settings: [{ id: 'text', type: 'text', label: 'Text' }],
                    },
                ],
            },
        };

        const manifest: BlockManifest = {
            version: 1,
            digest: 'abc123',
            blocks: [
                {
                    type: 'section:hero',
                    kind: 'section',
                    name: 'Hero',
                    category: 'Landing',
                    limit: 1,
                    max_blocks: 3,
                    accepts: ['badge'],
                    settings: [
                        {
                            id: 'headline',
                            type: 'text',
                            label: 'Headline',
                            default: 'Hi',
                        },
                    ],
                },
                {
                    type: 'badge',
                    kind: 'block',
                    name: 'Badge',
                    category: 'Hero',
                    private: true,
                    accepts: [],
                    settings: [{ id: 'text', type: 'text', label: 'Text' }],
                },
            ],
        };

        const fromManifest = manifestToBlockSchemas(manifest);
        const fromTheme = themeToBlockSchemas(sections);

        expect(fromManifest.map((b) => b.type)).toEqual(
            fromTheme.map((b) => b.type),
        );
        expect(fromManifest[0]?.accepts).toEqual(fromTheme[0]?.accepts);
        expect(fromManifest[0]?.meta?.limit).toBe(1);
        expect(fromManifest[0]?.meta?.maxBlocks).toBe(3);
        expect(fromManifest[1]?.private).toBe(true);
    });
});
