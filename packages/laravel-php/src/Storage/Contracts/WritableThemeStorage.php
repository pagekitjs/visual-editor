<?php

namespace PagekitStudio\Laravel\Storage\Contracts;

use PagekitStudio\Laravel\Storage\Data\ThemeDescriptor;

interface WritableThemeStorage extends ThemeStorage
{
    /**
     * Persist a versioned theme package (metadata, section schemas, settings schema, templates).
     *
     * @param  array<string, array<string, mixed>>  $sectionSchemas  Keyed by section type
     * @param  array<int|string, mixed>  $settingsSchema
     * @param  array<string, string>  $templates  Relative path => file contents
     * @param  array<string, mixed>  $meta
     */
    public function putThemeVersion(
        string|int|null $tenantId,
        string $themeId,
        string $version,
        string $name,
        array $sectionSchemas,
        array $settingsSchema = [],
        array $templates = [],
        array $meta = [],
    ): ThemeDescriptor;

    /**
     * Persist a raw `relativePath => contents` theme file map (used for theme forks and uploads).
     *
     * @param  array<string, string>  $files
     */
    public function putRawFiles(
        string|int|null $tenantId,
        string $themeId,
        string $version,
        array $files,
    ): ThemeDescriptor;

    public function deleteThemeVersion(string|int|null $tenantId, string $themeId, string $version): bool;
}
