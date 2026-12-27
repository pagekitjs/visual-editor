<?php

namespace PagekitStudio\Laravel\Storage\Drivers;

use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;
use PagekitStudio\Laravel\Storage\Data\ThemeDescriptor;

/**
 * Chains a primary `ThemeStorage` (e.g. Database) with a secondary `ThemeStorage`
 * (e.g. `FilesystemThemeStorage`) so hosts can run DB + disk fallback or migrate
 * cleanly between storage backends.
 */
final class CompositeThemeStorage implements ThemeStorage
{
    public function __construct(
        private readonly ThemeStorage $primary,
        private readonly ThemeStorage $secondary,
    ) {}

    public function getTheme(string|int|null $tenantId, string $themeId, ?string $version = null): ?ThemeDescriptor
    {
        return $this->primary->getTheme($tenantId, $themeId, $version)
            ?? $this->secondary->getTheme($tenantId, $themeId, $version);
    }

    public function listThemes(string|int|null $tenantId): array
    {
        $byId = [];

        foreach ($this->secondary->listThemes($tenantId) as $theme) {
            $byId[$theme->id] = $theme;
        }

        foreach ($this->primary->listThemes($tenantId) as $theme) {
            $byId[$theme->id] = $theme;
        }

        return array_values($byId);
    }

    public function listVersions(string|int|null $tenantId, string $themeId): array
    {
        $merged = array_values(array_unique(array_merge(
            $this->primary->listVersions($tenantId, $themeId),
            $this->secondary->listVersions($tenantId, $themeId),
        )));

        usort($merged, static fn (string $a, string $b): int => version_compare($b, $a));

        return $merged;
    }

    public function getSectionSchemas(string|int|null $tenantId, string $themeId, string $version): array
    {
        $primarySchemas = $this->primary->getSectionSchemas($tenantId, $themeId, $version);

        if ($primarySchemas !== []) {
            return $primarySchemas;
        }

        return $this->secondary->getSectionSchemas($tenantId, $themeId, $version);
    }

    public function getSettingsSchema(string|int|null $tenantId, string $themeId, string $version): array
    {
        $primarySchema = $this->primary->getSettingsSchema($tenantId, $themeId, $version);

        if ($primarySchema !== []) {
            return $primarySchema;
        }

        return $this->secondary->getSettingsSchema($tenantId, $themeId, $version);
    }

    public function getTemplate(string|int|null $tenantId, string $themeId, string $version, string $relativePath): ?string
    {
        return $this->primary->getTemplate($tenantId, $themeId, $version, $relativePath)
            ?? $this->secondary->getTemplate($tenantId, $themeId, $version, $relativePath);
    }

    public function listFiles(string|int|null $tenantId, string $themeId, string $version): array
    {
        $primaryFiles = $this->primary->listFiles($tenantId, $themeId, $version);

        if ($primaryFiles !== []) {
            return $primaryFiles;
        }

        return $this->secondary->listFiles($tenantId, $themeId, $version);
    }

    public function fingerprint(string|int|null $tenantId, string $themeId, string $version): string
    {
        return sha1(
            $this->primary->fingerprint($tenantId, $themeId, $version)
            .'|'
            .$this->secondary->fingerprint($tenantId, $themeId, $version),
        );
    }
}
