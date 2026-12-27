<?php

namespace PagekitStudio\Liquid;

use Keepsuit\Liquid\Drop;

/**
 * Safely resolves `@path.to.value` dynamic source bindings against whitelisted
 * Liquid Drops and parent-shared context maps.
 *
 * Security invariants:
 * - Only traverses arrays and `Keepsuit\Liquid\Drop` instances (never arbitrary PHP objects or closures).
 * - Escaped leading `@@` unescapes to a literal `@` (e.g., `@@handle` -> `@handle`).
 * - Unresolved paths return `null` without leaking internal exception details.
 */
final class DynamicSourceResolver
{
    private const MAX_SEGMENTS = 12;

    /**
     * Resolve dynamic source references across all settings in a map.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    public function resolveSettings(array $settings, array $scope): array
    {
        $resolved = [];

        foreach ($settings as $key => $value) {
            $resolved[$key] = $this->resolveValue($value, $scope);
        }

        return $resolved;
    }

    /**
     * Resolve a single setting value if it uses `@path.to.value` syntax.
     *
     * @param  array<string, mixed>  $scope
     */
    public function resolveValue(mixed $value, array $scope): mixed
    {
        if (! is_string($value) || $value === '' || $value[0] !== '@') {
            return $value;
        }

        if (str_starts_with($value, '@@')) {
            return substr($value, 1);
        }

        $path = substr($value, 1);

        if ($path === '' || preg_match('/^[a-zA-Z0-9_.-]+$/', $path) !== 1) {
            return $value;
        }

        $segments = explode('.', $path);

        if (count($segments) > self::MAX_SEGMENTS) {
            return null;
        }

        $rootKey = array_shift($segments);

        if ($rootKey === null || ! array_key_exists($rootKey, $scope)) {
            return null;
        }

        $current = $scope[$rootKey];

        foreach ($segments as $segment) {
            $current = $this->step($current, $segment);

            if ($current === null) {
                return null;
            }
        }

        return $this->unwrapScalarOrArray($current);
    }

    /**
     * Resolve a section or container block's `provides` map into child-scoped context variables.
     *
     * Example: `"provides": { "card_tone": "settings.tone", "featured": "@offer" }`
     *
     * @param  array<string, string>  $provides
     * @param  array<string, mixed>  $nodeSettings
     * @param  array<string, mixed>  $parentScope
     * @return array<string, mixed>
     */
    public function resolveProvides(array $provides, array $nodeSettings, array $parentScope): array
    {
        $shared = [];
        $localScope = array_merge($parentScope, ['settings' => $nodeSettings]);

        foreach ($provides as $alias => $expression) {
            if (! is_string($alias) || $alias === '' || ! is_string($expression) || $expression === '') {
                continue;
            }

            $lookup = str_starts_with($expression, '@') ? $expression : '@'.$expression;
            $val = $this->resolveValue($lookup, $localScope);

            if ($val !== null) {
                $shared[$alias] = $val;
            }
        }

        return $shared;
    }

    private function step(mixed $current, string $segment): mixed
    {
        if (is_array($current)) {
            if (array_key_exists($segment, $current)) {
                return $current[$segment];
            }

            if (ctype_digit($segment) && array_key_exists((int) $segment, $current)) {
                return $current[(int) $segment];
            }

            return null;
        }

        if ($current instanceof Drop) {
            try {
                return $current->__get($segment);
            } catch (\Throwable) {
                return null;
            }
        }

        // Security invariant: never traverse arbitrary non-Drop PHP objects
        return null;
    }

    private function unwrapScalarOrArray(mixed $value): mixed
    {
        if (is_scalar($value) || is_array($value) || $value === null || $value instanceof Drop) {
            return $value;
        }

        return null;
    }
}
