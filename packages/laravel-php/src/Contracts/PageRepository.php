<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Blocks\BlockContext;

interface PageRepository
{
    /**
     * Resolve the `BlockContext` (theme ID, theme version, optional tenant, custom meta) for a page.
     */
    public function resolveBlockContext(TenantContext $tenant, string $pageId): BlockContext;

    /**
     * Return latest page state for remote reconciliation / 409 conflict rebase.
     *
     * @return array<string, mixed>
     */
    public function getState(TenantContext $tenant, string $pageId): array;

    /**
     * Apply patch operations with optimistic concurrency (`base_version`).
     *
     * @param  array<int, array<string, mixed>>  $ops
     * @return array{
     *     status: int,
     *     body: array<string, mixed>
     * }
     */
    public function applyOps(TenantContext $tenant, string $pageId, int $baseVersion, array $ops): array;

    /**
     * Publish the current page draft.
     *
     * @return array<string, mixed>
     */
    public function publish(TenantContext $tenant, string $pageId): array;
}
