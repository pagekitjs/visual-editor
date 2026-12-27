<?php

namespace PagekitStudio\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\PlatformBlockRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\InMemorySectionSchemaRepository;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeLinter;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

final class DefaultThemeTest extends TestCase
{
    private function themeDirectory(): string
    {
        return dirname(__DIR__).'/resources/themes/default';
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('pagekit-studio.css_var_prefix', '--theme-');
    }

    public function test_default_theme_loads_compiles_and_lints_with_zero_issues(): void
    {
        $loader = new ThemePackageLoader;
        $package = $loader->loadFromDirectory($this->themeDirectory());

        $this->assertSame('default', $package->slug());
        $this->assertArrayNotHasKey('channels', $package->manifest);
        $this->assertCount(16, $package->sections);
        $this->assertCount(5, $package->templates);
        $this->assertArrayHasKey('bricknet-website', $package->bundles);

        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $compiled = $compiler->compile($package);
        $this->assertCount(30, $compiled->blocks);

        $linter = new ThemeLinter;
        $issues = $linter->lint($package, allowLayoutScripts: true);
        $formatted = array_map(
            static fn ($i): string => "{$i->severity}:{$i->rule} ({$i->file}) {$i->message}",
            $issues,
        );

        $this->assertSame([], $formatted, 'Default theme must pass ThemeLinter with 0 errors and 0 warnings.');
    }

    public function test_default_theme_resolves_manifest_and_validates_all_assets(): void
    {
        $storage = new LocalDirectoryThemeStorage(dirname($this->themeDirectory()));
        $registry = new BlockRegistry;
        $registry->register(new ThemeStorageBlockSource($storage));

        $manifest = $registry->resolve(new BlockContext(
            tenantId: 'tenant-1',
            themeId: 'default',
            themeVersion: '3.0.0',
        ));

        $this->assertSame([], $manifest->issues);
        $this->assertNotNull($manifest->find('section:hero'));
        $this->assertNotNull($manifest->find('section:portfolio_filter'));
        $this->assertNotNull($manifest->find('project_card'));
        $this->assertNotNull($manifest->find('pricing_tier'));
        $this->assertNotNull($manifest->find('service_card'));
        $this->assertNotNull($manifest->find('faq_item'));

        $imagesDir = $this->themeDirectory().'/assets/images';
        $files = glob($imagesDir.'/*') ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $name = basename($file);
            $this->assertMatchesRegularExpression('/^[a-zA-Z0-9._-]+$/', $name, "Asset '{$name}' must match ThemeAssetController path rules.");
            $this->assertLessThanOrEqual(ThemeLinter::MAX_FILE_BYTES, filesize($file), "Asset '{$name}' exceeds 256 KB limit.");
        }
    }

    public function test_default_theme_validates_and_renders_all_five_bricknet_templates(): void
    {
        $loader = new ThemePackageLoader;
        $package = $loader->loadFromDirectory($this->themeDirectory());
        $compiler = new ThemeCompiler(new SettingTypeRegistry);
        $compiled = $compiler->compile($package);

        $schemaRepo = new InMemorySectionSchemaRepository;
        $sectionSchemas = [];
        foreach ($compiled->sections as $type => $data) {
            $sectionSchemas[$type] = array_merge($data['schema'], ['accepts' => $data['accepts']]);
        }
        $schemaRepo->register(null, $sectionSchemas);

        $allPublicBlocks = array_values(array_filter(
            array_keys($compiled->blocks),
            static fn (string $k): bool => ! str_starts_with($k, '_'),
        ));

        $blockSchemas = [];
        foreach ($compiled->blocks as $type => $data) {
            $schema = $data['schema'];
            if (is_array($schema['blocks'] ?? null) && $schema['blocks'] !== []) {
                $schema['accepts'] = $allPublicBlocks;
            }
            $blockSchemas[$type] = $schema;
        }

        $urlValidator = new UrlSettingValidator;
        $sanitizer = new RichTextSanitizer($urlValidator);
        $validator = new PageValidator($schemaRepo, $sanitizer, $urlValidator);

        $tokenResolver = new ThemeTokenResolver;
        $storage = new LocalDirectoryThemeStorage(dirname($this->themeDirectory()));
        $renderer = new WebLiquidRenderer(
            packageLoader: $loader,
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            platformBlocks: new PlatformBlockRegistry,
            richTextSanitizer: $sanitizer,
            themeStorage: $storage,
            themeCompiler: $compiler,
        );

        $expectedHeadings = [
            'home' => 'Building Your Vision from the Ground Up',
            'about' => 'Building with Integrity, Precision, and Purpose',
            'projects' => 'Spaces Built to Inspire and Endure',
            'project-details' => 'Oakridge Smart Home',
            'contact' => "Let's Talk About Your Project",
        ];

        foreach ($expectedHeadings as $templateKey => $expectedHeading) {
            $this->assertArrayHasKey($templateKey, $package->templates);
            $page = $package->templates[$templateKey];

            $issues = $validator->validate($page, null, $sectionSchemas, $blockSchemas);
            $this->assertSame([], $issues, "Template '{$templateKey}' failed PageValidator.");

            foreach ([RenderMode::Editor, RenderMode::Live] as $mode) {
                $result = $renderer->render(new RenderRequest(
                    mode: $mode,
                    themeId: 'default',
                    themeVersion: '3.0.0',
                    themeDigest: $package->digest,
                    themeFilesPath: $this->themeDirectory(),
                    themeSettingsSchema: $package->settingsSchema,
                    page: $page,
                ));

                $this->assertStringContainsString($expectedHeading, $result->html);
                $this->assertStringContainsString('bn-header', $result->html);
                $this->assertStringContainsString('bn-footer', $result->html);
                $this->assertStringContainsString('--theme-palette-color1: #fb4d17;', $result->html);
                $this->assertStringContainsString('--theme-btn-primary-bg: var(--theme-palette-foreground);', $result->html);
                $this->assertStringNotContainsString('src="/images/', $result->html);
                $this->assertMatchesRegularExpression('/<style id="studio-theme-tokens">[\s\S]*?<\/style>/', $result->html);
                preg_match('/<style id="studio-theme-tokens">([\s\S]*?)<\/style>/', $result->html, $m);
                $this->assertStringNotContainsString('--yp-', $m[1] ?? '');
            }
        }

        // Verify live theme-settings CSS regeneration preserves full palette & derived tokens
        $liveCss = $renderer->renderThemeStylesCss(new RenderRequest(
            mode: RenderMode::Editor,
            themeId: 'default',
            themeVersion: '3.0.0',
            themeDigest: $package->digest,
            themeFilesPath: $this->themeDirectory(),
            themeSettingsSchema: $package->settingsSchema,
            page: $package->templates['home'],
            settings: ['logo_height' => 44],
        ));

        $this->assertStringContainsString('--theme-logo-height: 44px;', $liveCss);
        $this->assertStringContainsString('--theme-palette-color1: #fb4d17;', $liveCss);
        $this->assertStringContainsString('--theme-btn-primary-bg: var(--theme-palette-foreground);', $liveCss);
        $this->assertStringNotContainsString('--yp-', $liveCss);
    }
}
