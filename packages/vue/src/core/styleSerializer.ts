const VALID_STYLE_ID = /^[a-zA-Z0-9_-]+$/;
const VALID_CSS_VAR_NAME = /^--[a-zA-Z0-9_-]+$/;

/**
 * Strip characters that could break out of a CSS declaration or `<style>` tag.
 */
export function sanitizeCssVarValue(raw: string): string {
    return raw.replace(/[<>;{}]/g, '').trim();
}

/**
 * Safely serialize CSS custom properties into a `:root { ... }` stylesheet body.
 * Returns `null` if no valid custom properties remain.
 */
export function serializeThemeTokenCss(
    cssVars: Record<string, string>,
): string | null {
    const lines: string[] = [];

    for (const [name, rawValue] of Object.entries(cssVars)) {
        if (!VALID_CSS_VAR_NAME.test(name)) {
            continue;
        }

        const safeValue = sanitizeCssVarValue(String(rawValue));

        if (!safeValue) {
            continue;
        }

        lines.push(`  ${name}: ${safeValue};`);
    }

    if (lines.length === 0) {
        return null;
    }

    return `:root {\n${lines.join('\n')}\n}`;
}

/**
 * Safely build a `<style id="...">` tag for theme tokens, rejecting invalid IDs
 * and stripping tag-breakout characters from values.
 */
export function serializeThemeTokenStyleTag(
    styleId: string,
    cssVars: Record<string, string>,
): string | null {
    if (!VALID_STYLE_ID.test(styleId)) {
        throw new Error(
            `Invalid styleId "${styleId}": must match ${VALID_STYLE_ID.source}`,
        );
    }

    const cssBody = serializeThemeTokenCss(cssVars);

    if (!cssBody) {
        return null;
    }

    return `<style id="${styleId}">${cssBody}</style>`;
}
