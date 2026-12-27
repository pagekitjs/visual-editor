<?php

namespace App\Providers;

use App\Studio\DemoMenuResolver;
use App\Studio\DemoRenderContextProvider;
use App\Studio\DemoTenantContext;
use App\Studio\EloquentPageStore;
use App\Studio\EloquentThemeSettingsStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;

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
        $this->app->singleton(PageStore::class, EloquentPageStore::class);
        $this->app->singleton(ThemeSettingsStore::class, EloquentThemeSettingsStore::class);
        $this->app->singleton(RenderContextProvider::class, DemoRenderContextProvider::class);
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
