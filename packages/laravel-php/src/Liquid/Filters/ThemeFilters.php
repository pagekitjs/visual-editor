<?php

namespace PagekitStudio\Liquid\Filters;

use Keepsuit\Liquid\Filters\FiltersProvider;
use PagekitStudio\Liquid\Drops\ColorDrop;
use PagekitStudio\Liquid\Drops\ThemeDrop;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Support\Color\ColorMath;

class ThemeFilters extends FiltersProvider
{
    public function safeLinkUrl(string $url): string
    {
        return (new UrlSettingValidator)->isValid($url) ? $url : '#';
    }

    public function assetUrl(string $path): string
    {
        $sanitized = ltrim(str_replace('\\', '/', $path), '/');

        if (str_starts_with($sanitized, 'assets/')) {
            $sanitized = substr($sanitized, strlen('assets/'));
        }

        if ($sanitized === '' || str_contains($sanitized, '..') || preg_match('/^[a-zA-Z0-9._\/-]+$/', $sanitized) !== 1) {
            return '';
        }

        $themeDrop = $this->context->get('theme');
        $rawThemeId = $this->context->getRegister('theme_id');

        if (! is_string($rawThemeId) || $rawThemeId === '') {
            $rawThemeId = $themeDrop instanceof ThemeDrop ? $themeDrop->id : 'default';
        }

        $rawDigest = $this->context->getRegister('theme_digest');

        if (! is_string($rawDigest) || $rawDigest === '') {
            $rawDigest = $themeDrop instanceof ThemeDrop ? $themeDrop->digest : 'default';
        }

        $safeTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawThemeId) ?: 'default';
        $safeDigest = preg_replace('/[^a-zA-Z0-9_-]/', '', str_replace('sha256:', '', $rawDigest)) ?: 'default';

        return "/_theme/{$safeTheme}/{$safeDigest}/assets/{$sanitized}";
    }

    public function stylesheetTag(string $url): string
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return '';
        }

        return '<link rel="stylesheet" href="'.htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">';
    }

    public function imageUrl(mixed $src, ?int $width = null, ?int $height = null): string
    {
        if (! is_string($src)) {
            return '';
        }

        $trimmed = trim($src);

        if ($trimmed === '' || preg_match('/^(javascript|data|vbscript):/i', $trimmed) === 1) {
            return '';
        }

        if ($width === null && $height === null) {
            return $trimmed;
        }

        $params = [];

        if ($width !== null && $width > 0) {
            $params['w'] = $width;
        }

        if ($height !== null && $height > 0) {
            $params['h'] = $height;
        }

        if ($params === []) {
            return $trimmed;
        }

        $separator = str_contains($trimmed, '?') ? '&' : '?';

        return $trimmed.$separator.http_build_query($params);
    }

    public function colorBrightness(mixed $color): float
    {
        $raw = $this->extractColorHex($color);

        return $raw !== null ? ColorMath::brightness($raw) : 0.0;
    }

    public function colorContrast(mixed $color1, mixed $color2): float
    {
        $raw1 = $this->extractColorHex($color1);
        $raw2 = $this->extractColorHex($color2);

        if ($raw1 === null || $raw2 === null) {
            return 1.0;
        }

        return ColorMath::contrastRatio($raw1, $raw2);
    }

    public function colorModify(mixed $color, string $channel, float|int $value): string
    {
        $raw = $this->extractColorHex($color);

        if ($raw === null) {
            return '';
        }

        return ColorMath::modify($raw, $channel, (float) $value);
    }

    public function colorToRgb(mixed $color): string
    {
        $raw = $this->extractColorHex($color);

        return $raw !== null ? ColorMath::toRgbComponents($raw) : '0, 0, 0';
    }

    /**
     * Emit `@font-face` rules for a self-hosted font family key from the registered font catalogue.
     */
    public function fontFace(mixed $fontKey): string
    {
        if (! is_string($fontKey) || trim($fontKey) === '') {
            return '';
        }

        $catalogue = $this->context->getRegister('font_catalogue');

        if (! is_array($catalogue)) {
            return '';
        }

        $key = strtolower(trim($fontKey));
        $entry = $catalogue[$key] ?? null;

        if (! is_array($entry) || ! is_string($entry['family'] ?? null) || ! is_array($entry['files'] ?? null)) {
            return '';
        }

        $family = str_replace(["'", '"', ';', '}', '{', '<', '>'], '', $entry['family']);
        $rules = [];

        foreach ($entry['files'] as $file) {
            if (! is_array($file) || ! is_string($file['url'] ?? null)) {
                continue;
            }

            $weight = is_scalar($file['weight'] ?? null) ? (string) $file['weight'] : '400';
            $style = is_string($file['style'] ?? null) ? $file['style'] : 'normal';
            $url = str_replace(["'", '"', ')', ';', '<', '>'], '', $file['url']);

            $rules[] = "@font-face { font-family: '{$family}'; font-style: {$style}; font-weight: {$weight}; font-display: swap; src: url('{$url}') format('woff2'); }";
        }

        return implode("\n", $rules);
    }

    /**
     * Convert a desktop pixel size into a fluid CSS `clamp()` expression.
     */
    public function fontSizeFluid(int|float|string $desktopPx, float $minScale = 0.72): string
    {
        $px = (float) $desktopPx;

        if ($px <= 0) {
            return '1rem';
        }

        $maxRem = round($px / 16, 4);
        $minPx = max(14.0, $px * max(0.5, min(1.0, $minScale)));
        $minRem = round($minPx / 16, 4);

        if ($minRem >= $maxRem) {
            return "{$maxRem}rem";
        }

        $vw = round(($px / 1280) * 100, 3);

        return "clamp({$minRem}rem, {$vw}vw, {$maxRem}rem)";
    }

    private function extractColorHex(mixed $color): ?string
    {
        if ($color instanceof ColorDrop) {
            return $color->hex;
        }

        if (is_string($color) && trim($color) !== '') {
            return trim($color);
        }

        return null;
    }
}
