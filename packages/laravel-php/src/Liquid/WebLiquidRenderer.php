<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Render\ResourceLimits;
use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\Renderer;
use PagekitStudio\Data\RenderedSection;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\RenderResult;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Rendering\BlockTreeBuilder;
use PagekitStudio\Rendering\ComponentAssetLoader;
use PagekitStudio\Rendering\ComponentRenderer;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\FontCatalog;
use PagekitStudio\Rendering\LayoutRenderer;
use PagekitStudio\Rendering\RegionRenderer;
use PagekitStudio\Rendering\RenderPipeline;
use PagekitStudio\Rendering\SettingsHydrator;
use PagekitStudio\Rendering\TemplateCache;
use PagekitStudio\Rendering\ThemeRuntime;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

/**
 * Thin public façade over the pure-PHP `RenderPipeline`.
 *
 * Each rendering concern lives in its own single-responsibility class under
 * `PagekitStudio\Rendering\*` and can be tested or replaced independently.
 */
class WebLiquidRenderer implements Renderer
{
    private readonly RenderPipeline $pipeline;

    public function __construct(
        ThemePackageLoader $packageLoader,
        ThemeTokenResolver $tokenResolver,
        ThemeTokenCssGenerator $cssGenerator,
        ThemeLiquidEnvironmentFactory $liquidFactory,
        RichTextSanitizer $richTextSanitizer,
        ThemeStorage $themeStorage,
        ?ThemeCompiler $themeCompiler = null,
        ?MenuResolver $menuResolver = null,
        DropRegistry $dropRegistry = new DropRegistry,
        DynamicSourceResolver $dynamicSources = new DynamicSourceResolver,
        AssetContributorRegistry $assetContributors = new AssetContributorRegistry,
        HostBlockRegistry $hostBlocks = new HostBlockRegistry,
        LiquidExtensionRegistry $liquidExtensions = new LiquidExtensionRegistry,
        SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
        FontCatalog $fontCatalog = new FontCatalog,
        ?ThemeStyles $themeStyles = null,
        ?RenderPipeline $pipeline = null,
        string $tokensStyleId = 'studio-theme-tokens',
        string $defaultTitle = 'Site',
        DynamicSourceRegistry $dynamicSourceRegistry = new DynamicSourceRegistry,
    ) {
        if ($pipeline !== null) {
            $this->pipeline = $pipeline;

            return;
        }

        $hydrator = new SettingsHydrator($settingTypes, $dynamicSources);
        $assetLoader = new ComponentAssetLoader;
        $components = new ComponentRenderer($hydrator, new BlockTreeBuilder($hydrator), $assetLoader, $hostBlocks);

        $this->pipeline = new RenderPipeline(
            runtime: new ThemeRuntime(
                packageLoader: $packageLoader,
                tokenResolver: $tokenResolver,
                themeStyles: $themeStyles ?? new ThemeStyles($cssGenerator),
                liquidFactory: $liquidFactory,
                richTextSanitizer: $richTextSanitizer,
                themeStorage: $themeStorage,
                themeCompiler: $themeCompiler,
                menuResolver: $menuResolver,
                dropRegistry: $dropRegistry,
                liquidExtensions: $liquidExtensions,
                fontCatalog: $fontCatalog,
                templateCache: new TemplateCache,
                dynamicSourceRegistry: $dynamicSourceRegistry,
                settingsHydrator: $hydrator,
            ),
            components: $components,
            regions: new RegionRenderer($components),
            layout: new LayoutRenderer($assetLoader, $assetContributors, $tokensStyleId, $defaultTitle),
        );
    }

    public function render(RenderRequest $request, ?ResourceLimits $resourceLimits = null): RenderResult
    {
        return $this->pipeline->render($request, $resourceLimits);
    }

    public function renderSection(RenderRequest $request, string $sectionId, ?ResourceLimits $resourceLimits = null): RenderedSection
    {
        return $this->pipeline->renderSection($request, $sectionId, $resourceLimits);
    }

    public function compileThemeStyles(RenderRequest $request, ?ResourceLimits $resourceLimits = null): string
    {
        return $this->pipeline->compileThemeStyles($request, $resourceLimits);
    }
}
