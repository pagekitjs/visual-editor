<?php

namespace PagekitStudio\Tests;

use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Liquid\Drops\BlockDrop;
use PagekitStudio\Liquid\Drops\ColorDrop;
use PagekitStudio\Liquid\Drops\SectionDrop;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Support\Color\ColorMath;
use PagekitStudio\Themes\Compiler\ThemeCompileException;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\TokenNamespace;

class ThemeCompilerAndRegistryTest extends TestCase
{
    public function test_registry_rejects_unknown_setting_type(): void
    {
        $registry = new SettingTypeRegistry;

        $this->assertTrue($registry->has('palette_color'));
        $this->assertTrue($registry->has('text_alignment'));
        $this->assertFalse($registry->has('nonexistent_widget'));

        $this->expectException(InvalidArgumentException::class);
        $registry->get('nonexistent_widget');
    }

    public function test_registry_validates_palette_color_and_blocks_malicious_css(): void
    {
        $registry = new SettingTypeRegistry;
        $urlValidator = new UrlSettingValidator;
        $ctx = new SettingContext(new RichTextSanitizer($urlValidator), $urlValidator);

        $this->assertSame([], $registry->validate(['palette' => 'background'], ['type' => 'palette_color'], '/bg', $ctx));
        $this->assertSame([], $registry->validate('#111827', ['type' => 'palette_color'], '/bg', $ctx));
        $this->assertNotEmpty($registry->validate('red; } body { display:none', ['type' => 'palette_color'], '/bg', $ctx));

        $this->assertSame('var(--theme-palette-background)', $registry->toCss(['palette' => 'background'], ['type' => 'palette_color']));
        $this->assertSame('var(--brand-palette-background)', $registry->toCss(['palette' => 'background'], ['type' => 'palette_color'], TokenNamespace::fromString('--brand-')));
        $this->assertSame([], $registry->validate('var(--any-custom-token)', ['type' => 'color'], '/c', $ctx));
        $this->assertSame('var(--any-custom-token)', $registry->toCss('var(--any-custom-token)', ['type' => 'color']));
        $this->assertNull($registry->toCss('#111; }</style><script>alert(1)</script>', ['type' => 'color']));
    }

    public function test_compiler_expands_fragments_resolves_theme_blocks_and_infers_affects(): void
    {
        $compiler = new ThemeCompiler(new SettingTypeRegistry);

        $package = $this->makePackage([
            'fragments/section-appearance.json' => json_encode([
                'settings' => [
                    ['id' => 'section_width', 'type' => 'select', 'label' => 'Width', 'options' => ['page', 'wide', 'full'], 'default' => 'page'],
                    ['id' => 'section_bg', 'type' => 'palette_color', 'label' => 'Background', 'default' => ['palette' => 'background']],
                ],
            ], JSON_THROW_ON_ERROR),
            'blocks/heading/schema.json' => json_encode([
                'type' => 'heading',
                'name' => 'Heading',
                'settings' => [
                    ['id' => 'text', 'type' => 'text', 'label' => 'Text', 'required' => true, 'default' => 'Hello'],
                ],
            ], JSON_THROW_ON_ERROR),
            'blocks/heading/web.liquid' => '<h2 {{ block.editor_attributes }}>{{ block.settings.text }}</h2>',
            'blocks/_private_item/schema.json' => json_encode([
                'type' => '_private_item',
                'name' => 'Private Item',
                'settings' => [],
            ], JSON_THROW_ON_ERROR),
            'blocks/_private_item/web.liquid' => '<div {{ block.editor_attributes }}>Private</div>',
        ], [
            'hero' => [
                'schema' => [
                    'type' => 'hero',
                    'name' => 'Hero',
                    'settings' => [
                        ['$include' => 'fragments/section-appearance', 'defaults' => ['section_width' => 'wide']],
                    ],
                    'blocks' => [
                        ['type' => '@theme'],
                    ],
                ],
                'web' => '<section {{ section.editor_attributes }}>{% blocks %}</section>',
                'style' => null,
            ],
        ], [
            'groups' => [
                [
                    'id' => 'logo',
                    'name' => 'Logo',
                    'settings' => [
                        ['id' => 'logo', 'type' => 'image', 'label' => 'Logo'],
                        ['id' => 'logo_height', 'type' => 'range', 'min' => 16, 'max' => 120, 'default' => 32, 'unit' => 'px', 'css_var' => '--theme-logo-height'],
                    ],
                ],
                [
                    'id' => 'colors',
                    'name' => 'Color palette',
                    'affects' => 'css',
                    'settings' => [
                        ['id' => 'color_palette', 'type' => 'color_palette', 'default' => ['background' => '#ffffff', 'foreground' => '#111827']],
                    ],
                ],
            ],
        ]);

        $compiled = $compiler->compile($package);

        $heroSettings = $compiled->sections['hero']['schema']['settings'];
        $this->assertCount(2, $heroSettings);
        $this->assertSame('wide', $heroSettings[0]['default']);

        // @theme includes public 'heading' and excludes private '_private_item'
        $this->assertSame(['heading'], $compiled->sections['hero']['accepts']);

        // affects inference
        $this->assertSame('markup', $compiled->settingAffects['logo']);
        $this->assertSame('css', $compiled->settingAffects['logo_height']);
        $this->assertSame('css', $compiled->settingAffects['color_palette']);
    }

    public function test_compiler_rejects_circular_fragments_and_required_without_default(): void
    {
        $compiler = new ThemeCompiler(new SettingTypeRegistry);

        $cyclePackage = $this->makePackage([
            'fragments/a.json' => json_encode(['settings' => [['$include' => 'fragments/b']]], JSON_THROW_ON_ERROR),
            'fragments/b.json' => json_encode(['settings' => [['$include' => 'fragments/a']]], JSON_THROW_ON_ERROR),
        ], [
            'hero' => [
                'schema' => [
                    'type' => 'hero',
                    'name' => 'Hero',
                    'settings' => [['$include' => 'fragments/a']],
                ],
                'web' => '<section></section>',
                'style' => null,
            ],
        ]);

        try {
            $compiler->compile($cyclePackage);
            $this->fail('Expected circular fragment compile exception.');
        } catch (ThemeCompileException $e) {
            $this->assertSame('fragment_cycle', $e->rule);
        }

        $missingDefaultPackage = $this->makePackage([], [
            'hero' => [
                'schema' => [
                    'type' => 'hero',
                    'name' => 'Hero',
                    'settings' => [['id' => 'headline', 'type' => 'text', 'required' => true]],
                ],
                'web' => '<section></section>',
                'style' => null,
            ],
        ]);

        try {
            $compiler->compile($missingDefaultPackage);
            $this->fail('Expected required_without_default compile exception.');
        } catch (ThemeCompileException $e) {
            $this->assertSame('required_without_default', $e->rule);
        }
    }

    public function test_color_math_filters_and_blocks_tag_render_with_0x15f_liquid(): void
    {
        $this->assertGreaterThan(15.0, ColorMath::contrastRatio('#ffffff', '#111827'));
        $this->assertLessThan(2.0, ColorMath::contrastRatio('#111827', '#1f2937'));

        $factory = new ThemeLiquidEnvironmentFactory;
        $env = $factory->make([
            'snippets/contrast.liquid' => '{%- assign ratio = theme.text_color | color_contrast: bg -%}{% if ratio >= 4.5 %}page-text{% else %}fallback{% endif %}',
        ]);

        $section = new SectionDrop(
            id: 'hero1',
            type: 'hero',
            settings: ['bg' => ColorDrop::fromValue('#111827')],
            blocks: [
                new BlockDrop(id: 'b1', type: 'heading', settings: ['text' => 'Hi'], editor_attributes: 'data-block="hero1.b1"'),
            ],
            editor_attributes: 'data-block="hero1"',
        );

        $theme = new ThemeDrop(
            id: 't1',
            version: '2.0.0',
            digest: 'sha256:abc123',
            settings: [
                'color_palette' => ['background' => '#ffffff', 'foreground' => '#111827'],
                'page_text_color' => ['palette' => 'foreground'],
            ],
        );

        $ctx = $env->newRenderContext(staticData: ['section' => $section, 'theme' => $theme]);
        $ctx->setRegister('theme_digest', 'sha256:abc123');
        $ctx->setRegister('render_block', static fn (BlockDrop $b): string => "<h1 {$b->editor_attributes}>{$b->settings['text']}</h1>");

        $out = $env->parseString("{% blocks %}|{% render 'contrast', bg: section.settings.bg %}|{{ 'base.css' | asset_url }}")->render($ctx);

        $this->assertSame('<h1 data-block="hero1.b1">Hi</h1>|fallback|/_theme/t1/abc123/assets/base.css', $out);
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, array<string, mixed>>  $sections
     * @param  array<string, mixed>  $settingsSchema
     */
    private function makePackage(array $files, array $sections, array $settingsSchema = []): ThemePackage
    {
        return new ThemePackage(
            filesPath: 'memory://test',
            digest: 'sha256:'.md5(serialize([$files, $sections, $settingsSchema])),
            manifest: [
                'name' => 'Test',
                'slug' => 'test',
                'semver' => '2.0.0',
                'schema_version' => '2.0',
                'min_platform_version' => '1.0.0',
            ],
            settingsSchema: $settingsSchema,
            sections: $sections,
            layouts: [],
            templates: [],
            bundles: [],
            migrations: [],
            files: $files,
        );
    }
}
