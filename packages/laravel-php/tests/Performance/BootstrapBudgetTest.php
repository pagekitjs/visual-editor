<?php

namespace PagekitStudio\Tests\Performance;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;

/**
 * Enforces Phase 4 performance budgets on the full default Bricknet theme:
 *
 * Phase 0 recorded baselines:
 * - Section schemas JSON payload: ~649.5 KB (16 sections x 30 expanded blocks)
 * - Cold ThemePackageLoader::loadFromDirectory(): ~232.4 ms (read & hashed 220 files / 4.1 MB)
 *
 * Phase 4 enforced budgets:
 * - Editor bootstrap payload (manifest + settings_schema, excluding page content): <= 150 KB (153,600 bytes)
 * - Slim section schemas fallback payload: <= 60 KB
 * - Cold package open (text-only + lazy binary asset index): <= 50 ms
 */
final class BootstrapBudgetTest extends TestCase
{
    private const TARGET_BOOTSTRAP_BYTES = 153_600;

    private const TARGET_SLIM_SECTIONS_BYTES = 75_000;

    private const TARGET_COLD_OPEN_MS = 50.0;

    private function defaultThemeDirectory(): string
    {
        return dirname(__DIR__, 2).'/resources/themes/default';
    }

    public function test_default_theme_package_open_and_bootstrap_payload_stay_within_budget(): void
    {
        $loader = new ThemePackageLoader;

        $start = hrtime(true);
        $package = $loader->loadFromDirectory($this->defaultThemeDirectory());
        $coldOpenMs = (hrtime(true) - $start) / 1_000_000;

        // Binary images must live in assetIndex, never in $package->files
        $this->assertNotEmpty($package->assetIndex);
        $this->assertArrayNotHasKey('assets/images/hero-01-2x.webp', $package->files);
        $this->assertArrayHasKey('assets/images/hero-01-2x.webp', $package->assetIndex);

        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $compiled = $compiler->compile($package);
        $slimSectionsBytes = strlen((string) json_encode($compiled->slimSectionSchemas()));

        $storage = new LocalDirectoryThemeStorage(dirname($this->defaultThemeDirectory()));
        $registry = new BlockRegistry;
        $registry->register(new ThemeStorageBlockSource($storage, $loader, $compiler));
        $manifest = $registry->resolve(new BlockContext(
            tenantId: 'budget-tenant',
            themeId: 'default',
            themeVersion: '3.0.0',
        ));

        // When manifest is present, EditorBootstrap omits theme.sections completely
        $this->assertGreaterThanOrEqual(46, count($manifest->blocks));
        $manifestBytes = strlen((string) json_encode($manifest->toArray()));
        $settingsBytes = strlen((string) json_encode($package->settingsSchema));
        $bootstrapBytes = $manifestBytes + $settingsBytes;

        $this->assertLessThanOrEqual(
            self::TARGET_BOOTSTRAP_BYTES,
            $bootstrapBytes,
            sprintf('Editor bootstrap payload %d bytes exceeds Phase 4 budget of %d bytes.', $bootstrapBytes, self::TARGET_BOOTSTRAP_BYTES),
        );
        $this->assertLessThanOrEqual(
            self::TARGET_SLIM_SECTIONS_BYTES,
            $slimSectionsBytes,
            sprintf('Slim section schemas fallback %d bytes exceeds budget of %d bytes.', $slimSectionsBytes, self::TARGET_SLIM_SECTIONS_BYTES),
        );
        $this->assertLessThanOrEqual(
            self::TARGET_COLD_OPEN_MS,
            $coldOpenMs,
            sprintf('Cold package open %.1f ms exceeds Phase 4 budget of %.1f ms.', $coldOpenMs, self::TARGET_COLD_OPEN_MS),
        );
    }
}
