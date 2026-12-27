<?php

namespace PagekitStudio\Rendering;

use Keepsuit\Liquid\Environment;
use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Themes\Compiler\CompiledTheme;
use PagekitStudio\Themes\TokenNamespace;

/**
 * Per-render runtime state opened once by `ThemeRuntime::open()` and shared
 * across all stages of `RenderPipeline`.
 */
final readonly class RenderRun
{
    /**
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $sharedDrops
     * @param  array<string, mixed>  $baseRegisters
     */
    public function __construct(
        public RenderRequest $request,
        public ThemePackage $package,
        public ?CompiledTheme $compiled,
        public Environment $env,
        public array $settingsSchema,
        public TokenNamespace $tokens,
        public array $sharedDrops,
        public array $baseRegisters,
        public AssetCollector $collector,
        public TemplateCache $templateCache,
        public HydrationContext $hydrationContext,
    ) {}

    public function themeDrop(): ?ThemeDrop
    {
        $drop = $this->sharedDrops['theme'] ?? null;

        return $drop instanceof ThemeDrop ? $drop : null;
    }

    /**
     * @return array<string, string>
     */
    public function palette(): array
    {
        return $this->themeDrop()?->rawPalette() ?? [];
    }
}
