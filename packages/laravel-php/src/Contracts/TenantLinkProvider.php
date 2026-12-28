<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;

/**
 * Optional tenant-scoped host port supplying categorized internal links
 * (Pages, Blogs, Collections, Products, Policies, etc.) to the visual editor's
 * Link field popover and live category refresh endpoint (`GET {prefix}/links`).
 */
interface TenantLinkProvider
{
    /**
     * Return all link categories available for `$tenant`.
     *
     * Categories may omit `items` (loaded lazily when the user clicks a category)
     * or include initial items for immediate rendering.
     *
     * @return list<LinkCategory>
     */
    public function categories(TenantContext $tenant): array;

    /**
     * Load or refresh link items for `$category` scoped to `$tenant`, optionally filtered by `$query`.
     *
     * @return list<LinkItem>
     */
    public function links(TenantContext $tenant, string $category, string $query = ''): array;
}
