<?php

namespace PagekitStudio\Laravel\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\Data\ThemePackage;
use PagekitStudio\Laravel\Enums\ThemeKind;
use PagekitStudio\Laravel\Themes\ThemeLinter;
use PagekitStudio\Laravel\Themes\ThemePackageLoader;
use PagekitStudio\Laravel\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Laravel\Themes\ThemeTokenResolver;

class ThemePackageAndTokenTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('pagekit-studio.css_var_prefix', '--studio-');
    }

    private function createSampleThemeDirectory(): string
    {
        $dir = sys_get_temp_dir().'/studio-pkg-test-'.uniqid();
        mkdir($dir.'/sections/hero', 0777, true);
        mkdir($dir.'/layouts', 0777, true);
        mkdir($dir.'/templates', 0777, true);

        file_put_contents($dir.'/theme.json', json_encode([
            'name' => 'Studio Default',
            'slug' => 'studio-default',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'channels' => ['web'],
            'min_platform_version' => '1.0.0',
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/settings.schema.json', json_encode([
            'groups' => [
                [
                    'name' => 'Colors',
                    'settings' => [
                        ['id' => 'color_primary', 'type' => 'color', 'default' => '#111827', 'css_var' => '--studio-color-primary'],
                        ['id' => 'color_bg', 'type' => 'color', 'default' => '#ffffff', 'css_var' => '--studio-color-bg'],
                    ],
                ],
                [
                    'name' => 'Layout',
                    'settings' => [
                        ['id' => 'radius_button', 'type' => 'range', 'default' => 8, 'unit' => 'px', 'css_var' => '--studio-radius-button'],
                        ['id' => 'shadow_md', 'type' => 'text', 'default' => 'none', 'css_var' => '--studio-shadow-md'],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'channels' => ['web'],
            'ai' => ['purpose' => 'Primary hero banner'],
            'settings' => [
                ['id' => 'heading', 'type' => 'text', 'default' => 'Hello'],
            ],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/sections/hero/web.liquid', '<section>{{ section.settings.heading }}</section>');
        file_put_contents($dir.'/sections/hero/style.css', '.hero { color: var(--studio-color-primary); }');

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
            $this->assertSame($package1->digest, $package2->digest);
            $this->assertStringStartsWith('sha256:', $package1->digest);
            $this->assertArrayHasKey('hero', $package1->sections);

            $issues = $linter->lint($package1, ThemeKind::FirstParty);

            $this->assertSame([], $issues, 'Expected studio-default fixture to pass linting cleanly.');
        } finally {
            $this->removeDirectory($dir);
        }
    }

    public function test_linter_rejects_disallowed_tags_scripts_and_warns_on_hardcoded_css_hex(): void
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
                'channels' => ['web'],
                'min_platform_version' => '1.0.0',
            ],
            settingsSchema: [],
            sections: [
                'hero' => [
                    'schema' => [
                        'type' => 'hero',
                        'name' => 'Hero',
                        'channels' => ['web'],
                        'ai' => ['purpose' => 'Hero'],
                        'settings' => [],
                    ],
                    'web' => '{% include "foo" %}{% schema %}{}{% endschema %}<script>alert(1)</script>',
                    'email' => null,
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

        $issues = $linter->lint($badPackage, ThemeKind::WorkspaceFork);
        $rules = array_map(static fn ($i): string => "{$i->severity}:{$i->rule}", $issues);

        $this->assertTrue($linter->hasErrors($issues));
        $this->assertContains('error:disallowed_liquid_tag', $rules);
        $this->assertContains('error:disallowed_script', $rules);
        $this->assertContains('warning:css_var_tokens', $rules);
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
            ]);

            $this->assertStringContainsString('--studio-color-primary: #2563eb;', $css);
            $this->assertStringContainsString('--studio-radius-button: 16px;', $css);
            $this->assertStringContainsString('--studio-color-bg: #ffffff;', $css);
            $this->assertStringNotContainsString('</style>', $css);
            $this->assertStringNotContainsString('<script>', $css);
        } finally {
            $this->removeDirectory($dir);
        }
    }
}
