<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $tenant_id
 * @property string $theme_id
 * @property string $theme_version
 * @property array<string, mixed> $settings
 */
class StudioThemeSetting extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'theme_id',
        'theme_version',
        'settings',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }
}
