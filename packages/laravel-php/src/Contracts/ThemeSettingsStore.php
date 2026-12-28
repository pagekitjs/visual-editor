<?php

namespace PagekitStudio\Contracts;

/**
 * Host persistence port for tenant-scoped global theme settings (palette, logo, typography, regions).
 */
interface ThemeSettingsStore
{
    /**
     * @return array<string, mixed>
     */
    public function get(TenantContext $tenant): array;

    /**
     * Merge and persist updated theme settings, returning the resulting settings map.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function put(TenantContext $tenant, array $settings): array;
}
