<?php

namespace PagekitStudio\Liquid\Drops;

use Keepsuit\Liquid\Drop;
use PagekitStudio\Support\Color\ColorMath;
use PagekitStudio\Themes\TokenNamespace;
use Stringable;

class ColorDrop extends Drop implements Stringable
{
    public function __construct(
        public readonly string $css,
        public readonly string $hex,
        public readonly float $alpha = 1.0,
        public readonly float $brightness = 0.0,
        public readonly string $rgb = '0, 0, 0',
        public readonly ?string $palette_key = null,
    ) {}

    /**
     * Build a `ColorDrop` from a structured palette reference (`{"palette": "key"}`)
     * or a literal CSS color string (`#rrggbb`, `rgba(...)`, `transparent`).
     *
     * @param  array<string, string>  $palette
     */
    public static function fromValue(mixed $value, array $palette = [], ?TokenNamespace $tokens = null): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_array($value) && is_string($value['palette'] ?? null)) {
            $key = trim($value['palette']);

            if ($key === '' || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                return null;
            }

            $resolvedHex = isset($palette[$key]) && is_string($palette[$key])
                ? $palette[$key]
                : '#000000';
            $parsed = ColorMath::parse($resolvedHex);
            $alpha = $parsed['a'] ?? 1.0;
            $namespace = $tokens ?? TokenNamespace::default();

            return new self(
                css: $namespace->paletteVar($key, $resolvedHex),
                hex: $resolvedHex,
                alpha: $alpha,
                brightness: ColorMath::brightness($resolvedHex),
                rgb: ColorMath::toRgbComponents($resolvedHex),
                palette_key: $key,
            );
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        $parsed = ColorMath::parse($trimmed);

        if ($parsed === null) {
            return null;
        }

        $hex = $parsed['a'] === 0.0
            ? 'transparent'
            : ColorMath::toHex($parsed['r'], $parsed['g'], $parsed['b']);

        return new self(
            css: $trimmed,
            hex: $hex,
            alpha: $parsed['a'],
            brightness: ColorMath::brightness($trimmed),
            rgb: ColorMath::toRgbComponents($trimmed),
            palette_key: null,
        );
    }

    public function __toString(): string
    {
        return $this->css;
    }
}
