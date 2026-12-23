import type { Block, BlockSchema } from '@pagekitjs/types';

/**
 * Compute a concise human-readable label for a block in the layers tree.
 * Checks image `alt` text first, then falls back to the first non-empty `text` property
 * (stripping any HTML markup).
 */
export function defaultBlockLabel(
    block: Block,
    schema: BlockSchema | undefined,
): string {
    if (block.type === 'image' && typeof block.properties?.alt === 'string') {
        const alt = block.properties.alt.trim();

        if (alt) {
            return alt;
        }
    }

    if (!schema || !Array.isArray(schema.properties)) {
        return '';
    }

    const textProp = schema.properties.find((p) => p.type === 'text');

    if (!textProp) {
        return '';
    }

    const raw = block.properties[textProp.id];

    if (typeof raw !== 'string' || !raw.trim()) {
        return '';
    }

    if (typeof DOMParser === 'undefined') {
        return raw.replace(/<[^>]*>/g, '').trim();
    }

    const doc = new DOMParser().parseFromString(raw, 'text/html');
    const text = doc.body.textContent?.trim() ?? '';

    return text === 'undefined' || text === 'null' ? raw.trim() : text;
}
