<?php

namespace PagekitStudio\Laravel;

use Illuminate\Support\ServiceProvider;

class StudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/studio.php', 'pagekit-studio');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/studio.php' => config_path('pagekit-studio.php'),
        ], 'pagekit-studio-config');

        $this->publishes([
            __DIR__.'/../resources/dist' => public_path('vendor/pagekit-studio'),
        ], 'pagekit-studio-assets');
    }
}
