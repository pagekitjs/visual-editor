<?php

namespace App\Studio;

use App\Models\StudioThemeSetting;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Contracts\ThemeSettingsRepository;

/**
 * Persists global theme tokens and chrome section overrides (`header_section`, `footer_section`).
 */
final class DemoThemeSettingsRepository implements ThemeSettingsRepository
{
    public function updateSettings(TenantContext $tenant, array $settings): array
    {
        $record = StudioThemeSetting::query()->firstOrCreate(
            ['tenant_id' => (string) $tenant->id()],
            [
                'theme_id' => 'default',
                'theme_version' => '2.0.0',
                'settings' => [],
            ],
        );

        $merged = array_merge($record->settings, $settings);
        $record->settings = $merged;
        $record->save();

        return [
            'theme_id' => $record->theme_id,
            'theme_version' => $record->theme_version,
            'settings' => $record->settings,
        ];
    }
}
