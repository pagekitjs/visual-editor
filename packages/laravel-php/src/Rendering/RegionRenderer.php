<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Enums\RenderMode;

/**
 * Resolves and renders multi-section shared regions (`header`, `footer`, etc.).
 */
final class RegionRenderer
{
    public function __construct(
        private readonly ComponentRenderer $components,
    ) {}

    /**
     * Collect all theme-defined and tenant-overridden regions for a render request.
     *
     * Precedence per region ID:
     * 1. Explicit `$request->regions[$id]`
     * 2. Persisted `$request->settings['regions'][$id]`
     * 3. Theme default `regions/{$id}.json` (`$package->regions[$id]`)
     *
     * @return array<string, array<string, mixed>>
     */
    public function collectAll(ThemePackage $package, RenderRequest $request): array
    {
        $regions = $package->regions;

        if (is_array($request->settings['regions'] ?? null)) {
            foreach ($request->settings['regions'] as $regionId => $regionData) {
                if (is_string($regionId) && is_array($regionData)) {
                    $regions[$regionId] = $regionData;
                }
            }
        }

        foreach ($request->regions as $regionId => $regionData) {
            $regions[$regionId] = $regionData;
        }

        return $regions;
    }

    /**
     * Render all defined regions so their CSS/JS is collected into `$run->collector`
     * before layout assembly.
     *
     * @param  array<string, string>  $renderedSections
     * @param  array<int, string>  $warnings
     * @return array<string, string>
     */
    public function renderAll(RenderRun $run, array &$renderedSections, array &$warnings): array
    {
        $renderedRegions = [];

        foreach ($this->collectAll($run->package, $run->request) as $regionId => $regionData) {
            $regionHtmlParts = [];
            $regionSections = is_array($regionData['sections'] ?? null) ? $regionData['sections'] : [];
            $regionOrder = is_array($regionData['order'] ?? null)
                ? $regionData['order']
                : array_keys($regionSections);

            foreach ($regionOrder as $secId) {
                if (! is_string($secId) || ! isset($regionSections[$secId]) || ! is_array($regionSections[$secId])) {
                    continue;
                }

                $secData = $regionSections[$secId];

                if (($secData['disabled'] ?? false) === true) {
                    continue;
                }

                $rendered = $this->components->renderSection($run, $secId, $secData, $run->collector);
                $regionHtmlParts[] = $rendered->html;
                $renderedSections[$secId] = $rendered->html;
                array_push($warnings, ...$rendered->warnings);
            }

            $regionHtml = implode("\n", $regionHtmlParts);
            $renderedRegions[$regionId] = $run->request->mode === RenderMode::Editor
                ? "<!--BEGIN region: {$regionId}-->\n{$regionHtml}\n<!--END region: {$regionId}-->"
                : $regionHtml;
        }

        return $renderedRegions;
    }
}
