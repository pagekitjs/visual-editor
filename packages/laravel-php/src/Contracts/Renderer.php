<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Data\RenderedSection;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Data\RenderResult;

interface Renderer
{
    /**
     * Render a complete document (layout + sections + platform blocks) to HTML.
     */
    public function render(RenderRequest $request): RenderResult;

    /**
     * Render a single section by ID (used for fast editor incremental updates).
     */
    public function renderSection(RenderRequest $request, string $sectionId): RenderedSection;
}
