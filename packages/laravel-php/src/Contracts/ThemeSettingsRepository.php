<?php

namespace PagekitStudio\Laravel\Contracts;

interface ThemeSettingsRepository
{
    /**
     * Persist updated global theme settings (and optional chrome section payloads).
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function updateSettings(TenantContext $tenant, array $settings): array;
}
