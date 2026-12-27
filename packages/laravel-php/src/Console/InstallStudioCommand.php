<?php

namespace PagekitStudio\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/**
 * Interactive-free Artisan installer for `pagekit-studio/laravel-php`.
 *
 * Publishes package configuration, the self-hosted preview runtime script, and
 * copies the bundled starter theme stub into the host application's `resources/themes/`
 * directory (without overwriting an existing customized theme unless `--force` is passed).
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

            $source = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'themes'.DIRECTORY_SEPARATOR.$theme;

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
        $this->line('  1. Bind host contracts (PageRepository, SectionRenderer, SectionSchemaRepository, ThemeSettingsRepository, and optionally TenantContext).');
        $this->line('  2. Register any custom Liquid DropProviders in config/pagekit-studio.php or via Studio::drop().');
        $this->line('  3. Mount Route::studio() in your routes file.');

        return self::SUCCESS;
    }
}
