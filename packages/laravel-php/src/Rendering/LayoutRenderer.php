<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Data\RenderResult;
use PagekitStudio\Enums\RenderMode;

/**
 * Assembles the final HTML document from the layout template, rendered sections,
 * rendered regions, canonical `ThemeStyles` tokens CSS, and collected assets.
 */
final class LayoutRenderer
{
    public function __construct(
        private readonly ComponentAssetLoader $assetLoader,
        private readonly AssetContributorRegistry $assetContributors = new AssetContributorRegistry,
        private readonly string $tokensStyleId = 'studio-theme-tokens',
        private readonly string $defaultTitle = 'Site',
    ) {}

    /**
     * @param  array<string, string>  $renderedSections
     * @param  array<string, string>  $renderedRegions
     * @param  array<int, string>  $order
     * @param  array<int, string>  $warnings
     */
    public function render(
        RenderRun $run,
        string $tokensCss,
        array $renderedSections,
        array $renderedRegions,
        array $order,
        array $warnings,
    ): RenderResult {
        $this->assetLoader->collectGlobal($run->package, $run->request, $run->collector);
        $run->collector->addAssets($this->assetContributors->collectFor($run->request));

        $layoutName = is_string($run->request->page['layout'] ?? null) ? $run->request->page['layout'] : 'page';
        $layoutFile = "{$layoutName}.liquid";
        $layoutTemplate = $run->package->layouts[$layoutFile]
            ?? $run->package->layouts['page.liquid']
            ?? '{% content_for_sections %}';

        $contentForHeader = $run->collector->renderHeader(
            cspNonce: $run->request->cspNonce,
            tokensCss: $tokensCss,
            tokensStyleId: $this->tokensStyleId,
        );
        $contentForFooter = $run->collector->renderFooter($run->request->cspNonce);

        $layoutContext = $run->env->newRenderContext(
            staticData: array_merge($run->sharedDrops, [
                'content_for_header' => $contentForHeader,
                'content_for_footer' => $contentForFooter,
                'csp_nonce' => $run->request->cspNonce ?? '',
            ]),
        );

        foreach ($run->baseRegisters as $regKey => $regVal) {
            $layoutContext->setRegister($regKey, $regVal);
        }

        $layoutContext->setRegister('content_for_header', $contentForHeader);
        $layoutContext->setRegister('content_for_footer', $contentForFooter);

        $renderedSectionsHtml = implode("\n", array_intersect_key($renderedSections, array_flip($order)));

        if ($run->request->mode === RenderMode::Editor) {
            $renderedSectionsHtml = "<!--BEGIN region: main-->\n{$renderedSectionsHtml}\n<!--END region: main-->";
        }

        $layoutContext->setRegister('rendered_sections_html', $renderedSectionsHtml);
        $layoutContext->setRegister('render_region', static function (string $regionId) use ($renderedRegions, $run): string {
            if (array_key_exists($regionId, $renderedRegions)) {
                return $renderedRegions[$regionId];
            }

            return $run->request->mode === RenderMode::Editor
                ? "<!--BEGIN region: {$regionId}-->\n<!--END region: {$regionId}-->"
                : '';
        });

        $html = $run->templateCache
            ->parse($run->env, $run->package->digest, "layouts/{$layoutFile}", $layoutTemplate)
            ->render($layoutContext);

        $title = is_string($run->request->context['title'] ?? null) && $run->request->context['title'] !== ''
            ? $run->request->context['title']
            : $this->defaultTitle;

        return new RenderResult(
            html: $html,
            head: [
                'title' => $title,
                'meta' => [],
                'preload' => [],
            ],
            warnings: $warnings,
            sections: $renderedSections,
        );
    }
}
