<?php

namespace PagekitStudio\Laravel\Support\Color;

final class ColorMath
{
    /**
     * Parse a hex (`#rgb`, `#rrggbb`, `#rrggbbaa`), `rgb(...)`, `rgba(...)`, or `transparent` string.
     *
     * @return array{r: int, g: int, b: int, a: float}|null
     */
    public static function parse(string $color): ?array
    {
        $trimmed = strtolower(trim($color));

        if ($trimmed === '' || $trimmed === 'transparent') {
            return ['r' => 0, 'g' => 0, 'b' => 0, 'a' => 0.0];
        }

        if (str_starts_with($trimmed, '#')) {
            $hex = substr($trimmed, 1);

            if (preg_match('/^[0-9a-f]{3}$/', $hex) === 1) {
                return [
                    'r' => (int) hexdec($hex[0].$hex[0]),
                    'g' => (int) hexdec($hex[1].$hex[1]),
                    'b' => (int) hexdec($hex[2].$hex[2]),
                    'a' => 1.0,
                ];
            }

            if (preg_match('/^[0-9a-f]{6}$/', $hex) === 1) {
                return [
                    'r' => (int) hexdec(substr($hex, 0, 2)),
                    'g' => (int) hexdec(substr($hex, 2, 2)),
                    'b' => (int) hexdec(substr($hex, 4, 2)),
                    'a' => 1.0,
                ];
            }

            if (preg_match('/^[0-9a-f]{8}$/', $hex) === 1) {
                return [
                    'r' => (int) hexdec(substr($hex, 0, 2)),
                    'g' => (int) hexdec(substr($hex, 2, 2)),
                    'b' => (int) hexdec(substr($hex, 4, 2)),
                    'a' => round(hexdec(substr($hex, 6, 2)) / 255, 4),
                ];
            }

            return null;
        }

        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})(?:\s*[,\/]\s*([0-9.]+))?\s*\)$/', $trimmed, $m) === 1) {
            return [
                'r' => max(0, min(255, (int) $m[1])),
                'g' => max(0, min(255, (int) $m[2])),
                'b' => max(0, min(255, (int) $m[3])),
                'a' => isset($m[4]) && $m[4] !== '' ? max(0.0, min(1.0, (float) $m[4])) : 1.0,
            ];
        }

        return null;
    }

    public static function toHex(int $r, int $g, int $b): string
    {
        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, $r)),
            max(0, min(255, $g)),
            max(0, min(255, $b)),
        );
    }

    public static function toRgbComponents(string $color): string
    {
        $parsed = self::parse($color);

        if ($parsed === null) {
            return '0, 0, 0';
        }

        return "{$parsed['r']}, {$parsed['g']}, {$parsed['b']}";
    }

    /**
     * Perceived brightness on a 0–255 scale (YIQ formula).
     */
    public static function brightness(string $color): float
    {
        $parsed = self::parse($color);

        if ($parsed === null) {
            return 0.0;
        }

        return round(($parsed['r'] * 299 + $parsed['g'] * 587 + $parsed['b'] * 114) / 1000, 2);
    }

    /**
     * WCAG 2.1 relative luminance (0.0–1.0).
     */
    public static function relativeLuminance(string $color): float
    {
        $parsed = self::parse($color);

        if ($parsed === null) {
            return 0.0;
        }

        $linear = static function (int $channel): float {
            $srgb = $channel / 255.0;

            return $srgb <= 0.03928
                ? $srgb / 12.92
                : (($srgb + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $linear($parsed['r'])
            + 0.7152 * $linear($parsed['g'])
            + 0.0722 * $linear($parsed['b']);
    }

    /**
     * WCAG 2.1 contrast ratio (1.0–21.0).
     */
    public static function contrastRatio(string $color1, string $color2): float
    {
        $l1 = self::relativeLuminance($color1);
        $l2 = self::relativeLuminance($color2);

        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return round(($lighter + 0.05) / ($darker + 0.05), 2);
    }

    /**
     * Modify a single channel (`alpha`, `red`, `green`, `blue`) and return a CSS color string.
     */
    public static function modify(string $color, string $channel, float $value): string
    {
        $parsed = self::parse($color);

        if ($parsed === null) {
            return $color;
        }

        $r = $parsed['r'];
        $g = $parsed['g'];
        $b = $parsed['b'];
        $a = $parsed['a'];

        match (strtolower($channel)) {
            'red' => $r = max(0, min(255, (int) round($value))),
            'green' => $g = max(0, min(255, (int) round($value))),
            'blue' => $b = max(0, min(255, (int) round($value))),
            'alpha' => $a = max(0.0, min(1.0, $value)),
            default => null,
        };

        if ($a < 1.0) {
            return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(sprintf('%.4F', $a), '0'), '.'));
        }

        return self::toHex($r, $g, $b);
    }
}
