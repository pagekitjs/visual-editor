<?php

namespace PagekitStudio\Services;

use Illuminate\Http\JsonResponse;
use PagekitStudio\Data\RenderedSectionPayload;

class SectionEffectsResponseBuilder
{
    /**
     * Assemble the `{ html, css, js }` morphdom effects payload expected by
     * `@pagekitjs/visual-studio` (`createLiquidPreviewPlugin`), including
     * per-section and per-block CSS/JS collected during render.
     *
     * @param  iterable<int, RenderedSectionPayload>  $sections
     * @param  array{
     *     stylePrefix?: string,
     *     themeTokensStyleId?: string,
     * }  $options
     */
    public function build(
        iterable $sections,
        ?string $themeTokensCss = null,
        array $options = [],
    ): JsonResponse {
        $stylePrefix = $options['stylePrefix']
            ?? (string) config('pagekit-studio.style_prefix', 'studio-style-');
        $themeTokensStyleId = $options['themeTokensStyleId']
            ?? (string) config('pagekit-studio.theme_tokens_style_id', 'studio-theme-tokens');

        $html = [];
        $cssById = [];
        $js = [];

        foreach ($sections as $section) {
            $html[$section->sectionId] = $section->html;

            if ($section->styles !== []) {
                foreach ($section->styles as $assetId => $styleEntry) {
                    $trimmed = trim($styleEntry);

                    if ($trimmed === '') {
                        continue;
                    }

                    $safeId = $stylePrefix.(preg_replace('/[^a-zA-Z0-9_-]/', '-', $assetId) ?? $assetId);

                    if (str_starts_with($trimmed, '<link ') || str_starts_with($trimmed, '<style')) {
                        $cssById[$safeId] = $trimmed;
                    } else {
                        $safeCss = (string) preg_replace('/<\s*\/\s*style\b[^>]*>/i', '', $trimmed);
                        $cssById[$safeId] = "<style id=\"{$safeId}\">{$safeCss}</style>";
                    }
                }
            } elseif ($section->css !== '') {
                $safeType = preg_replace('/[^a-zA-Z0-9_-]/', '-', $section->type) ?? $section->type;
                $styleId = $stylePrefix.$safeType;
                $safeCss = (string) preg_replace('/<\s*\/\s*style\b[^>]*>/i', '', $section->css);
                $cssById[$styleId] = "<style id=\"{$styleId}\">{$safeCss}</style>";
            }

            foreach ($section->js as $script) {
                $trimmedJs = trim($script);

                if ($trimmedJs !== '') {
                    $js[] = $trimmedJs;
                }
            }
        }

        if ($themeTokensCss !== null && trim($themeTokensCss) !== '') {
            $safeTokens = (string) preg_replace('/<\s*\/\s*style\b[^>]*>/i', '', $themeTokensCss);
            $cssById[$themeTokensStyleId] = "<style id=\"{$themeTokensStyleId}\">{$safeTokens}</style>";
        }

        return response()->json([
            'html' => $html,
            'css' => array_values($cssById),
            'js' => array_values(array_unique($js)),
        ]);
    }
}
