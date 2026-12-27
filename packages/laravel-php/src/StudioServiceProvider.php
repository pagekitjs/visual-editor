<?php

namespace PagekitStudio;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Assets\Contracts\AssetContributor;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Console\InstallStudioCommand;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\Renderer;
use PagekitStudio\Contracts\SectionSchemaRepository;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Http\Controllers\StudioController;
use PagekitStudio\Http\Controllers\ThemeAssetController;
use PagekitStudio\Liquid\Contracts\DropProvider;
use PagekitStudio\Liquid\Drops\DropCatalog;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\HostBlockRegistry;
use PagekitStudio\Liquid\LiquidExtensionRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\InMemorySectionSchemaRepository;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\FontCatalog;
use PagekitStudio\Services\PreviewFrameResponseBuilder;
use PagekitStudio\Services\SectionEffectsResponseBuilder;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Drivers\FilesystemThemeStorage;
use PagekitStudio\Support\SingleTenantContext;
use PagekitStudio\Themes\Compiler\FragmentExpander;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeLinter;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

class StudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/pagekit-studio.php', 'pagekit-studio');

        $this->app->singleton(PreviewFrameResponseBuilder::class);
        $this->app->singleton(SectionEffectsResponseBuilder::class);

        $this->app->singleton(SettingTypeRegistry::class);
        $this->app->singleton(FragmentExpander::class);
        $this->app->singleton(ThemeCompiler::class);

        // Opt-in multi-tenancy: default to single-tenant context unless host binds its own
        if (! $this->app->bound(TenantContext::class)) {
            $this->app->singleton(TenantContext::class, SingleTenantContext::class);
        }

        // Domain-agnostic Page Engine
        if (! $this->app->bound(SectionSchemaRepository::class)) {
            $this->app->singleton(SectionSchemaRepository::class, InMemorySectionSchemaRepository::class);
        }
        $this->app->singleton(UrlSettingValidator::class);
        $this->app->singleton(RichTextSanitizer::class);
        $this->app->singleton(PageValidator::class);
        $this->app->singleton(PatchEngine::class);

        // Domain-agnostic Theme & Liquid Engine
        $this->app->singleton(ThemePackageLoader::class);
        $this->app->singleton(ThemeTokenResolver::class);
        $this->app->singleton(ThemeTokenCssGenerator::class);
        $this->app->singleton(ThemeStyles::class);
        $this->app->singleton(ThemeLinter::class);
        $this->app->singleton(AssetContributorRegistry::class, function (): AssetContributorRegistry {
            $registry = new AssetContributorRegistry;

            /** @var array<int, mixed> $contributors */
            $contributors = (array) config('pagekit-studio.asset_contributors', []);

            foreach ($contributors as $contributor) {
                $instance = is_string($contributor) ? $this->app->make($contributor) : $contributor;

                if ($instance instanceof AssetContributor) {
                    $registry->register($instance);
                }
            }

            return $registry;
        });
        $this->app->singleton(DropRegistry::class, function (): DropRegistry {
            $registry = new DropRegistry;

            /** @var array<int, class-string<DropProvider>|DropProvider> $providers */
            $providers = (array) config('pagekit-studio.drop_providers', []);

            foreach ($providers as $provider) {
                $instance = is_string($provider) ? $this->app->make($provider) : $provider;

                if ($instance instanceof DropProvider) {
                    $registry->register($instance);
                }
            }

            return $registry;
        });
        $this->app->singleton(DropCatalog::class);
        $this->app->singleton(ThemeLiquidEnvironmentFactory::class);
        $this->app->singleton(HostBlockRegistry::class);
        $this->app->singleton(LiquidExtensionRegistry::class);
        $this->app->singleton(FontCatalog::class, static fn (): FontCatalog => FontCatalog::fromArray(
            (array) config('pagekit-studio.fonts', []),
        ));
        $this->app->singleton(WebLiquidRenderer::class, function (): WebLiquidRenderer {
            return new WebLiquidRenderer(
                packageLoader: $this->app->make(ThemePackageLoader::class),
                tokenResolver: $this->app->make(ThemeTokenResolver::class),
                cssGenerator: $this->app->make(ThemeTokenCssGenerator::class),
                liquidFactory: $this->app->make(ThemeLiquidEnvironmentFactory::class),
                richTextSanitizer: $this->app->make(RichTextSanitizer::class),
                themeStorage: $this->app->make(ThemeStorage::class),
                themeCompiler: $this->app->make(ThemeCompiler::class),
                menuResolver: $this->app->bound(MenuResolver::class)
                    ? $this->app->make(MenuResolver::class)
                    : null,
                dropRegistry: $this->app->make(DropRegistry::class),
                assetContributors: $this->app->make(AssetContributorRegistry::class),
                hostBlocks: $this->app->make(HostBlockRegistry::class),
                liquidExtensions: $this->app->make(LiquidExtensionRegistry::class),
                settingTypes: $this->app->make(SettingTypeRegistry::class),
                fontCatalog: $this->app->make(FontCatalog::class),
                themeStyles: $this->app->make(ThemeStyles::class),
                tokensStyleId: (string) config('pagekit-studio.theme_tokens_style_id', 'studio-theme-tokens'),
                defaultTitle: (string) (config('pagekit-studio.default_title') ?? config('app.name', 'Site')),
            );
        });
        if (! $this->app->bound(Renderer::class)) {
            $this->app->singleton(Renderer::class, WebLiquidRenderer::class);
        }

        $this->app->singleton(ConfigBlockSource::class, static function (): ConfigBlockSource {
            /** @var array<int, mixed> $configured */
            $configured = (array) config('pagekit-studio.blocks', []);

            return new ConfigBlockSource($configured);
        });

        $this->app->singleton(FilesystemThemeStorage::class, static function (): FilesystemThemeStorage {
            $diskName = config('pagekit-studio.theme_storage.disk');
            $disk = is_string($diskName) && $diskName !== ''
                ? Storage::disk($diskName)
                : Storage::disk();

            return new FilesystemThemeStorage(
                disk: $disk,
                root: (string) config('pagekit-studio.theme_storage.root', 'studio'),
                tenantsPrefix: (string) config('pagekit-studio.theme_storage.tenants_prefix', 'tenants'),
                sharedPrefix: (string) config('pagekit-studio.theme_storage.shared_prefix', 'shared'),
            );
        });

        if (! $this->app->bound(ThemeStorage::class)) {
            $this->app->singleton(ThemeStorage::class, FilesystemThemeStorage::class);
        }

        $this->app->singleton(ThemeStorageBlockSource::class, function (): ThemeStorageBlockSource {
            return new ThemeStorageBlockSource($this->app->make(ThemeStorage::class));
        });

        $this->app->singleton(BlockRegistry::class, function (): BlockRegistry {
            $cacheStore = config('pagekit-studio.manifest_cache.store');
            $cacheEnabled = (bool) config('pagekit-studio.manifest_cache.enabled', true);

            /** @var CacheRepository|null $cache */
            $cache = null;

            if ($cacheEnabled && $this->app->bound('cache')) {
                $cache = is_string($cacheStore) && $cacheStore !== ''
                    ? $this->app->make('cache')->store($cacheStore)
                    : $this->app->make('cache')->store();
            }

            $registry = new BlockRegistry(
                cache: $cache,
                strictCollisions: (bool) config('app.debug', false),
                cacheTtlSeconds: (int) config('pagekit-studio.manifest_cache.ttl', 3600),
            );

            $registry->register($this->app->make(ConfigBlockSource::class));

            if (config('pagekit-studio.theme_storage.register_block_source', true)) {
                $registry->register($this->app->make(ThemeStorageBlockSource::class));
            }

            return $registry;
        });

        $this->app->singleton(StudioManager::class, function (): StudioManager {
            return new StudioManager(
                registry: $this->app->make(BlockRegistry::class),
                configSource: $this->app->make(ConfigBlockSource::class),
                dropRegistry: $this->app->make(DropRegistry::class),
                assetContributors: $this->app->make(AssetContributorRegistry::class),
                hostBlocks: $this->app->make(HostBlockRegistry::class),
                liquidExtensions: $this->app->make(LiquidExtensionRegistry::class),
                settingTypes: $this->app->make(SettingTypeRegistry::class),
            );
        });

        $this->registerRouteMacro();
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/pagekit-studio.php' => config_path('pagekit-studio.php'),
            ], 'pagekit-studio-config');

            $previewBundle = __DIR__.'/../resources/dist/preview-runtime.iife.js';

            if (is_file($previewBundle)) {
                $this->publishes([
                    $previewBundle => public_path((string) config('pagekit-studio.preview_script_path', 'vendor/pagekit-studio/preview-client.js')),
                ], 'pagekit-studio-assets');
            }

            $defaultTheme = __DIR__.'/../resources/themes/default';

            if (is_dir($defaultTheme)) {
                $this->publishes([
                    $defaultTheme => resource_path('themes/default'),
                ], 'pagekit-studio-theme');
            }

            $this->commands([
                InstallStudioCommand::class,
            ]);
        }

        Route::get('/_theme/{theme}/{digest}/assets/{path}', [ThemeAssetController::class, 'showVersioned'])
            ->where('theme', '[a-zA-Z0-9_-]+')
            ->where('digest', '[a-zA-Z0-9_-]+')
            ->where('path', '[a-zA-Z0-9._\/-]+')
            ->name('studio.theme-asset');

        Route::get('/_theme/{theme}/assets/{path}', [ThemeAssetController::class, 'showStable'])
            ->where('theme', '[a-zA-Z0-9_-]+')
            ->where('path', '[a-zA-Z0-9._\/-]+')
            ->name('studio.theme-asset.stable');
    }

    /**
     * Register the `Route::studio()` macro during `register()` so it is always
     * available before the host application loads `routes/web.php`.
     */
    private function registerRouteMacro(): void
    {
        if (Router::hasMacro('studio')) {
            return;
        }

        Router::macro('studio', function (
            string $prefix = 'studio',
            array $middleware = ['web', 'auth'],
            string $namePrefix = 'studio.',
        ): void {
            $throttle = (string) config('pagekit-studio.throttle', '120,1');

            Route::prefix($prefix)
                ->middleware($middleware)
                ->name($namePrefix)
                ->group(function () use ($throttle): void {
                    Route::get('{pageId}/manifest', [StudioController::class, 'manifest'])
                        ->middleware("throttle:{$throttle}")
                        ->name('manifest');
                    Route::get('{pageId}/preview-frame', [StudioController::class, 'previewFrame'])
                        ->middleware("throttle:{$throttle}")
                        ->name('preview-frame');
                    Route::post('{pageId}/render-sections', [StudioController::class, 'renderSections'])
                        ->middleware("throttle:{$throttle}")
                        ->name('render-sections');
                    Route::get('{pageId}/state', [StudioController::class, 'state'])
                        ->name('state');
                    Route::post('{pageId}/ops', [StudioController::class, 'applyOps'])
                        ->name('ops');
                    Route::post('{pageId}/publish', [StudioController::class, 'publish'])
                        ->name('publish');
                    Route::patch('theme-settings', [StudioController::class, 'updateThemeSettings'])
                        ->name('theme-settings');
                });
        });
    }
}
