<?php

namespace PagekitStudio\Contracts;

use Closure;
use PagekitStudio\Data\StoredPage;

/**
 * Host persistence port for Studio pages.
 *
 * Host applications implement ONLY storage and row locking here; optimistic
 * concurrency, `PatchEngine` application, and validation are owned by `PageService`.
 */
interface PageStore
{
    public function find(TenantContext $tenant, string $id): ?StoredPage;

    /**
     * List all editable pages for the tenant (used for the editor page switcher).
     *
     * @return list<StoredPage>
     */
    public function list(TenantContext $tenant): array;

    /**
     * Execute `$callback` inside a storage transaction holding a write lock
     * on the page row (e.g. `SELECT ... FOR UPDATE`).
     *
     * @template T
     *
     * @param  Closure(?StoredPage): T  $callback
     * @return T
     */
    public function transaction(TenantContext $tenant, string $id, Closure $callback): mixed;

    /**
     * Persist updated draft JSON content and increment the stored version.
     *
     * @param  array<string, mixed>  $content
     */
    public function saveDraft(TenantContext $tenant, string $id, array $content, int $expectedVersion): StoredPage;

    /**
     * Copy current draft content to published content and mark the page published.
     */
    public function publish(TenantContext $tenant, string $id): StoredPage;
}
