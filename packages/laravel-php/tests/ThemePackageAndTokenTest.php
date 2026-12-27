<?php

namespace PagekitStudio\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Liquid\PlatformBlockRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemeLinter;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;

class ThemePackageAndTokenTest extends TestCase
{
    private function createSampleThemeDirectory(string $slug = 'studio-default', string $prefix = '--studio-'): string
    {
        $dir = sys_get_temp_dir().'/studio-pkg-test-'.uniqid();
        mkdir($dir.'/sections/hero', 0777, true);
        mkdir($dir.'/layouts', 0777, true);
        mkdir($dir.'/templates', 0777, true);

        file_put_contents($dir.'/theme.json', json_encode([
            'name' => 'Studio Default',
            'slug' => $slug,
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '1.0.0',
            'tokens' => [
                'prefix' => $prefix,
            ],
            'lint' => [
                'token_prefix' => true,
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/settings.schema.json', json_encode([
            'groups' => [
                [
                    'name' => 'Colors',
                    'settings' => [
                        ['id' => 'color_primary', 'type' => 'color', 'default' => '#111827', 'css_var' => "{$prefix}color-primary"],
                        ['id' => 'color_bg', 'type' => 'color', 'default' => '#ffffff', 'css_var' => "{$prefix}color-bg"],
                    ],
                ],
                [
                    'name' => 'Layout',
                    'settings' => [
                        ['id' => 'radius_button', 'type' => 'range', 'default' => 8, 'unit' => 'px', 'css_var' => "{$prefix}radius-button"],
                        ['id' => 'shadow_md', 'type' => 'text', 'default' => 'none', 'css_var' => "{$prefix}shadow-md"],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'ai' => ['purpose' => 'Primary hero banner'],
            'settings' => [
                ['id' => 'heading', 'type' => 'text', 'default' => 'Hello'],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/sections/hero/web.liquid', '<section>{{ section.settings.heading }}</section>');
        file_put_contents($dir.'/sections/hero/style.css', ".hero { color: var({$prefix}color-primary); }");

        return $dir;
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

    public function test_loads_and_lints_sample_theme_cleanly(): void
    {
        $loader = new ThemePackageLoader;
        $linter = new ThemeLinter;

        $dir = $this->createSampleThemeDirectory();
        try {
            $package1 = $loader->loadFromDirectory($dir);
            $package2 = $loader->loadFromDirectory($dir);

            $this->assertSame('studio-default', $package1->slug());
            $this->assertSame('1.0.0', $package1->semver());
            $this->assertSame('--studio-', $package1->tokens()->prefix());
            $this->assertSame($package1->digest, $package2->digest);
            $this->assertStringStartsWith('sha256:', $package1->digest);
            $this->assertArrayHasKey('hero', $package1->sections);

            $issues = $linter->lint($package1, allowLayoutScripts: true);

            $this->assertSame([], $issues, 'Expected studio-default fixture to pass linting cleanly.');
        } finally {
            $this->removeDirectory($dir);
        }
    }

    public function test_linter_rejects_disallowed_tags_scripts_and_respects_opt_in_token_prefix_rule(): void
    {
        $linter = new ThemeLinter;

        $badPackage = new ThemePackage(
            filesPath: 'tmp/bad-theme',
            digest: 'sha256:abc',
            manifest: [
                'name' => 'Bad Theme',
                'slug' => 'bad-theme',
                'semver' => '1.0.0',
                'schema_version' => '2.0',
                'min_platform_version' => '1.0.0',
                'tokens' => ['prefix' => '--brand-'],
                'lint' => ['token_prefix' => true],
            ],
            settingsSchema: [],
            sections: [
                'hero' => [
                    'schema' => [
                        'type' => 'hero',
                        'name' => 'Hero',
                        'ai' => ['purpose' => 'Hero'],
                        'settings' => [],
                    ],
                    'web' => '{% include "foo" %}{% schema %}{}{% endschema %}<script>alert(1)</script>',
                    'style' => '.hero { color: #ff0000; }',
                ],
            ],
            layouts: [],
            templates: [],
            bundles: [],
            migrations: [],
            files: [
                'sections/hero/web.liquid' => '{% include "foo" %}{% schema %}{}{% endschema %}<script>alert(1)</script>',
                'sections/hero/style.css' => '.hero { color: #ff0000; }',
            ],
        );

        $issues = $linter->lint($badPackage);
        $rules = array_map(static fn ($i): string => "{$i->severity}:{$i->rule}", $issues);

        $this->assertTrue($linter->hasErrors($issues));
        $this->assertContains('error:disallowed_liquid_tag', $rules);
        $this->assertContains('error:disallowed_script', $rules);
        $this->assertContains('warning:css_var_tokens', $rules);

        // When lint.token_prefix is false (default), compiled hex CSS passes with zero warnings.
        $tailwindStylePackage = new ThemePackage(
            filesPath: 'tmp/tw-theme',
            digest: 'sha256:tw',
            manifest: [
                'name' => 'Tailwind Theme',
                'slug' => 'tw-theme',
                'semver' => '1.0.0',
                'schema_version' => '2.0',
                'min_platform_version' => '2.0.0',
                'tokens' => ['prefix' => '--tw-'],
            ],
            settingsSchema: [],
            sections: [
                'hero' => [
                    'schema' => [
                        'type' => 'hero',
                        'name' => 'Hero',
                        'ai' => ['purpose' => 'Hero'],
                        'settings' => [],
                    ],
                    'web' => '<section class="bg-slate-900">Hello</section>',
                    'style' => '.bg-slate-900 { background-color: #0f172a; }',
                ],
            ],
            layouts: [],
            templates: [],
            bundles: [],
            migrations: [],
            files: [
                'sections/hero/web.liquid' => '<section class="bg-slate-900">Hello</section>',
                'sections/hero/style.css' => '.bg-slate-900 { background-color: #0f172a; }',
            ],
        );

        $this->assertSame([], $linter->lint($tailwindStylePackage));
    }

    public function test_generates_css_variables_with_workspace_overrides_and_blocks_css_injection(): void
    {
        $loader = new ThemePackageLoader;
        $dir = $this->createSampleThemeDirectory();
        try {
            $package = $loader->loadFromDirectory($dir);

            $resolver = new ThemeTokenResolver;
            $generator = new ThemeTokenCssGenerator($resolver);

            $css = $generator->generateRootCss($package->settingsSchema, [
                'color_primary' => '#2563eb',
                'radius_button' => 16,
                'shadow_md' => '0 0 0 #000; } </style><script>alert(1)</script>',
            ], $package->tokens());

            $this->assertStringContainsString('--studio-color-primary: #2563eb;', $css);
            $this->assertStringContainsString('--studio-radius-button: 16px;', $css);
            $this->assertStringContainsString('--studio-color-bg: #ffffff;', $css);
            $this->assertStringNotContainsString('</style>', $css);
            $this->assertStringNotContainsString('<script>', $css);
        } finally {
            $this->removeDirectory($dir);
        }
    }

    public function test_two_themes_with_different_token_prefixes_render_isolated_in_same_process(): void
    {
        $root = sys_get_temp_dir().'/studio-multi-prefix-'.uniqid();
        $alphaDir = $root.'/alpha';
        $betaDir = $root.'/beta';

        mkdir($alphaDir.'/sections/hero', 0777, true);
        mkdir($alphaDir.'/layouts', 0777, true);
        mkdir($betaDir.'/sections/hero', 0777, true);
        mkdir($betaDir.'/layouts', 0777, true);

        // Theme Alpha uses `--alpha-`, custom palette setting ID `brand_colors`, and custom text color ID `body_ink`
        file_put_contents($alphaDir.'/theme.json', json_encode([
            'name' => 'Alpha',
            'slug' => 'alpha',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
            'tokens' => ['prefix' => '--alpha-'],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($alphaDir.'/settings.schema.json', json_encode([
            'groups' => [
                [
                    'id' => 'brand',
                    'name' => 'Brand',
                    'settings' => [
                        [
                            'id' => 'brand_colors',
                            'type' => 'color_palette',
                            'default' => ['surface' => '#fafafa', 'ink' => '#101828', 'accent' => '#ff5500'],
                        ],
                        [
                            'id' => 'body_ink',
                            'type' => 'palette_color',
                            'role' => 'text_color',
                            'default' => ['palette' => 'ink'],
                        ],
                        [
                            'id' => 'gap',
                            'type' => 'range',
                            'default' => 24,
                            'unit' => 'px',
                            'css_var' => '--alpha-gap',
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($alphaDir.'/layouts/page.liquid', '{{ content_for_header }}{% content_for_sections %}{{ content_for_footer }}');
        file_put_contents($alphaDir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'settings' => [
                ['id' => 'bg', 'type' => 'palette_color', 'default' => ['palette' => 'accent']],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($alphaDir.'/sections/hero/web.liquid', '<div data-bg="{{ section.settings.bg }}" data-ink="{{ theme.text_color }}" data-prefix="{{ theme.token_prefix }}">Alpha</div>');

        // Theme Beta uses `--beta-` and completely different setting IDs
        file_put_contents($betaDir.'/theme.json', json_encode([
            'name' => 'Beta',
            'slug' => 'beta',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
            'tokens' => ['prefix' => '--beta-'],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($betaDir.'/settings.schema.json', json_encode([
            'groups' => [
                [
                    'id' => 'colors',
                    'name' => 'Colors',
                    'settings' => [
                        [
                            'id' => 'surface_palette',
                            'type' => 'color_palette',
                            'default' => ['canvas' => '#ffffff', 'foreground' => '#0f172a', 'primary' => '#2563eb'],
                        ],
                        [
                            'id' => 'radius',
                            'type' => 'range',
                            'default' => 12,
                            'unit' => 'px',
                            'css_var' => '--beta-radius',
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($betaDir.'/layouts/page.liquid', '{{ content_for_header }}{% content_for_sections %}{{ content_for_footer }}');
        file_put_contents($betaDir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'settings' => [
                ['id' => 'bg', 'type' => 'palette_color', 'default' => ['palette' => 'primary']],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($betaDir.'/sections/hero/web.liquid', '<div data-bg="{{ section.settings.bg }}" data-ink="{{ theme.text_color }}" data-prefix="{{ theme.token_prefix }}">Beta</div>');

        try {
            $loader = new ThemePackageLoader;
            $alphaPkg = $loader->loadFromDirectory($alphaDir);
            $betaPkg = $loader->loadFromDirectory($betaDir);

            $tokenResolver = new ThemeTokenResolver;
            $renderer = new WebLiquidRenderer(
                packageLoader: $loader,
                tokenResolver: $tokenResolver,
                cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
                liquidFactory: new ThemeLiquidEnvironmentFactory,
                platformBlocks: new PlatformBlockRegistry,
                richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
                themeStorage: new LocalDirectoryThemeStorage($root),
                themeCompiler: new ThemeCompiler(new SettingTypeRegistry),
            );

            $alphaResult = $renderer->render(new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'alpha',
                themeVersion: '1.0.0',
                themeDigest: $alphaPkg->digest,
                themeFilesPath: $alphaDir,
                themeSettingsSchema: $alphaPkg->settingsSchema,
                page: [
                    'schema_version' => '2.0',
                    'layout' => 'page',
                    'sections' => ['h1' => ['type' => 'hero', 'settings' => ['bg' => ['palette' => 'accent']]]],
                    'order' => ['h1'],
                ],
            ));

            $betaResult = $renderer->render(new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'beta',
                themeVersion: '1.0.0',
                themeDigest: $betaPkg->digest,
                themeFilesPath: $betaDir,
                themeSettingsSchema: $betaPkg->settingsSchema,
                page: [
                    'schema_version' => '2.0',
                    'layout' => 'page',
                    'sections' => ['h1' => ['type' => 'hero', 'settings' => ['bg' => ['palette' => 'primary']]]],
                    'order' => ['h1'],
                ],
            ));

            $this->assertStringContainsString('--alpha-gap: 24px;', $alphaResult->html);
            $this->assertStringContainsString('data-bg="var(--alpha-palette-accent, #ff5500)"', $alphaResult->html);
            $this->assertStringContainsString('data-ink="var(--alpha-palette-ink, #101828)"', $alphaResult->html);
            $this->assertStringContainsString('data-prefix="--alpha-"', $alphaResult->html);
            $this->assertStringNotContainsString('--beta-', $alphaResult->html);

            $this->assertStringContainsString('--beta-radius: 12px;', $betaResult->html);
            $this->assertStringContainsString('data-bg="var(--beta-palette-primary, #2563eb)"', $betaResult->html);
            $this->assertStringContainsString('data-ink="var(--beta-palette-foreground, #0f172a)"', $betaResult->html);
            $this->assertStringContainsString('data-prefix="--beta-"', $betaResult->html);
            $this->assertStringNotContainsString('--alpha-', $betaResult->html);
        } finally {
            $this->removeDirectory($root);
        }
    }
}
