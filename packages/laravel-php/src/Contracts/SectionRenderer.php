<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Data\RenderedSectionPayload;

interface SectionRenderer
{
    /**
     * Render the full HTML page for the studio preview iframe.
     */
    public function renderPreviewPage(TenantContext $tenant, string $pageId, string $cspNonce): string;

    /**
     * Render a single section in editor/preview mode for incremental morphdom updates.
     *
     * @param  array<string, mixed>|null  $contentOverride
     * @param  array<string, mixed>|null  $settingsOverride
     */
    public function renderSection(
        TenantContext $tenant,
        string $pageId,
        string $sectionId,
        ?array $contentOverride = null,
        ?array $settingsOverride = null,
        string $mode = 'editor',
    ): ?RenderedSectionPayload;

    /**
     * Optionally compile live theme token CSS (`:root { ... }`) when settings overrides are supplied.
     *
     * @param  array<string, mixed>  $settingsOverride
     */
    public function renderThemeTokensCss(
        TenantContext $tenant,
        string $pageId,
        array $settingsOverride,
    ): ?string;
}
