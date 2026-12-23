<?php

namespace PagekitStudio\Laravel\Tests;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Laravel\StudioServiceProvider;

final class ThemeAssetControllerTest extends TestCase
{
    private string $tempAssetsDir = '';

    protected function getPackageProviders($app): array
    {
        return [StudioServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempAssetsDir = sys_get_temp_dir().'/studio-assets-test-'.uniqid();
        mkdir($this->tempAssetsDir, 0777, true);
        file_put_contents($this->tempAssetsDir.'/base.css', 'body { color: black; }');
        file_put_contents($this->tempAssetsDir.'/theme.js', 'console.log("ok");');
        file_put_contents($this->tempAssetsDir.'/secret.php', '<?php echo "no";');

        $this->app['config']->set('pagekit-studio.theme_assets_path', $this->tempAssetsDir);
    }

    protected function tearDown(): void
    {
        @unlink($this->tempAssetsDir.'/base.css');
        @unlink($this->tempAssetsDir.'/theme.js');
        @unlink($this->tempAssetsDir.'/secret.php');
        @rmdir($this->tempAssetsDir);

        parent::tearDown();
    }

    public function test_serves_css_and_js_from_configured_theme_assets_path(): void
    {
        $css = $this->get('/_theme/abc123/assets/base.css');
        $css->assertOk();
        $css->assertHeader('Content-Type', 'text/css; charset=UTF-8');
        $css->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('body { color: black; }', $css->getContent());

        $js = $this->get('/_theme/abc123/assets/theme.js');
        $js->assertOk();
        $js->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $this->assertSame('console.log("ok");', $js->getContent());
    }

    public function test_blocks_disallowed_extensions_and_path_traversal(): void
    {
        $this->get('/_theme/abc123/assets/secret.php')->assertNotFound();
        $this->get('/_theme/abc123/assets/../composer.json')->assertNotFound();
        $this->get('/_theme/abc123/assets/missing.css')->assertNotFound();
    }
}
