<?php

namespace PagekitStudio\Themes;

use InvalidArgumentException;

/**
 * Single owner of a theme's CSS custom property prefix (e.g. `--theme-`, `--tw-`, `--brand-`).
 *
 * Every component that formats or validates theme-scoped CSS variables receives
 * this value object instead of reading global configuration or hardcoding a prefix.
 */
final readonly class TokenNamespace
{
    public const DEFAULT_PREFIX = '--theme-';

    public const PREFIX_PATTERN = '/^--[a-z][a-z0-9-]*-$/';

    private function __construct(
        private string $prefix,
    ) {}

    public static function default(): self
    {
        return new self(self::DEFAULT_PREFIX);
    }

    public static function fromString(string $prefix): self
    {
        if (! self::isValidPrefix($prefix)) {
            throw new InvalidArgumentException(
                "Invalid CSS token prefix '{$prefix}'. Expected pattern /^--[a-z][a-z0-9-]*-$/ (e.g. '--theme-').",
            );
        }

        return new self($prefix);
    }

    public static function tryFrom(?string $prefix): ?self
    {
        if ($prefix === null || ! self::isValidPrefix($prefix)) {
            return null;
        }

        return new self($prefix);
    }

    public static function isValidPrefix(string $prefix): bool
    {
        return preg_match(self::PREFIX_PATTERN, $prefix) === 1;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    /**
     * Build a full CSS custom property name, e.g. `name('logo-height')` => `--theme-logo-height`.
     */
    public function name(string $token): string
    {
        return $this->prefix.ltrim($token, '-');
    }

    /**
     * Build a palette CSS custom property name, e.g. `paletteName('foreground')` => `--theme-palette-foreground`.
     */
    public function paletteName(string $key): string
    {
        return $this->prefix.'palette-'.$key;
    }

    /**
     * Build a CSS `var(...)` expression for a token with an optional fallback value.
     */
    public function var(string $token, ?string $fallback = null): string
    {
        $name = $this->name($token);

        return $fallback !== null ? "var({$name}, {$fallback})" : "var({$name})";
    }

    /**
     * Build a CSS `var(...)` expression for a palette entry with an optional fallback value.
     */
    public function paletteVar(string $key, ?string $fallback = null): string
    {
        $name = $this->paletteName($key);

        return $fallback !== null ? "var({$name}, {$fallback})" : "var({$name})";
    }

    /**
     * Determine whether a CSS custom property name belongs to this theme's namespace.
     */
    public function matches(string $cssVarName): bool
    {
        return preg_match('/^'.preg_quote($this->prefix, '/').'[a-z0-9-]+$/', $cssVarName) === 1;
    }

    /**
     * Regex that strips `var(<prefix>..., <fallback>)` calls when linting stylesheets
     * for bare hex colors under opt-in `lint.token_prefix`.
     */
    public function varFallbackRegex(): string
    {
        return '/var\(\s*'.preg_quote($this->prefix, '/').'[a-z0-9-]+\s*,\s*[^)]+\)/i';
    }
}
