<?php

namespace PagekitStudio\Laravel\Storage\Contracts;

use PagekitStudio\Laravel\Storage\Data\ThemeDescriptor;

/**
 * Tenant-aware, versioned theme & schema storage contract.
 *
 * Implementations can store themes on any Laravel filesystem disk (local, S3, R2),
 * in a SQL database, or compose both via `CompositeThemeStorage`.
 */
interface ThemeStorage
{
    public function getTheme(string|int|null $tenantId, string $themeId, ?string $version = null): ?ThemeDescriptor;

    /**
     * List all themes visible to `$tenantId` (tenant-specific + shared).
     *
     * @return array<int, ThemeDescriptor>
     */
    public function listThemes(string|int|null $tenantId): array;

    /**
     * List all available version strings for `$themeId` visible to `$tenantId`.
     *
     * @return array<int, string>
     */
    public function listVersions(string|int|null $tenantId, string $themeId): array;

    /**
     * Return all section schemas keyed by section type for a versioned theme.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getSectionSchemas(string|int|null $tenantId, string $themeId, string $version): array;

    /**
     * Return the theme's global settings schema array.
     *
     * @return array<int|string, mixed>
     */
    public function getSettingsSchema(string|int|null $tenantId, string $themeId, string $version): array;

    /**
     * Read a raw template/asset file (e.g. `sections/hero/web.liquid`, `layouts/page.liquid`).
     */
    public function getTemplate(string|int|null $tenantId, string $themeId, string $version, string $relativePath): ?string;

    /**
     * Return all files in a versioned theme package as a `relativePath => contents` map.
     *
     * @return array<string, string>
     */
    public function listFiles(string|int|null $tenantId, string $themeId, string $version): array;

    /**
     * Fast deterministic fingerprint for manifest caching.
     */
    public function fingerprint(string|int|null $tenantId, string $themeId, string $version): string;
}
