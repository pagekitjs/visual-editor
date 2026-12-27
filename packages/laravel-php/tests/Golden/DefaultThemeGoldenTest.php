<?php

namespace PagekitStudio\Tests\Golden;

use Orchestra\Testbench\TestCase;
use PagekitStudio\Enums\RenderMode;
use PagekitStudio\Tests\Support\GoldenRender;
use PHPUnit\Framework\Attributes\DataProvider;

final class DefaultThemeGoldenTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('pagekit-studio.css_var_prefix', '--theme-');
    }

    /**
     * @return array<string, array{string, RenderMode}>
     */
    public static function templateProvider(): array
    {
        $templates = ['home', 'about', 'projects', 'project-details', 'contact'];
        $cases = [];

        foreach ($templates as $template) {
            foreach ([RenderMode::Editor, RenderMode::Live] as $mode) {
                $cases["{$template}.{$mode->value}"] = [$template, $mode];
            }
        }

        return $cases;
    }

    #[DataProvider('templateProvider')]
    public function test_default_theme_template_matches_golden_snapshot(string $template, RenderMode $mode): void
    {
        $actual = GoldenRender::renderDefaultTemplate($template, $mode);

        GoldenRender::assertMatchesSnapshot($this, "{$template}.{$mode->value}.html", $actual);
    }
}
