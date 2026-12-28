import { describe, expect, test } from 'bun:test';
import { mapSettingToPropertyField } from '../adapter/schemas';
import { createHttpBridge } from '../bridge/createHttpBridge';
import { createRegionSync } from '../core/regionSync';
import {
    buildLinkCategories,
    BUILTIN_LINK_ICONS,
    defaultIconForCategory,
    isExternalUrl,
    isLikelyCustomUrl,
    normalizeCustomUrl,
    resolveLinkDisplay,
    resolveLinkIconSvg,
    sanitizeSvgIcon,
} from '../plugins/properties/link';
import {
    buildDynamicSourceCategories,
    createDefaultListItem,
    isDynamicSourceRef,
    normalizeDynamicSourceConfig,
    resolveListItemTitle,
} from '../plugins/properties/list';
import { computeFixedPopoverPosition } from '../plugins/properties/popoverPosition';

describe('Link picker utilities & SVG icon safety', () => {
    test('resolves Shopify-style default icons by category', () => {
        expect(defaultIconForCategory('collections')).toBe('collection');
        expect(defaultIconForCategory('products')).toBe('product');
        expect(defaultIconForCategory('pages')).toBe('page');
        expect(defaultIconForCategory('blogs')).toBe('blog');
        expect(defaultIconForCategory('blog_posts')).toBe('blog_post');
        expect(defaultIconForCategory('policies')).toBe('policy');
        expect(defaultIconForCategory('unknown')).toBe('link');
    });

    test('sanitizes custom SVG icons and blocks scripts or event handlers', () => {
        const clean =
            '<svg viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';
        expect(sanitizeSvgIcon(clean)).toBe(clean);
        expect(
            sanitizeSvgIcon(
                '<svg><script>alert(1)</script></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg onload="alert(1)"><path d="M0 0"/></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg><a href="javascript:alert(1)"></a></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg><a href="&#106;avascript:alert(1)"><rect width="24" height="24"/></a></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg><a href="java&#9;script:alert(1)"><rect width="24" height="24"/></a></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg><a href="java\tscript:alert(1)"><rect width="24" height="24"/></a></svg>',
            ),
        ).toBeNull();
        expect(
            sanitizeSvgIcon(
                '<svg><a xlink:href="data:text/html,<script>alert(1)</script>"></a></svg>',
            ),
        ).toBeNull();
        expect(
            resolveLinkIconSvg('<svg><script>x</script></svg>', 'pages'),
        ).toBe(BUILTIN_LINK_ICONS.page);
        expect(resolveLinkIconSvg('constructor', 'pages')).toBe(
            BUILTIN_LINK_ICONS.page,
        );
    });

    test('handles arbitrary category IDs like constructor and __proto__ safely with cache', () => {
        const categories = buildLinkCategories(
            [
                {
                    id: 'constructor',
                    label: 'Custom Constructor',
                    items: [{ id: '1', label: 'Item', url: '/item' }],
                },
                {
                    id: '__proto__',
                    label: 'Custom Proto',
                    items: [{ id: '2', label: 'Proto', url: '/proto' }],
                },
            ],
            {},
            {},
        );

        expect(categories.map((c) => c.id)).toEqual([
            'constructor',
            '__proto__',
        ]);
        expect(categories[0]?.items[0]?.url).toBe('/item');
        expect(categories[1]?.items[0]?.url).toBe('/proto');
    });

    test('uses fallback labels and link icons for inherited category keys', () => {
        const pickers = Object.fromEntries(
            ['constructor', '__proto__'].map((id) => [
                id,
                [{ id: 'contact', label: 'Contact', url: '/contact' }],
            ]),
        );

        const categories = buildLinkCategories(undefined, pickers);
        expect(categories.map((category) => category.label)).toEqual([
            'Constructor',
            ' Proto ',
        ]);
        for (const category of categories) {
            expect(resolveLinkIconSvg(undefined, category.id)).toBe(
                BUILTIN_LINK_ICONS.link,
            );
        }
    });

    test('merges explicit linkCategories and legacy pickers without duplicates', () => {
        const categories = buildLinkCategories(
            [
                {
                    id: 'pages',
                    label: 'Pages',
                    icon: 'page',
                    items: [{ id: 'p1', label: 'Contact', url: '/contact' }],
                },
            ],
            {
                page: [{ id: 'p2', label: 'Old', url: '/old' }],
                collections: [
                    {
                        id: 'all',
                        label: 'All Products',
                        url: '/collections/all',
                    },
                ],
                media: [{ id: 'm1', label: 'Hero', url: '/hero.png' }],
                menu: [{ id: 'nav', label: 'Main', value: 'main-menu' }],
            },
        );

        expect(categories.map((c) => c.id)).toEqual(['pages', 'collections']);
        expect(categories[0]?.items.map((i) => i.label)).toEqual(['Contact']);
        expect(categories[1]?.icon).toBe('collection');
    });

    test('keeps initial items for category IDs shared with Object.prototype', () => {
        const categories = buildLinkCategories(
            ['constructor', '__proto__'].map((id) => ({
                id,
                label: id,
                items: [{ id: 'link', label: 'Contact', url: '/contact' }],
            })),
            {},
        );

        expect(categories.map((category) => category.items[0]?.url)).toEqual([
            '/contact',
            '/contact',
        ]);
    });

    test('classifies URLs, normalizes custom external links, and resolves display labels', () => {
        const categories = buildLinkCategories(
            [
                {
                    id: 'collections',
                    label: 'Collections',
                    items: [
                        {
                            id: 'all',
                            label: 'All Products',
                            url: '/collections/all',
                        },
                    ],
                },
            ],
            {},
        );

        expect(isExternalUrl('https://facebook.com/pagekit')).toBe(true);
        expect(isExternalUrl('/collections/all')).toBe(false);
        expect(isLikelyCustomUrl('example.com/shop')).toBe(true);
        for (const url of ['./contact', '../contact']) {
            expect(isLikelyCustomUrl(url)).toBe(true);
            expect(normalizeCustomUrl(url)).toBe(url);
        }
        expect(isLikelyCustomUrl('Contact')).toBe(false);
        expect(normalizeCustomUrl('example.com/shop')).toBe(
            'https://example.com/shop',
        );
        expect(normalizeCustomUrl('javascript:alert(1)')).toBeNull();
        expect(normalizeCustomUrl('//evil.com')).toBeNull();

        const internalDisplay = resolveLinkDisplay(
            '/collections/all',
            categories,
        );
        expect(internalDisplay.displayText).toBe('All Products');
        expect(internalDisplay.icon).toBe('collection');

        const externalDisplay = resolveLinkDisplay(
            'https://facebook.com/pagekit',
            categories,
        );
        expect(externalDisplay.displayText).toBe(
            'https://facebook.com/pagekit',
        );
        expect(externalDisplay.icon).toBe('external');
        expect(externalDisplay.isExternal).toBe(true);
    });
});

describe('List field schema mapping & dynamic source utilities', () => {
    test('maps list setting schema recursively into Pagekit PropertyFields', () => {
        const mapped = mapSettingToPropertyField({
            id: 'menu_handle',
            type: 'list',
            label: 'Menu handle',
            item_label: 'label',
            add_label: 'Add link',
            max_items: 20,
            dynamic_source: { allow: true, kind: 'menu' },
            item_schema: [
                { id: 'label', type: 'text', label: 'Label', default: 'Link' },
                { id: 'url', type: 'url', label: 'Link', default: '#' },
                { id: 'notes', type: 'textarea', label: 'Notes' },
            ],
            default: [{ label: 'Home', url: '#' }],
        }) as unknown as Record<string, unknown>;

        expect(mapped.type).toBe('list');
        expect(mapped.itemLabel).toBe('label');
        expect(mapped.addLabel).toBe('Add link');
        expect(mapped.maxItems).toBe(20);
        expect(mapped.dynamicSource).toEqual({ allow: true, kind: 'menu' });

        const itemSchema = mapped.itemSchema as Array<Record<string, unknown>>;
        expect(itemSchema.map((f) => f.type)).toEqual([
            'text',
            'link',
            'textarea',
        ]);
    });

    test('creates default items without invalid empty strings for optional select/spacing subfields', () => {
        const schema = [
            { id: 'label', type: 'text', default: 'Link' },
            { id: 'url', type: 'link', default: '#' },
            {
                id: 'style',
                type: 'select',
                options: [
                    { label: 'Primary', value: 'primary' },
                    { label: 'Ghost', value: 'ghost' },
                ],
            },
            { id: 'spacing', type: 'spacing' },
            { id: 'note', type: 'textarea' },
            { id: 'featured', type: 'boolean' },
        ];
        expect(createDefaultListItem([
            { id: 'size', type: 'select', options: [{ label: 'Small', value: 'small' }] },
            { id: 'padding', type: 'spacing' },
        ])).toEqual({});

        const created = createDefaultListItem(schema);
        expect(created).toEqual({
            label: 'Link',
            url: '#',
            note: '',
            featured: false,
        });
        expect('style' in created).toBe(false);
        expect('spacing' in created).toBe(false);
        expect(
            resolveListItemTitle({ label: 'About', url: '#' }, 'label', schema, 0),
        ).toBe('About');
        expect(resolveListItemTitle({}, 'label', schema, 2)).toBe('Item 3');

        expect(
            isDynamicSourceRef({
                $source: 'menu:main-menu',
                label: 'Main Menu',
            }),
        ).toBe(true);
        expect(isDynamicSourceRef([{ label: 'Home', url: '#' }])).toBe(false);

        const cfg = normalizeDynamicSourceConfig({ allow: true, kind: 'menu' });
        const cats = buildDynamicSourceCategories(
            [
                { id: 'faqs', label: 'FAQs', kind: 'faq', items: [] },
            ],
            {
                menu: [{ id: 'main-menu', label: 'Main Menu' }],
            },
            cfg,
        );
        expect(cats.map((c) => c.id)).toEqual(['menu']);
        expect(cats[0]?.items[0]?.source).toBe('menu:main-menu');
    });
});

describe('HTTP bridge listLinks & listDynamicSources', () => {
    test('merges filters into overridden URLs without losing query parameters or fragments', async () => {
        const urls: string[] = [];
        const bridge = createHttpBridge({
            endpoints: {
                links: '/catalog?tenant=abc&category=old#links',
                dynamicSources: 'https://example.com/sources?tenant=abc',
            },
            fetchImpl: (async (input: RequestInfo | URL) => {
                urls.push(String(input));
                return Response.json([]);
            }) as typeof fetch,
        });

        await bridge.listLinks?.({ category: 'pages', query: 'about us' });
        await bridge.listDynamicSources?.({ category: 'menu', kind: 'menu' });

        expect(urls).toEqual([
            '/catalog?tenant=abc&category=pages&q=about+us#links',
            'https://example.com/sources?tenant=abc&category=menu&kind=menu',
        ]);
    });

    test('requests links and dynamic sources with query params and degrades gracefully on 404', async () => {
        const seenUrls: string[] = [];
        const fetchImpl = (async (input: RequestInfo | URL) => {
            const url = String(input);
            seenUrls.push(url);

            if (url.includes('/links?category=pages')) {
                return new Response(
                    JSON.stringify({
                        category: 'pages',
                        items: [
                            { id: '1', label: 'Contact', url: '/contact' },
                        ],
                    }),
                    { status: 200 },
                );
            }

            if (url.includes('/dynamic-sources?category=menu')) {
                return new Response(
                    JSON.stringify({
                        category: 'menu',
                        items: [
                            {
                                id: 'main',
                                source: 'menu:main',
                                label: 'Main Menu',
                                category: 'menu',
                            },
                        ],
                    }),
                    { status: 200 },
                );
            }

            return new Response('', { status: 404 });
        }) as unknown as typeof fetch;

        const bridge = createHttpBridge({
            baseUrl: '/studio',
            fetchImpl,
        });

        const linksRes = await bridge.listLinks?.({
            category: 'pages',
            query: 'con',
        });
        expect(linksRes).toEqual({
            items: [{ id: '1', label: 'Contact', url: '/contact' }],
        });

        const dsRes = await bridge.listDynamicSources?.({
            category: 'menu',
            kind: 'menu',
        });
        expect(dsRes).toEqual({
            items: [
                {
                    id: 'main',
                    source: 'menu:main',
                    label: 'Main Menu',
                    category: 'menu',
                },
            ],
        });

        const missing = await bridge.listLinks?.({ category: 'missing' });
        expect(missing).toBeNull();
        expect(seenUrls).toEqual([
            '/studio/links?category=pages&q=con',
            '/studio/dynamic-sources?category=menu&kind=menu',
            '/studio/links?category=missing',
        ]);
    });

    test('preserves existing query params on endpoint overrides and forwards page_id', async () => {
        const seenUrls: string[] = [];
        const fetchImpl = (async (input: RequestInfo | URL) => {
            seenUrls.push(String(input));

            return new Response(JSON.stringify({ items: [] }), { status: 200 });
        }) as unknown as typeof fetch;

        const bridge = createHttpBridge({
            endpoints: {
                links: '/catalog/links?tenant=abc',
                dynamicSources: '/catalog/sources?tenant=abc',
            },
            fetchImpl,
        });

        await bridge.listLinks?.({
            category: 'pages',
            query: 'home',
            pageId: 'page-b',
        });
        await bridge.listDynamicSources?.({
            category: 'menu',
            kind: 'menu',
        });

        expect(seenUrls).toEqual([
            '/catalog/links?tenant=abc&category=pages&q=home&page_id=page-b',
            '/catalog/sources?tenant=abc&category=menu&kind=menu',
        ]);
    });

    test('createRegionSync retains dirty state when onPersist resolves to false', async () => {
        let shouldFail = true;
        const regionSync = createRegionSync({
            onPersist: async () => !shouldFail,
        });

        const basePage = {
            regions: [{ id: 'header', name: 'Header', blocks: ['s1'] }],
            blocks: {
                s1: {
                    id: 's1',
                    type: 'section:header',
                    properties: { sticky: true },
                    children: [],
                },
            },
        } as unknown as Parameters<typeof regionSync.syncIfChanged>[0];

        const editedPage = {
            regions: [{ id: 'header', name: 'Header', blocks: ['s1'] }],
            blocks: {
                s1: {
                    id: 's1',
                    type: 'section:header',
                    properties: { sticky: false },
                    children: [],
                },
            },
        } as unknown as Parameters<typeof regionSync.syncIfChanged>[1];

        regionSync.syncIfChanged(basePage, editedPage);
        expect(regionSync.isDirty.value).toBe(true);

        // Refused save must keep pending edits dirty for retry
        expect(await regionSync.flush()).toBe(false);
        expect(regionSync.isDirty.value).toBe(true);

        // Subsequent successful save clears dirty flag
        shouldFail = false;
        expect(await regionSync.flush()).toBe(true);
        expect(regionSync.isDirty.value).toBe(false);
    });
});

describe('Fixed teleported popover positioning', () => {
    test('anchors below trigger when viewport has space and clamps horizontally', () => {
        const result = computeFixedPopoverPosition(
            { top: 120, bottom: 156, left: 980, right: 1004, width: 24 },
            { width: 1024, height: 800 },
            { width: 248, align: 'right', estimatedHeight: 290 },
        );

        expect(result.placement).toBe('bottom');
        expect(result.style.position).toBe('fixed');
        expect(result.style.top).toBe('160px');
        expect(result.style.left).toBe('756px');
        expect(result.style.width).toBe('248px');
        expect(result.style.zIndex).toBe(9999);
    });

    test('flips above trigger when near bottom of viewport and matches anchor width', () => {
        const result = computeFixedPopoverPosition(
            { top: 680, bottom: 716, left: 720, right: 980, width: 260 },
            { width: 1024, height: 800 },
            { matchAnchorWidth: true, align: 'left', estimatedHeight: 280 },
        );

        expect(result.placement).toBe('top');
        expect(result.style.bottom).toBe('124px');
        expect(result.style.left).toBe('720px');
        expect(result.style.width).toBe('260px');
    });
});
