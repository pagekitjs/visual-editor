<?php

namespace PagekitStudio\Themes;

use Keepsuit\Liquid\Environment;
use PagekitStudio\Data\ThemePackage;

/**
 * Single source of truth for compiling a theme's canonical token stylesheet.
 *
 * Used identically by initial layout rendering (`content_for_header`) and live
 * Studio theme-settings updates so the two outputs can never drift.
 */
final class ThemeStyles
{
    public function __construct(
        private readonly ThemeTokenCssGenerator $cssGenerator,
    ) {}

    /**
     * Compile `:root` `css_var` tokens plus the theme's derived token snippet
     * (`manifest.tokens.derive`, or `snippets/theme-styles.liquid` when present).
     *
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $settingsOverrides
     * @param  array<string, mixed>  $sharedDrops
     * @param  array<string, mixed>  $registers
     */
    public function compile(
        ThemePackage $package,
        array $settingsSchema,
        array $settingsOverrides,
        Environment $env,
        array $sharedDrops,
        array $registers = [],
    ): string {
        $manifest = $package->themeManifest();
        $rootCss = $this->cssGenerator->generateRootCss($settingsSchema, $settingsOverrides, $manifest->tokens);

        $snippetPath = $this->resolveDeriveSnippetPath($package, $manifest);

        if ($snippetPath === null) {
            return $this->sanitize($rootCss);
        }

        $snippetName = substr($snippetPath, strlen('snippets/'), -strlen('.liquid'));
        $ctx = $env->newRenderContext(staticData: $sharedDrops);

        foreach ($registers as $key => $value) {
            $ctx->setRegister($key, $value);
        }

        $derivedCss = trim($env->parseString("{% render '{$snippetName}', theme: theme %}")->render($ctx));

        return $this->sanitize(trim($rootCss."\n".$derivedCss));
    }

    private function resolveDeriveSnippetPath(ThemePackage $package, ThemeManifest $manifest): ?string
    {
        if ($manifest->tokensDerive !== null) {
            $normalized = ltrim(str_replace('\\', '/', $manifest->tokensDerive), '/');

            if (! str_starts_with($normalized, 'snippets/')) {
                $normalized = 'snippets/'.$normalized;
            }

            if (! str_ends_with($normalized, '.liquid')) {
                $normalized .= '.liquid';
            }

            return isset($package->files[$normalized]) ? $normalized : null;
        }

        return isset($package->files['snippets/theme-styles.liquid'])
            ? 'snippets/theme-styles.liquid'
            : null;
    }

    private function sanitize(string $css): string
    {
        return trim((string) preg_replace('/<\s*\/\s*style\b[^>]*>/i', '', $css));
    }
}
