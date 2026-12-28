<?php

namespace PagekitStudio\Contracts;

use PagekitStudio\Data\ActiveTheme;

/**
 * Resolves which theme & version is active for a tenant and optional page.
 *
 * A default single-theme implementation (`StaticThemeResolver`) is bound
 * automatically so single-theme hosts do not need to implement this interface.
 */
interface ThemeResolver
{
    public function resolve(TenantContext $tenant, ?string $pageId = null): ActiveTheme;
}
