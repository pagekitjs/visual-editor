<?php

namespace PagekitStudio\Tests;

use Keepsuit\Liquid\Drop;
use Keepsuit\Liquid\Filters\FiltersProvider;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Assets\AssetContributorRegistry;
use PagekitStudio\Assets\Assets;
use PagekitStudio\Assets\ScriptAsset;
use PagekitStudio\Assets\StyleAsset;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Contracts\DefinesBlock;
use PagekitStudio\Blocks\Sources\ConfigBlockSource;
use PagekitStudio\Contracts\HostBlock;
use PagekitStudio\Data\RenderedSectionPayload;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Laravel\Http\SectionEffectsResponseBuilder;
use PagekitStudio\Liquid\Contracts\LiquidExtension;
use PagekitStudio\Liquid\HostBlockRegistry;
use PagekitStudio\Liquid\LiquidExtensionRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\FontCatalog;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\StudioManager;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeLinter;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

final class AssetsAndStylesPipelineTest extends TestCase
{
    private function defaultThemeDir(): string
    {
        return dirname(__DIR__).'/resources/themes/default';
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }

    public function test_parity_layout_tokens_css_equals_live_compiled_theme_styles_byte_for_byte(): void
    {
        $loader = new ThemePackageLoader;
        $package = $loader->loadFromDirectory($this->defaultThemeDir());
        $tokenResolver = new ThemeTokenResolver;

        $renderer = new WebLiquidRenderer(
            packageLoader: $loader,
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
            themeStorage: new LocalDirectoryThemeStorage(dirname($this->defaultThemeDir())),
            themeCompiler: new ThemeCompiler(new SettingTypeRegistry),
        );

        $request = new RenderRequest(
            mode: RenderMode::Editor,
            themeId: 'default',
            themeVersion: '3.0.0',
            themeDigest: $package->digest,
            themeFilesPath: $this->defaultThemeDir(),
            themeSettingsSchema: $package->settingsSchema,
            page: $package->templates['home'],
            settings: [
                'logo_height' => 48,
                'color_palette' => [
                    'background' => '#fefefe',
                    'foreground' => '#141923',
                    'color1' => '#e11d48',
                    'color2' => '#0284c7',
                ],
            ],
            cspNonce: 'parity-nonce',
        );

        $fullHtml = $renderer->render($request)->html;
        $liveCss = $renderer->compileThemeStyles($request);

        $this->assertMatchesRegularExpression('/<style id="studio-theme-tokens" nonce="parity-nonce">\n([\s\S]*?)\n<\/style>/', $fullHtml);
        preg_match('/<style id="studio-theme-tokens" nonce="parity-nonce">\n([\s\S]*?)\n<\/style>/', $fullHtml, $matches);

        $this->assertSame($liveCss, $matches[1] ?? '');
        $this->assertStringContainsString('--theme-logo-height: 48px;', $liveCss);
        $this->assertStringContainsString('--theme-palette-color1: #e11d48;', $liveCss);
        $this->assertStringNotContainsString('.yp-platform-', $fullHtml);
        $this->assertStringNotContainsString('--yp-', $fullHtml);
    }

    public function test_freedom_tailwind_style_theme_per_block_assets_and_asset_contributor_pay_for_what_you_use(): void
    {
        $root = sys_get_temp_dir().'/studio-freedom-theme-'.uniqid();
        $themeDir = $root.'/tw-site';

        mkdir($themeDir.'/assets/dist', 0777, true);
        mkdir($themeDir.'/layouts', 0777, true);
        mkdir($themeDir.'/sections/canvas', 0777, true);
        mkdir($themeDir.'/blocks/accordion', 0777, true);
        mkdir($themeDir.'/blocks/unused_widget', 0777, true);

        file_put_contents($themeDir.'/theme.json', json_encode([
            'name' => 'Tailwind Freedom',
            'slug' => 'tw-site',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
            'tokens' => ['prefix' => '--tw-'],
            'assets' => [
                'delivery' => 'link',
                'styles' => [
                    ['src' => 'assets/dist/app.css'],
                ],
                'scripts' => [
                    ['src' => 'assets/dist/app.js', 'defer' => true],
                ],
            ],
            'lint' => [
                'token_prefix' => false,
                'inline_scripts' => false,
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($themeDir.'/assets/dist/app.css', '.bg-ink { background: #0f172a; color: #f8fafc; }');
        file_put_contents($themeDir.'/assets/dist/app.js', 'window.__TW_APP__ = true;');
        file_put_contents($themeDir.'/assets/dist/accordion-extra.css', '.acc-extra { border-color: #cbd5e1; }');

        file_put_contents($themeDir.'/layouts/page.liquid', '<!doctype html><html><head>{{ content_for_header }}</head><body>{% content_for_sections %}{{ content_for_footer }}</body></html>');

        file_put_contents($themeDir.'/sections/canvas/schema.json', json_encode([
            'type' => 'canvas',
            'name' => 'Canvas',
            'ai' => ['purpose' => 'Generic canvas'],
            'settings' => [],
            'blocks' => [['type' => '@theme']],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/sections/canvas/web.liquid', '<section class="canvas">{% blocks %}</section>');
        file_put_contents($themeDir.'/sections/canvas/style.css', '.canvas { padding: 2rem; }');

        file_put_contents($themeDir.'/blocks/accordion/schema.json', json_encode([
            'type' => 'accordion',
            'name' => 'Accordion',
            'settings' => [
                ['id' => 'title', 'type' => 'text', 'default' => 'FAQ'],
            ],
            'assets' => [
                'styles' => ['assets/dist/accordion-extra.css'],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/blocks/accordion/web.liquid', '<details {{ block.editor_attributes }}><summary>{{ block.settings.title }}</summary></details>');
        file_put_contents($themeDir.'/blocks/accordion/style.css', '.accordion-block { color: #1e293b; }');
        file_put_contents($themeDir.'/blocks/accordion/script.js', 'window.__ACCORDION_INIT__ = true;');

        file_put_contents($themeDir.'/blocks/unused_widget/schema.json', json_encode([
            'type' => 'unused_widget',
            'name' => 'Unused Widget',
            'settings' => [],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/blocks/unused_widget/web.liquid', '<div {{ block.editor_attributes }}>Unused</div>');
        file_put_contents($themeDir.'/blocks/unused_widget/style.css', '.never-emitted { color: #ff0000; }');
        file_put_contents($themeDir.'/blocks/unused_widget/script.js', 'window.__NEVER_EMITTED__ = true;');

        try {
            $loader = new ThemePackageLoader;
            $package = $loader->loadFromDirectory($themeDir);

            // Must pass ThemeLinter cleanly even with compiled hex colors
            $linter = new ThemeLinter;
            $this->assertSame([], $linter->lint($package));

            $contributors = new AssetContributorRegistry;
            $contributors->define(static fn (): Assets => Assets::empty()
                ->withStyle(StyleAsset::link('host:fonts', '/vendor/fonts.css', priority: 80))
                ->withScript(ScriptAsset::link('host:analytics', '/vendor/analytics.js', defer: true, priority: 80))
                ->withHeadTag('<meta name="generator" content="Pagekit Studio">'));

            $tokenResolver = new ThemeTokenResolver;
            $renderer = new WebLiquidRenderer(
                packageLoader: $loader,
                tokenResolver: $tokenResolver,
                cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
                liquidFactory: new ThemeLiquidEnvironmentFactory,
                richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
                themeStorage: new LocalDirectoryThemeStorage($root),
                themeCompiler: new ThemeCompiler(new SettingTypeRegistry),
                assetContributors: $contributors,
            );

            $page = [
                'schema_version' => '2.0',
                'layout' => 'page',
                'sections' => [
                    'sec1' => [
                        'type' => 'canvas',
                        'settings' => [],
                        'blocks' => [
                            'a1' => ['type' => 'accordion', 'settings' => ['title' => 'First']],
                            'a2' => ['type' => 'accordion', 'settings' => ['title' => 'Second']],
                        ],
                        'block_order' => ['a1', 'a2'],
                    ],
                ],
                'order' => ['sec1'],
            ];

            $request = new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'tw-site',
                themeVersion: '1.0.0',
                themeDigest: $package->digest,
                themeFilesPath: $themeDir,
                themeSettingsSchema: [],
                page: $page,
                cspNonce: 'tw-nonce',
            );

            $result = $renderer->render($request);
            $html = $result->html;

            // Global Tailwind-like stylesheet & script emitted via <link>/<script> with theme-scoped route
            $safeDigest = str_replace('sha256:', '', $package->digest);
            $this->assertStringContainsString("<link rel=\"stylesheet\" href=\"/_theme/tw-site/{$safeDigest}/assets/dist/app.css\">", $html);
            $this->assertStringContainsString("<script nonce=\"tw-nonce\" src=\"/_theme/tw-site/{$safeDigest}/assets/dist/app.js\" defer></script>", $html);

            // Used section & block assets emitted ONCE (deduped across a1 + a2)
            $this->assertSame(1, substr_count($html, '.accordion-block { color: #1e293b; }'));
            $this->assertSame(1, substr_count($html, 'window.__ACCORDION_INIT__ = true;'));
            $this->assertStringContainsString("href=\"/_theme/tw-site/{$safeDigest}/assets/dist/accordion-extra.css\"", $html);

            // P6: Unused block's CSS & JS are NOT emitted
            $this->assertStringNotContainsString('.never-emitted', $html);
            $this->assertStringNotContainsString('__NEVER_EMITTED__', $html);

            // Host AssetContributor assets emitted
            $this->assertStringContainsString('<link rel="stylesheet" href="/vendor/fonts.css">', $html);
            $this->assertStringContainsString('<script nonce="tw-nonce" src="/vendor/analytics.js" defer></script>', $html);
            $this->assertStringContainsString('<meta name="generator" content="Pagekit Studio">', $html);

            // Zero unowned platform CSS
            $this->assertStringNotContainsString('.yp-platform-', $html);

            // Live section rendering also returns per-block styles + scripts for morphdom injection
            $renderedSection = $renderer->renderSection($request, 'sec1');
            $this->assertArrayHasKey('section:canvas', $renderedSection->styles);
            $this->assertArrayHasKey('block:accordion', $renderedSection->styles);
            $this->assertContains('window.__ACCORDION_INIT__ = true;', $renderedSection->scripts);

            $effectsResponse = (new SectionEffectsResponseBuilder)->build([
                new RenderedSectionPayload(
                    sectionId: $renderedSection->sectionId,
                    type: $renderedSection->type,
                    html: $renderedSection->html,
                    css: $renderedSection->css,
                    js: $renderedSection->scripts,
                    styles: $renderedSection->styles,
                ),
            ]);
            /** @var array{html: array<string, string>, css: list<string>, js: list<string>} $payload */
            $payload = $effectsResponse->getData(true);

            $joinedCss = implode("\n", $payload['css']);
            $this->assertStringContainsString('.canvas { padding: 2rem; }', $joinedCss);
            $this->assertStringContainsString('.accordion-block { color: #1e293b; }', $joinedCss);
            $this->assertStringContainsString('accordion-extra.css', $joinedCss);
            $this->assertContains('window.__ACCORDION_INIT__ = true;', $payload['js']);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function test_freedom_registers_custom_setting_type_liquid_extension_and_host_block_without_editing_package(): void
    {
        $root = sys_get_temp_dir().'/studio-ext-freedom-'.uniqid();
        $themeDir = $root.'/custom-ext';

        mkdir($themeDir.'/layouts', 0777, true);
        mkdir($themeDir.'/sections/showcase', 0777, true);
        mkdir($themeDir.'/sections/plain', 0777, true);

        file_put_contents($themeDir.'/theme.json', json_encode([
            'name' => 'Extensible Theme',
            'slug' => 'custom-ext',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
            'tokens' => ['prefix' => '--ext-'],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($themeDir.'/layouts/page.liquid', '<!doctype html><html><head>{{ content_for_header }}</head><body>{% content_for_sections %}{{ content_for_footer }}</body></html>');

        file_put_contents($themeDir.'/sections/showcase/schema.json', json_encode([
            'type' => 'showcase',
            'name' => 'Showcase',
            'settings' => [
                ['id' => 'callout', 'type' => 'callout_badge', 'default' => 'launch'],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents(
            $themeDir.'/sections/showcase/web.liquid',
            '<section><span class="hydrated">{{ section.settings.callout.upper }}</span><em>{{ "ready" | shout }}</em><small>{% stamp_tag %}</small>{% host_block "promo_banner" %}</section>',
        );

        file_put_contents($themeDir.'/sections/plain/schema.json', json_encode([
            'type' => 'plain',
            'name' => 'Plain',
            'settings' => [],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/sections/plain/web.liquid', '<section>Plain only</section>');

        try {
            $settingTypes = new SettingTypeRegistry;
            $settingTypes->register(new FixtureCalloutSettingType);

            $liquidExtensions = new LiquidExtensionRegistry;
            $liquidExtensions->register(new FixtureLiquidExtension);

            $hostBlocks = new HostBlockRegistry;
            $configSource = new ConfigBlockSource;
            $blockRegistry = new BlockRegistry;
            $blockRegistry->register($configSource);

            $studio = new StudioManager(
                registry: $blockRegistry,
                configSource: $configSource,
                hostBlocks: $hostBlocks,
                liquidExtensions: $liquidExtensions,
                settingTypes: $settingTypes,
            );
            $studio->hostBlock(new FixturePromoHostBlock);

            // HostBlock implementing DefinesBlock automatically appears in BlockManifest
            $manifest = $studio->manifest(new BlockContext('tenant-1', 'custom-ext', '1.0.0'));
            $this->assertNotNull($manifest->find('platform:promo_banner'));

            $loader = new ThemePackageLoader;
            $package = $loader->loadFromDirectory($themeDir);
            $tokenResolver = new ThemeTokenResolver;

            $renderer = new WebLiquidRenderer(
                packageLoader: $loader,
                tokenResolver: $tokenResolver,
                cssGenerator: new ThemeTokenCssGenerator($tokenResolver, $settingTypes),
                liquidFactory: new ThemeLiquidEnvironmentFactory,
                richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
                themeStorage: new LocalDirectoryThemeStorage($root),
                themeCompiler: new ThemeCompiler($settingTypes),
                hostBlocks: $hostBlocks,
                liquidExtensions: $liquidExtensions,
                settingTypes: $settingTypes,
                fontCatalog: FontCatalog::fromArray(['inter' => ['family' => 'Inter', 'files' => []]]),
            );

            // P6: Page without host_block emits ZERO promo_banner assets
            $plainHtml = $renderer->render(new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'custom-ext',
                themeVersion: '1.0.0',
                themeDigest: $package->digest,
                themeFilesPath: $themeDir,
                themeSettingsSchema: [],
                page: [
                    'schema_version' => '2.0',
                    'layout' => 'page',
                    'sections' => ['p1' => ['type' => 'plain', 'settings' => []]],
                    'order' => ['p1'],
                ],
            ))->html;

            $this->assertStringNotContainsString('.promo-banner', $plainHtml);
            $this->assertStringNotContainsString('__PROMO_INIT__', $plainHtml);

            // Page using custom SettingType + LiquidExtension + HostBlock renders everything cleanly
            $fullHtml = $renderer->render(new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'custom-ext',
                themeVersion: '1.0.0',
                themeDigest: $package->digest,
                themeFilesPath: $themeDir,
                themeSettingsSchema: [],
                page: [
                    'schema_version' => '2.0',
                    'layout' => 'page',
                    'sections' => ['s1' => ['type' => 'showcase', 'settings' => ['callout' => 'launch']]],
                    'order' => ['s1'],
                ],
                cspNonce: 'ext-nonce',
            ))->html;

            $this->assertStringContainsString('<span class="hydrated">LAUNCH</span>', $fullHtml);
            $this->assertStringContainsString('<em>READY!</em>', $fullHtml);
            $this->assertStringContainsString('<small>STAMP-OK</small>', $fullHtml);
            $this->assertStringContainsString('<aside class="promo-banner">Host Promo</aside>', $fullHtml);
            $this->assertStringContainsString('.promo-banner { padding: 12px; }', $fullHtml);
            $this->assertStringContainsString('window.__PROMO_INIT__ = true;', $fullHtml);
        } finally {
            $this->removeDirectory($root);
        }
    }
}

final class FixtureCalloutDrop extends Drop
{
    public readonly string $upper;

    public function __construct(public readonly string $raw)
    {
        $this->upper = strtoupper($raw);
    }
}

final class FixtureCalloutSettingType extends AbstractSettingType
{
    public function name(): string
    {
        return 'callout_badge';
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        return [];
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        return is_string($value) ? new FixtureCalloutDrop($value) : $value;
    }

    public function ui(): array
    {
        return ['field' => 'text', 'props' => []];
    }
}

final class FixtureShoutFilters extends FiltersProvider
{
    public function shout(string $value): string
    {
        return strtoupper($value).'!';
    }
}

final class FixtureStampTag extends Tag
{
    public static function tagName(): string
    {
        return 'stamp_tag';
    }

    public function parse(TagParseContext $context): static
    {
        return $this;
    }

    public function render(RenderContext $context): string
    {
        return 'STAMP-OK';
    }
}

final class FixtureLiquidExtension implements LiquidExtension
{
    public function tags(): array
    {
        return [FixtureStampTag::class];
    }

    public function filterProviders(): array
    {
        return [FixtureShoutFilters::class];
    }

    public function allowedClasses(): array
    {
        return [FixtureCalloutDrop::class];
    }
}

final class FixturePromoHostBlock implements DefinesBlock, HostBlock
{
    public function type(): string
    {
        return 'promo_banner';
    }

    public function render(array $settings, array $context, RenderMode $mode): string
    {
        return '<aside class="promo-banner">Host Promo</aside>';
    }

    public function assets(RenderRequest $request): Assets
    {
        return Assets::empty()
            ->withStyle(StyleAsset::inline('host:promo_banner', '.promo-banner { padding: 12px; }'))
            ->withScript(ScriptAsset::inline('host:promo_banner', 'window.__PROMO_INIT__ = true;'));
    }

    public function definition(): BlockDefinition
    {
        return BlockDefinition::platform('promo_banner')
            ->name('Promo Banner')
            ->build();
    }
}
