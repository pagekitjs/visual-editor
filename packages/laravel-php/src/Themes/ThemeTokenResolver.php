<?php

namespace PagekitStudio\Themes;

class ThemeTokenResolver
{
    /**
     * Resolve flat setting values and theme-namespaced CSS custom properties
     * by merging `settings.schema.json` defaults with per-workspace overrides.
     *
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $workspaceOverrides
     * @return array{values: array<string, mixed>, css_vars: array<string, string>}
     */
    public function resolve(
        array $settingsSchema,
        array $workspaceOverrides = [],
        ?TokenNamespace $tokens = null,
    ): array {
        $namespace = $tokens ?? TokenNamespace::default();
        $values = [];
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

                $id = $setting['id'];
                $default = $setting['default'] ?? null;
                $rawValue = array_key_exists($id, $workspaceOverrides) && $workspaceOverrides[$id] !== null && $workspaceOverrides[$id] !== ''
                    ? $workspaceOverrides[$id]
                    : $default;

                if ($rawValue === null) {
                    continue;
                }

                $values[$id] = $rawValue;

                $cssVar = $setting['css_var'] ?? null;

                if (is_string($cssVar) && $namespace->matches($cssVar)) {
                    $unit = is_string($setting['unit'] ?? null) ? $setting['unit'] : '';
                    $formatted = $this->formatCssValue($rawValue, $unit);

                    if ($formatted !== null) {
                        $cssVars[$cssVar] = $formatted;
                    }
                }
            }
        }

        return [
            'values' => $values,
            'css_vars' => $cssVars,
        ];
    }

    /**
     * Resolve a single scalar setting value with a fallback.
     *
     * @param  array<string, mixed>  $settingsSchema
     * @param  array<string, mixed>  $workspaceOverrides
     */
    public function value(
        array $settingsSchema,
        array $workspaceOverrides,
        string $id,
        string $fallback = '',
        ?TokenNamespace $tokens = null,
    ): string {
        $resolved = $this->resolve($settingsSchema, $workspaceOverrides, $tokens)['values'];

        if (! array_key_exists($id, $resolved) || ! is_scalar($resolved[$id])) {
            return $fallback;
        }

        return (string) $resolved[$id];
    }

    private function formatCssValue(mixed $value, string $unit): ?string
    {
        if (is_int($value) || is_float($value)) {
            return $value.$unit;
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        return $unit !== '' && is_numeric($trimmed) ? $trimmed.$unit : $trimmed;
    }
}
