<?php

namespace PagekitStudio\Laravel\Themes;

use PagekitStudio\Laravel\Data\ThemeLintIssue;
use PagekitStudio\Laravel\Data\ThemePackage;
use PagekitStudio\Laravel\Documents\DocumentSchema;
use PagekitStudio\Laravel\Enums\ThemeKind;
use PagekitStudio\Laravel\Settings\SettingTypeRegistry;
use PagekitStudio\Laravel\Themes\Compiler\CompiledTheme;
use PagekitStudio\Laravel\Themes\Compiler\ThemeCompileException;
use PagekitStudio\Laravel\Themes\Compiler\ThemeCompiler;

class ThemeLinter
{
    public const MAX_FILE_BYTES = 262144; // 256 KB per theme file

    public function __construct(
        private readonly SettingTypeRegistry $registry = new SettingTypeRegistry,
        private readonly ?ThemeCompiler $compiler = null,
    ) {}

    /**
     * Lint a theme package for manifest validity, compilation rules, security rules,
     * Liquid restrictions, schema/template parity, and CSS Variables (--yp-*) compatibility.
     *
     * @return array<int, ThemeLintIssue>
     */
    public function lint(ThemePackage $package, ThemeKind $kind = ThemeKind::WorkspaceFork): array
    {
        $issues = [];

        $this->lintManifest($package, $issues);
        $this->lintFiles($package, $kind, $issues);

        $compiler = $this->compiler ?? new ThemeCompiler($this->registry);
        $compiled = null;

        try {
            $compiled = $compiler->compile($package);
        } catch (ThemeCompileException $e) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: $e->sourceFile !== '' ? $e->sourceFile : 'theme.json',
                rule: $e->rule,
                message: $e->getMessage(),
            );
        }

        $this->lintSections($package, $compiled, $issues);

        if ($compiled !== null) {
            $this->lintBlocks($compiled, $issues);
        }

        return $issues;
    }

    /**
     * Determine whether any error-severity issues were found.
     *
     * @param  array<int, ThemeLintIssue>  $issues
     */
    public function hasErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if ($issue->severity === 'error') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, ThemeLintIssue>  $issues
     */
    private function lintManifest(ThemePackage $package, array &$issues): void
    {
        $required = ['name', 'slug', 'semver', 'schema_version', 'channels', 'min_platform_version'];

        foreach ($required as $field) {
            if (! array_key_exists($field, $package->manifest) || $package->manifest[$field] === '' || $package->manifest[$field] === []) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: 'theme.json',
                    rule: 'manifest_required',
                    message: "Missing required manifest field '{$field}'.",
                );
            }
        }

        $semver = $package->manifest['semver'] ?? null;

        if (is_string($semver) && preg_match('/^\d+\.\d+\.\d+(-[a-zA-Z0-9.-]+)?$/', $semver) !== 1) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'invalid_semver',
                message: "Theme semver '{$semver}' is not valid semantic versioning.",
            );
        }

        if (($package->manifest['schema_version'] ?? null) !== DocumentSchema::VERSION) {
            $issues[] = new ThemeLintIssue(
                severity: 'error',
                file: 'theme.json',
                rule: 'schema_version',
                message: 'Theme schema_version must equal "'.DocumentSchema::VERSION.'".',
            );
        }
    }

    /**
     * @param  array<int, ThemeLintIssue>  $issues
     */
    private function lintFiles(ThemePackage $package, ThemeKind $kind, array &$issues): void
    {
        foreach ($package->files as $path => $contents) {
            if (strlen($contents) > self::MAX_FILE_BYTES) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: $path,
                    rule: 'file_size_limit',
                    message: 'File exceeds maximum allowed size of '.self::MAX_FILE_BYTES.' bytes.',
                );
            }

            if (str_ends_with($path, '.liquid')) {
                if (preg_match('/\{%-?\s*include\b/i', $contents) === 1) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: $path,
                        rule: 'disallowed_liquid_tag',
                        message: "The deprecated '{% include %}' tag is disallowed. Use '{% render %}' instead.",
                    );
                }

                if (preg_match('/\{%-?\s*schema\b/i', $contents) === 1) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: $path,
                        rule: 'disallowed_liquid_tag',
                        message: "Inline '{% schema %}' tags are disallowed. Place schemas in standalone schema.json files.",
                    );
                }

                // Inline <script> tags are disallowed in section/block Liquid (only first-party assets/theme.js via layout)
                $isLayout = str_starts_with($path, 'layouts/');

                if ((! $isLayout || $kind !== ThemeKind::FirstParty) && preg_match('/<\s*script\b|\bon[a-z]+\s*=/i', $contents) === 1) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: $path,
                        rule: 'disallowed_script',
                        message: 'Inline <script> tags and event handlers are disallowed in Liquid templates. Use first-party assets/theme.js with a CSP nonce.',
                    );
                }
            }

            if (str_ends_with($path, '.css')) {
                $strippedVarFallbacks = (string) preg_replace('/var\(\s*--yp-[a-z0-9-]+\s*,\s*[^)]+\)/i', '', $contents);

                if (preg_match('/#[0-9a-fA-F]{3,8}\b/', $strippedVarFallbacks) === 1) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'warning',
                        file: $path,
                        rule: 'css_var_tokens',
                        message: 'Hardcoded hex color detected outside var(--yp-*). Use CSS custom property design tokens for easy theme overrides.',
                    );
                }
            }
        }
    }

    /**
     * @param  array<int, ThemeLintIssue>  $issues
     */
    private function lintSections(ThemePackage $package, ?CompiledTheme $compiled, array &$issues): void
    {
        foreach ($package->sections as $sectionType => $sectionData) {
            $schemaFile = "sections/{$sectionType}/schema.json";
            $schema = $compiled?->sections[$sectionType]['schema'] ?? $sectionData['schema'] ?? null;

            if (! is_array($schema)) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: $schemaFile,
                    rule: 'missing_schema',
                    message: "Section '{$sectionType}' is missing a valid schema.json file.",
                );

                continue;
            }

            if (($schema['type'] ?? null) !== $sectionType) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: $schemaFile,
                    rule: 'section_type_mismatch',
                    message: "Section schema type must match directory name '{$sectionType}'.",
                );
            }

            if (! is_array($schema['ai'] ?? null) || ! is_string($schema['ai']['purpose'] ?? null)) {
                $issues[] = new ThemeLintIssue(
                    severity: 'warning',
                    file: $schemaFile,
                    rule: 'missing_ai_hints',
                    message: "Section '{$sectionType}' should define ai.purpose and ai.use_when for reliable agent selection.",
                );
            }

            $channels = is_array($schema['channels'] ?? null) ? $schema['channels'] : [];

            if (in_array('web', $channels, true) && ! is_string($sectionData['web'] ?? null)) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: "sections/{$sectionType}/web.liquid",
                    rule: 'missing_channel_template',
                    message: "Section '{$sectionType}' declares 'web' channel but is missing web.liquid.",
                );
            }

            if (in_array('email', $channels, true) && ! is_string($sectionData['email'] ?? null)) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: "sections/{$sectionType}/email.mjml.liquid",
                    rule: 'missing_channel_template',
                    message: "Section '{$sectionType}' declares 'email' channel but is missing email.mjml.liquid.",
                );
            }

            $webLiquid = is_string($sectionData['web'] ?? null) ? $sectionData['web'] : null;

            if (
                $webLiquid !== null
                && is_array($schema['blocks'] ?? null)
                && $schema['blocks'] !== []
                && preg_match('/\{%-?\s*for\s+\w+\s+in\s+section\.blocks\b/', $webLiquid) === 1
                && preg_match('/\{%-?\s*blocks\b/', $webLiquid) !== 1
                && ! str_contains($webLiquid, 'editor_attributes')
            ) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: "sections/{$sectionType}/web.liquid",
                    rule: 'block_editor_attributes',
                    message: "Section '{$sectionType}' iterates over section.blocks without outputting {{ block.editor_attributes }}.",
                );
            }

            if ($webLiquid !== null && $compiled !== null) {
                $this->lintTemplateSettingsUsage(
                    liquid: $webLiquid,
                    prefix: 'section',
                    settings: is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
                    snippets: $compiled->snippets,
                    templateFile: "sections/{$sectionType}/web.liquid",
                    issues: $issues,
                );
            }

            if ($compiled === null) {
                $settings = is_array($schema['settings'] ?? null) ? $schema['settings'] : [];

                foreach ($settings as $setting) {
                    if (! is_array($setting) || ! is_string($setting['type'] ?? null)) {
                        continue;
                    }

                    if (! $this->registry->has($setting['type'])) {
                        $id = is_string($setting['id'] ?? null) ? $setting['id'] : '(unnamed)';
                        $issues[] = new ThemeLintIssue(
                            severity: 'error',
                            file: $schemaFile,
                            rule: 'unknown_setting_type',
                            message: "Setting '{$id}' uses unsupported type '{$setting['type']}'.",
                        );
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, ThemeLintIssue>  $issues
     */
    private function lintBlocks(CompiledTheme $compiled, array &$issues): void
    {
        foreach ($compiled->blocks as $blockType => $blockData) {
            $webFile = "blocks/{$blockType}/web.liquid";
            $web = $blockData['web'];

            if ($web === null) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: $webFile,
                    rule: 'missing_block_template',
                    message: "Shared block '{$blockType}' is missing web.liquid.",
                );

                continue;
            }

            if (! $this->templateOutputsEditorAttributes($web, $compiled->snippets)) {
                $issues[] = new ThemeLintIssue(
                    severity: 'error',
                    file: $webFile,
                    rule: 'block_editor_attributes',
                    message: "Shared block '{$blockType}' must output {{ block.editor_attributes }} on its root element.",
                );
            }

            $this->lintTemplateSettingsUsage(
                liquid: $web,
                prefix: 'block',
                settings: is_array($blockData['schema']['settings'] ?? null) ? $blockData['schema']['settings'] : [],
                snippets: $compiled->snippets,
                templateFile: $webFile,
                issues: $issues,
            );
        }
    }

    /**
     * Check whether a block template outputs `block.editor_attributes` directly or via a rendered snippet.
     *
     * @param  array<string, string>  $snippets
     */
    private function templateOutputsEditorAttributes(string $liquid, array $snippets): bool
    {
        if (str_contains($liquid, 'block.editor_attributes') || str_contains($liquid, 'editor_attributes')) {
            return true;
        }

        if (preg_match_all('/\{%-?\s*render\s+[\'"]([a-zA-Z0-9_\/-]+)[\'"]/', $liquid, $matches) > 0) {
            foreach ($matches[1] as $snippetName) {
                if (isset($snippets[$snippetName]) && str_contains($snippets[$snippetName], 'editor_attributes')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Verify every `section.settings.<id>` / `block.settings.<id>` reference exists in schema.
     *
     * @param  array<int, mixed>  $settings
     * @param  array<string, string>  $snippets
     * @param  array<int, ThemeLintIssue>  $issues
     */
    private function lintTemplateSettingsUsage(
        string $liquid,
        string $prefix,
        array $settings,
        array $snippets,
        string $templateFile,
        array &$issues,
    ): void {
        $declared = [];

        foreach ($settings as $def) {
            if (! is_array($def) || ! is_string($def['id'] ?? null)) {
                continue;
            }

            $type = is_string($def['type'] ?? null) ? $def['type'] : '';

            if ($this->registry->has($type) && $this->registry->get($type)->isLayoutOnly()) {
                continue;
            }

            $declared[$def['id']] = true;
        }

        $used = [];
        $pattern = '/\b'.preg_quote($prefix, '/').'\.settings\.([a-zA-Z0-9_]+)\b/';

        if (preg_match_all($pattern, $liquid, $matches) > 0) {
            foreach (array_unique($matches[1]) as $id) {
                $used[$id] = true;

                if (! isset($declared[$id])) {
                    $issues[] = new ThemeLintIssue(
                        severity: 'error',
                        file: $templateFile,
                        rule: 'setting_id_unknown',
                        message: "Template reads {$prefix}.settings.{$id}, which is not declared in schema.json.",
                    );
                }
            }
        }

        // Also count @reads declarations from directly rendered snippets when section/block is passed
        if (preg_match_all('/\{%-?\s*render\s+[\'"]([a-zA-Z0-9_\/-]+)[\'"]/', $liquid, $snippetMatches) > 0) {
            foreach ($snippetMatches[1] as $snippetName) {
                $snippetSrc = $snippets[$snippetName] ?? '';

                if ($snippetSrc !== '' && preg_match_all('/@reads\s+([^\n]+)/', $snippetSrc, $readMatches) > 0) {
                    foreach ($readMatches[1] as $line) {
                        foreach (preg_split('/[\s,]+/', trim($line)) ?: [] as $readId) {
                            if ($readId !== '') {
                                $used[$readId] = true;
                            }
                        }
                    }
                }
            }
        }

        foreach (array_keys($declared) as $declaredId) {
            if (! isset($used[$declaredId])) {
                $issues[] = new ThemeLintIssue(
                    severity: 'warning',
                    file: $templateFile,
                    rule: 'setting_id_unused',
                    message: "Schema setting '{$declaredId}' is not referenced in {$templateFile}.",
                );
            }
        }
    }
}
