<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\EnvironmentFactory;
use Keepsuit\Liquid\Extensions\Extension;
use Keepsuit\Liquid\FileSystems\ArrayFileSystem;
use Keepsuit\Liquid\Render\ResourceLimits;
use Keepsuit\Liquid\Security\TemplatePolicy;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\ColorDrop;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Liquid\Drops\MenuItemDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;
use PagekitStudio\Liquid\Drops\ThemeDrop;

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
     * Core engine Drop classes approved for template access under `TemplatePolicy`.
     * Host applications whitelist their own domain Drops via `DropProvider` / `DropRegistry`.
     *
     * @var list<class-string>
     */
    public const BASE_ALLOWED_CLASSES = [
        BlockDrop::class,
        ColorDrop::class,
        MenuDrop::class,
        MenuItemDrop::class,
        SectionDrop::class,
        ThemeDrop::class,
    ];

    /**
     * Build a sandboxed `0x15f/liquid` environment scoped to an authorized theme
     * package snapshot with `TemplatePolicy`, cumulative/time `ResourceLimits`,
     * and custom Pagekit Studio + host-registered Liquid extensions.
     *
     * @param  array<string, string>  $themeFiles
     * @param  list<class-string>  $extraAllowedClasses
     * @param  list<Extension>  $extraExtensions
     */
    public function make(
        array $themeFiles = [],
        ?ResourceLimits $resourceLimits = null,
        array $extraAllowedClasses = [],
        array $extraExtensions = [],
    ): Environment {
        $limits = $resourceLimits ?? $this->resolveDefaultResourceLimits();

        /** @var list<class-string> $allowedClasses */
        $allowedClasses = array_values(array_unique([
            ...self::BASE_ALLOWED_CLASSES,
            ...$extraAllowedClasses,
        ]));

        $policy = new TemplatePolicy(
            allowedClasses: $allowedClasses,
        );

        $factory = EnvironmentFactory::forUntrustedTemplates($policy)
            ->setFilesystem(new ArrayFileSystem($this->extractSnippetSnapshot($themeFiles)))
            ->setResourceLimits($limits)
            ->setStrictFilters(false)
            ->setRethrowErrors(true)
            ->addExtension(new ThemeLiquidExtension);

        foreach ($extraExtensions as $extension) {
            $factory->addExtension($extension);
        }

        return $factory->build();
    }

    /**
     * Resolve `ResourceLimits` from `config('pagekit-studio.liquid.limits')`,
     * falling back to the class `DEFAULT_*` constants when config is unavailable.
     */
    private function resolveDefaultResourceLimits(): ResourceLimits
    {
        $configured = (function_exists('app') && app()->bound('config') && is_array(config('pagekit-studio.liquid.limits')))
            ? config('pagekit-studio.liquid.limits')
            : [];

        $intLimit = static fn (string $key, int $default): int => isset($configured[$key]) && is_numeric($configured[$key])
            ? max(1, (int) $configured[$key])
            : $default;

        return new ResourceLimits(
            renderLengthLimit: $intLimit('render_length_limit', self::DEFAULT_RENDER_LENGTH_LIMIT),
            renderScoreLimit: $intLimit('render_score_limit', self::DEFAULT_RENDER_SCORE_LIMIT),
            assignScoreLimit: $intLimit('assign_score_limit', self::DEFAULT_ASSIGN_SCORE_LIMIT),
            cumulativeRenderScoreLimit: $intLimit('cumulative_render_score_limit', self::DEFAULT_CUMULATIVE_RENDER_SCORE_LIMIT),
            cumulativeAssignScoreLimit: $intLimit('cumulative_assign_score_limit', self::DEFAULT_CUMULATIVE_ASSIGN_SCORE_LIMIT),
            intermediateBytesLimit: $intLimit('intermediate_bytes_limit', self::DEFAULT_INTERMEDIATE_BYTES_LIMIT),
            collectionSizeLimit: $intLimit('collection_size_limit', self::DEFAULT_COLLECTION_SIZE_LIMIT),
            renderTimeLimitMilliseconds: $intLimit('render_time_limit_ms', self::DEFAULT_RENDER_TIME_LIMIT_MS),
        );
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
