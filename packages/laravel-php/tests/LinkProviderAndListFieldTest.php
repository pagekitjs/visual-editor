<?php

namespace PagekitStudio\Tests;

use Closure;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\SettingDefinition;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Data\DynamicSourceItem;
use PagekitStudio\Data\LinkCategory;
use PagekitStudio\Data\LinkItem;
use PagekitStudio\Data\RenderRequest;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Laravel\StudioServiceProvider;
use PagekitStudio\Liquid\Drops\MenuDrop;
use PagekitStudio\Liquid\Drops\MenuItemDrop;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Liquid\WebLiquidRenderer;
use PagekitStudio\Pages\PageSanitizer;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Rendering\SettingsHydrator;
use PagekitStudio\Rendering\ThemeRuntime;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;
use PagekitStudio\Support\LinkProvider;
use PagekitStudio\Support\SingleTenantContext;
use PagekitStudio\Themes\ThemePackageLoader;
use PagekitStudio\Themes\ThemeStyles;
use PagekitStudio\Themes\ThemeTokenCssGenerator;
use PagekitStudio\Themes\ThemeTokenResolver;
use PagekitStudio\Themes\TokenNamespace;

final class LinkProviderAndListFieldTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [StudioServiceProvider::class];
    }

    public function test_list_setting_validates_nested_subfields_and_blocks_security_hazards(): void
    {
        $urlValidator = new UrlSettingValidator;
        $sanitizer = new RichTextSanitizer($urlValidator);
        $validator = new PageValidator($sanitizer, $urlValidator);

        $sectionSchemas = [
            'nav_section' => [
                'type' => 'nav_section',
                'settings' => [
                    [
                        'id' => 'menu_handle',
                        'type' => 'list',
                        'label' => 'Menu handle',
                        'max_items' => 2,
                        'item_schema' => [
                            ['id' => 'label', 'type' => 'text', 'label' => 'Label', 'required' => true, 'default' => 'Link'],
                            ['id' => 'url', 'type' => 'url', 'label' => 'Link'],
                        ],
                    ],
                ],
            ],
        ];

        $validPage = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                's1' => [
                    'type' => 'nav_section',
                    'settings' => [
                        'menu_handle' => [
                            ['label' => 'Home', 'url' => '#'],
                            ['label' => 'External', 'url' => 'https://example.com'],
                        ],
                    ],
                ],
            ],
            'order' => ['s1'],
        ];

        $this->assertSame([], $validator->strict()->validate($validPage, $sectionSchemas));

        $missingLabel = $validPage;
        unset($missingLabel['sections']['s1']['settings']['menu_handle'][0]['label']);
        $this->assertSame([], $validator->strict()->validate($missingLabel, $sectionSchemas));

        foreach ([null, ''] as $blankLabel) {
            $blankPage = $validPage;
            $blankPage['sections']['s1']['settings']['menu_handle'][0]['label'] = $blankLabel;
            $issues = $validator->strict()->validate($blankPage, $sectionSchemas);
            $this->assertCount(1, $issues);
            $this->assertSame('required', $issues[0]->rule);
        }

        $unsafePage = $validPage;
        $unsafePage['sections']['s1']['settings']['menu_handle'] = [
            ['label' => '<script>alert(1)</script>', 'url' => 'javascript:alert(1)'],
            ['label' => 'Two', 'url' => '/two'],
            ['label' => 'Three', 'url' => '/three'],
        ];

        $draftResult = $validator->forDraft()->check($unsafePage, $sectionSchemas);
        $errorRules = array_map(static fn ($i): string => $i->rule, $draftResult->errors);
        $warningRules = array_map(static fn ($i): string => $i->rule, $draftResult->warnings);

        $this->assertContains('disallowed_markup', $errorRules);
        $this->assertContains('unsafe_url', $errorRules);
        $this->assertContains('max_items', $warningRules);

        // PageSanitizer repairs unsafe nested URLs and scripts in-place
        $pageSanitizer = new PageSanitizer($sanitizer, $urlValidator);
        $sanitized = $pageSanitizer->sanitize($unsafePage, $sectionSchemas);
        $items = $sanitized['content']['sections']['s1']['settings']['menu_handle'];
        $this->assertSame('', $items[0]['url']);
        $this->assertStringNotContainsString('<script>', $items[0]['label']);
    }

    public function test_empty_dynamic_source_configuration_stays_enabled_and_serializes_as_an_object(): void
    {
        $registry = new SettingTypeRegistry;
        $definition = ['type' => 'list', 'id' => 'nav', 'label' => 'Navigation'];

        $decoded = json_decode('{"dynamic_source":{}}', true, flags: JSON_THROW_ON_ERROR);
        $serialized = SettingDefinition::fromArray($definition + $decoded)->toArray();
        $this->assertSame(['allow' => true], $serialized['dynamic_source']);

        foreach ([[], ['categories' => []], false] as $config) {
            $input = $definition + ['dynamic_source' => $config];
            $output = $registry->normalise($input);
            $this->assertSame($config === false ? false : ['allow' => true], $output['dynamic_source']);
        }

        $disabled = SettingDefinition::fromArray($definition + ['dynamic_source' => false])->toArray();
        $this->assertFalse($disabled['dynamic_source']);
    }

    public function test_list_setting_validates_and_hydrates_dynamic_source_binding(): void
    {
        $registry = new SettingTypeRegistry;
        $urlValidator = new UrlSettingValidator;
        $sanitizer = new RichTextSanitizer($urlValidator);
        $validator = new PageValidator($sanitizer, $urlValidator, $registry);

        $sectionSchemas = [
            'nav_section' => [
                'type' => 'nav_section',
                'settings' => [
                    [
                        'id' => 'menu_handle',
                        'type' => 'list',
                        'item_schema' => [
                            ['id' => 'label', 'type' => 'text'],
                            ['id' => 'url', 'type' => 'url'],
                        ],
                    ],
                ],
            ],
        ];

        $boundPage = [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                's1' => [
                    'type' => 'nav_section',
                    'settings' => [
                        'menu_handle' => [
                            '$source' => 'menu:main-menu',
                            'label' => 'Main Menu',
                            'category' => 'menu',
                        ],
                    ],
                ],
            ],
            'order' => ['s1'],
        ];

        $this->assertSame([], $validator->strict()->validate($boundPage, $sectionSchemas));

        $menuResolver = new class implements MenuResolver
        {
            public function resolve(array $handles, string $requestPath = '/'): array
            {
                return [
                    'main-menu' => new MenuDrop(
                        handle: 'main-menu',
                        title: 'Main Menu',
                        links: [
                            new MenuItemDrop(title: 'Home', url: '/', current: true, active: true),
                            new MenuItemDrop(title: 'Pricing', url: '/pricing', new_tab: true),
                        ],
                    ),
                ];
            }
        };

        $hydrator = new SettingsHydrator($registry);
        $context = new HydrationContext(
            palette: [],
            tokens: TokenNamespace::default(),
            requestPath: '/',
            request: new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'default',
                themeVersion: '1.0.0',
                themeDigest: 'abc',
                themeFilesPath: '',
                themeSettingsSchema: [],
                page: $boundPage,
            ),
            richTextSanitizer: $sanitizer,
            menuResolver: $menuResolver,
            dynamicSources: new DynamicSourceRegistry,
        );

        $hydrated = $hydrator->hydrate(
            $boundPage['sections']['s1']['settings'],
            $sectionSchemas['nav_section']['settings'],
            [],
            $context,
        );

        $this->assertIsArray($hydrated['menu_handle']);
        $this->assertCount(2, $hydrated['menu_handle']);
        $this->assertSame('Home', $hydrated['menu_handle'][0]['label']);
        $this->assertSame('/', $hydrated['menu_handle'][0]['url']);
        $this->assertTrue($hydrated['menu_handle'][0]['current']);
        $this->assertSame('Pricing', $hydrated['menu_handle'][1]['label']);
        $this->assertTrue($hydrated['menu_handle'][1]['new_tab']);
    }

    public function test_default_link_provider_serves_pages_and_picker_categories_with_search(): void
    {
        $tenant = new SingleTenantContext;
        $pageStore = new class implements PageStore
        {
            public function find(TenantContext $tenant, string $pageId): ?StoredPage
            {
                return $this->list($tenant)[0];
            }

            public function list(TenantContext $tenant): array
            {
                return [
                    new StoredPage('contact', 'Contact', 'contact', 'published', 1, [], publicUrl: '/contact'),
                    new StoredPage('privacy', 'Your Privacy Choices', 'privacy', 'published', 1, [], publicUrl: '/privacy'),
                ];
            }

            public function transaction(TenantContext $tenant, string $id, Closure $callback): mixed
            {
                return $callback($this->find($tenant, $id));
            }

            public function saveDraft(TenantContext $tenant, string $id, array $content, int $expectedVersion): StoredPage
            {
                return $this->find($tenant, $id);
            }

            public function publish(TenantContext $tenant, string $id): StoredPage
            {
                return $this->find($tenant, $id);
            }
        };

        $contextProvider = new class implements RenderContextProvider
        {
            public function context(TenantContext $tenant, StoredPage $page): array
            {
                return [];
            }

            public function pickers(TenantContext $tenant, StoredPage $page): array
            {
                return [
                    'page' => [
                        ['id' => 'host', 'label' => 'Host page', 'url' => '/host-page'],
                    ],
                    'collections' => [
                        ['id' => 'all', 'label' => 'All Products', 'url' => '/collections/all'],
                    ],
                    'media' => [
                        ['id' => 'img-1', 'label' => 'Hero', 'url' => '/media/hero.png'],
                    ],
                ];
            }
        };

        $provider = new LinkProvider($pageStore, $contextProvider);
        $categories = $provider->categories($tenant);

        $categoryIds = array_map(static fn (LinkCategory $c): string => $c->id, $categories);
        $this->assertSame(['pages', 'page', 'collections'], $categoryIds);
        $this->assertSame('page', $categories[0]->icon);
        $this->assertSame('collection', $categories[2]->icon);

        $this->assertEquals($categories[1]->items, $provider->links($tenant, 'page'));
        $this->assertSame('/host-page', $provider->links($tenant, 'page')[0]->url);

        $filteredPages = $provider->links($tenant, 'pages', 'privacy');
        $this->assertCount(1, $filteredPages);
        $this->assertSame('Your Privacy Choices', $filteredPages[0]->label);
        $this->assertSame('/privacy', $filteredPages[0]->url);
    }

    public function test_studio_controller_links_and_dynamic_sources_endpoints(): void
    {
        $this->app->singleton(TenantLinkProvider::class, static fn (): TenantLinkProvider => new class implements TenantLinkProvider
        {
            public function categories(TenantContext $tenant, ?StoredPage $page = null): array
            {
                return [
                    new LinkCategory(id: 'pages', label: 'Pages', icon: 'page'),
                    new LinkCategory(id: 'blogs', label: 'Blogs', icon: 'blog'),
                ];
            }

            public function links(TenantContext $tenant, string $category, string $query = '', ?StoredPage $page = null): array
            {
                if ($category !== 'pages') {
                    return [];
                }

                return [
                    new LinkItem(
                        id: 'p1',
                        label: $page !== null ? "Contact ({$page->id})" : 'Contact',
                        url: '/contact',
                        category: 'pages',
                        icon: 'page',
                    ),
                ];
            }
        });

        Studio::dynamicSource(
            id: 'faq_groups',
            label: 'FAQ Groups',
            list: static fn (TenantContext $tenant, string $q): array => [
                new DynamicSourceItem(
                    id: 'shipping',
                    source: 'faq_groups:shipping',
                    label: $q !== '' ? "{$tenant->id()}:{$q}" : 'Shipping FAQs',
                    category: 'faq_groups',
                    kind: 'faq',
                    icon: 'file',
                ),
            ],
            resolve: static fn (string $id, HydrationContext $ctx): array => [
                [
                    'question' => "FAQ {$id}",
                    'answer' => $ctx->tenant?->id() ?? 'none',
                ],
            ],
            kind: 'faq',
            icon: 'file',
        );

        Route::studio(prefix: 'studio-test', middleware: []);

        $this->getJson('/studio-test/links')
            ->assertOk()
            ->assertJsonPath('categories.0.id', 'pages')
            ->assertJsonPath('categories.1.icon', 'blog');

        $this->getJson('/studio-test/links?category=pages')
            ->assertOk()
            ->assertJsonPath('category', 'pages')
            ->assertJsonPath('items.0.label', 'Contact')
            ->assertJsonPath('items.0.url', '/contact');

        $this->getJson('/studio-test/dynamic-sources?kind=faq')
            ->assertOk()
            ->assertJsonPath('categories.0.id', 'faq_groups');

        $this->getJson('/studio-test/dynamic-sources?category=faq_groups&kind=menu')
            ->assertOk()
            ->assertJsonPath('items', []);

        $this->getJson('/studio-test/dynamic-sources?category=faq_groups')
            ->assertOk()
            ->assertJsonPath('items.0.source', 'faq_groups:shipping');

        // Mismatched kind filter must return empty items even when category is explicit
        $this->getJson('/studio-test/dynamic-sources?category=faq_groups&kind=menu')
            ->assertOk()
            ->assertJsonPath('items', []);
    }

    public function test_list_required_subfields_and_empty_dynamic_source_normalization(): void
    {
        $registry = new SettingTypeRegistry;
        $urlValidator = new UrlSettingValidator;
        $sanitizer = new RichTextSanitizer($urlValidator);
        $validator = new PageValidator($sanitizer, $urlValidator, $registry);

        $sectionSchemas = [
            'nav_section' => [
                'type' => 'nav_section',
                'settings' => [
                    [
                        'id' => 'items',
                        'type' => 'list',
                        'item_schema' => [
                            ['id' => 'label', 'type' => 'text', 'required' => true, 'default' => 'Link'],
                        ],
                    ],
                ],
            ],
        ];

        $makePage = static fn (array $items): array => [
            'schema_version' => '2.0',
            'layout' => 'page',
            'sections' => [
                's1' => ['type' => 'nav_section', 'settings' => ['items' => $items]],
            ],
            'order' => ['s1'],
        ];

        // Absent required subfield with default is allowed
        $this->assertSame([], $validator->strict()->validate($makePage([[]]), $sectionSchemas));

        // Explicit null or empty string must fail even when default is defined
        $nullIssues = $validator->strict()->validate($makePage([['label' => null]]), $sectionSchemas);
        $emptyIssues = $validator->strict()->validate($makePage([['label' => '']]), $sectionSchemas);
        $this->assertSame(['required'], array_map(static fn ($i): string => $i->rule, $nullIssues));
        $this->assertSame(['required'], array_map(static fn ($i): string => $i->rule, $emptyIssues));

        // Empty dynamic_source object stays enabled and round-trips as an object, not `[]`
        $normalisedEmpty = $registry->normalise(['id' => 'items', 'type' => 'list', 'dynamic_source' => []]);
        $this->assertSame(['allow' => true], $normalisedEmpty['dynamic_source']);

        $normalisedEmptyCats = $registry->normalise(['id' => 'items', 'type' => 'list', 'dynamic_source' => ['categories' => []]]);
        $this->assertSame(['allow' => true], $normalisedEmptyCats['dynamic_source']);

        $defFromEmpty = SettingDefinition::fromArray(['id' => 'items', 'type' => 'list', 'dynamic_source' => []]);
        $this->assertSame(['allow' => true], $defFromEmpty->toArray()['dynamic_source']);

        $defFalse = SettingDefinition::fromArray(['id' => 'items', 'type' => 'list', 'dynamic_source' => false]);
        $this->assertFalse($defFalse->toArray()['dynamic_source']);
    }

    public function test_link_provider_respects_page_scope_and_exact_page_picker_category(): void
    {
        $tenant = new SingleTenantContext;
        $pageA = new StoredPage('page-a', 'Page A', 'page-a', 'published', 1, [], publicUrl: '/page-a');
        $pageB = new StoredPage('page-b', 'Page B', 'page-b', 'published', 1, [], publicUrl: '/page-b');

        $pageStore = new class($pageA, $pageB) implements PageStore
        {
            public function __construct(private readonly StoredPage $a, private readonly StoredPage $b) {}

            public function find(TenantContext $tenant, string $id): ?StoredPage
            {
                return match ($id) {
                    'page-a' => $this->a,
                    'page-b' => $this->b,
                    default => null,
                };
            }

            public function list(TenantContext $tenant): array
            {
                return [$this->a, $this->b];
            }

            public function transaction(TenantContext $tenant, string $id, Closure $callback): mixed
            {
                return $callback($this->find($tenant, $id));
            }

            public function saveDraft(TenantContext $tenant, string $id, array $content, int $expectedVersion): StoredPage
            {
                return $this->a;
            }

            public function publish(TenantContext $tenant, string $id): StoredPage
            {
                return $this->a;
            }
        };

        $contextProvider = new class implements RenderContextProvider
        {
            public function context(TenantContext $tenant, StoredPage $page): array
            {
                return [];
            }

            public function pickers(TenantContext $tenant, StoredPage $page): array
            {
                return [
                    'page' => [
                        ['id' => 'host-1', 'label' => "Host {$page->id}", 'url' => "/host-{$page->id}"],
                    ],
                ];
            }
        };

        $provider = new LinkProvider($pageStore, $contextProvider);

        // Categories and refresh for `page` must consistently return page B's exact picker items
        $catsForB = $provider->categories($tenant, $pageB);
        $byId = [];
        foreach ($catsForB as $cat) {
            $byId[$cat->id] = $cat;
        }
        $this->assertSame('/host-page-b', $byId['page']->items[0]->url);
        $this->assertSame('/page-a', $byId['pages']->items[0]->url);

        $refreshedPage = $provider->links($tenant, 'page', '', $pageB);
        $this->assertSame('/host-page-b', $refreshedPage[0]->url);

        $refreshedPages = $provider->links($tenant, 'pages', '', $pageB);
        $this->assertSame('/page-a', $refreshedPages[0]->url);
    }

    public function test_dynamic_source_hydration_propagates_tenant_sanitizes_rows_and_hydrates_theme_settings(): void
    {
        $registry = new SettingTypeRegistry;
        $sanitizer = new RichTextSanitizer(new UrlSettingValidator);
        $dsRegistry = new DynamicSourceRegistry;
        $dsRegistry->define(
            id: 'items',
            label: 'Items',
            list: static fn (): array => [],
            resolve: static fn (string $id, HydrationContext $ctx): array => [
                ['label' => '<script>x</script>Safe', 'url' => 'javascript:alert(1)', 'tenant' => $ctx->tenant?->id()],
                ['label' => 'Second', 'url' => 'https://example.com/?one=1&two=2', 'tenant' => $ctx->tenant?->id()],
                ['label' => 'Third', 'url' => '/third', 'tenant' => $ctx->tenant?->id()],
            ],
        );

        $tenant = new class implements TenantContext
        {
            public function id(): string|int
            {
                return 'tenant-42';
            }

            public function can(string $ability, mixed $subject = null): bool
            {
                return true;
            }
        };
        $context = new HydrationContext(
            palette: [],
            tokens: TokenNamespace::default(),
            requestPath: '/',
            request: new RenderRequest(
                mode: RenderMode::Live,
                themeId: 'default',
                themeVersion: '1.0.0',
                themeDigest: 'abc',
                themeFilesPath: '',
                themeSettingsSchema: [],
                page: [],
                tenant: $tenant,
            ),
            richTextSanitizer: $sanitizer,
            dynamicSources: $dsRegistry,
        );

        $hydrator = new SettingsHydrator($registry);
        $hydrated = $hydrator->hydrate(
            ['nav' => ['$source' => 'items:main']],
            [[
                'id' => 'nav',
                'type' => 'list',
                'max_items' => 2,
                'item_schema' => [
                    ['id' => 'label', 'type' => 'text'],
                    ['id' => 'url', 'type' => 'url'],
                ],
            ]],
            [],
            $context,
        );

        $this->assertCount(2, $hydrated['nav']);
        $this->assertSame('tenant-42', $hydrated['nav'][0]['tenant']);
        $this->assertSame('', $hydrated['nav'][0]['url']);
        $this->assertStringNotContainsString('<script>', $hydrated['nav'][0]['label']);
        $this->assertSame('https://example.com/?one=1&two=2', $hydrated['nav'][1]['url']);
        $untyped = $hydrator->hydrate(
            ['nav' => ['$source' => 'items:main']],
            [['id' => 'nav', 'type' => 'list']],
            [],
            $context,
        );
        $this->assertSame('', $untyped['nav'][0]['url']);
        $this->assertSame('https://example.com/?one=1&two=2', $untyped['nav'][1]['url']);

        // Theme-level dynamic list settings also hydrate inside ThemeRuntime / Liquid
        $themesRoot = dirname(__DIR__).'/resources/themes';
        $tokenResolver = new ThemeTokenResolver;
        $runtime = new ThemeRuntime(
            packageLoader: new ThemePackageLoader(dirname(__DIR__)),
            tokenResolver: $tokenResolver,
            themeStyles: new ThemeStyles(new ThemeTokenCssGenerator($tokenResolver)),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            richTextSanitizer: $sanitizer,
            themeStorage: new LocalDirectoryThemeStorage($themesRoot),
            dynamicSourceRegistry: $dsRegistry,
            settingsHydrator: new SettingsHydrator($registry),
        );
        $themeRun = $runtime->open(new RenderRequest(
            mode: RenderMode::Live,
            themeId: 'default',
            themeVersion: '1.0.0',
            themeDigest: 'test-theme-list',
            themeFilesPath: $themesRoot.'/default',
            themeSettingsSchema: [
                'groups' => [[
                    'id' => 'navigation',
                    'settings' => [[
                        'id' => 'nav',
                        'type' => 'list',
                        'max_items' => 2,
                        'item_schema' => [
                            ['id' => 'label', 'type' => 'text'],
                            ['id' => 'url', 'type' => 'url'],
                        ],
                    ]],
                ]],
            ],
            page: [],
            settings: ['nav' => ['$source' => 'items:main']],
            tenant: $tenant,
        ));
        /** @var ThemeDrop $themeDrop */
        $themeDrop = $themeRun->sharedDrops['theme'];
        $this->assertIsArray($themeDrop->settings['nav']);
        $this->assertCount(2, $themeDrop->settings['nav']);
        $this->assertSame('tenant-42', $themeDrop->settings['nav'][0]['tenant']);
        $this->assertSame('', $themeDrop->settings['nav'][0]['url']);

        $renderer = new WebLiquidRenderer(
            packageLoader: new ThemePackageLoader(dirname(__DIR__)),
            tokenResolver: $tokenResolver,
            cssGenerator: new ThemeTokenCssGenerator($tokenResolver),
            liquidFactory: new ThemeLiquidEnvironmentFactory,
            richTextSanitizer: $sanitizer,
            themeStorage: new LocalDirectoryThemeStorage($themesRoot),
            dynamicSourceRegistry: $dsRegistry,
        );

        // Verify legacy saved header region (with fallback_links and no menu_handle) still renders,
        // while an explicitly empty menu_handle renders nothing
        $legacyRegion = [
            'id' => 'header',
            'sections' => [
                'h1' => [
                    'type' => 'header',
                    'settings' => [],
                    'blocks' => [
                        'm_legacy' => [
                            'type' => 'menu',
                            'settings' => [
                                'layout' => 'pill-glass',
                                'fallback_links' => "Legacy Home|/legacy-home\nLegacy Docs|/legacy-docs",
                            ],
                        ],
                        'm_bound' => [
                            'type' => 'menu',
                            'settings' => ['fallback_links' => '@theme.settings.legacy_links'],
                        ],
                        'm_empty' => [
                            'type' => 'menu',
                            'settings' => [
                                'layout' => 'inline',
                                'menu_handle' => [],
                                'fallback_links' => 'Should Not Render|/nope',
                            ],
                        ],
                    ],
                    'block_order' => ['m_legacy', 'm_bound', 'm_empty'],
                ],
            ],
            'order' => ['h1'],
        ];

        $result = $renderer->render(new RenderRequest(
            mode: RenderMode::Live,
            themeId: 'default',
            themeVersion: '1.0.0',
            themeDigest: 'test-legacy',
            themeFilesPath: $themesRoot.'/default',
            themeSettingsSchema: ['settings' => [['id' => 'legacy_links', 'type' => 'textarea']]],
            settings: ['legacy_links' => 'Bound Contact|/bound-contact'],
            page: ['schema_version' => '2.0', 'layout' => 'page', 'sections' => [], 'order' => []],
            regions: ['header' => $legacyRegion],
            tenant: $tenant,
        ));

        $this->assertStringContainsString('Legacy Home', $result->html);
        $this->assertStringContainsString('/legacy-home', $result->html);
        $this->assertStringContainsString('href="/bound-contact"', $result->html);
        $this->assertStringNotContainsString('Should Not Render', $result->html);
    }

    public function test_theme_settings_patch_sanitizes_shared_regions(): void
    {
        $stored = [];
        $this->app->singleton(ThemeSettingsStore::class, static function () use (&$stored): ThemeSettingsStore {
            return new class($stored) implements ThemeSettingsStore
            {
                /** @param array<string, mixed> $stored */
                public function __construct(private array &$stored) {}

                public function get(TenantContext $tenant): array
                {
                    return $this->stored;
                }

                public function put(TenantContext $tenant, array $settings): array
                {
                    return $this->stored = array_merge($this->stored, $settings);
                }
            };
        });

        Route::studio(prefix: 'studio-region-test', middleware: []);

        $response = $this->patchJson('/studio-region-test/theme-settings', [
            'settings' => [
                'regions' => [
                    'header' => [
                        'id' => 'header',
                        'sections' => [
                            'main_header' => [
                                'type' => 'header',
                                'settings' => [],
                                'blocks' => [
                                    'nav_1' => [
                                        'type' => 'menu',
                                        'settings' => [
                                            'menu_handle' => [
                                                ['label' => '<script>alert(1)</script>Home', 'url' => 'javascript:alert(1)'],
                                            ],
                                        ],
                                    ],
                                ],
                                'block_order' => ['nav_1'],
                            ],
                        ],
                        'order' => ['main_header'],
                    ],
                ],
            ],
        ])->assertOk();

        $savedItem = $response->json('settings.regions.header.sections.main_header.blocks.nav_1.settings.menu_handle.0');
        $this->assertSame('', $savedItem['url']);
        $this->assertStringNotContainsString('<script>', $savedItem['label']);
    }
}
