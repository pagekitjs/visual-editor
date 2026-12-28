import type {
    DynamicSourceCategory,
    DynamicSourceItem,
    DynamicSourceRef,
    ListDynamicSourceConfig,
    PickerRegistry,
} from '../../../types';
import { defaultIconForCategory, humanizeCategoryLabel } from '../link';
import type {
    ListItemRecord,
    ListSubfieldDefinition,
    NormalizedDynamicSourceCategory,
    NormalizedDynamicSourceConfig,
} from './types';

/**
 * Determine whether a `list` setting value is currently bound to a dynamic backend source.
 */
export function isDynamicSourceRef(value: unknown): value is DynamicSourceRef {
    return (
        Boolean(value) &&
        typeof value === 'object' &&
        !Array.isArray(value) &&
        typeof (value as Record<string, unknown>).$source === 'string' &&
        ((value as Record<string, unknown>).$source as string).trim().length > 0
    );
}

/**
 * Normalize the `dynamic_source` / `dynamicSource` field configuration.
 */
export function normalizeDynamicSourceConfig(
    raw: unknown,
): NormalizedDynamicSourceConfig {
    if (raw === true) {
        return { allow: true };
    }

    if (raw === false || raw === undefined || raw === null) {
        return { allow: false };
    }

    if (typeof raw === 'object') {
        const cfg = raw as ListDynamicSourceConfig;

        return {
            allow: cfg.allow !== false,
            kind: typeof cfg.kind === 'string' && cfg.kind ? cfg.kind : undefined,
            categories: Array.isArray(cfg.categories)
                ? cfg.categories.filter(
                      (c): c is string => typeof c === 'string' && c.length > 0,
                  )
                : undefined,
        };
    }

    return { allow: false };
}

/**
 * Build a fresh default item object from a list's `itemSchema`.
 */
export function createDefaultListItem(
    itemSchema: ListSubfieldDefinition[],
): ListItemRecord {
    const item: ListItemRecord = {};

    for (const sub of itemSchema) {
        const id = typeof sub.id === 'string' ? sub.id : '';

        if (!id) {
            continue;
        }

        if (sub.default !== undefined) {
            item[id] = JSON.parse(JSON.stringify(sub.default));
        } else if (sub.type === 'boolean') {
            item[id] = false;
        } else if (sub.type === 'number' || sub.type === 'range') {
            item[id] = typeof sub.min === 'number' ? sub.min : 0;
        } else if (sub.type === 'link') {
            item[id] = '#';
        } else if (sub.type === 'text' || sub.type === 'textarea') {
            item[id] = '';
        }
        // Omit other optional subfields (e.g. `select`, `spacing`, `align`, `media`)
        // without defaults so we never emit enum- or type-invalid empty strings.
    }

    return item;
}

/**
 * Resolve a concise display label for a list item card header.
 */
export function resolveListItemTitle(
    item: ListItemRecord,
    itemLabel: string | undefined,
    itemSchema: ListSubfieldDefinition[],
    index: number,
): string {
    if (itemLabel && typeof item[itemLabel] === 'string') {
        const candidate = (item[itemLabel] as string).trim();

        if (candidate.length > 0) {
            return candidate;
        }
    }

    for (const sub of itemSchema) {
        const id = typeof sub.id === 'string' ? sub.id : '';

        if (id && typeof item[id] === 'string' && (item[id] as string).trim()) {
            return (item[id] as string).trim();
        }
    }

    return `Item ${index + 1}`;
}

/**
 * Merge explicit dynamic source categories with any `pickers.menu` fallback and session cache,
 * filtering by the field's `kind` and `categories` constraints.
 */
export function buildDynamicSourceCategories(
    explicitCategories: DynamicSourceCategory[] | undefined,
    pickers: PickerRegistry | undefined,
    config: NormalizedDynamicSourceConfig,
    cachedItemsByCategory: Record<string, DynamicSourceItem[]> = {},
): NormalizedDynamicSourceCategory[] {
    const map = new Map<string, NormalizedDynamicSourceCategory>();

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
            kind: cat.kind,
            icon: cat.icon || defaultIconForCategory(cat.id),
            items,
        });
    }

    // Fallback: expose `pickers.menu` under the `menu` category if not already populated
    const menuPickers = pickers?.menu ?? [];

    if (menuPickers.length > 0) {
        const existing = map.get('menu');
        const mappedMenus: DynamicSourceItem[] = menuPickers.map((entry) => ({
            id: entry.id,
            source: `menu:${entry.id}`,
            label: entry.label || entry.id,
            category: 'menu',
            kind: 'menu',
            icon: entry.icon ?? 'menu',
            meta: entry.meta,
        }));

        if (existing) {
            if (existing.items.length === 0 && !hasOwn('menu')) {
                existing.items = mappedMenus;
            }
        } else {
            map.set('menu', {
                id: 'menu',
                label: 'Menus',
                kind: 'menu',
                icon: 'menu',
                items: hasOwn('menu') ? cachedItemsByCategory.menu! : mappedMenus,
            });
        }
    }

    return Array.from(map.values()).filter((cat) => {
        if (config.kind && cat.kind && cat.kind !== config.kind) {
            return false;
        }

        if (
            config.categories &&
            config.categories.length > 0 &&
            !config.categories.includes(cat.id)
        ) {
            return false;
        }

        return true;
    });
}
