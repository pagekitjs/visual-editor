<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;
use PagekitStudio\Data\StoredPage;

/**
 * Optional tenant-scoped host port supplying categorized internal links
 * (Pages, Blogs, Collections, Products, Policies, etc.) to the visual editor's
 * Link field popover and live category refresh endpoint (`GET {prefix}/links`).
 */
interface TenantLinkProvider
{
    /**
     * Return all link categories available for `$tenant` (optionally scoped to `$page` when editing a specific page).
     *
     * Categories may omit `items` (loaded lazily when the user clicks a category)
     * or include initial items for immediate rendering.
     *
     * @return list<LinkCategory>
     */
    public function categories(TenantContext $tenant, ?StoredPage $page = null): array;

    /**
     * Load or refresh link items for `$category` scoped to `$tenant` (and optional `$page`), optionally filtered by `$query`.
     *
     * @return list<LinkItem>
     */
    public function links(TenantContext $tenant, string $category, string $query = '', ?StoredPage $page = null): array;
}
