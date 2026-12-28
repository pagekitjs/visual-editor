import type { LinkCategory, LinkIconName, LinkItem } from '../../../types';

export type LinkPickerView = 'categories' | 'items';

export interface NormalizedLinkCategory extends LinkCategory {
    id: string;
    label: string;
    icon: LinkIconName | string;
    items: LinkItem[];
}

export interface ResolvedLinkDisplay {
    /** Friendly label (matched internal link label) or the raw URL string. */
    displayText: string;
    /** Icon identifier or sanitized SVG markup for the left input slot. */
    icon: LinkIconName | string;
    /** Matched internal link item when URL maps to a known category item. */
    matchedItem: LinkItem | null;
    /** Whether the current URL is an external http(s)://, mailto:, or tel: link. */
    isExternal: boolean;
}
