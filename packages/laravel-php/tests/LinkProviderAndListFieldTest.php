<?php

namespace PagekitStudio\Tests;

use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Blocks\SettingDefinition;
use PagekitStudio\Contracts\MenuResolver;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\TenantLinkProvider;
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
use PagekitStudio\Pages\PageSanitizer;
use PagekitStudio\Pages\PageValidator;
use PagekitStudio\Pages\RichTextSanitizer;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\DynamicSourceRegistry;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Rendering\SettingsHydrator;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Support\LinkProvider;
use PagekitStudio\Support\SingleTenantContext;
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

            public function transaction(TenantContext $tenant, string $pageId, callable $callback): mixed
            {
                return $callback($this->find($tenant, $pageId));
            }

            public function saveDraft(TenantContext $tenant, string $pageId, array $content, int $nextVersion): StoredPage
            {
                return $this->find($tenant, $pageId);
            }

            public function publish(TenantContext $tenant, string $pageId): StoredPage
            {
                return $this->find($tenant, $pageId);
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
            public function categories(TenantContext $tenant): array
            {
                return [
                    new LinkCategory(id: 'pages', label: 'Pages', icon: 'page'),
                    new LinkCategory(id: 'blogs', label: 'Blogs', icon: 'blog'),
                ];
            }

            public function links(TenantContext $tenant, string $category, string $query = ''): array
            {
                if ($category !== 'pages') {
                    return [];
                }

                return [
                    new LinkItem(id: 'p1', label: 'Contact', url: '/contact', category: 'pages', icon: 'page'),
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
                    label: 'Shipping FAQs',
                    category: 'faq_groups',
                    kind: 'faq',
                    icon: 'file',
                ),
            ],
            resolve: static fn (string $id, HydrationContext $ctx): array => [
                ['question' => 'When do orders ship?', 'answer' => 'Within 24 hours.'],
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
    }
}
