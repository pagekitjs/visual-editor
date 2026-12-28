<?php

namespace PagekitStudio\Support;

use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Data\StoredPage;

/**
 * Default no-op `RenderContextProvider` used when a host needs no extra Liquid context or pickers.
 */
final class NullRenderContextProvider implements RenderContextProvider
{
    public function context(TenantContext $tenant, StoredPage $page): array
    {
        return [];
    }

    public function pickers(TenantContext $tenant, StoredPage $page): array
    {
        return [];
    }
}
