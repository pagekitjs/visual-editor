<?php

namespace PagekitStudio\Tests;

use Keepsuit\Liquid\Drop;
use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockRegistry;
use PagekitStudio\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Exceptions\PagePatchException;
use PagekitStudio\Liquid\Drops\DropRegistry;
use PagekitStudio\Liquid\DynamicSourceResolver;
use PagekitStudio\Liquid\PlatformBlockRegistry;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\InMemorySectionSchemaRepository;
use PagekitStudio\Pages\PageSchema;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\PatchEngine;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Data\ThemeDescriptor;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;
use PHPUnit\Framework\TestCase;

final class BlockSectionRegionArchitectureTest extends TestCase
{
    public function test_theme_storage_block_source_compiles_shared_blocks_and_validates_presets_cleanly(): void
    {
        $storage = $this->makeInMemoryStorage($this->sampleThemeFiles());
        $source = new ThemeStorageBlockSource($storage);

        $registry = new BlockRegistry;
        $registry->register($source);

        $manifest = $registry->resolve(new BlockContext(
            tenantId: 'tenant-1',
            themeId: 'aurora',
            themeVersion: '1.0.0',
        ));

        $this->assertSame([], $manifest->issues);

        $hero = $manifest->find('section:hero');
        $group = $manifest->find('group');
        $heading = $manifest->find('heading');

        $this->assertNotNull($hero);
        $this->assertNotNull($group);
        $this->assertNotNull($heading);

        $this->assertContains('group', $hero->accepts);
        $this->assertContains('heading', $hero->accepts);
        $this->assertNotContains('@theme', $hero->accepts);
        $this->assertContains('heading', $group->accepts);
        $this->assertSame('<svg data-icon="heading"></svg>', $heading->icon);
        $this->assertSame(['text' => 'Preview Heading'], $heading->preview['settings'] ?? null);
    }

    public function test_page_validator_and_patch_engine_support_nested_blocks_depth_cap_and_static_protection(): void
    {
        $validator = new PageValidator(
            new InMemorySectionSchemaRepository,
            new RichTextSanitizer(new UrlSettingValidator),
            new UrlSettingValidator,
        );

        $engine = new PatchEngine;
        $page = PageSchema::emptyPage('page');

        $applied = $engine->apply($page, [
            ['op' => 'add_section', 'id' => 'hero_1', 'type' => 'hero', 'settings' => []],
            ['op' => 'add_block', 'section' => 'hero_1', 'id' => 'title_static', 'type' => 'heading', 'static' => true, 'settings' => ['text' => 'Title']],
            ['op' => 'add_block', 'section' => 'hero_1', 'id' => 'grp_1', 'type' => 'group', 'settings' => []],
            ['op' => 'add_block', 'section' => 'hero_1', 'parent_path' => ['grp_1'], 'id' => 'btn_1', 'type' => 'heading', 'settings' => ['text' => 'Nested']],
        ]);

        $this->assertSame('Nested', $applied->content['sections']['hero_1']['blocks']['grp_1']['blocks']['btn_1']['settings']['text']);
        $this->assertSame([], $validator->validate($applied->content));

        // Static block cannot be removed
        try {
            $engine->apply($applied->content, [
                ['op' => 'remove', 'section' => 'hero_1', 'block' => 'title_static'],
            ]);
            $this->fail('Expected PagePatchException when removing static block.');
        } catch (PagePatchException $e) {
            $this->assertStringContainsString('Static block', $e->getMessage());
        }

        // Depth > 8 is rejected by PageValidator
        $deep = ['type' => 'group', 'settings' => []];
        for ($i = 0; $i < PageSchema::MAX_BLOCK_DEPTH + 1; $i++) {
            $deep = [
                'type' => 'group',
                'settings' => [],
                'blocks' => ["lvl_{$i}" => $deep],
                'block_order' => ["lvl_{$i}"],
            ];
        }
        $tooDeepPage = PageSchema::emptyPage('page');
        $tooDeepPage['sections']['s1'] = ['type' => 'hero', 'settings' => [], 'blocks' => ['root' => $deep], 'block_order' => ['root']];
        $tooDeepPage['order'] = ['s1'];

        $issues = $validator->validate($tooDeepPage);
        $rules = array_map(static fn ($issue): string => $issue->rule, $issues);
        $this->assertContains('max_block_depth', $rules);
    }

    public function test_liquid_renderer_supports_regions_nested_blocks_static_blocks_and_dynamic_sources(): void
    {
        $storage = $this->makeInMemoryStorage($this->sampleThemeFiles());
        $dropRegistry = new DropRegistry;

        $dropRegistry->define(
            name: 'course',
            dropClass: SampleCourseDrop::class,
            resolver: static fn (RenderRequest $req): SampleCourseDrop => new SampleCourseDrop('Liquid Mastery', 199),
            description: 'Course dynamic source',
            fields: ['title', 'price'],
            themes: ['aurora'],
        );

        $dropRegistry->define(
            name: 'other_theme_secret',
            dropClass: SampleCourseDrop::class,
            resolver: static fn (RenderRequest $req): SampleCourseDrop => new SampleCourseDrop('Hidden', 0),
            themes: ['other-theme'],
        );

        $tokenResolver = new ThemeTokenResolver;
        $renderer = new WebLiquidRenderer(
            packageLoader: new ThemePackageLoader,
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            platformBlocks: new PlatformBlockRegistry,
            richTextSanitizer: new RichTextSanitizer(new UrlSettingValidator),
            themeStorage: $storage,
            themeCompiler: new ThemeCompiler(new SettingTypeRegistry),
            dropRegistry: $dropRegistry,
        );

        $request = new RenderRequest(
            mode: RenderMode::Editor,
            themeId: 'aurora',
            themeVersion: '1.0.0',
            themeDigest: 'sha256:test',
            themeFilesPath: 'storage://shared/aurora/1.0.0',
            themeSettingsSchema: [],
            page: [
                'schema_version' => '2.0',
                'layout' => 'page',
                'sections' => [
                    'hero_1' => [
                        'type' => 'hero',
                        'settings' => [],
                        'blocks' => [
                            'hero_title' => [
                                'type' => 'heading',
                                'static' => true,
                                'settings' => ['text' => '@course.title'],
                            ],
                            'grp_1' => [
                                'type' => 'group',
                                'settings' => [],
                                'blocks' => [
                                    'nested_h' => [
                                        'type' => 'heading',
                                        'settings' => ['text' => '@@pagekit'],
                                    ],
                                ],
                                'block_order' => ['nested_h'],
                            ],
                        ],
                        'block_order' => ['hero_title', 'grp_1'],
                    ],
                ],
                'order' => ['hero_1'],
            ],
        );

        $result = $renderer->render($request);

        // Multi-section region rendered via {% region 'header' %}
        $this->assertStringContainsString('<!--BEGIN region: header-->', $result->html);
        $this->assertStringContainsString('Promo Banner', $result->html);
        $this->assertStringContainsString('Site Nav', $result->html);

        // Colon-prefixed section attribute matching BlockManifest & Vue
        $this->assertStringContainsString('data-block-type="section:hero"', $result->html);

        // Static block placed via {% content_for 'block', type: 'heading', id: 'hero_title' %}
        // resolved @course.title from theme-scoped DropRegistry
        $this->assertStringContainsString('data-block-static="true"', $result->html);
        $this->assertStringContainsString('Liquid Mastery', $result->html);

        // Nested container block rendered via {% content_for 'blocks' %} with @@ unescaped to @pagekit
        $this->assertStringContainsString('class="grp"', $result->html);
        $this->assertStringContainsString('@pagekit', $result->html);

        // Security invariant: arbitrary non-Drop PHP objects cannot be traversed by DynamicSourceResolver
        $resolver = new DynamicSourceResolver;
        $unsafeObj = new class
        {
            public string $secret = 'leaked';
        };
        $this->assertNull($resolver->resolveValue('@unsafe.secret', ['unsafe' => $unsafeObj]));
    }

    /**
     * @return array<string, string>
     */
    private function sampleThemeFiles(): array
    {
        return [
            'theme.json' => json_encode([
                'name' => 'Aurora',
                'slug' => 'aurora',
                'semver' => '1.0.0',
                'schema_version' => '2.0',
                'min_platform_version' => '1.0.0',
            ], JSON_THROW_ON_ERROR),
            'layouts/page.liquid' => "<!doctype html><html><body>{% region 'header' %}<main>{% content_for_sections %}</main></body></html>",
            'regions/header.json' => json_encode([
                'id' => 'header',
                'name' => 'Header',
                'sections' => [
                    'promo_1' => ['type' => 'banner', 'settings' => ['text' => 'Promo Banner']],
                    'nav_1' => ['type' => 'banner', 'settings' => ['text' => 'Site Nav']],
                ],
                'order' => ['promo_1', 'nav_1'],
            ], JSON_THROW_ON_ERROR),
            'sections/banner/schema.json' => json_encode([
                'type' => 'banner',
                'name' => 'Banner',
                'settings' => [
                    ['id' => 'text', 'type' => 'text', 'label' => 'Text', 'default' => 'Banner'],
                ],
            ], JSON_THROW_ON_ERROR),
            'sections/banner/web.liquid' => '<div {{ section.editor_attributes }}>{{ section.settings.text }}</div>',
            'sections/hero/schema.json' => json_encode([
                'type' => 'hero',
                'name' => 'Hero',
                'settings' => [],
                'blocks' => [['type' => '@theme']],
                'presets' => [
                    [
                        'name' => 'Hero',
                        'blocks' => [
                            ['type' => 'group', 'blocks' => [['type' => 'heading', 'settings' => ['text' => 'Hi']]]],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'sections/hero/web.liquid' => "<section {{ section.editor_attributes }}>{% content_for 'block', type: 'heading', id: 'hero_title' %}{% content_for 'blocks' %}</section>",
            'blocks/heading/schema.json' => json_encode([
                'type' => 'heading',
                'name' => 'Heading',
                'icon' => '<svg data-icon="heading"></svg>',
                'preview' => ['settings' => ['text' => 'Preview Heading']],
                'settings' => [
                    ['id' => 'text', 'type' => 'text', 'label' => 'Text', 'default' => 'Heading'],
                ],
            ], JSON_THROW_ON_ERROR),
            'blocks/heading/web.liquid' => '<h2 {{ block.editor_attributes }}>{{ block.settings.text }}</h2>',
            'blocks/group/schema.json' => json_encode([
                'type' => 'group',
                'name' => 'Group',
                'blocks' => [['type' => '@theme']],
                'settings' => [],
            ], JSON_THROW_ON_ERROR),
            'blocks/group/web.liquid' => "<div class=\"grp\" {{ block.editor_attributes }}>{% content_for 'blocks' %}</div>",
        ];
    }

    /**
     * @param  array<string, string>  $files
     */
    private function makeInMemoryStorage(array $files): ThemeStorage
    {
        return new class($files) implements ThemeStorage
        {
            /** @param array<string, string> $files */
            public function __construct(private readonly array $files) {}

            public function getTheme(string|int|null $tenantId, string $themeId, ?string $version = null): ?ThemeDescriptor
            {
                return new ThemeDescriptor($themeId, $version ?? '1.0.0', 'Aurora', 'sha256:test', null, true);
            }

            public function listThemes(string|int|null $tenantId): array
            {
                return [];
            }

            public function listVersions(string|int|null $tenantId, string $themeId): array
            {
                return ['1.0.0'];
            }

            public function getSectionSchemas(string|int|null $tenantId, string $themeId, string $version): array
            {
                return [];
            }

            public function getSettingsSchema(string|int|null $tenantId, string $themeId, string $version): array
            {
                return [];
            }

            public function getTemplate(string|int|null $tenantId, string $themeId, string $version, string $relativePath): ?string
            {
                return $this->files[$relativePath] ?? null;
            }

            public function listFiles(string|int|null $tenantId, string $themeId, string $version): array
            {
                return $this->files;
            }

            public function fingerprint(string|int|null $tenantId, string $themeId, string $version): string
            {
                return 'sha256:test';
            }
        };
    }
}

final class SampleCourseDrop extends Drop
{
    public function __construct(
        public readonly string $title,
        public readonly int $price,
    ) {}
}
