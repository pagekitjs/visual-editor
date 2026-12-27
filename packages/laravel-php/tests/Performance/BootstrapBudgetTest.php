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
 * Records Phase 0 performance baselines and enforces Phase 4 targets:
 *
 * Phase 0 recorded baselines (default Bricknet theme):
 * - Section schemas JSON payload: ~649.5 KB (16 sections x 30 expanded blocks)
 * - Cold ThemePackageLoader::loadFromDirectory(): ~230 ms (reads & hashes 220 files / 4.1 MB)
 *
 * Phase 4 targets (enabled when ENFORCE_PHASE_4_BUDGET = true):
 * - Editor bootstrap payload (theme + manifest, excluding page content): <= 150 KB (153,600 bytes)
 * - Cold package open: <= 50 ms
 */
final class BootstrapBudgetTest extends TestCase
{
    private const ENFORCE_PHASE_4_BUDGET = false;

    private const TARGET_BOOTSTRAP_BYTES = 153_600;

    private const TARGET_COLD_OPEN_MS = 50.0;

    private const BASELINE_SECTIONS_CEILING_BYTES = 750_000;

    private const BASELINE_COLD_OPEN_CEILING_MS = 1_500.0;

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

        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $compiled = $compiler->compile($package);

        $sectionSchemas = [];
        foreach ($compiled->sections as $type => $data) {
            $sectionSchemas[$type] = array_merge($data['schema'], ['accepts' => $data['accepts']]);
        }

        $storage = new LocalDirectoryThemeStorage(dirname($this->defaultThemeDirectory()));
        $registry = new BlockRegistry;
        $registry->register(new ThemeStorageBlockSource($storage));
        $manifest = $registry->resolve(new BlockContext(
            tenantId: 'budget-tenant',
            themeId: 'default',
            themeVersion: '3.0.0',
        ));

        $sectionsBytes = strlen((string) json_encode($sectionSchemas));
        $manifestBytes = strlen((string) json_encode($manifest->toArray()));
        $settingsBytes = strlen((string) json_encode($package->settingsSchema));
        $bootstrapBytes = $sectionsBytes + $manifestBytes + $settingsBytes;

        if (self::ENFORCE_PHASE_4_BUDGET) {
            $this->assertLessThanOrEqual(
                self::TARGET_BOOTSTRAP_BYTES,
                $bootstrapBytes,
                sprintf('Bootstrap payload %d bytes exceeds Phase 4 budget of %d bytes.', $bootstrapBytes, self::TARGET_BOOTSTRAP_BYTES),
            );
            $this->assertLessThanOrEqual(
                self::TARGET_COLD_OPEN_MS,
                $coldOpenMs,
                sprintf('Cold package open %.1f ms exceeds Phase 4 budget of %.1f ms.', $coldOpenMs, self::TARGET_COLD_OPEN_MS),
            );

            return;
        }

        // Pre-Phase 4 guard: ensure baselines do not regress further while Phases 1-3 execute.
        $this->assertLessThanOrEqual(
            self::BASELINE_SECTIONS_CEILING_BYTES,
            $sectionsBytes,
            sprintf('Section schemas payload %d bytes regressed beyond Phase 0 baseline ceiling.', $sectionsBytes),
        );
        $this->assertLessThanOrEqual(
            self::BASELINE_COLD_OPEN_CEILING_MS,
            $coldOpenMs,
            sprintf('Cold package open %.1f ms regressed beyond Phase 0 baseline ceiling.', $coldOpenMs),
        );
    }
}
