<?php

namespace PagekitStudio\Themes;

use PagekitStudio\Settings\SettingTypeRegistry;

class ThemeTokenCssGenerator
{
    public function __construct(
        private readonly ThemeTokenResolver $resolver,
        private readonly SettingTypeRegistry $registry = new SettingTypeRegistry,
    ) {}

    /**
     * Compile generic `css_var`-annotated global theme settings into a safe
     * `:root { ... }` block using the theme's own `TokenNamespace`.
     *
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $workspaceOverrides
     */
    public function generateRootCss(
        array $settingsSchema,
        array $workspaceOverrides = [],
        ?TokenNamespace $tokens = null,
    ): string {
        $namespace = $tokens ?? TokenNamespace::default();
        $resolved = $this->resolver->resolve($settingsSchema, $workspaceOverrides, $namespace);
        $values = $resolved['values'];
        $cssVars = [];

        $groups = is_array($settingsSchema['groups'] ?? null)
            ? $settingsSchema['groups']
            : [$settingsSchema];

        foreach ($groups as $group) {
            if (! is_array($group) || ! is_array($group['settings'] ?? null)) {
                continue;
            }

            foreach ($group['settings'] as $setting) {
                if (! is_array($setting) || ! is_string($setting['id'] ?? null)) {
                    continue;
                }

                $cssVar = $setting['css_var'] ?? null;

                if (! is_string($cssVar) || ! $namespace->matches($cssVar)) {
                    continue;
                }

                $id = $setting['id'];

                if (! array_key_exists($id, $values)) {
                    continue;
                }

                $formatted = $this->registry->toCss($values[$id], $setting, $namespace);

                if ($formatted === null) {
                    continue;
                }

                $safeValue = $this->sanitizeCssValue($formatted);

                if ($safeValue !== null) {
                    $cssVars[$cssVar] = $safeValue;
                }
            }
        }

        if ($cssVars === []) {
            return '';
        }

        $lines = [':root {'];

        foreach ($cssVars as $name => $value) {
            $lines[] = "  {$name}: {$value};";
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function sanitizeCssValue(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/[;{}<>]|@import|expression\s*\(|javascript\s*:|vbscript\s*:|url\s*\(/i', $trimmed) === 1) {
            return null;
        }

        return $trimmed;
    }
}
