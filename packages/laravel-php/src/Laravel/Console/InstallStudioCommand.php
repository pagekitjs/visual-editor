<?php

namespace PagekitStudio\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Non-interactive Artisan installer for `pagekitjs/studio-php`.
 */
class InstallStudioCommand extends Command
{
    protected $signature = 'pagekit-studio:install
        {--theme=default : Starter theme stub to publish}
        {--theme-path= : Custom destination directory for the starter theme}
        {--without-theme : Skip copying the starter theme stub}
        {--force : Overwrite existing published files and theme directory}';

    protected $description = 'Install Pagekit Studio configuration, preview runtime assets, and starter theme.';

    public function handle(Filesystem $files): int
    {
        $force = (bool) $this->option('force');

        $this->components->info('Installing Pagekit Studio...');

        $this->call('vendor:publish', [
            '--tag' => 'pagekit-studio-config',
            '--force' => $force,
        ]);

        $this->call('vendor:publish', [
            '--tag' => 'pagekit-studio-assets',
            '--force' => $force,
        ]);

        if (! (bool) $this->option('without-theme')) {
            $theme = (string) $this->option('theme');

            if (preg_match('/^[a-zA-Z0-9._-]+$/', $theme) !== 1) {
                $this->components->error("Invalid starter theme name [{$theme}].");

                return self::FAILURE;
            }

            $source = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'themes'.DIRECTORY_SEPARATOR.$theme;

            if (! $files->isDirectory($source)) {
                $this->components->error("Starter theme stub [{$theme}] was not found in package resources.");

                return self::FAILURE;
            }

            $customPath = $this->option('theme-path');
            $destination = is_string($customPath) && $customPath !== ''
                ? $customPath
                : resource_path("themes/{$theme}");

            if ($files->isDirectory($destination) && ! $force) {
                $this->components->warn("Theme directory [{$destination}] already exists. Skipping (pass --force to overwrite).");
            } else {
                $files->ensureDirectoryExists($destination);

                if (! $files->copyDirectory($source, $destination)) {
                    $this->components->error("Failed to copy starter theme to [{$destination}].");

                    return self::FAILURE;
                }

                $this->components->info("Copied starter theme [{$theme}] to [{$destination}].");
            }
        }

        $this->newLine();
        $this->components->info('Pagekit Studio installed successfully.');
        $this->line('Next steps:');
        $this->line('  1. Bind host persistence ports (PageStore, ThemeSettingsStore, and optionally ThemeResolver / RenderContextProvider / TenantContext).');
        $this->line('  2. Register optional extensions via Studio::drop(), Studio::contribute(), Studio::hostBlock(), Studio::liquidExtension(), or Studio::settingType().');
        $this->line('  3. Mount Route::studio() in your routes file and open the editor with Studio::editor($pageId).');

        return self::SUCCESS;
    }
}
