<?php

namespace PagekitStudio\Laravel\Contracts;

use PagekitStudio\Laravel\Blocks\BlockContext;

interface DocumentRepository
{
    /**
     * Resolve the `BlockContext` (theme ID, theme version, channel, kind) for a document.
     */
    public function resolveBlockContext(TenantContext $tenant, string $documentId): BlockContext;

    /**
     * Return latest document state for remote reconciliation / 409 conflict rebase.
     *
     * @return array<string, mixed>
     */
    public function getState(TenantContext $tenant, string $documentId): array;

    /**
     * Apply patch operations with optimistic concurrency (`base_version`).
     *
     * @param  array<int, array<string, mixed>>  $ops
     * @return array{
     *     status: int,
     *     body: array<string, mixed>
     * }
     */
    public function applyOps(TenantContext $tenant, string $documentId, int $baseVersion, array $ops): array;

    /**
     * Publish the current document draft.
     *
     * @return array<string, mixed>
     */
    public function publish(TenantContext $tenant, string $documentId): array;
}
