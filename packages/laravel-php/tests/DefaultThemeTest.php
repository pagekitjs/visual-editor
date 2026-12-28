<?php

namespace PagekitStudio\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Liquid\Drops\MenuItemDrop;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Rendering\ThemeRuntime;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeLinter;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

final class DefaultThemeTest extends TestCase
{
    private function themeDirectory(): string
    {
        return dirname(__DIR__).'/resources/themes/default';
    }

    public function test_theme_settings_expose_resolved_list_items_to_liquid(): void
    {
        $sources = new DynamicSourceRegistry;
        $sources->define(
            id: 'menu',
            label: 'Menus',
            list: static fn (): array => [],
            resolve: static fn (string $id, HydrationContext $context): array => [
                ['label' => $id, 'url' => $context->requestPath],
            ],
        );
        $tokens = new ThemeTokenResolver;
        $runtime = new ThemeRuntime(
            packageLoader: new ThemePackageLoader,
            tokenResolver: $tokens,
            themeStyles: new ThemeStyles(new ThemeTokenCssGenerator($tokens)),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
            themeStorage: new LocalDirectoryThemeStorage(dirname($this->themeDirectory())),
            dynamicSourceRegistry: $sources,
        );
        $run = $runtime->open(new RenderRequest(
            mode: RenderMode::Live,
            themeId: 'default',
            themeVersion: '3.0.0',
            themeDigest: '',
            themeFilesPath: $this->themeDirectory(),
            themeSettingsSchema: ['groups' => [['settings' => [
                ['id' => 'nav', 'type' => 'list'],
                ['id' => 'manual', 'type' => 'list'],
            ]]]],
            page: [],
            settings: ['nav' => ['$source' => 'menu:main-menu'], 'manual' => [['label' => 'Manual']]],
            context: ['request_path' => '/current'],
        ));
        $context = $run->env->newRenderContext(staticData: $run->sharedDrops);
        $html = $run->env->parseString('{{ theme.settings.nav.first.label }}|{{ theme.settings.nav.first.url }}|{{ theme.settings.manual.first.label }}')
            ->render($context);

        $this->assertSame('main-menu|/current|Manual', $html);
    }

    public function test_menu_block_keeps_legacy_links_unless_the_new_list_is_present(): void
    {
        $package = (new ThemePackageLoader)->loadFromDirectory($this->themeDirectory());
        $env = (new ThemeLiquidEnvironmentFactory)->make($package->files);
        $template = $env->parseString($package->files['blocks/menu/web.liquid']);
        $render = static fn (array $settings): string => $template->render($env->newRenderContext(staticData: [
            'block' => ['settings' => $settings],
            'menus' => ['main' => new MenuDrop('main', 'Main', [new MenuItemDrop(title: 'Saved menu', url: '/saved')])],
        ]));
        $legacy = ['menu' => 'main', 'fallback_links' => "Saved fallback|/fallback\nUnsafe|javascript:blocked"];
        $fallback = $render(array_replace($legacy, ['menu' => 'missing']));

        $this->assertStringContainsString('href="/saved"', $render($legacy));
        $this->assertStringContainsString('href="/fallback"', $fallback);
        $this->assertStringNotContainsString('javascript:', $fallback);
        $this->assertStringNotContainsString('class="bn-menu__list"', $render($legacy + ['menu_handle' => []]));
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

        $sectionSchemas = [];
        foreach ($compiled->sections as $type => $data) {
            $sectionSchemas[$type] = array_merge($data['schema'], ['accepts' => $data['accepts']]);
        }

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
        $validator = new PageValidator($sanitizer, $urlValidator);

        $tokenResolver = new ThemeTokenResolver;
        $storage = new LocalDirectoryThemeStorage(dirname($this->themeDirectory()));
        $renderer = new WebLiquidRenderer(
            packageLoader: $loader,
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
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

            $issues = $validator->strict()->validate($page, $sectionSchemas, $blockSchemas);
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
                $this->assertStringContainsString('--theme-btn-primary-bg: var(--theme-palette-foreground, #222e3c);', $result->html);
                $this->assertStringNotContainsString('src="/images/', $result->html);
                $this->assertMatchesRegularExpression('/<style id="studio-theme-tokens">[\s\S]*?<\/style>/', $result->html);
                $this->assertStringNotContainsString('--yp-', $result->html);
                $this->assertStringNotContainsString('.yp-platform-', $result->html);
            }
        }

        // Verify live theme-settings CSS regeneration preserves full palette & derived tokens via ThemeStyles
        $liveCss = $renderer->compileThemeStyles(new RenderRequest(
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
        $this->assertStringContainsString('--theme-btn-primary-bg: var(--theme-palette-foreground, #222e3c);', $liveCss);
        $this->assertStringNotContainsString('--yp-', $liveCss);
    }
}
