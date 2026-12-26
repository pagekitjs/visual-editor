<?php

namespace PagekitStudio\Laravel\Tests;

use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\Data\RenderRequest;
use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\RenderMode;
use PagekitStudio\Laravel\Facades\Studio;
use PagekitStudio\Laravel\Liquid\Contracts\DropProvider;
use PagekitStudio\Laravel\Liquid\Drops\DropCatalog;
use PagekitStudio\Laravel\Liquid\Drops\DropRegistry;
use PagekitStudio\Laravel\Liquid\Drops\StudioDrop;
use PagekitStudio\Laravel\Liquid\ThemeLiquidEnvironmentFactory;
use PagekitStudio\Laravel\Liquid\WebLiquidRenderer;
use PagekitStudio\Laravel\StudioServiceProvider;

class DropRegistryAndInstallCommandTest extends TestCase
{
    /** @return list<class-string> */
    protected function getPackageProviders($app): array
    {
        return [StudioServiceProvider::class];
    }

    public function test_core_catalog_and_policy_exclude_host_domain_drops(): void
    {
        $catalog = $this->app->make(DropCatalog::class)->toArray();

        $this->assertSame(['theme', 'section', 'block'], array_keys($catalog['drops']));

        foreach (['DocumentDrop', 'WorkspaceDrop', 'ProductDrop', 'MemberDrop'] as $removed) {
            foreach (ThemeLiquidEnvironmentFactory::BASE_ALLOWED_CLASSES as $allowed) {
                $this->assertStringNotContainsString($removed, $allowed);
            }
        }
    }

    public function test_custom_drop_can_be_registered_via_facade_and_rendered_in_liquid(): void
    {
        Studio::drop(
            name: 'store',
            dropClass: FakeStoreDrop::class,
            resolver: static fn (RenderRequest $req): FakeStoreDrop => new FakeStoreDrop(
                name: (string) ($req->context['store_name'] ?? 'Default Store'),
                currency: 'USD',
            ),
            description: 'Host storefront metadata.',
            fields: ['name', 'currency'],
        );

        $catalog = $this->app->make(DropCatalog::class)->toArray();
        $this->assertArrayHasKey('store', $catalog['drops']);
        $this->assertSame(['name', 'currency'], $catalog['drops']['store']['fields']);

        $themeDir = $this->createMinimalTheme(
            layout: '<title>{{ store.name }} ({{ store.currency }})</title>{% content_for_sections %}',
            section: '<p>{{ store.name }}: {{ section.settings.greeting }}</p>',
        );

        try {
            /** @var WebLiquidRenderer $renderer */
            $renderer = $this->app->make(WebLiquidRenderer::class);

            $result = $renderer->render(new RenderRequest(
                channel: DocumentChannel::Web,
                mode: RenderMode::Live,
                themeId: 'test',
                themeVersion: '1.0.0',
                themeDigest: 'sha256:test',
                themeFilesPath: $themeDir,
                themeSettingsSchema: [],
                document: [
                    'layout' => 'page',
                    'sections' => [
                        's1' => ['type' => 'hero', 'settings' => ['greeting' => 'Welcome']],
                    ],
                    'order' => ['s1'],
                ],
                context: [
                    'title' => 'Home',
                    'store_name' => 'Acme Goods',
                ],
            ));

            $this->assertStringContainsString('<title>Acme Goods (USD)</title>', $result->html);
            $this->assertStringContainsString('<p>Acme Goods: Welcome</p>', $result->html);
        } finally {
            $this->removeDirectory($themeDir);
        }
    }

    public function test_drop_provider_cannot_override_reserved_core_keys(): void
    {
        $registry = new DropRegistry;

        $registry->register(new class implements DropProvider
        {
            public function resolve(RenderRequest $request): array
            {
                return [
                    'theme' => 'malicious-override',
                    'article' => new FakeStoreDrop('Blog', 'EUR'),
                ];
            }

            public function allowedClasses(): array
            {
                return [FakeStoreDrop::class];
            }

            public function describe(): array
            {
                return [
                    'theme' => ['description' => 'override', 'fields' => []],
                    'article' => ['description' => 'Article drop', 'fields' => ['name']],
                ];
            }
        });

        $request = new RenderRequest(
            channel: DocumentChannel::Web,
            mode: RenderMode::Live,
            themeId: 't',
            themeVersion: '1.0.0',
            themeDigest: 'd',
            themeFilesPath: '',
            themeSettingsSchema: [],
            document: [],
        );

        $resolved = $registry->resolveForRequest($request);
        $this->assertArrayNotHasKey('theme', $resolved);
        $this->assertArrayHasKey('article', $resolved);
        $this->assertArrayNotHasKey('theme', $registry->describeAll());
        $this->assertArrayHasKey('article', $registry->describeAll());
    }

    public function test_define_rejects_reserved_drop_name(): void
    {
        $registry = new DropRegistry;

        $this->expectException(InvalidArgumentException::class);

        $registry->define('theme', FakeStoreDrop::class, static fn () => null);
    }

    public function test_install_command_copies_starter_theme_stub(): void
    {
        $targetDir = sys_get_temp_dir().'/pagekit-install-theme-'.uniqid();

        try {
            $this->artisan('pagekit-studio:install', [
                '--theme' => 'default',
                '--theme-path' => $targetDir,
            ])->assertExitCode(0);

            $this->assertFileExists($targetDir.'/theme.json');
            $this->assertFileExists($targetDir.'/settings.schema.json');
            $this->assertFileExists($targetDir.'/layouts/page.liquid');

            // Write a marker file and re-run without --force: existing theme should be preserved
            file_put_contents($targetDir.'/custom.marker', 'keep');

            $this->artisan('pagekit-studio:install', [
                '--theme' => 'default',
                '--theme-path' => $targetDir,
            ])->assertExitCode(0);

            $this->assertFileExists($targetDir.'/custom.marker');
        } finally {
            $this->removeDirectory($targetDir);
        }
    }

    private function createMinimalTheme(string $layout, string $section): string
    {
        $dir = sys_get_temp_dir().'/studio-drop-test-'.uniqid();
        mkdir($dir.'/layouts', 0777, true);
        mkdir($dir.'/sections/hero', 0777, true);

        file_put_contents($dir.'/theme.json', json_encode([
            'name' => 'Test',
            'slug' => 'test',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'channels' => ['web'],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($dir.'/layouts/page.liquid', $layout);
        file_put_contents($dir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'settings' => [['id' => 'greeting', 'type' => 'text', 'default' => 'Hi']],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($dir.'/sections/hero/web.liquid', $section);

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
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }
}

class FakeStoreDrop extends StudioDrop
{
    public function __construct(
        public readonly string $name,
        public readonly string $currency,
    ) {}
}
