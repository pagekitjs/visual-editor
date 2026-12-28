import type { LinkIconName } from '../../../types';

/**
 * Built-in Shopify-inspired outline SVG icons for link categories, link items,
 * external URLs, and dynamic backend data sources.
 */
export const BUILTIN_LINK_ICONS: Record<LinkIconName | 'database', string> = {
    collection:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l6.828 6.828a2 2 0 0 0 2.828 0l5.172-5.172a2 2 0 0 0 0-2.828z"/><circle cx="7.5" cy="7.5" r="1" fill="currentColor"/><path d="m17 19.5 4.293-4.293a2 2 0 0 0 0-2.828L15 6"/></svg>',
    product:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r="1" fill="currentColor"/></svg>',
    tag:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r="1" fill="currentColor"/></svg>',
    page:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/></svg>',
    file:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 13H8"/><path d="M16 17H8"/><path d="M16 13h-2"/></svg>',
    blog:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/><path d="M7 15h3"/></svg>',
    blog_post:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/><path d="M7 15h3"/></svg>',
    policy:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h12a2 2 0 0 0 2-2v-2H10v2a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v3h4"/><path d="M19 17V5a2 2 0 0 0-2-2H4"/><path d="M15 8h-5"/><path d="M15 12h-5"/></svg>',
    menu:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
    home:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
    external:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>',
    link:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
    search:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
    folder:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>',
    database:
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M7 10.842C7.60158 11.0229 8.27434 11.1718 9 11.282" stroke-linecap="round"/><path d="M20 12C20 13.6569 16.4183 15 12 15C7.58172 15 4 13.6569 4 12"/><path d="M7 17.842C7.60158 18.0229 8.27434 18.1718 9 18.282" stroke-linecap="round"/><path d="M20 5V19C20 20.6569 16.4183 22 12 22C7.58172 22 4 20.6569 4 19V5"/></svg>',
};

const CATEGORY_ICON_MAP: Record<string, LinkIconName> = {
    collection: 'collection',
    collections: 'collection',
    category: 'collection',
    categories: 'collection',
    product: 'product',
    products: 'product',
    page: 'page',
    pages: 'page',
    blog: 'blog',
    blogs: 'blog',
    blog_post: 'blog_post',
    blog_posts: 'blog_post',
    article: 'blog_post',
    articles: 'blog_post',
    post: 'blog_post',
    posts: 'blog_post',
    policy: 'policy',
    policies: 'policy',
    legal: 'policy',
    menu: 'menu',
    menus: 'menu',
    navigation: 'menu',
    home: 'home',
    external: 'external',
    form: 'file',
    forms: 'file',
    space: 'folder',
    spaces: 'folder',
};

/**
 * Resolve a sensible default built-in icon name for a category or entity key.
 */
export function defaultIconForCategory(categoryId?: string): LinkIconName {
    if (!categoryId) {
        return 'link';
    }

    const key = categoryId.toLowerCase().trim().replace(/-/g, '_');

    return Object.prototype.hasOwnProperty.call(CATEGORY_ICON_MAP, key)
        ? CATEGORY_ICON_MAP[key]
        : 'link';
}

/**
 * Strictly sanitize optional host-supplied custom `<svg>` icon strings before rendering.
 * Rejects non-SVG roots, `<script>`, `<foreignObject>`, `<use>`, inline event handlers,
 * and `javascript:` / `data:` URIs.
 */
export function sanitizeSvgIcon(raw: string): string | null {
    const trimmed = raw.trim();

    if (!/^<svg\b/i.test(trimmed) || !/<\/svg>\s*$/i.test(trimmed)) {
        return null;
    }

    // Block dangerous elements and attributes
    if (
        /<\s*(script|foreignObject|iframe|object|embed|style|use|animate|set)\b/i.test(
            trimmed,
        )
    ) {
        return null;
    }

    if (/\bon[a-z]+\s*=/i.test(trimmed)) {
        return null;
    }

    if (/\b(javascript|vbscript|data)\s*:/i.test(trimmed)) {
        return null;
    }

    // Reject href/xlink:href attributes so entity-encoded or whitespace-split schemes cannot execute on click.
    if (/\b(?:xlink:)?href\s*=/i.test(trimmed)) {
        return null;
    }

    return trimmed;
}

/**
 * Resolve an icon specifier (built-in name or custom SVG string) into safe SVG markup.
 */
export function resolveLinkIconSvg(
    icon?: string | null,
    fallbackCategory?: string,
): string {
    if (typeof icon === 'string' && icon.trim() !== '') {
        const trimmed = icon.trim();

        if (Object.prototype.hasOwnProperty.call(BUILTIN_LINK_ICONS, trimmed)) {
            return BUILTIN_LINK_ICONS[
                trimmed as keyof typeof BUILTIN_LINK_ICONS
            ];
        }

        if (trimmed.startsWith('<')) {
            const safe = sanitizeSvgIcon(trimmed);

            if (safe) {
                return safe;
            }
        }
    }

    const fallback = defaultIconForCategory(fallbackCategory);

    return BUILTIN_LINK_ICONS[fallback];
}
