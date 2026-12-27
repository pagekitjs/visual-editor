<?php

namespace PagekitStudio\Themes;

use PagekitStudio\Data\ThemeLintIssue;
use PagekitStudio\Pages\PageSchema;

/**
 * Typed representation of a theme's `theme.json` (v3 manifest).
 *
 * Encapsulates theme-owned conventions (`tokens`, `assets`, `lint`) so the
 * rendering engine and linter never rely on global host configuration.
 */
final readonly class ThemeManifest
{
    public const SEMVER_PATTERN = '/^\d+\.\d+\.\d+(-[a-zA-Z0-9.-]+)?$/';

    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    /**
     * @param  list<array{src: string, media?: string, delivery?: 'link'|'inline'}>  $assetStyles
     * @param  list<array{src: string, defer?: bool, async?: bool, module?: bool, delivery?: 'link'|'inline'}>  $assetScripts
     * @param  'link'|'inline'  $assetDelivery
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $name,
        public string $slug,
        public string $semver,
        public string $schemaVersion,
        public string $minPlatformVersion,
        public TokenNamespace $tokens,
        public ?string $tokensDerive = null,
        public array $assetStyles = [],
        public array $assetScripts = [],
        public string $assetDelivery = 'link',
        public bool $lintTokenPrefix = false,
        public bool $lintInlineScripts = false,
        public array $raw = [],
    ) {}

    /**
     * Parse a decoded `theme.json` array into a typed manifest with safe defaults.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $tokensConfig = is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
        $rawPrefix = is_string($tokensConfig['prefix'] ?? null) ? $tokensConfig['prefix'] : null;
        $tokens = TokenNamespace::tryFrom($rawPrefix) ?? TokenNamespace::default();

        $rawDerive = is_string($tokensConfig['derive'] ?? null) ? trim($tokensConfig['derive']) : null;
        $tokensDerive = $rawDerive !== null && $rawDerive !== '' ? $rawDerive : null;

        $assetsConfig = is_array($data['assets'] ?? null) ? $data['assets'] : [];
        $rawDelivery = $assetsConfig['delivery'] ?? 'link';
        $assetDelivery = $rawDelivery === 'inline' ? 'inline' : 'link';

        $styles = [];

        if (is_array($assetsConfig['styles'] ?? null)) {
            foreach ($assetsConfig['styles'] as $entry) {
                if (! is_array($entry) || ! is_string($entry['src'] ?? null) || trim($entry['src']) === '') {
                    continue;
                }

                $style = ['src' => trim($entry['src'])];

                if (is_string($entry['media'] ?? null) && trim($entry['media']) !== '') {
                    $style['media'] = trim($entry['media']);
                }

                if (($entry['delivery'] ?? null) === 'link' || ($entry['delivery'] ?? null) === 'inline') {
                    $style['delivery'] = $entry['delivery'];
                }

                $styles[] = $style;
            }
        }

        $scripts = [];

        if (is_array($assetsConfig['scripts'] ?? null)) {
            foreach ($assetsConfig['scripts'] as $entry) {
                if (! is_array($entry) || ! is_string($entry['src'] ?? null) || trim($entry['src']) === '') {
                    continue;
                }

                $script = ['src' => trim($entry['src'])];

                if (is_bool($entry['defer'] ?? null)) {
                    $script['defer'] = $entry['defer'];
                }

                if (is_bool($entry['async'] ?? null)) {
                    $script['async'] = $entry['async'];
                }

                if (is_bool($entry['module'] ?? null)) {
                    $script['module'] = $entry['module'];
                }

                if (($entry['delivery'] ?? null) === 'link' || ($entry['delivery'] ?? null) === 'inline') {
                    $script['delivery'] = $entry['delivery'];
                }

                $scripts[] = $script;
            }
        }

        $lintConfig = is_array($data['lint'] ?? null) ? $data['lint'] : [];

        return new self(
            name: is_string($data['name'] ?? null) && $data['name'] !== '' ? $data['name'] : 'Untitled Theme',
            slug: is_string($data['slug'] ?? null) && $data['slug'] !== '' ? $data['slug'] : 'theme',
            semver: is_string($data['semver'] ?? null) && $data['semver'] !== '' ? $data['semver'] : '1.0.0',
            schemaVersion: is_string($data['schema_version'] ?? null) ? $data['schema_version'] : PageSchema::VERSION,
            minPlatformVersion: is_string($data['min_platform_version'] ?? null) ? $data['min_platform_version'] : '1.0.0',
            tokens: $tokens,
            tokensDerive: $tokensDerive,
            assetStyles: $styles,
            assetScripts: $scripts,
            assetDelivery: $assetDelivery,
            lintTokenPrefix: ($lintConfig['token_prefix'] ?? false) === true,
            lintInlineScripts: ($lintConfig['inline_scripts'] ?? false) === true,
            raw: $data,
        );
    }

    /**
     * Validate a raw decoded `theme.json` array against the v3 manifest contract.
     *
     * @param  array<string, mixed>  $data
     * @return list<ThemeLintIssue>
     */
    public static function validate(array $data): array
    {
        $issues = [];
        $required = ['name', 'slug', 'semver', 'schema_version', 'min_platform_version'];

        foreach ($required as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === [] || $data[$field] === null) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: 'theme.json',
                    rule: 'manifest_required',
                    message: "Missing required manifest field '{$field}'.",
                );
            }
        }

        $slug = $data['slug'] ?? null;

        if (is_string($slug) && $slug !== '' && preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'invalid_slug',
                message: "Theme slug '{$slug}' must match /^[a-z0-9][a-z0-9-]{0,63}$/.",
            );
        }

        $semver = $data['semver'] ?? null;

        if (is_string($semver) && $semver !== '' && preg_match(self::SEMVER_PATTERN, $semver) !== 1) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'invalid_semver',
                message: "Theme semver '{$semver}' is not valid semantic versioning.",
            );
        }

        $minPlatform = $data['min_platform_version'] ?? null;

        if (is_string($minPlatform) && $minPlatform !== '' && preg_match(self::SEMVER_PATTERN, $minPlatform) !== 1) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'invalid_semver',
                message: "Theme min_platform_version '{$minPlatform}' is not valid semantic versioning.",
            );
        }

        if (array_key_exists('schema_version', $data) && $data['schema_version'] !== PageSchema::VERSION) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'schema_version',
                message: 'Theme schema_version must equal "'.PageSchema::VERSION.'".',
            );
        }

        if (array_key_exists('tokens', $data)) {
            if (! is_array($data['tokens'])) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: 'theme.json',
                    rule: 'invalid_tokens_section',
                    message: "Manifest 'tokens' section must be an object.",
                );
            } else {
                if (array_key_exists('prefix', $data['tokens'])) {
                    $prefix = $data['tokens']['prefix'];

                    if (! is_string($prefix) || ! TokenNamespace::isValidPrefix($prefix)) {
                        $issues[] = new ThemeLintIssue(
                            severity: 'error',
                            file: 'theme.json',
                            rule: 'invalid_token_prefix',
                            message: "Manifest 'tokens.prefix' must match /^--[a-z][a-z0-9-]*-$/ (e.g. '--theme-').",
                        );
                    }
                }

                if (array_key_exists('derive', $data['tokens']) && (! is_string($data['tokens']['derive']) || trim($data['tokens']['derive']) === '')) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: 'theme.json',
                        rule: 'invalid_tokens_derive',
                        message: "Manifest 'tokens.derive' must be a non-empty relative snippet path.",
                    );
                }
            }
        }

        if (array_key_exists('assets', $data)) {
            if (! is_array($data['assets'])) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: 'theme.json',
                    rule: 'invalid_assets_section',
                    message: "Manifest 'assets' section must be an object.",
                );
            } else {
                $assets = $data['assets'];

                if (array_key_exists('delivery', $assets) && ! in_array($assets['delivery'], ['link', 'inline'], true)) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: 'theme.json',
                        rule: 'invalid_asset_delivery',
                        message: "Manifest 'assets.delivery' must be 'link' or 'inline'.",
                    );
                }

                foreach (['styles', 'scripts'] as $bucket) {
                    if (! array_key_exists($bucket, $assets)) {
                        continue;
                    }

                    if (! is_array($assets[$bucket])) {
                        $issues[] = new ThemeLintIssue(
                            severity: 'error',
                            file: 'theme.json',
                            rule: 'invalid_asset_entry',
                            message: "Manifest 'assets.{$bucket}' must be a list of asset declarations.",
                        );

                        continue;
                    }

                    foreach ($assets[$bucket] as $idx => $entry) {
                        if (! is_array($entry) || ! is_string($entry['src'] ?? null) || trim($entry['src']) === '') {
                            $issues[] = new ThemeLintIssue(
                                severity: 'error',
                                file: 'theme.json',
                                rule: 'invalid_asset_entry',
                                message: "Manifest 'assets.{$bucket}[{$idx}]' must declare a non-empty 'src' path.",
                            );

                            continue;
                        }

                        if (array_key_exists('delivery', $entry) && ! in_array($entry['delivery'], ['link', 'inline'], true)) {
                            $issues[] = new ThemeLintIssue(
                                severity: 'error',
                                file: 'theme.json',
                                rule: 'invalid_asset_delivery',
                                message: "Manifest 'assets.{$bucket}[{$idx}].delivery' must be 'link' or 'inline'.",
                            );
                        }
                    }
                }
            }
        }

        if (array_key_exists('lint', $data)) {
            if (! is_array($data['lint'])) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: 'theme.json',
                    rule: 'invalid_lint_section',
                    message: "Manifest 'lint' section must be an object.",
                );
            } else {
                foreach (['token_prefix', 'inline_scripts'] as $flag) {
                    if (array_key_exists($flag, $data['lint']) && ! is_bool($data['lint'][$flag])) {
                        $issues[] = new ThemeLintIssue(
                            severity: 'error',
                            file: 'theme.json',
                            rule: 'invalid_lint_flag',
                            message: "Manifest 'lint.{$flag}' must be a boolean.",
                        );
                    }
                }
            }
        }

        return $issues;
    }
}
