<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\StoredPage;

/**
 * Optional host port supplying domain-specific context facts (e.g. workspace, product)
 * and editor entity pickers (e.g. menus, pages) to `PreviewService` and `EditorBootstrap`.
 */
interface RenderContextProvider
{
    /**
     * Additional context merged into `RenderRequest::$context` for Liquid drops.
     *
     * @return array<string, mixed>
     */
    public function context(TenantContext $tenant, StoredPage $page): array;

    /**
     * Editor entity picker options (e.g. `['menu' => [...], 'page' => [...]]`).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function pickers(TenantContext $tenant, StoredPage $page): array;
}
