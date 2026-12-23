import { ref } from 'vue';

export interface BunnyFont {
    slug: string;
    name: string;
    weights: number[];
    styles: string[];
}

const fonts = ref<BunnyFont[]>([]);
const isFetching = ref(false);
const isFetched = ref(false);
const loadedSlugs = new Set<string>();

export function loadBunnyFontStylesheet(slug: string): void {
    if (typeof document === 'undefined' || loadedSlugs.has(slug)) {
        return;
    }

    const linkId = `pk-bunny-font-${slug}`;

    if (document.getElementById(linkId)) {
        loadedSlugs.add(slug);

        return;
    }

    const link = document.createElement('link');
    link.id = linkId;
    link.rel = 'stylesheet';
    link.href = `https://fonts.bunny.net/css?display=swap&family=${encodeURIComponent(slug)}`;
    document.head.appendChild(link);
    loadedSlugs.add(slug);
}

/**
 * GDPR-friendly Bunny Fonts catalog composable with shared caching.
 */
export function useBunnyFonts() {
    const fetchFonts = async (): Promise<BunnyFont[]> => {
        if (isFetched.value || isFetching.value) {
            return fonts.value;
        }

        isFetching.value = true;
        try {
            const response = await fetch('https://fonts.bunny.net/list');

            if (!response.ok) {
                return fonts.value;
            }

            const data = (await response.json()) as Record<
                string,
                {
                    familyName?: string;
                    weights?: number[];
                    styles?: string[];
                }
            >;

            const formatted: BunnyFont[] = [];

            for (const [slug, fontData] of Object.entries(data)) {
                formatted.push({
                    slug,
                    name: fontData.familyName || slug.replace(/-/g, ' '),
                    weights: fontData.weights || [400],
                    styles: fontData.styles || ['normal'],
                });
            }

            fonts.value = formatted;
            isFetched.value = true;
        } catch {
            // Gracefully fall back to curated defaults if offline
        } finally {
            isFetching.value = false;
        }

        return fonts.value;
    };

    const findFont = (slug: string): BunnyFont | undefined =>
        fonts.value.find(
            (f) =>
                f.slug === slug || f.name.toLowerCase() === slug.toLowerCase(),
        );

    return {
        fonts,
        isFetching,
        isFetched,
        fetchFonts,
        findFont,
        loadBunnyFontStylesheet,
    };
}
