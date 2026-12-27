<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\RenderedSection;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\RenderResult;

interface Renderer
{
    /**
     * Render a complete page (layout + sections + platform blocks) to HTML.
     */
    public function render(RenderRequest $request): RenderResult;

    /**
     * Render a single section by ID (used for fast editor incremental updates).
     */
    public function renderSection(RenderRequest $request, string $sectionId): RenderedSection;
}
