const DEFAULT_SECTION_ICON =
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 14h6"/></svg>';
const DEFAULT_BLOCK_ICON =
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="16" height="16" rx="2"/></svg>';

/**
 * Return the schema-declared icon for a section or block, falling back to a
 * minimal neutral SVG only when the theme schema omits `icon`.
 */
export function resolveBlockIcon(
    explicitIcon: string | null | undefined,
    isSection: boolean,
): string {
    if (explicitIcon && explicitIcon.trim().length > 0) {
        return explicitIcon;
    }

    return isSection ? DEFAULT_SECTION_ICON : DEFAULT_BLOCK_ICON;
}
