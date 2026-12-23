<?php

namespace PagekitStudio\Laravel\Services;

use Illuminate\Http\JsonResponse;
use PagekitStudio\Laravel\Data\RenderedSectionPayload;

class SectionEffectsResponseBuilder
{
    /**
     * Assemble the `{ html, css, js }` morphdom effects payload expected by
     * `@pagekit-studio/vue` (`createLiquidPreviewPlugin`).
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

            if ($section->css !== '') {
                $safeType = preg_replace('/[^a-zA-Z0-9_-]/', '-', $section->type) ?? $section->type;
                $styleId = $stylePrefix.$safeType;
                $cssById[$styleId] = "<style id=\"{$styleId}\">{$section->css}</style>";
            }

            foreach ($section->js as $script) {
                $js[] = $script;
            }
        }

        if ($themeTokensCss !== null && $themeTokensCss !== '') {
            $cssById[$themeTokensStyleId] = "<style id=\"{$themeTokensStyleId}\">{$themeTokensCss}</style>";
        }

        return response()->json([
            'html' => $html,
            'css' => array_values($cssById),
            'js' => array_values(array_unique($js)),
        ]);
    }
}
