<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Liquid\Drops\ColorDrop;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Themes\TokenNamespace;

final class ColorSettingType extends AbstractSettingType
{
    public const HEX_PATTERN = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';

    public const HEX_NO_ALPHA_PATTERN = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

    public const PALETTE_KEY_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public const COLOR_OR_VAR_PATTERN = '/^(#[0-9a-fA-F]{3,8}|var\(--[a-z][a-z0-9-]*\)|(?:rgba?|hsla?|oklch)\([^;{}<>]+\)|transparent)$/';

    public const UNSAFE_CSS_PATTERN = '/[;{}<>]|@import|expression\s*\(|javascript\s*:|vbscript\s*:|url\s*\(/i';

    public function __construct(
        private readonly string $typeName,
    ) {}

    public function name(): string
    {
        return $this->typeName;
    }

    public function normalise(array $definition): array
    {
        $out = parent::normalise($definition);

        if ($this->typeName === 'color_palette') {
            $out['min'] = isset($definition['min']) && is_numeric($definition['min']) ? (int) $definition['min'] : 2;
            $out['max'] = isset($definition['max']) && is_numeric($definition['max']) ? (int) $definition['max'] : 8;
        }

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if ($this->typeName === 'color_palette') {
            if (! is_array($value)) {
                return [new ValidationIssue($path, 'type', 'color_palette setting must be a map of named hex colors.')];
            }

            $min = isset($definition['min']) && is_numeric($definition['min']) ? (int) $definition['min'] : 2;
            $max = isset($definition['max']) && is_numeric($definition['max']) ? (int) $definition['max'] : 8;
            $issues = [];

            if (count($value) < $min || count($value) > $max) {
                $issues[] = new ValidationIssue($path, 'range', "Color palette must contain between {$min} and {$max} colors.");
            }

            foreach ($value as $key => $hex) {
                if (! is_string($key) || preg_match(self::PALETTE_KEY_PATTERN, $key) !== 1) {
                    $issues[] = new ValidationIssue("{$path}/{$key}", 'key_format', 'Palette keys must start with a lowercase letter and contain only a-z, 0-9, or _.');
                }

                if (! is_string($hex) || preg_match(self::HEX_NO_ALPHA_PATTERN, $hex) !== 1) {
                    $issues[] = new ValidationIssue("{$path}/{$key}", 'color_format', 'Palette colors must be 3- or 6-digit hex values without alpha.');
                }
            }

            return $issues;
        }

        if ($this->typeName === 'palette_color') {
            if (is_array($value)) {
                $key = $value['palette'] ?? null;

                if (! is_string($key) || preg_match(self::PALETTE_KEY_PATTERN, $key) !== 1) {
                    return [new ValidationIssue($path, 'palette_ref', 'Palette color reference must specify a valid palette key.')];
                }

                return [];
            }

            if (is_string($value)) {
                if (preg_match(self::UNSAFE_CSS_PATTERN, $value) === 1) {
                    return [new ValidationIssue($path, 'unsafe_css', 'Color value contains disallowed CSS syntax.')];
                }

                if ($value === '' || preg_match(self::COLOR_OR_VAR_PATTERN, $value) === 1) {
                    return [];
                }
            }

            return [new ValidationIssue($path, 'color_format', 'Palette color must be a palette reference {"palette":"key"}, valid CSS color, or transparent.')];
        }

        if ($this->typeName === 'gradient') {
            if (! is_string($value) && ! is_array($value)) {
                return [new ValidationIssue($path, 'type', "Setting of type 'gradient' must be a string or gradient object.")];
            }

            if (is_string($value) && preg_match(self::UNSAFE_CSS_PATTERN, $value) === 1) {
                return [new ValidationIssue($path, 'unsafe_css', 'Gradient contains disallowed CSS syntax.')];
            }

            return [];
        }

        if (! is_string($value)) {
            return [new ValidationIssue($path, 'type', "Setting of type 'color' must be a string.")];
        }

        if ($value !== '' && preg_match(self::UNSAFE_CSS_PATTERN, $value) === 1) {
            return [
                new ValidationIssue(
                    path: $path,
                    rule: 'unsafe_css',
                    message: 'Color value contains disallowed CSS syntax.',
                    suggestion: 'Remove semicolons, braces, angle brackets, or CSS expressions.',
                ),
            ];
        }

        if ($value !== '' && preg_match(self::COLOR_OR_VAR_PATTERN, $value) !== 1) {
            return [
                new ValidationIssue(
                    path: $path,
                    rule: 'color_format',
                    message: "Color '{$value}' must be a hex code, rgb/hsl/oklch function, transparent, or a var(--*) CSS custom property.",
                    suggestion: 'Use a hex color like #111827 or a CSS variable like var(--theme-color-primary).',
                ),
            ];
        }

        return [];
    }

    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        if ($this->typeName === 'palette_color') {
            if (is_array($value) && is_string($value['palette'] ?? null) && preg_match(self::PALETTE_KEY_PATTERN, $value['palette']) === 1) {
                return ($tokens ?? TokenNamespace::default())->paletteVar($value['palette']);
            }

            if (is_string($value) && $value !== '' && preg_match(self::UNSAFE_CSS_PATTERN, $value) !== 1 && preg_match(self::COLOR_OR_VAR_PATTERN, $value) === 1) {
                return $value;
            }

            return null;
        }

        if ($this->typeName === 'color' && is_string($value) && $value !== '') {
            if (preg_match(self::UNSAFE_CSS_PATTERN, $value) === 1) {
                return null;
            }

            return preg_match(self::COLOR_OR_VAR_PATTERN, $value) === 1
                ? $value
                : null;
        }

        return null;
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        if ($this->typeName === 'palette_color' && $value !== null && $value !== '') {
            return ColorDrop::fromValue($value, $context->palette, $context->tokens) ?? $value;
        }

        return $value;
    }

    public function validationRules(array $definition): array
    {
        $req = ($definition['required'] ?? false) === true ? 'required' : 'nullable';

        return match ($this->typeName) {
            'color_palette' => [$req, 'array'],
            'palette_color', 'gradient' => [$req],
            default => [$req, 'string'],
        };
    }

    public function ui(): array
    {
        return match ($this->typeName) {
            'palette_color' => ['field' => 'palette-color', 'props' => []],
            'color_palette' => ['field' => 'color-palette', 'props' => ['min', 'max']],
            'gradient' => ['field' => 'gradient', 'props' => []],
            default => ['field' => 'color', 'props' => []],
        };
    }
}
