<?php

namespace PagekitStudio\Themes;

use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeResolver;
use PagekitStudio\Data\ActiveTheme;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Support\StudioOptions;

/**
 * Default single-theme `ThemeResolver` backed by `StudioOptions` and `ThemeStorage`.
 *
 * Single-theme hosts do not need to write a custom `ThemeResolver`; multi-theme
 * hosts can bind their own implementation.
 */
final class StaticThemeResolver implements ThemeResolver
{
    public function __construct(
        private readonly ThemeStorage $storage,
        private readonly StudioOptions $options = new StudioOptions,
    ) {}

    public function resolve(TenantContext $tenant, ?string $pageId = null): ActiveTheme
    {
        $themeId = $this->options->defaultThemeId;
        $descriptor = $this->storage->getTheme($tenant->id(), $themeId);

        if ($descriptor !== null) {
            $tenantSegment = $descriptor->isShared || $tenant->id() === null
                ? 'shared'
                : (string) $tenant->id();

            $filesPath = $this->options->defaultThemePath !== null && is_dir($this->options->defaultThemePath)
                ? $this->options->defaultThemePath
                : ThemePackageLoader::STORAGE_SCHEME."{$tenantSegment}/{$descriptor->id}/{$descriptor->version}";

            return new ActiveTheme(
                themeId: $descriptor->id,
                version: $descriptor->version,
                filesPath: $filesPath,
                digest: $descriptor->digest,
            );
        }

        if ($this->options->defaultThemePath !== null && is_dir($this->options->defaultThemePath)) {
            $manifestPath = rtrim($this->options->defaultThemePath, '/\\').DIRECTORY_SEPARATOR.'theme.json';
            $manifest = is_file($manifestPath) ? json_decode((string) file_get_contents($manifestPath), true) : [];
            $version = is_array($manifest) && is_string($manifest['semver'] ?? null) ? $manifest['semver'] : '1.0.0';

            return new ActiveTheme(
                themeId: $themeId,
                version: $version,
                filesPath: $this->options->defaultThemePath,
            );
        }

        return new ActiveTheme(
            themeId: $themeId,
            version: '1.0.0',
            filesPath: ThemePackageLoader::STORAGE_SCHEME."shared/{$themeId}/1.0.0",
        );
    }
}
