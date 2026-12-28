import type { LinkCategory, LinkItem, PickerRegistry } from '../../../types';
import { defaultIconForCategory } from './icons';
import type { NormalizedLinkCategory, ResolvedLinkDisplay } from './types';

const CATEGORY_LABELS: Record<string, string> = {
    collection: 'Collections',
    collections: 'Collections',
    product: 'Products',
    products: 'Products',
    page: 'Pages',
    pages: 'Pages',
    blog: 'Blogs',
    blogs: 'Blogs',
    blog_post: 'Blog posts',
    blog_posts: 'Blog posts',
    post: 'Blog posts',
    posts: 'Blog posts',
    policy: 'Policies',
    policies: 'Policies',
};

const EXCLUDED_PICKER_KINDS = new Set(['media', 'menu', 'menus']);

export function humanizeCategoryLabel(id: string): string {
    const key = id.toLowerCase().trim().replace(/-/g, '_');

    if (Object.prototype.hasOwnProperty.call(CATEGORY_LABELS, key)) {
        return CATEGORY_LABELS[key];
    }

    return id
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
}

/**
 * Determine whether a URL points to an external origin or scheme (`https://`, `http://`, `mailto:`, `tel:`).
 */
export function isExternalUrl(url: string): boolean {
    const trimmed = url.trim();

    return /^(https?:\/\/|mailto:|tel:)/i.test(trimmed);
}

/**
 * Determine whether a typed query looks like a direct link/URL the user wants to apply
 * (e.g., `https://...`, `http://...`, `/about`, `../about`, `#section`, `mailto:...`, `tel:...`, or `example.com`).
 */
export function isLikelyCustomUrl(input: string): boolean {
    const trimmed = input.trim();

    if (trimmed === '') {
        return false;
    }

    if (
        /^(https?:\/\/|mailto:|tel:|\.{1,2}\/|\/|#|\?)/i.test(trimmed)
    ) {
        return true;
    }

    // Bare domain like "example.com" or "facebook.com/page"
    return /^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#].*)?$/i.test(trimmed);
}

/**
 * Normalize a custom URL typed by the user (auto-prefixing `https://` for bare domains
 * while rejecting disallowed schemes such as `javascript:` or `data:`).
 */
export function normalizeCustomUrl(input: string): string | null {
    const trimmed = input.trim();

    if (trimmed === '') {
        return '';
    }

    if (/^(javascript|vbscript|data|file):/i.test(trimmed)) {
        return null;
    }

    if (trimmed.startsWith('//')) {
        return null;
    }

    if (/^(https?:\/\/|mailto:|tel:|\/|#|\?)/i.test(trimmed)) {
        return trimmed;
    }

    if (/^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#].*)?$/i.test(trimmed)) {
        return `https://${trimmed}`;
    }

    return trimmed;
}

/**
 * Build a unified list of `NormalizedLinkCategory` entries by merging explicit
 * `linkCategories` (from bootstrap/props) with any legacy `pickers` entries.
 */
export function buildLinkCategories(
    explicitCategories: LinkCategory[] | undefined,
    pickers: PickerRegistry | undefined,
    cachedItemsByCategory: Record<string, LinkItem[]> = {},
): NormalizedLinkCategory[] {
    const map = new Map<string, NormalizedLinkCategory>();

    const hasOwn = (key: string): boolean =>
        Object.prototype.hasOwnProperty.call(cachedItemsByCategory, key);

    for (const cat of explicitCategories ?? []) {
        if (!cat?.id) {
            continue;
        }

        const cached = hasOwn(cat.id) ? cachedItemsByCategory[cat.id] : undefined;
        const items = cached ?? cat.items ?? [];

        map.set(cat.id, {
            id: cat.id,
            label: cat.label || humanizeCategoryLabel(cat.id),
            icon: cat.icon || defaultIconForCategory(cat.id),
            items: items.map((item) => ({
                ...item,
                category: item.category ?? cat.id,
                icon: item.icon ?? cat.icon ?? defaultIconForCategory(cat.id),
            })),
        });
    }

    for (const [kind, rawItems] of Object.entries(pickers ?? {})) {
        const normalizedKind = kind.toLowerCase().trim();

        if (!normalizedKind || EXCLUDED_PICKER_KINDS.has(normalizedKind)) {
            continue;
        }

        const mappedItems: LinkItem[] = (rawItems ?? [])
            .filter((entry) => Boolean(entry.url ?? entry.value))
            .map((entry) => ({
                id: entry.id,
                label: entry.label || (entry.url ?? entry.value)!,
                url: (entry.url ?? entry.value)!,
                category: normalizedKind,
                icon: entry.icon ?? defaultIconForCategory(normalizedKind),
                meta: entry.meta,
            }));

        if (mappedItems.length === 0) {
            continue;
        }

        // Avoid duplicate singular/plural keys when explicit category already exists (e.g. 'pages' vs 'page')
        const pluralKey = normalizedKind.endsWith('s')
            ? normalizedKind
            : `${normalizedKind}s`;
        const targetId = map.has(normalizedKind)
            ? normalizedKind
            : map.has(pluralKey)
              ? pluralKey
              : normalizedKind;

        const existing = map.get(targetId);

        if (existing) {
            if (existing.items.length === 0 && !hasOwn(targetId)) {
                existing.items = mappedItems;
            }
        } else {
            map.set(targetId, {
                id: targetId,
                label: humanizeCategoryLabel(targetId),
                icon: defaultIconForCategory(targetId),
                items: hasOwn(targetId)
                    ? cachedItemsByCategory[targetId]!
                    : mappedItems,
            });
        }
    }

    return Array.from(map.values());
}

/**
 * Resolve how the current URL value should be displayed inside the closed/idle Link input
 * (friendly label + category icon when matched, external icon for external URLs, etc.).
 */
export function resolveLinkDisplay(
    url: string,
    categories: NormalizedLinkCategory[],
): ResolvedLinkDisplay {
    const trimmed = url.trim();

    if (trimmed === '') {
        return {
            displayText: '',
            icon: 'link',
            matchedItem: null,
            isExternal: false,
        };
    }

    const external = isExternalUrl(trimmed);

    for (const cat of categories) {
        const match = cat.items.find((item) => item.url === trimmed);

        if (match) {
            return {
                displayText: match.label,
                icon: match.icon ?? cat.icon ?? defaultIconForCategory(cat.id),
                matchedItem: match,
                isExternal: external,
            };
        }
    }

    return {
        displayText: trimmed,
        icon: external ? 'external' : 'link',
        matchedItem: null,
        isExternal: external,
    };
}
