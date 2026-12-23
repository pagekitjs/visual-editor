<?php

namespace PagekitStudio\Laravel\Documents;

use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;

class InMemorySectionSchemaRepository implements SectionSchemaRepository
{
    /**
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $themes = [];

    /**
     * Register section schemas for a theme version ID (or 'default' when null).
     *
     * @param  array<string, array<string, mixed>>  $sectionSchemas
     */
    public function register(?string $themeVersionId, array $sectionSchemas): void
    {
        $this->themes[$themeVersionId ?? '__default'] = $sectionSchemas;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function forThemeVersion(?string $themeVersionId): array
    {
        return $this->themes[$themeVersionId ?? '__default'] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSection(?string $themeVersionId, string $sectionType): ?array
    {
        return $this->forThemeVersion($themeVersionId)[$sectionType] ?? null;
    }
}
