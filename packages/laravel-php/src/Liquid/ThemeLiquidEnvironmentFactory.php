<?php

namespace PagekitStudio\Laravel\Liquid;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\EnvironmentFactory;
use Keepsuit\Liquid\FileSystems\ArrayFileSystem;
use Keepsuit\Liquid\Render\ResourceLimits;
use Keepsuit\Liquid\Security\TemplatePolicy;
use PagekitStudio\Laravel\Enums\ThemeKind;
use PagekitStudio\Laravel\Liquid\Drops\BlockDrop;
use PagekitStudio\Laravel\Liquid\Drops\ColorDrop;
use PagekitStudio\Laravel\Liquid\Drops\DocumentDrop;
use PagekitStudio\Laravel\Liquid\Drops\MemberDrop;
use PagekitStudio\Laravel\Liquid\Drops\MenuDrop;
use PagekitStudio\Laravel\Liquid\Drops\MenuItemDrop;
use PagekitStudio\Laravel\Liquid\Drops\ProductDrop;
use PagekitStudio\Laravel\Liquid\Drops\SectionDrop;
use PagekitStudio\Laravel\Liquid\Drops\ThemeDrop;
use PagekitStudio\Laravel\Liquid\Drops\WorkspaceDrop;

class ThemeLiquidEnvironmentFactory
{
    public const DEFAULT_RENDER_LENGTH_LIMIT = 524_288; // 512 KB

    public const DEFAULT_RENDER_SCORE_LIMIT = 50_000;

    public const DEFAULT_ASSIGN_SCORE_LIMIT = 262_144;

    public const DEFAULT_CUMULATIVE_RENDER_SCORE_LIMIT = 250_000;

    public const DEFAULT_CUMULATIVE_ASSIGN_SCORE_LIMIT = 1_048_576;

    public const DEFAULT_INTERMEDIATE_BYTES_LIMIT = 2_097_152; // 2 MB

    public const DEFAULT_COLLECTION_SIZE_LIMIT = 1_000;

    public const DEFAULT_RENDER_TIME_LIMIT_MS = 5_000;

    /**
     * Narrow read-only Drop classes approved for template access under `TemplatePolicy`.
     *
     * @var list<class-string>
     */
    public const BASE_ALLOWED_CLASSES = [
        BlockDrop::class,
        ColorDrop::class,
        DocumentDrop::class,
        MemberDrop::class,
        MenuDrop::class,
        MenuItemDrop::class,
        ProductDrop::class,
        SectionDrop::class,
        ThemeDrop::class,
        WorkspaceDrop::class,
    ];

    /**
     * Build a sandboxed `0x15f/liquid` environment scoped to an authorized theme
     * package snapshot with `TemplatePolicy`, cumulative/time `ResourceLimits`,
     * and custom Pagekit Studio theme tags & filters.
     *
     * @param  array<string, string>  $themeFiles
     * @param  list<class-string>  $extraAllowedClasses
     */
    public function make(
        array $themeFiles = [],
        ?ResourceLimits $resourceLimits = null,
        ThemeKind $themeKind = ThemeKind::WorkspaceFork,
        array $extraAllowedClasses = [],
    ): Environment {
        $isFirstParty = $themeKind === ThemeKind::FirstParty;

        $limits = $resourceLimits ?? new ResourceLimits(
            renderLengthLimit: $isFirstParty ? 1_048_576 : self::DEFAULT_RENDER_LENGTH_LIMIT,
            renderScoreLimit: $isFirstParty ? 150_000 : self::DEFAULT_RENDER_SCORE_LIMIT,
            assignScoreLimit: $isFirstParty ? 524_288 : self::DEFAULT_ASSIGN_SCORE_LIMIT,
            cumulativeRenderScoreLimit: $isFirstParty ? 500_000 : self::DEFAULT_CUMULATIVE_RENDER_SCORE_LIMIT,
            cumulativeAssignScoreLimit: $isFirstParty ? 2_097_152 : self::DEFAULT_CUMULATIVE_ASSIGN_SCORE_LIMIT,
            intermediateBytesLimit: $isFirstParty ? 4_194_304 : self::DEFAULT_INTERMEDIATE_BYTES_LIMIT,
            collectionSizeLimit: self::DEFAULT_COLLECTION_SIZE_LIMIT,
            renderTimeLimitMilliseconds: $isFirstParty ? 10_000 : self::DEFAULT_RENDER_TIME_LIMIT_MS,
        );

        /** @var list<class-string> $allowedClasses */
        $allowedClasses = array_values(array_unique([
            ...self::BASE_ALLOWED_CLASSES,
            ...$extraAllowedClasses,
        ]));

        $policy = new TemplatePolicy(
            allowedClasses: $allowedClasses,
        );

        return EnvironmentFactory::forUntrustedTemplates($policy)
            ->setFilesystem(new ArrayFileSystem($this->extractSnippetSnapshot($themeFiles)))
            ->setResourceLimits($limits)
            ->setStrictFilters(false)
            ->setRethrowErrors(true)
            ->addExtension(new ThemeLiquidExtension)
            ->build();
    }

    /**
     * Map `snippets/{name}.liquid` entries from `$themeFiles` into a flat
     * snippet snapshot keyed by snippet name for `ArrayFileSystem`.
     *
     * @param  array<string, string>  $themeFiles
     * @return array<string, string>
     */
    private function extractSnippetSnapshot(array $themeFiles): array
    {
        $snippets = [];

        foreach ($themeFiles as $path => $contents) {
            $normalized = ltrim(str_replace('\\', '/', $path), '/');

            if (
                str_starts_with($normalized, 'snippets/')
                && str_ends_with($normalized, '.liquid')
                && ! str_contains($normalized, '..')
            ) {
                $name = substr($normalized, strlen('snippets/'), -strlen('.liquid'));

                if ($name !== '' && preg_match('/^[a-zA-Z0-9_\/-]+$/', $name) === 1) {
                    $snippets[$name] = $contents;
                }
            }
        }

        return $snippets;
    }
}
