<?php

namespace PagekitStudio\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Executable architectural guards for P1 (framework-free core) and P2 (theme-owned conventions).
 *
 * Allow-lists below record pre-existing violations at Phase 0 and ratchet strictly downward:
 * - Any NEW violation fails the test immediately.
 * - Any STALE allow-list entry whose violation was fixed also fails until removed.
 * - Both lists must be empty by the end of Phase 4.
 */
final class ArchitectureTest extends TestCase
{
    /**
     * P1 allow-list: files outside src/Laravel/ that still reference Illuminate\ or Laravel helpers.
     *
     * @var array<int, string>
     */
    private const P1_ALLOW_LIST = [
        'Blocks/BlockRegistry.php',
        'Blocks/Sources/ConfigBlockSource.php',
        'Console/InstallStudioCommand.php',
        'Data/StudioBootstrap.php',
        'Facades/Studio.php',
        'Http/Controllers/StudioController.php',
        'Http/Controllers/ThemeAssetController.php',
        'Liquid/ThemeLiquidEnvironmentFactory.php',
        'Pages/PageSchema.php',
        'Pages/PatchEngine.php',
        'Pages/RichTextSanitizer.php',
        'Services/PreviewFrameResponseBuilder.php',
        'Services/SectionEffectsResponseBuilder.php',
        'Storage/Drivers/FilesystemThemeStorage.php',
        'StudioServiceProvider.php',
        'Themes/ThemePackageLoader.php',
    ];

    /**
     * P2 allow-list: must remain empty (zero hardcoded monolith conventions in src/).
     *
     * @var array<int, string>
     */
    private const P2_ALLOW_LIST = [];

    public function test_p1_core_has_no_new_laravel_framework_leakage(): void
    {
        $patterns = [
            'Illuminate\\' => '/Illuminate\\\\/',
            'config()' => '/(?<![A-Za-z0-9_>$:])config\(/',
            'app()' => '/(?<![A-Za-z0-9_>$:])app\(/',
            'e()' => '/(?<![A-Za-z0-9_>$:])e\(/',
            'base_path()' => '/(?<![A-Za-z0-9_>$:])base_path\(/',
            'resource_path()' => '/(?<![A-Za-z0-9_>$:])resource_path\(/',
            'response()' => '/(?<![A-Za-z0-9_>$:])response\(/',
        ];

        $violations = [];

        foreach ($this->sourceFiles() as $relativePath => $contents) {
            if (str_starts_with($relativePath, 'Laravel/')) {
                continue;
            }

            $matched = [];
            foreach ($patterns as $label => $regex) {
                if (preg_match($regex, $contents) === 1) {
                    $matched[] = $label;
                }
            }

            if ($matched !== []) {
                $violations[$relativePath] = $matched;
            }
        }

        $this->assertMatchesRatchetedAllowList('P1 (framework leakage outside src/Laravel/)', $violations, self::P1_ALLOW_LIST);
    }

    public function test_p2_src_has_no_hardcoded_monolith_conventions(): void
    {
        $patterns = [
            '--yp-' => '/--yp-/',
            'settings[color_palette]' => '/settings\s*\[\s*[\'"]color_palette[\'"]\s*\]/',
            'page_text_color' => '/\bpage_text_color\b/',
            'mjml' => '/mjml/i',
            'platform-legacy' => '/platform_block|platform_slot|platformBaseCss|PlatformBlock|PlatformSlot|platform_css|yp-platform/',
        ];

        $violations = [];

        foreach ($this->sourceFiles() as $relativePath => $contents) {
            $matched = [];
            foreach ($patterns as $label => $regex) {
                if (preg_match($regex, $contents) === 1) {
                    $matched[] = $label;
                }
            }

            if ($matched !== []) {
                $violations[$relativePath] = $matched;
            }
        }

        $this->assertMatchesRatchetedAllowList('P2 (hardcoded monolith conventions)', $violations, self::P2_ALLOW_LIST);

        $configContents = (string) file_get_contents(dirname(__DIR__).'/config/pagekit-studio.php');
        $this->assertStringNotContainsString(
            'css_var_prefix',
            $configContents,
            'Global css_var_prefix must not exist in config/pagekit-studio.php; token prefixes belong in each theme manifest.',
        );
        $this->assertStringNotContainsString(
            'platform_css',
            $configContents,
            'Global platform_css must not exist in config/pagekit-studio.php; use AssetContributor instead.',
        );

        foreach ($this->sourceFiles() as $relativePath => $contents) {
            $this->assertStringNotContainsString(
                '--yp-',
                $contents,
                "src/{$relativePath} must not contain hardcoded '--yp-' tokens.",
            );
        }
    }

    public function test_renderer_facade_and_rendering_pipeline_classes_stay_compact(): void
    {
        $files = $this->sourceFiles();
        $facadeLines = substr_count($files['Liquid/WebLiquidRenderer.php'], "\n") + 1;

        $this->assertLessThanOrEqual(
            115,
            $facadeLines,
            "WebLiquidRenderer must remain a thin facade (<= 115 lines, got {$facadeLines}).",
        );

        $renderingCount = 0;

        foreach ($files as $relativePath => $contents) {
            if (! str_starts_with($relativePath, 'Rendering/')) {
                continue;
            }

            $renderingCount++;
            $lines = substr_count($contents, "\n") + 1;

            $this->assertLessThanOrEqual(
                220,
                $lines,
                "src/{$relativePath} exceeds single-responsibility line budget (<= 220 lines, got {$lines}).",
            );
        }

        $this->assertGreaterThanOrEqual(8, $renderingCount);
    }

    /**
     * @param  array<string, array<int, string>>  $violations
     * @param  array<int, string>  $allowList
     */
    private function assertMatchesRatchetedAllowList(string $guard, array $violations, array $allowList): void
    {
        $actualFiles = array_keys($violations);
        sort($actualFiles);

        $allowed = $allowList;
        sort($allowed);

        $unexpected = array_values(array_diff($actualFiles, $allowed));
        $stale = array_values(array_diff($allowed, $actualFiles));

        if ($unexpected !== []) {
            $details = array_map(
                static fn (string $file): string => sprintf('  - %s (%s)', $file, implode(', ', $violations[$file])),
                $unexpected,
            );
            $this->fail("{$guard} found unexpected violations:\n".implode("\n", $details));
        }

        $this->assertSame(
            [],
            $stale,
            "{$guard} has stale allow-list entries that are now clean — remove them from ArchitectureTest: ".implode(', ', $stale),
        );
    }

    /**
     * @return array<string, string>
     */
    private function sourceFiles(): array
    {
        $srcRoot = dirname(__DIR__).'/src';
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        $files = [];
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($srcRoot) + 1));
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }

        ksort($files);

        return $files;
    }
}
