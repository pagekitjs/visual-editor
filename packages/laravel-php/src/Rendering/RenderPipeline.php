<?php

namespace PagekitStudio\Rendering;

use Keepsuit\Liquid\Render\ResourceLimits;
use PagekitStudio\Data\RenderedSection;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\RenderResult;
use RuntimeException;

/**
 * Orchestrates the pure-PHP rendering pipeline stages:
 * `ThemeRuntime` -> `ComponentRenderer` -> `RegionRenderer` -> `LayoutRenderer`.
 */
final class RenderPipeline
{
    public function __construct(
        private readonly ThemeRuntime $runtime,
        private readonly ComponentRenderer $components,
        private readonly RegionRenderer $regions,
        private readonly LayoutRenderer $layout,
    ) {}

    public function render(RenderRequest $request, ?ResourceLimits $resourceLimits = null): RenderResult
    {
        $run = $this->runtime->open($request, $resourceLimits);
        $tokensCss = $this->runtime->compileThemeStyles($run);

        $warnings = [];
        $renderedSections = [];
        $sectionsMap = is_array($request->page['sections'] ?? null) ? $request->page['sections'] : [];
        $order = is_array($request->page['order'] ?? null) ? $request->page['order'] : [];

        foreach ($order as $sectionId) {
            if (! is_string($sectionId) || ! isset($sectionsMap[$sectionId]) || ! is_array($sectionsMap[$sectionId])) {
                continue;
            }

            $sectionData = $sectionsMap[$sectionId];

            if (($sectionData['disabled'] ?? false) === true) {
                continue;
            }

            $rendered = $this->components->renderSection($run, $sectionId, $sectionData, $run->collector);
            $renderedSections[$sectionId] = $rendered->html;
            array_push($warnings, ...$rendered->warnings);
        }

        $renderedRegions = $this->regions->renderAll($run, $renderedSections, $warnings);

        return $this->layout->render($run, $tokensCss, $renderedSections, $renderedRegions, $order, $warnings);
    }

    public function renderSection(
        RenderRequest $request,
        string $sectionId,
        ?ResourceLimits $resourceLimits = null,
    ): RenderedSection {
        $run = $this->runtime->open($request, $resourceLimits);
        $sectionsMap = is_array($request->page['sections'] ?? null) ? $request->page['sections'] : [];
        $sectionData = null;

        if (isset($sectionsMap[$sectionId]) && is_array($sectionsMap[$sectionId])) {
            $sectionData = $sectionsMap[$sectionId];
        } else {
            foreach ($this->regions->collectAll($run->package, $request) as $regionData) {
                if (is_array($regionData['sections'][$sectionId] ?? null)) {
                    $sectionData = $regionData['sections'][$sectionId];
                    break;
                }
            }
        }

        if ($sectionData === null) {
            throw new RuntimeException("Section '{$sectionId}' not found in page or regions.");
        }

        return $this->components->renderSection($run, $sectionId, $sectionData);
    }

    public function compileThemeStyles(RenderRequest $request, ?ResourceLimits $resourceLimits = null): string
    {
        $run = $this->runtime->open($request, $resourceLimits);

        return $this->runtime->compileThemeStyles($run);
    }
}
