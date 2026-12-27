<?php

namespace PagekitStudio\Laravel\Tests;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockRegistry;
use PagekitStudio\Laravel\Blocks\Sources\ThemeStorageBlockSource;
use PagekitStudio\Laravel\Storage\Drivers\CompositeThemeStorage;
use PagekitStudio\Laravel\Storage\Drivers\FilesystemThemeStorage;
use PagekitStudio\Laravel\Storage\Drivers\LocalDirectoryThemeStorage;

class FilesystemThemeStorageTest extends TestCase
{
    public function test_resolves_tenant_override_over_shared_theme_and_feeds_block_registry(): void
    {
        Storage::fake('themes_test');
        $storage = new FilesystemThemeStorage(Storage::disk('themes_test'));

        // Shared first-party theme
        $storage->putThemeVersion(
            tenantId: null,
            themeId: 'aurora',
            version: '1.0.0',
            name: 'Aurora Default',
            sectionSchemas: [
                'hero' => [
                    'type' => 'hero',
                    'name' => 'Shared Hero',
                    'settings' => [['id' => 'headline', 'type' => 'text', 'default' => 'Welcome']],
                ],
            ],
            settingsSchema: [['id' => 'color_bg', 'type' => 'color', 'default' => '#ffffff']],
            templates: ['sections/hero.liquid' => '<section>{{ section.settings.headline }}</section>'],
        );

        // Tenant A customizes aurora v1.0.0
        $storage->putThemeVersion(
            tenantId: 'tenant-a',
            themeId: 'aurora',
            version: '1.0.0',
            name: 'Aurora Tenant A Fork',
            sectionSchemas: [
                'hero' => [
                    'type' => 'hero',
                    'name' => 'Tenant A Hero',
                    'settings' => [['id' => 'headline', 'type' => 'text', 'default' => 'Acme Co']],
                ],
            ],
            templates: ['sections/hero.liquid' => '<section class="acme">{{ section.settings.headline }}</section>'],
        );

        $descA = $storage->getTheme('tenant-a', 'aurora', '1.0.0');
        $descB = $storage->getTheme('tenant-b', 'aurora', '1.0.0');

        $this->assertNotNull($descA);
        $this->assertFalse($descA->isShared);
        $this->assertSame('Aurora Tenant A Fork', $descA->name);

        $this->assertNotNull($descB);
        $this->assertTrue($descB->isShared);
        $this->assertSame('Aurora Default', $descB->name);

        $this->assertStringContainsString('class="acme"', (string) $storage->getTemplate('tenant-a', 'aurora', '1.0.0', 'sections/hero.liquid'));
        $this->assertStringNotContainsString('class="acme"', (string) $storage->getTemplate('tenant-b', 'aurora', '1.0.0', 'sections/hero.liquid'));

        // Wire into BlockRegistry via ThemeStorageBlockSource
        $registry = new BlockRegistry;
        $registry->register(new ThemeStorageBlockSource($storage));

        $manifestA = $registry->resolve(new BlockContext(themeId: 'aurora', themeVersion: '1.0.0', tenantId: 'tenant-a'));
        $manifestB = $registry->resolve(new BlockContext(themeId: 'aurora', themeVersion: '1.0.0', tenantId: 'tenant-b'));
        $manifestSharedLatest = $registry->resolve(new BlockContext(themeId: 'aurora'));

        $this->assertSame('Tenant A Hero', $manifestA->find('section:hero')?->name);
        $this->assertSame('Shared Hero', $manifestB->find('section:hero')?->name);
        $this->assertSame('Shared Hero', $manifestSharedLatest->find('section:hero')?->name);
    }

    public function test_rejects_path_traversal_attempts(): void
    {
        Storage::fake('themes_test');
        $storage = new FilesystemThemeStorage(Storage::disk('themes_test'));

        $storage->putThemeVersion(
            tenantId: null,
            themeId: 'aurora',
            version: '1.0.0',
            name: 'Aurora',
            sectionSchemas: ['hero' => ['type' => 'hero', 'name' => 'Hero']],
        );

        $this->expectException(InvalidArgumentException::class);
        $storage->getTemplate('tenant-a', 'aurora', '1.0.0', '../../.env');
    }

    public function test_composite_storage_falls_back_to_secondary_filesystem_driver(): void
    {
        Storage::fake('primary_disk');
        Storage::fake('secondary_disk');

        $primary = new FilesystemThemeStorage(Storage::disk('primary_disk'));
        $secondary = new FilesystemThemeStorage(Storage::disk('secondary_disk'));

        $secondary->putThemeVersion(
            tenantId: null,
            themeId: 'starter',
            version: '2.0.0',
            name: 'Starter Secondary',
            sectionSchemas: ['faq' => ['type' => 'faq', 'name' => 'FAQ']],
        );

        $composite = new CompositeThemeStorage($primary, $secondary);

        $theme = $composite->getTheme('tenant-1', 'starter', '2.0.0');
        $this->assertNotNull($theme);
        $this->assertSame('Starter Secondary', $theme->name);
        $this->assertArrayHasKey('faq', $composite->getSectionSchemas('tenant-1', 'starter', '2.0.0'));
        $this->assertArrayHasKey('sections/faq/schema.json', $composite->listFiles('tenant-1', 'starter', '2.0.0'));
    }

    public function test_local_directory_storage_reads_shared_theme_directory(): void
    {
        $root = sys_get_temp_dir().'/studio-theme-test-'.uniqid();
        $themeDir = $root.'/studio-default';
        mkdir($themeDir.'/sections/hero', 0777, true);
        file_put_contents($themeDir.'/theme.json', json_encode([
            'name' => 'Studio Default',
            'slug' => 'studio-default',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/sections/hero/schema.json', json_encode([
            'type' => 'hero',
            'name' => 'Hero',
            'settings' => [],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($themeDir.'/sections/hero/web.liquid', '<section>{{ section.settings.heading }}</section>');

        try {
            $local = new LocalDirectoryThemeStorage($root);

            $theme = $local->getTheme(null, 'studio-default');
            $this->assertNotNull($theme);
            $this->assertTrue($theme->isShared);

            $schemas = $local->getSectionSchemas(null, 'studio-default', $theme->version);
            $this->assertArrayHasKey('hero', $schemas);

            $files = $local->listFiles(null, 'studio-default', $theme->version);
            $this->assertArrayHasKey('theme.json', $files);
            $this->assertArrayHasKey('sections/hero/web.liquid', $files);
        } finally {
            @unlink($themeDir.'/sections/hero/web.liquid');
            @unlink($themeDir.'/sections/hero/schema.json');
            @rmdir($themeDir.'/sections/hero');
            @rmdir($themeDir.'/sections');
            @unlink($themeDir.'/theme.json');
            @rmdir($themeDir);
            @rmdir($root);
        }
    }
}
