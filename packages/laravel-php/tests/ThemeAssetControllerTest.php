<?php

namespace PagekitStudio\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\StudioServiceProvider;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Storage\Drivers\LocalDirectoryThemeStorage;

final class ThemeAssetControllerTest extends TestCase
{
    private string $tempThemesRoot = '';

    protected function getPackageProviders($app): array
    {
        return [StudioServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempThemesRoot = sys_get_temp_dir().'/studio-assets-test-'.uniqid();
        mkdir($this->tempThemesRoot.'/alpha/assets', 0777, true);
        mkdir($this->tempThemesRoot.'/beta/assets', 0777, true);

        file_put_contents($this->tempThemesRoot.'/alpha/theme.json', json_encode([
            'name' => 'Alpha',
            'slug' => 'alpha',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->tempThemesRoot.'/alpha/assets/base.css', '/* alpha */ body { color: #111; }');
        file_put_contents($this->tempThemesRoot.'/alpha/assets/theme.js', 'console.log("alpha");');
        file_put_contents($this->tempThemesRoot.'/alpha/assets/photo.avif', 'fake-avif-bytes');
        file_put_contents($this->tempThemesRoot.'/alpha/assets/meta.json', '{"ok":true}');
        file_put_contents($this->tempThemesRoot.'/alpha/assets/secret.php', '<?php echo "no";');
        file_put_contents($this->tempThemesRoot.'/alpha/assets/page.html', '<script>alert(1)</script>');

        file_put_contents($this->tempThemesRoot.'/beta/theme.json', json_encode([
            'name' => 'Beta',
            'slug' => 'beta',
            'semver' => '1.0.0',
            'schema_version' => '2.0',
            'min_platform_version' => '2.0.0',
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->tempThemesRoot.'/beta/assets/base.css', '/* beta */ body { color: #222; }');

        $this->app->singleton(ThemeStorage::class, fn (): ThemeStorage => new LocalDirectoryThemeStorage($this->tempThemesRoot));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempThemesRoot)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->tempThemesRoot, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($items as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->tempThemesRoot);
        }

        parent::tearDown();
    }

    public function test_isolates_colliding_assets_by_theme_id_for_both_versioned_and_stable_routes(): void
    {
        $alphaVersioned = $this->get('/_theme/alpha/abc123/assets/base.css');
        $alphaVersioned->assertOk();
        $alphaVersioned->assertHeader('Content-Type', 'text/css; charset=UTF-8');
        $alphaVersioned->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('immutable', (string) $alphaVersioned->headers->get('Cache-Control'));
        $this->assertSame('/* alpha */ body { color: #111; }', $alphaVersioned->getContent());

        $betaVersioned = $this->get('/_theme/beta/def456/assets/base.css');
        $betaVersioned->assertOk();
        $this->assertSame('/* beta */ body { color: #222; }', $betaVersioned->getContent());

        // Stable route supports ETag / 304 and serves each theme's own file without collision
        $alphaStable = $this->get('/_theme/alpha/assets/base.css');
        $alphaStable->assertOk();
        $this->assertSame('/* alpha */ body { color: #111; }', $alphaStable->getContent());
        $etag = (string) $alphaStable->headers->get('ETag');
        $this->assertNotSame('', $etag);

        $notModified = $this->withHeaders(['If-None-Match' => $etag])->get('/_theme/alpha/assets/base.css');
        $notModified->assertStatus(304);

        $betaStable = $this->get('/_theme/beta/assets/base.css');
        $betaStable->assertOk();
        $this->assertSame('/* beta */ body { color: #222; }', $betaStable->getContent());
    }

    public function test_serves_widened_safe_extensions_and_blocks_php_html_and_traversal(): void
    {
        $avif = $this->get('/_theme/alpha/assets/photo.avif');
        $avif->assertOk();
        $avif->assertHeader('Content-Type', 'image/avif');

        $json = $this->get('/_theme/alpha/assets/meta.json');
        $json->assertOk();
        $json->assertHeader('Content-Type', 'application/json; charset=UTF-8');

        $this->get('/_theme/alpha/abc123/assets/secret.php')->assertNotFound();
        $this->get('/_theme/alpha/assets/page.html')->assertNotFound();
        $this->get('/_theme/alpha/abc123/assets/../theme.json')->assertNotFound();
        $this->get('/_theme/alpha/abc123/assets/missing.css')->assertNotFound();
        $this->get('/_theme/nonexistent/assets/base.css')->assertNotFound();
    }
}
