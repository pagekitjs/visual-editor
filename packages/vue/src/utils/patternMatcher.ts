const patternCache = new Map<string, RegExp>();

export interface VisibilityCondition {
    regions?: string[];
    templates?: string[];
}

export interface PageFilterContext {
    region?: string;
    template?: string;
}

/**
 * Match a string against a glob-style pattern (`*`, `prefix/*`, `* /suffix`, or inline wildcards).
 */
export function matchPattern(value: string, pattern: string): boolean {
    if (pattern === value || pattern === '*') {
        return true;
    }

    if (pattern.endsWith('/*')) {
        const prefix = pattern.slice(0, -2);

        return value.startsWith(`${prefix}/`) || value === prefix;
    }

    if (pattern.startsWith('*/')) {
        const suffix = pattern.slice(2);

        return value.endsWith(`/${suffix}`) || value === suffix;
    }

    let regex = patternCache.get(pattern);

    if (!regex) {
        try {
            const escaped = pattern
                .replace(/[.+?^${}()|[\]\\]/g, '\\$&')
                .replace(/\*/g, '.*');
            regex = new RegExp(`^${escaped}$`);
            patternCache.set(pattern, regex);
        } catch {
            return false;
        }
    }

    return regex.test(value);
}

export function matchAnyPattern(value: string, patterns: string[]): boolean {
    return patterns.some((pattern) => matchPattern(value, pattern));
}

/**
 * Evaluate region/template visibility conditions (`enabledOn` / `disabledOn`).
 */
export function matchesCondition(
    condition: VisibilityCondition,
    context: PageFilterContext,
): boolean {
    const hasRegionCondition = Boolean(condition.regions?.length);
    const hasTemplateCondition = Boolean(condition.templates?.length);

    if (!hasRegionCondition && !hasTemplateCondition) {
        return false;
    }

    let regionMatch = true;

    if (hasRegionCondition) {
        regionMatch = context.region
            ? matchAnyPattern(context.region, condition.regions!)
            : false;
    }

    let templateMatch = true;

    if (hasTemplateCondition) {
        templateMatch = context.template
            ? matchAnyPattern(context.template, condition.templates!)
            : false;
    }

    return regionMatch && templateMatch;
}
