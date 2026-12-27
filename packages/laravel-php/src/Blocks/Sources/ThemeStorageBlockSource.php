<?php

namespace PagekitStudio\Blocks\Sources;

use PagekitStudio\Blocks\BlockContext;
use PagekitStudio\Blocks\BlockDefinition;
use PagekitStudio\Blocks\BlockKind;
use PagekitStudio\Blocks\Contracts\BlockSource;
use PagekitStudio\Blocks\SettingDefinition;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Storage\Contracts\ThemeStorage;
use PagekitStudio\Themes\Compiler\CompiledTheme;
use PagekitStudio\Themes\Compiler\ThemeCompiler;
use PagekitStudio\Themes\ThemePackageLoader;

/**
 * Adapts any `ThemeStorage` driver (filesystem, database, or composite) into a
 * `BlockSource` for `BlockRegistry`.
 *
 * Compiles theme packages through `ThemeCompiler` so `fragments/` are expanded,
 * `@theme` wildcards resolve to public shared blocks, and every `blocks/<type>/`
 * directory is emitted as a first-class reusable `BlockDefinition`.
 */
final class ThemeStorageBlockSource implements BlockSource
{
    public function __construct(
        private readonly ThemeStorage $storage,
        private readonly ?ThemePackageLoader $packageLoader = null,
        private readonly ?ThemeCompiler $compiler = null,
    ) {}

    public function id(): string
    {
        return 'theme_storage';
    }

    public function definitions(BlockContext $context): iterable
    {
        $resolved = $this->resolveThemeVersion($context);

        if ($resolved === null) {
            return [];
        }

        $files = $this->storage->listFiles(
            $context->tenantId,
            $resolved['themeId'],
            $resolved['version'],
        );

        if ($files !== [] && array_key_exists('theme.json', $files)) {
            $loader = $this->packageLoader ?? new ThemePackageLoader;
            $compiler = $this->compiler ?? new ThemeCompiler(new SettingTypeRegistry);
            $package = $loader->buildPackageFromFiles(
                filesPath: ThemePackageLoader::STORAGE_SCHEME.($context->tenantId ?? 'shared')."/{$resolved['themeId']}/{$resolved['version']}",
                files: $files,
            );

            return self::fromCompiledTheme($compiler->compile($package));
        }

        $sectionSchemas = $this->storage->getSectionSchemas(
            $context->tenantId,
            $resolved['themeId'],
            $resolved['version'],
        );

        return self::convertSectionSchemas($sectionSchemas);
    }

    public function fingerprint(BlockContext $context): string
    {
        $resolved = $this->resolveThemeVersion($context);

        if ($resolved === null) {
            return 'none';
        }

        return $this->storage->fingerprint(
            $context->tenantId,
            $resolved['themeId'],
            $resolved['version'],
        );
    }

    /**
     * Build canonical `BlockDefinition[]` directly from a `CompiledTheme`.
     *
     * @return array<int, BlockDefinition>
     */
    public static function fromCompiledTheme(CompiledTheme $compiled): array
    {
        $definitions = [];
        $emittedBlocks = [];

        // 1. Emit all shared theme blocks (`blocks/<type>/`) as first-class definitions
        foreach ($compiled->blocks as $blockType => $blockData) {
            $schema = $blockData['schema'];
            $emittedBlocks[$blockType] = true;

            $definitions[] = self::buildBlockDefinition($blockType, $schema);
        }

        // 2. Emit all sections (`sections/<type>/`) + any inline-only child blocks
        foreach ($compiled->sections as $sectionType => $sectionData) {
            $schema = $sectionData['schema'];
            $definitions[] = self::buildSectionDefinition($sectionType, $schema);

            $rawBlocks = is_array($schema['blocks'] ?? null) ? $schema['blocks'] : [];

            foreach ($rawBlocks as $child) {
                if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                    continue;
                }

                $blockType = $child['type'];

                if (isset($emittedBlocks[$blockType])) {
                    continue;
                }

                $emittedBlocks[$blockType] = true;
                $definitions[] = self::buildBlockDefinition(
                    $blockType,
                    $child,
                    defaultCategory: (string) ($schema['name'] ?? $sectionType),
                );
            }
        }

        return $definitions;
    }

    /**
     * Convert raw section schemas (and optional shared block schemas) into canonical `BlockDefinition[]`.
     *
     * @param  array<string, array<string, mixed>>  $sectionSchemas
     * @param  array<string, array<string, mixed>>  $sharedBlockSchemas
     * @return array<int, BlockDefinition>
     */
    public static function convertSectionSchemas(array $sectionSchemas, array $sharedBlockSchemas = []): array
    {
        $definitions = [];
        $emittedBlocks = [];

        foreach ($sharedBlockSchemas as $blockType => $schema) {
            $emittedBlocks[$blockType] = true;
            $definitions[] = self::buildBlockDefinition($blockType, $schema);
        }

        foreach ($sectionSchemas as $sectionType => $schema) {
            $definitions[] = self::buildSectionDefinition($sectionType, $schema);

            $rawBlocks = is_array($schema['blocks'] ?? null) ? $schema['blocks'] : [];

            foreach ($rawBlocks as $child) {
                if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                    continue;
                }

                $blockType = $child['type'];

                if ($blockType === '@theme' || isset($emittedBlocks[$blockType])) {
                    continue;
                }

                $emittedBlocks[$blockType] = true;
                $definitions[] = self::buildBlockDefinition(
                    $blockType,
                    $child,
                    defaultCategory: (string) ($schema['name'] ?? $sectionType),
                );
            }
        }

        return $definitions;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private static function buildSectionDefinition(string $sectionType, array $schema): BlockDefinition
    {
        $accepts = [];

        if (is_array($schema['accepts'] ?? null)) {
            $accepts = array_values(array_filter($schema['accepts'], 'is_string'));
        } elseif (is_array($schema['blocks'] ?? null)) {
            foreach ($schema['blocks'] as $child) {
                if (is_array($child) && is_string($child['type'] ?? null) && $child['type'] !== '@theme') {
                    $accepts[] = $child['type'];
                }
            }
        }

        $meta = [];

        if (is_array($schema['ai'] ?? null)) {
            $meta['ai'] = $schema['ai'];
            if (is_string($schema['ai']['purpose'] ?? null)) {
                $meta['description'] = $schema['ai']['purpose'];
            }
        }

        if (is_array($schema['enabled_on'] ?? null)) {
            $meta['enabledOn'] = $schema['enabled_on'];
        }

        if (is_array($schema['disabled_on'] ?? null)) {
            $meta['disabledOn'] = $schema['disabled_on'];
        }

        $rejects = is_array($schema['rejects'] ?? null) ? array_values($schema['rejects']) : [];

        if (! in_array('section:*', $rejects, true)) {
            $rejects[] = 'section:*';
        }

        $description = is_string($schema['description'] ?? null)
            ? $schema['description']
            : (is_string($schema['ai']['purpose'] ?? null) ? $schema['ai']['purpose'] : null);

        return new BlockDefinition(
            type: "section:{$sectionType}",
            kind: BlockKind::Section,
            name: (string) ($schema['name'] ?? $sectionType),
            settings: self::mapSettings($schema['settings'] ?? []),
            accepts: $accepts,
            rejects: $rejects,
            private: (bool) ($schema['private'] ?? false),
            static: (bool) ($schema['static'] ?? false),
            ghost: (bool) ($schema['ghost'] ?? false),
            repeated: (bool) ($schema['repeated'] ?? false),
            limit: isset($schema['limit']) && is_numeric($schema['limit']) ? (int) $schema['limit'] : null,
            maxBlocks: isset($schema['max_blocks']) && is_numeric($schema['max_blocks']) ? (int) $schema['max_blocks'] : null,
            presets: is_array($schema['presets'] ?? null) ? array_values($schema['presets']) : [],
            icon: isset($schema['icon']) ? (string) $schema['icon'] : null,
            category: isset($schema['category']) ? (string) $schema['category'] : 'Sections',
            previewImage: isset($schema['preview_image']) ? (string) $schema['preview_image'] : null,
            meta: $meta,
            description: $description,
            preview: is_array($schema['preview'] ?? null) ? $schema['preview'] : null,
            provides: self::mapProvides($schema['provides'] ?? []),
        );
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private static function buildBlockDefinition(
        string $blockType,
        array $schema,
        string $defaultCategory = 'Blocks',
    ): BlockDefinition {
        $isPrivate = str_starts_with($blockType, '_') || (($schema['private'] ?? false) === true);
        $accepts = is_array($schema['accepts'] ?? null)
            ? array_values(array_filter($schema['accepts'], 'is_string'))
            : [];
        $rejects = is_array($schema['rejects'] ?? null)
            ? array_values(array_filter($schema['rejects'], 'is_string'))
            : [];

        if ($accepts !== [] && ! in_array('section:*', $rejects, true)) {
            $rejects[] = 'section:*';
        }

        return new BlockDefinition(
            type: $blockType,
            kind: BlockKind::Block,
            name: (string) ($schema['name'] ?? $blockType),
            settings: self::mapSettings($schema['settings'] ?? []),
            accepts: $accepts,
            rejects: $rejects,
            private: $isPrivate,
            static: (bool) ($schema['static'] ?? false),
            ghost: (bool) ($schema['ghost'] ?? false),
            repeated: (bool) ($schema['repeated'] ?? false),
            limit: isset($schema['limit']) && is_numeric($schema['limit']) ? (int) $schema['limit'] : null,
            maxBlocks: isset($schema['max_blocks']) && is_numeric($schema['max_blocks']) ? (int) $schema['max_blocks'] : null,
            presets: is_array($schema['presets'] ?? null) ? array_values($schema['presets']) : [],
            icon: isset($schema['icon']) ? (string) $schema['icon'] : null,
            category: isset($schema['category']) ? (string) $schema['category'] : $defaultCategory,
            previewImage: isset($schema['preview_image']) ? (string) $schema['preview_image'] : null,
            meta: is_array($schema['meta'] ?? null) ? $schema['meta'] : [],
            description: is_string($schema['description'] ?? null) ? $schema['description'] : null,
            preview: is_array($schema['preview'] ?? null) ? $schema['preview'] : null,
            provides: self::mapProvides($schema['provides'] ?? []),
        );
    }

    /**
     * @return array{themeId: string, version: string}|null
     */
    private function resolveThemeVersion(BlockContext $context): ?array
    {
        if ($context->themeId === null) {
            return null;
        }

        if ($context->themeVersion !== null) {
            return ['themeId' => $context->themeId, 'version' => $context->themeVersion];
        }

        $descriptor = $this->storage->getTheme($context->tenantId, $context->themeId);

        if ($descriptor === null) {
            return null;
        }

        return ['themeId' => $context->themeId, 'version' => $descriptor->version];
    }

    /**
     * @return array<int, SettingDefinition>
     */
    private static function mapSettings(mixed $rawSettings): array
    {
        if (! is_array($rawSettings)) {
            return [];
        }

        $out = [];

        foreach ($rawSettings as $setting) {
            if (is_array($setting) && is_string($setting['id'] ?? null)) {
                $out[] = SettingDefinition::fromArray($setting);
            }
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private static function mapProvides(mixed $rawProvides): array
    {
        if (! is_array($rawProvides)) {
            return [];
        }

        $out = [];

        foreach ($rawProvides as $key => $path) {
            if (is_string($key) && $key !== '' && is_string($path) && $path !== '') {
                $out[$key] = $path;
            }
        }

        return $out;
    }
}
