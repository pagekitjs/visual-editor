<?php

namespace PagekitStudio\Laravel\Contracts;

interface SectionSchemaRepository
{
    /**
     * Return all section schemas keyed by section type for a given theme version.
     *
     * @return array<string, array<string, mixed>>
     */
    public function forThemeVersion(?string $themeVersionId): array;

    /**
     * Return a single section schema definition by type, or null if not found.
     *
     * @return array<string, mixed>|null
     */
    public function findSection(?string $themeVersionId, string $sectionType): ?array;
}
