<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\DynamicSourceCategory;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Rendering\HydrationContext;

/**
 * Optional host port for registering dynamic backend data sources bindable to `list`
 * property fields (triggered via the database icon in the editor).
 */
interface DynamicSourceProvider
{
    /**
     * Category metadata displayed in the dynamic source popover (e.g., `menu` -> `Menus`).
     */
    public function category(): DynamicSourceCategory;

    /**
     * Return selectable dynamic source entries scoped to `$tenant`, optionally filtered by `$query`.
     *
     * @return list<DynamicSourceItem>
     */
    public function list(TenantContext $tenant, string $query = ''): array;

    /**
     * Resolve a bound source identifier (`<id>` portion of `<category>:<id>`) into normalized
     * list items for Liquid rendering.
     *
     * @return list<array<string, mixed>>
     */
    public function resolve(string $id, HydrationContext $context): array;
}
