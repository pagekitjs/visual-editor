<?php

namespace PagekitStudio\Tests\Support;

use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\PlatformBlockRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;
use PHPUnit\Framework\TestCase;

final class GoldenRender
{
    public static function defaultThemeDirectory(): string
    {
        return dirname(__DIR__, 2).'/resources/themes/default';
    }

    public static function snapshotsDirectory(): string
    {
        return dirname(__DIR__).'/Golden/__snapshots__';
    }

    public static function createDefaultRenderer(): WebLiquidRenderer
    {
        $loader = new ThemePackageLoader;
        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $urlValidator = new UrlSettingValidator;
        $sanitizer = new RichTextSanitizer($urlValidator);
        $tokenResolver = new ThemeTokenResolver;
        $storage = new LocalDirectoryThemeStorage(dirname(self::defaultThemeDirectory()));

        return new WebLiquidRenderer(
            packageLoader: $loader,
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            platformBlocks: new PlatformBlockRegistry,
            richTextSanitizer: $sanitizer,
            themeStorage: $storage,
            themeCompiler: $compiler,
        );
    }

    public static function renderDefaultTemplate(string $templateKey, RenderMode $mode): string
    {
        $loader = new ThemePackageLoader;
        $package = $loader->loadFromDirectory(self::defaultThemeDirectory());
        $renderer = self::createDefaultRenderer();

        $result = $renderer->render(new RenderRequest(
            mode: $mode,
            themeId: 'default',
            themeVersion: '3.0.0',
            themeDigest: $package->digest,
            themeFilesPath: self::defaultThemeDirectory(),
            themeSettingsSchema: $package->settingsSchema,
            page: $package->templates[$templateKey],
            cspNonce: 'golden-test-nonce',
        ));

        return self::normalize($result->html, $package->digest);
    }

    public static function normalize(string $output, string $digest): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $output);

        if ($digest !== '') {
            $normalized = str_replace($digest, '__DIGEST__', $normalized);
            $rawDigest = str_replace('sha256:', '', $digest);
            if ($rawDigest !== '') {
                $normalized = str_replace($rawDigest, '__DIGEST__', $normalized);
            }
        }

        $normalized = preg_replace('/\bnonce="[^"]*"/', 'nonce="__NONCE__"', $normalized) ?? $normalized;

        return trim($normalized)."\n";
    }

    public static function assertMatchesSnapshot(TestCase $test, string $name, string $actual): void
    {
        $path = self::snapshotsDirectory().'/'.$name;

        if (getenv('UPDATE_GOLDEN') === '1') {
            $dir = dirname($path);
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($path, $actual);
            $test->assertFileExists($path);

            return;
        }

        $test->assertFileExists(
            $path,
            "Golden snapshot [{$name}] does not exist. Run with UPDATE_GOLDEN=1 to generate baseline snapshots.",
        );

        $expected = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($path));

        $test->assertSame(
            $expected,
            $actual,
            "Rendered output diverged from golden snapshot [{$name}]. If this change is intentional, regenerate with UPDATE_GOLDEN=1 and inspect the diff.",
        );
    }
}
