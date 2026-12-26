<?php

namespace App\Providers;

use App\Studio\DemoDocumentRepository;
use App\Studio\DemoMenuResolver;
use App\Studio\DemoSectionRenderer;
use App\Studio\DemoSectionSchemaRepository;
use App\Studio\DemoTenantContext;
use App\Studio\DemoThemeSettingsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use PagekitStudio\Laravel\Contracts\DocumentRepository;
use PagekitStudio\Laravel\Contracts\MenuResolver;
use PagekitStudio\Laravel\Contracts\SectionRenderer;
use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;
use PagekitStudio\Laravel\Contracts\TenantContext;
use PagekitStudio\Laravel\Contracts\ThemeSettingsRepository;
use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;
use PagekitStudio\Laravel\Storage\Drivers\LocalDirectoryThemeStorage;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ThemeStorage::class, static fn (): ThemeStorage => new LocalDirectoryThemeStorage(
            resource_path('themes'),
        ));
        $this->app->singleton(TenantContext::class, DemoTenantContext::class);
        $this->app->singleton(SectionSchemaRepository::class, DemoSectionSchemaRepository::class);
        $this->app->singleton(DocumentRepository::class, DemoDocumentRepository::class);
        $this->app->singleton(ThemeSettingsRepository::class, DemoThemeSettingsRepository::class);
        $this->app->singleton(SectionRenderer::class, DemoSectionRenderer::class);
        $this->app->singleton(MenuResolver::class, DemoMenuResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
