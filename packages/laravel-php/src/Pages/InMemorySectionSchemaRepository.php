<?php

namespace PagekitStudio\Laravel\Pages;

use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;

class InMemorySectionSchemaRepository implements SectionSchemaRepository
{
    /**
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $themes = [];

    /**
     * Register section schemas for a theme version (or '__default' when null).
     *
     * @param  array<string, array<string, mixed>>  $sectionSchemas
     */
    public function register(?string $themeVersion, array $sectionSchemas): void
    {
        $this->themes[$themeVersion ?? '__default'] = $sectionSchemas;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function forThemeVersion(?string $themeVersion): array
    {
        return $this->themes[$themeVersion ?? '__default'] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSection(?string $themeVersion, string $sectionType): ?array
    {
        return $this->forThemeVersion($themeVersion)[$sectionType] ?? null;
    }
}
