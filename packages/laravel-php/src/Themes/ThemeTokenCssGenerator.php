<?php

namespace PagekitStudio\Laravel\Themes;

use PagekitStudio\Laravel\Settings\SettingTypeRegistry;

class ThemeTokenCssGenerator
{
    public function __construct(
        private readonly ThemeTokenResolver $resolver,
        private readonly SettingTypeRegistry $registry = new SettingTypeRegistry,
    ) {}

    /**
     * Compile generic `css_var`-annotated global theme settings into a safe
     * `:root { --yp-*: ...; }` block. Derived palette, typography, button, and
     * background styles are authored in the theme's `snippets/theme-styles.liquid`.
     *
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $workspaceOverrides
     */
    public function generateRootCss(array $settingsSchema, array $workspaceOverrides = []): string
    {
        $resolved = $this->resolver->resolve($settingsSchema, $workspaceOverrides);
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

                if (! is_string($cssVar)) {
                    continue;
                }

                $safeName = $this->sanitizeVarName($cssVar);

                if ($safeName === null) {
                    continue;
                }

                $id = $setting['id'];

                if (! array_key_exists($id, $values)) {
                    continue;
                }

                $formatted = $this->registry->toCss($values[$id], $setting);

                if ($formatted === null) {
                    continue;
                }

                $safeValue = $this->sanitizeCssValue($formatted);

                if ($safeValue !== null) {
                    $cssVars[$safeName] = $safeValue;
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

    private function sanitizeVarName(string $name): ?string
    {
        $prefix = '--yp-';

        if (function_exists('app') && app()->bound('config')) {
            $configured = config('pagekit-studio.css_var_prefix');

            if (is_string($configured) && preg_match('/^--[a-z0-9-]+$/', $configured) === 1) {
                $prefix = $configured;
            }
        }

        return preg_match('/^'.preg_quote($prefix, '/').'[a-z0-9-]+$/', $name) === 1 ? $name : null;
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
