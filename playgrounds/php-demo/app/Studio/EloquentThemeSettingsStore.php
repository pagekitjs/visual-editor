<?php

namespace App\Studio;

use App\Models\StudioThemeSetting;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeSettingsStore;

/**
 * Thin Eloquent persistence port for global theme settings and region overrides.
 */
final class EloquentThemeSettingsStore implements ThemeSettingsStore
{
    public function get(TenantContext $tenant): array
    {
        $record = StudioThemeSetting::query()->where('tenant_id', (string) $tenant->id())->first();

        return $record->settings ?? [];
    }

    public function put(TenantContext $tenant, array $settings): array
    {
        $record = StudioThemeSetting::query()->firstOrCreate(
            ['tenant_id' => (string) $tenant->id()],
            [
                'theme_id' => 'default',
                'theme_version' => '3.0.0',
                'settings' => [],
            ],
        );

        $record->settings = array_merge($record->settings, $settings);
        $record->save();

        return $record->settings;
    }
}
