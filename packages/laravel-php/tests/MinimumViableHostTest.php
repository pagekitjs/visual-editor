<?php

namespace PagekitStudio\Tests;

use Closure;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Contracts\PageStore;
use PagekitStudio\Contracts\RenderContextProvider;
use PagekitStudio\Contracts\TenantContext;
use PagekitStudio\Contracts\ThemeSettingsStore;
use PagekitStudio\Data\StoredPage;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Laravel\StudioServiceProvider;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;

/**
 * P5 Acceptance Test — Minimum Viable Host:
 *
 * Proves a host application only needs ~40 lines of thin persistence ports
 * (`PageStore` + `ThemeSettingsStore`) to power the ENTIRE Studio API flow
 * (manifest, preview-frame, render-sections, state, ops, publish, theme-settings,
 * and `Studio::editor()` bootstrap).
 */
final class MinimumViableHostTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [StudioServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $themesRoot = dirname(__DIR__).'/resources/themes';
        $defaultThemeDir = $themesRoot.'/default';
        $homeTemplate = json_decode((string) file_get_contents($defaultThemeDir.'/templates/home.json'), true, 512, JSON_THROW_ON_ERROR);

        $app['config']->set('pagekit-studio.default_theme', 'default');
        $app['config']->set('pagekit-studio.default_theme_path', $defaultThemeDir);
        $app['config']->set('pagekit-studio.api_base_url', '/studio-api');

        $app->singleton(ThemeStorage::class, static fn (): ThemeStorage => new LocalDirectoryThemeStorage($themesRoot));
        $app->singleton(PageStore::class, static fn (): PageStore => new InMemoryPageStore([
            new StoredPage(
                id: 'page-home',
                title: 'Home',
                slug: 'home',
                status: 'draft',
                version: 1,
                draftContent: $homeTemplate,
                publicUrl: '/',
                editUrl: '/editor/page-home',
            ),
        ]));
        $app->singleton(ThemeSettingsStore::class, static fn (): ThemeSettingsStore => new InMemoryThemeSettingsStore);
    }

    protected function defineRoutes($router): void
    {
        Route::studio(prefix: 'studio-api', middleware: [], namePrefix: 'studio.api.');
    }

    public function test_bootstrap_link_categories_use_picker_overrides(): void
    {
        $this->app->instance(RenderContextProvider::class, new class implements RenderContextProvider
        {
            public function context(TenantContext $tenant, StoredPage $page): array
            {
                return [];
            }

            public function pickers(TenantContext $tenant, StoredPage $page): array
            {
                return ['products' => [['id' => 'original', 'url' => '/products/'.$page->id]]];
            }
        });

        $original = Studio::editor('page-home')->toArray();
        $overridden = Studio::editor('page-home', overrides: [
            'pickers' => ['products' => [['id' => 'override', 'url' => '/products/override']]],
        ])->toArray();
        $originalCategories = array_column($original['linkCategories'], 'items', 'id');
        $overriddenCategories = array_column($overridden['linkCategories'], 'items', 'id');

        $this->assertSame(['/products/page-home'], array_column($originalCategories['products'], 'url'));
        $this->assertSame(['/products/override'], array_column($overriddenCategories['products'], 'url'));
        $this->assertSame(['/'], array_column($overriddenCategories['pages'], 'url'));
    }

    public function test_minimum_viable_host_passes_entire_studio_api_and_editor_bootstrap_flow(): void
    {
        // 1. One-line Editor bootstrap via Studio::editor()
        $bootstrap = Studio::editor('page-home')->toArray();
        $this->assertSame('page-home', $bootstrap['page']['id']);
        $this->assertSame('/studio-api', $bootstrap['endpoints']['baseUrl']);
        $this->assertArrayNotHasKey('sections', $bootstrap['theme']);
        $this->assertNotEmpty($bootstrap['manifest']['blocks']);
        $this->assertLessThanOrEqual(
            153_600,
            strlen((string) json_encode([
                'manifest' => $bootstrap['manifest'],
                'settings_schema' => $bootstrap['theme']['settings_schema'],
            ])),
        );

        // 2. GET manifest (with ETag)
        $manifestRes = $this->getJson('/studio-api/page-home/manifest')->assertOk();
        $etag = (string) $manifestRes->headers->get('ETag');
        $this->withHeaders(['If-None-Match' => $etag])->get('/studio-api/page-home/manifest')->assertStatus(304);

        // 3. GET preview-frame
        $previewRes = $this->get('/studio-api/page-home/preview-frame')->assertOk();
        $previewRes->assertSee('Building Your Vision from the Ground Up', false);
        $previewRes->assertSee('data-hash-prefix="studio"', false);

        // 4. POST render-sections (including live theme token CSS parity)
        $renderRes = $this->postJson('/studio-api/page-home/render-sections', [
            'section_ids' => ['hero'],
            'settings' => ['logo_height' => 44],
        ])->assertOk();
        $this->assertArrayHasKey('hero', $renderRes->json('html'));
        $this->assertStringContainsString('--theme-logo-height: 44px;', implode("\n", $renderRes->json('css')));

        // 5. GET state
        $this->getJson('/studio-api/page-home/state')
            ->assertOk()
            ->assertJsonPath('data.version', 1);

        // 6. POST ops (optimistic concurrency + Draft validation)
        $this->postJson('/studio-api/page-home/ops', [
            'base_version' => 1,
            'ops' => [
                ['op' => 'set', 'path' => '/sections/hero/blocks/h_title/settings/text', 'value' => 'Updated by Minimum Host'],
            ],
        ])->assertOk()->assertJsonPath('version', 2);

        // Stale version returns 409 Conflict
        $this->postJson('/studio-api/page-home/ops', [
            'base_version' => 1,
            'ops' => [
                ['op' => 'set', 'path' => '/sections/hero/blocks/h_title/settings/text', 'value' => 'Stale'],
            ],
        ])->assertStatus(409);

        // 7. POST publish
        $this->postJson('/studio-api/page-home/publish')
            ->assertOk()
            ->assertJsonPath('status', 'published');

        // 8. PATCH theme-settings
        $this->patchJson('/studio-api/theme-settings', [
            'settings' => ['logo_height' => 50],
        ])->assertOk()->assertJsonPath('settings.logo_height', 50);
    }
}

final class InMemoryPageStore implements PageStore
{
    /** @var array<string, StoredPage> */
    private array $pages = [];

    /** @param list<StoredPage> $seed */
    public function __construct(array $seed)
    {
        foreach ($seed as $page) {
            $this->pages[$page->id] = $page;
        }
    }

    public function find(TenantContext $tenant, string $id): ?StoredPage
    {
        return $this->pages[$id] ?? null;
    }

    public function list(TenantContext $tenant): array
    {
        return array_values($this->pages);
    }

    public function transaction(TenantContext $tenant, string $id, Closure $callback): mixed
    {
        return $callback($this->find($tenant, $id));
    }

    public function saveDraft(TenantContext $tenant, string $id, array $content, int $expectedVersion): StoredPage
    {
        $cur = $this->pages[$id];

        return $this->pages[$id] = new StoredPage($cur->id, $cur->title, $cur->slug, $cur->status, $cur->version + 1, $content, $cur->publishedContent, date(DATE_ATOM), $cur->publicUrl, $cur->editUrl);
    }

    public function publish(TenantContext $tenant, string $id): StoredPage
    {
        $cur = $this->pages[$id];

        return $this->pages[$id] = new StoredPage($cur->id, $cur->title, $cur->slug, 'published', $cur->version, $cur->draftContent, $cur->draftContent, date(DATE_ATOM), $cur->publicUrl, $cur->editUrl);
    }
}

final class InMemoryThemeSettingsStore implements ThemeSettingsStore
{
    /** @var array<string, mixed> */
    private array $settings = [];

    public function get(TenantContext $tenant): array
    {
        return $this->settings;
    }

    public function put(TenantContext $tenant, array $settings): array
    {
        return $this->settings = array_merge($this->settings, $settings);
    }
}
