<?php

namespace PagekitStudio\Themes\Compiler;

use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Themes\TokenNamespace;

final class ThemeCompiler
{
    /** @var array<string, CompiledTheme> */
    private array $cache = [];

    public function __construct(
        private readonly SettingTypeRegistry $registry,
        private readonly FragmentExpander $fragmentExpander = new FragmentExpander,
    ) {}

    public function compile(ThemePackage $package): CompiledTheme
    {
        if (isset($this->cache[$package->digest])) {
            return $this->cache[$package->digest];
        }

        $tokens = $package->tokens();
        $fragments = $this->extractFragments($package->files);
        $snippets = $this->extractPrefixFiles($package->files, 'snippets/', '.liquid');
        $assets = $this->extractPrefixFiles($package->files, 'assets/');

        [$compiledSettingsSchema, $settingAffects] = $this->compileSettingsSchema(
            $package->settingsSchema,
            $fragments,
            $tokens,
        );

        $blocks = $this->compileSharedBlocks($package->files, $fragments, $tokens);
        $publicBlockTypes = array_keys(array_filter($blocks, static fn (array $b): bool => ! $b['private']));

        // Resolve container block accepts (e.g. `@theme` or explicit block lists)
        foreach ($blocks as $blockType => $blockData) {
            $blockSchema = $blockData['schema'];
            $rawAccepts = is_array($blockSchema['accepts'] ?? null)
                ? $blockSchema['accepts']
                : (is_array($blockSchema['blocks'] ?? null) ? $blockSchema['blocks'] : []);

            $resolvedAccepts = [];
            $seenAccepts = [];

            foreach ($rawAccepts as $entry) {
                $ref = is_string($entry) ? $entry : (is_array($entry) && is_string($entry['type'] ?? null) ? $entry['type'] : null);

                if ($ref === null) {
                    continue;
                }

                if ($ref === '@theme') {
                    foreach ($publicBlockTypes as $publicType) {
                        if (! isset($seenAccepts[$publicType])) {
                            $seenAccepts[$publicType] = true;
                            $resolvedAccepts[] = $publicType;
                        }
                    }

                    continue;
                }

                if (! isset($seenAccepts[$ref])) {
                    $seenAccepts[$ref] = true;
                    $resolvedAccepts[] = $ref;
                }
            }

            $rejects = is_array($blockSchema['rejects'] ?? null) ? array_values($blockSchema['rejects']) : [];

            if (! in_array('section:*', $rejects, true)) {
                $rejects[] = 'section:*';
            }

            $blockSchema['accepts'] = $resolvedAccepts;
            $blockSchema['rejects'] = $rejects;
            $blocks[$blockType]['schema'] = $blockSchema;
        }

        $sections = [];

        foreach ($package->sections as $sectionType => $sectionData) {
            $schema = $sectionData['schema'] ?? null;

            if (! is_array($schema)) {
                continue;
            }

            $sourceFile = "sections/{$sectionType}/schema.json";
            $compiledSettings = $this->compileSettingsList(
                is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
                $fragments,
                $sourceFile,
                $tokens,
            );

            [$resolvedBlockDefs, $accepts] = $this->resolveSectionBlocks(
                sectionType: $sectionType,
                rawBlocks: is_array($schema['blocks'] ?? null) ? $schema['blocks'] : [],
                sharedBlocks: $blocks,
                publicBlockTypes: $publicBlockTypes,
                fragments: $fragments,
                sourceFile: $sourceFile,
                tokens: $tokens,
            );

            $compiledSchema = $schema;
            $compiledSchema['settings'] = $compiledSettings;
            $compiledSchema['blocks'] = $resolvedBlockDefs;
            $compiledSchema['accepts'] = $accepts;

            $sections[$sectionType] = [
                'schema' => $compiledSchema,
                'web' => is_string($sectionData['web'] ?? null) ? $sectionData['web'] : null,
                'style' => is_string($sectionData['style'] ?? null) ? $sectionData['style'] : null,
                'script' => is_string($sectionData['script'] ?? null) ? $sectionData['script'] : null,
                'accepts' => $accepts,
            ];
        }

        return $this->cache[$package->digest] = new CompiledTheme(
            digest: $package->digest,
            manifest: $package->manifest,
            settingsSchema: $compiledSettingsSchema,
            settingAffects: $settingAffects,
            blocks: $blocks,
            sections: $sections,
            layouts: $package->layouts,
            templates: $package->templates,
            bundles: $package->bundles,
            snippets: $snippets,
            assets: $assets,
            regions: $package->regions,
        );
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, array<int, mixed>>
     */
    private function extractFragments(array $files): array
    {
        $fragments = [];

        foreach ($files as $path => $contents) {
            if (! str_starts_with($path, 'fragments/') || ! str_ends_with($path, '.json')) {
                continue;
            }

            $key = substr($path, strlen('fragments/'), -strlen('.json'));
            $decoded = json_decode($contents, true);

            if (! is_array($decoded)) {
                throw new ThemeCompileException("Invalid JSON in fragment '{$path}'.", $path, 'invalid_json');
            }

            $fragments[$key] = is_array($decoded['settings'] ?? null)
                ? array_values($decoded['settings'])
                : array_values($decoded);
        }

        return $fragments;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    private function extractPrefixFiles(array $files, string $prefix, ?string $suffix = null): array
    {
        $out = [];

        foreach ($files as $path => $contents) {
            if (! str_starts_with($path, $prefix)) {
                continue;
            }

            if ($suffix !== null && ! str_ends_with($path, $suffix)) {
                continue;
            }

            $key = substr($path, strlen($prefix));

            if ($suffix !== null) {
                $key = substr($key, 0, -strlen($suffix));
            }

            $out[$key] = $contents;
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, array<int, mixed>>  $fragments
     * @return array<string, array{schema: array<string, mixed>, web: ?string, style: ?string, script: ?string, private: bool}>
     */
    private function compileSharedBlocks(array $files, array $fragments, TokenNamespace $tokens): array
    {
        $raw = [];

        foreach ($files as $path => $contents) {
            if (! str_starts_with($path, 'blocks/')) {
                continue;
            }

            $parts = explode('/', substr($path, strlen('blocks/')), 2);

            if (count($parts) !== 2) {
                continue;
            }

            [$blockType, $fileName] = $parts;
            $raw[$blockType] ??= ['schema' => null, 'web' => null, 'style' => null, 'script' => null];

            if ($fileName === 'schema.json') {
                $decoded = json_decode($contents, true);

                if (! is_array($decoded)) {
                    throw new ThemeCompileException("Invalid JSON in block schema '{$path}'.", $path, 'invalid_json');
                }
                $raw[$blockType]['schema'] = $decoded;
            } elseif ($fileName === 'web.liquid') {
                $raw[$blockType]['web'] = $contents;
            } elseif ($fileName === 'style.css') {
                $raw[$blockType]['style'] = $contents;
            } elseif ($fileName === 'script.js') {
                $raw[$blockType]['script'] = $contents;
            }
        }

        ksort($raw);
        $compiled = [];

        foreach ($raw as $blockType => $data) {
            $schema = $data['schema'];

            if (! is_array($schema)) {
                continue;
            }

            $sourceFile = "blocks/{$blockType}/schema.json";
            $isPrivate = str_starts_with($blockType, '_') || (($schema['private'] ?? false) === true);

            $compiledSchema = $schema;
            $compiledSchema['type'] = $blockType;
            $compiledSchema['private'] = $isPrivate;
            $compiledSchema['settings'] = $this->compileSettingsList(
                is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
                $fragments,
                $sourceFile,
                $tokens,
            );

            $compiled[$blockType] = [
                'schema' => $compiledSchema,
                'web' => $data['web'],
                'style' => $data['style'],
                'script' => $data['script'],
                'private' => $isPrivate,
            ];
        }

        return $compiled;
    }

    /**
     * @param  array<int, mixed>  $rawBlocks
     * @param  array<string, array{schema: array<string, mixed>, web: ?string, style: ?string, script: ?string, private: bool}>  $sharedBlocks
     * @param  list<string>  $publicBlockTypes
     * @param  array<string, array<int, mixed>>  $fragments
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function resolveSectionBlocks(
        string $sectionType,
        array $rawBlocks,
        array $sharedBlocks,
        array $publicBlockTypes,
        array $fragments,
        string $sourceFile,
        TokenNamespace $tokens,
    ): array {
        $resolved = [];
        $accepts = [];
        $seen = [];

        foreach ($rawBlocks as $entry) {
            if (! is_array($entry) || ! is_string($entry['type'] ?? null)) {
                continue;
            }

            $refType = $entry['type'];

            if ($refType === '@theme') {
                foreach ($publicBlockTypes as $publicType) {
                    if (isset($seen[$publicType])) {
                        continue;
                    }
                    $seen[$publicType] = true;
                    $resolved[] = $sharedBlocks[$publicType]['schema'];
                    $accepts[] = $publicType;
                }

                continue;
            }

            if (isset($sharedBlocks[$refType]) && ! isset($entry['settings'])) {
                if (isset($seen[$refType])) {
                    continue;
                }
                $seen[$refType] = true;
                $def = $sharedBlocks[$refType]['schema'];

                if (isset($entry['limit']) && is_numeric($entry['limit'])) {
                    $def['limit'] = (int) $entry['limit'];
                }

                $resolved[] = $def;
                $accepts[] = $refType;

                continue;
            }

            // Inline section-scoped block definition
            $compiledSettings = $this->compileSettingsList(
                is_array($entry['settings'] ?? null) ? $entry['settings'] : [],
                $fragments,
                $sourceFile,
                $tokens,
            );
            $inlineDef = $entry;
            $inlineDef['settings'] = $compiledSettings;

            if (! isset($seen[$refType])) {
                $seen[$refType] = true;
                $resolved[] = $inlineDef;
                $accepts[] = $refType;
            }
        }

        return [$resolved, $accepts];
    }

    /**
     * @param  array<string, mixed>  $rawSchema
     * @param  array<string, array<int, mixed>>  $fragments
     * @return array{0: array<string, mixed>, 1: array<string, 'css'|'markup'>}
     */
    private function compileSettingsSchema(array $rawSchema, array $fragments, TokenNamespace $tokens): array
    {
        if ($rawSchema === []) {
            return [[], []];
        }

        $groups = is_array($rawSchema['groups'] ?? null) ? $rawSchema['groups'] : [];
        $compiledGroups = [];
        $affects = [];

        foreach ($groups as $index => $group) {
            if (! is_array($group)) {
                continue;
            }

            $groupAffects = ($group['affects'] ?? null) === 'css' ? 'css' : null;
            $compiledSettings = $this->compileSettingsList(
                is_array($group['settings'] ?? null) ? $group['settings'] : [],
                $fragments,
                'settings.schema.json',
                $tokens,
            );

            foreach ($compiledSettings as $setting) {
                $id = is_string($setting['id'] ?? null) ? $setting['id'] : null;
                $type = is_string($setting['type'] ?? null) ? $setting['type'] : '';

                if ($id === null || $this->registry->get($type)->isLayoutOnly()) {
                    continue;
                }

                $hasCssVar = is_string($setting['css_var'] ?? null) && $setting['css_var'] !== '';
                $affects[$id] = ($hasCssVar || $groupAffects === 'css') ? 'css' : 'markup';
            }

            $compiledGroup = $group;
            $compiledGroup['id'] = is_string($group['id'] ?? null) && $group['id'] !== ''
                ? $group['id']
                : 'group_'.$index;
            $compiledGroup['settings'] = $compiledSettings;
            $compiledGroups[] = $compiledGroup;
        }

        $out = $rawSchema;
        $out['groups'] = $compiledGroups;

        return [$out, $affects];
    }

    /**
     * @param  array<int, mixed>  $rawSettings
     * @param  array<string, array<int, mixed>>  $fragments
     * @return list<array<string, mixed>>
     */
    private function compileSettingsList(
        array $rawSettings,
        array $fragments,
        string $sourceFile,
        TokenNamespace $tokens,
    ): array {
        $expanded = $this->fragmentExpander->expand($rawSettings, $fragments, $sourceFile);
        $normalised = [];

        foreach ($expanded as $raw) {
            $typeName = is_string($raw['type'] ?? null) ? $raw['type'] : '';

            if (! $this->registry->has($typeName)) {
                $id = is_string($raw['id'] ?? null) ? $raw['id'] : '(unnamed)';

                throw new ThemeCompileException(
                    message: "Setting '{$id}' uses unregistered type '{$typeName}'.",
                    sourceFile: $sourceFile,
                    rule: 'unknown_setting_type',
                );
            }

            $type = $this->registry->get($typeName);
            $setting = $type->normalise($raw);

            if (! $type->isLayoutOnly()) {
                if (($setting['required'] ?? false) === true && (! array_key_exists('default', $setting) || $setting['default'] === null || $setting['default'] === '')) {
                    throw new ThemeCompileException(
                        message: "Required setting '{$setting['id']}' must declare a non-empty default value.",
                        sourceFile: $sourceFile,
                        rule: 'required_without_default',
                    );
                }

                if (is_string($setting['css_var'] ?? null) && $setting['css_var'] !== '') {
                    if (! $tokens->matches($setting['css_var'])) {
                        $prefix = $tokens->prefix();

                        throw new ThemeCompileException(
                            message: "Setting '{$setting['id']}' has invalid css_var '{$setting['css_var']}'. Must match /^".preg_quote($prefix, '/').'[a-z0-9-]+$/.',
                            sourceFile: $sourceFile,
                            rule: 'css_var_invalid',
                        );
                    }
                }
            }

            $normalised[] = $setting;
        }

        return $normalised;
    }
}
