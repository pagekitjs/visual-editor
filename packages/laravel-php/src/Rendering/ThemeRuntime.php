<?php

namespace PagekitStudio\Rendering;

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Render\ResourceLimits;
use PagekitStudio\Assets\AssetCollector;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Liquid\LiquidExtensionRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Themes\Compiler\CompiledTheme;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenResolver;

/**
 * Opens a `RenderRun` for a request, caching loaded packages, compiled themes,
 * sandboxed Liquid environments, and parsed templates by digest.
 */
final class ThemeRuntime
{
    /** @var array<string, ThemePackage> */
    private array $packageCache = [];

    /** @var array<string, CompiledTheme|null> */
    private array $compiledCache = [];

    /** @var array<string, Environment> */
    private array $envCache = [];

    public function __construct(
        private readonly ThemePackageLoader $packageLoader,
        private readonly ThemeTokenResolver $tokenResolver,
        private readonly ThemeStyles $themeStyles,
        private readonly ThemeLiquidEnvironmentFactory $liquidFactory,
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly ThemeStorage $themeStorage,
        private readonly ?ThemeCompiler $themeCompiler = null,
        private readonly ?MenuResolver $menuResolver = null,
        private readonly DropRegistry $dropRegistry = new DropRegistry,
        private readonly LiquidExtensionRegistry $liquidExtensions = new LiquidExtensionRegistry,
        private readonly FontCatalog $fontCatalog = new FontCatalog,
        private readonly TemplateCache $templateCache = new TemplateCache,
        private readonly DynamicSourceRegistry $dynamicSourceRegistry = new DynamicSourceRegistry,
        private readonly SettingsHydrator $settingsHydrator = new SettingsHydrator,
    ) {}

    public function open(RenderRequest $request, ?ResourceLimits $resourceLimits = null): RenderRun
    {
        $package = $this->loadPackage($request);
        $compiled = $this->compilePackage($package);
        $env = $this->resolveEnvironment($package, $resourceLimits);

        $settingsSchema = $request->themeSettingsSchema !== []
            ? $request->themeSettingsSchema
            : $package->settingsSchema;
        $tokenNamespace = $package->tokens();
        $tokens = $this->tokenResolver->resolve($settingsSchema, $request->settings, $tokenNamespace);

        $initialThemeDrop = new ThemeDrop(
            id: $request->themeId,
            version: $request->themeVersion,
            digest: $request->themeDigest,
            settings: $tokens['values'],
            settingsSchema: $settingsSchema,
            tokens: $tokenNamespace,
        );

        $requestPath = is_string($request->context['request_path'] ?? null)
            ? $request->context['request_path']
            : '/';

        $hydrationContext = new HydrationContext(
            palette: $initialThemeDrop->rawPalette(),
            tokens: $tokenNamespace,
            requestPath: $requestPath,
            request: $request,
            richTextSanitizer: $this->richTextSanitizer,
            menuResolver: $this->menuResolver,
            dynamicSources: $this->dynamicSourceRegistry,
        );

        $hydratedThemeSettings = $this->settingsHydrator->hydrateThemeSettings(
            $tokens['values'],
            $settingsSchema,
            $hydrationContext,
        );
        $themeDrop = $hydratedThemeSettings !== $tokens['values']
            ? new ThemeDrop(
                id: $request->themeId,
                version: $request->themeVersion,
                digest: $request->themeDigest,
                settings: $hydratedThemeSettings,
                settingsSchema: $settingsSchema,
                tokens: $tokenNamespace,
            )
            : $initialThemeDrop;

        $sharedDrops = array_merge(
            $this->dropRegistry->resolveForRequest($request),
            ['theme' => $themeDrop],
        );

        $baseRegisters = [
            'theme_id' => $request->themeId,
            'theme_digest' => $request->themeDigest,
            'font_catalogue' => $this->fontCatalog->toArray(),
        ];

        return new RenderRun(
            request: $request,
            package: $package,
            compiled: $compiled,
            env: $env,
            settingsSchema: $settingsSchema,
            tokens: $tokenNamespace,
            sharedDrops: $sharedDrops,
            baseRegisters: $baseRegisters,
            collector: new AssetCollector,
            templateCache: $this->templateCache,
            hydrationContext: $hydrationContext,
        );
    }

    public function compileThemeStyles(RenderRun $run): string
    {
        return $this->themeStyles->compile(
            package: $run->package,
            settingsSchema: $run->settingsSchema,
            settingsOverrides: $run->request->settings,
            env: $run->env,
            sharedDrops: $run->sharedDrops,
            registers: $run->baseRegisters,
        );
    }

    private function loadPackage(RenderRequest $request): ThemePackage
    {
        $cacheKey = $request->themeDigest !== '' ? $request->themeDigest : $request->themeFilesPath;

        return $this->packageCache[$cacheKey] ??= $this->packageLoader->loadFromLocator(
            $request->themeFilesPath,
            $this->themeStorage,
        );
    }

    private function compilePackage(ThemePackage $package): ?CompiledTheme
    {
        if ($this->themeCompiler === null) {
            return null;
        }

        if (array_key_exists($package->digest, $this->compiledCache)) {
            return $this->compiledCache[$package->digest];
        }

        try {
            return $this->compiledCache[$package->digest] = $this->themeCompiler->compile($package);
        } catch (\Throwable) {
            return $this->compiledCache[$package->digest] = null;
        }
    }

    private function resolveEnvironment(ThemePackage $package, ?ResourceLimits $resourceLimits): Environment
    {
        $allowedClasses = array_values(array_unique([
            ...$this->dropRegistry->allowedClasses(),
            ...$this->liquidExtensions->allowedClasses(),
        ]));

        if ($resourceLimits !== null) {
            return $this->liquidFactory->make(
                themeFiles: $package->files,
                resourceLimits: $resourceLimits,
                extraAllowedClasses: $allowedClasses,
                extraExtensions: $this->liquidExtensions->toLiquidExtensions(),
            );
        }

        $envKey = $package->digest.'|'.$this->liquidExtensions->signature().'|'.sha1(implode(',', $allowedClasses));

        return $this->envCache[$envKey] ??= $this->liquidFactory->make(
            themeFiles: $package->files,
            resourceLimits: null,
            extraAllowedClasses: $allowedClasses,
            extraExtensions: $this->liquidExtensions->toLiquidExtensions(),
        );
    }
}
