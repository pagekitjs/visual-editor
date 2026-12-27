<?php

namespace PagekitStudio\Laravel\Blocks\Sources;

use PagekitStudio\Laravel\Blocks\BlockContext;
use PagekitStudio\Laravel\Blocks\BlockDefinition;
use PagekitStudio\Laravel\Blocks\BlockKind;
use PagekitStudio\Laravel\Blocks\Contracts\BlockSource;
use PagekitStudio\Laravel\Blocks\SettingDefinition;
use PagekitStudio\Laravel\Storage\Contracts\ThemeStorage;

/**
 * Adapts any `ThemeStorage` driver (filesystem, database, or composite) into a
 * `BlockSource` for `BlockRegistry`.
 */
final class ThemeStorageBlockSource implements BlockSource
{
    /** @var array<int, string> */
    private const CHROME_TYPES = ['header', 'footer'];

    public function __construct(
        private readonly ThemeStorage $storage,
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
     * Convert raw theme section schemas into canonical `BlockDefinition[]`
     * (shared helper usable by both `ThemeStorageBlockSource` and host DB sources).
     *
     * @param  array<string, array<string, mixed>>  $sectionSchemas
     * @return array<int, BlockDefinition>
     */
    public static function convertSectionSchemas(array $sectionSchemas): array
    {
        $definitions = [];
        $emittedBlocks = [];

        $chromeTypes = (function_exists('app') && app()->bound('config') && is_array(config('pagekit-studio.chrome_sections')))
            ? array_values(array_map('strval', config('pagekit-studio.chrome_sections')))
            : self::CHROME_TYPES;

        foreach ($sectionSchemas as $sectionType => $schema) {
            $isChrome = in_array($sectionType, $chromeTypes, true);
            $rawBlocks = is_array($schema['blocks'] ?? null) ? $schema['blocks'] : [];
            $childTypes = [];

            foreach ($rawBlocks as $child) {
                if (is_array($child) && is_string($child['type'] ?? null)) {
                    $childTypes[] = $child['type'];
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

            $definitions[] = new BlockDefinition(
                type: "section:{$sectionType}",
                kind: BlockKind::Section,
                name: (string) ($schema['name'] ?? $sectionType),
                settings: self::mapSettings($schema['settings'] ?? []),
                accepts: $childTypes,
                rejects: $rejects,
                private: $isChrome || (bool) ($schema['private'] ?? false),
                static: $isChrome || (bool) ($schema['static'] ?? false),
                ghost: (bool) ($schema['ghost'] ?? false),
                repeated: (bool) ($schema['repeated'] ?? false),
                limit: isset($schema['limit']) && is_numeric($schema['limit']) ? (int) $schema['limit'] : null,
                maxBlocks: isset($schema['max_blocks']) && is_numeric($schema['max_blocks']) ? (int) $schema['max_blocks'] : null,
                presets: is_array($schema['presets'] ?? null) ? array_values($schema['presets']) : [],
                icon: isset($schema['icon']) ? (string) $schema['icon'] : null,
                category: $isChrome
                    ? 'Global Chrome'
                    : (isset($schema['category']) ? (string) $schema['category'] : 'Sections'),
                previewImage: isset($schema['preview_image']) ? (string) $schema['preview_image'] : null,
                meta: $meta,
            );

            foreach ($rawBlocks as $child) {
                if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                    continue;
                }

                $blockType = $child['type'];

                if (isset($emittedBlocks[$blockType])) {
                    continue;
                }
                $emittedBlocks[$blockType] = true;

                $isPrivate = str_starts_with($blockType, '_') || (($child['private'] ?? false) === true);

                $definitions[] = new BlockDefinition(
                    type: $blockType,
                    kind: BlockKind::Block,
                    name: (string) ($child['name'] ?? $blockType),
                    settings: self::mapSettings($child['settings'] ?? []),
                    accepts: is_array($child['accepts'] ?? null) ? array_values($child['accepts']) : [],
                    rejects: is_array($child['rejects'] ?? null) ? array_values($child['rejects']) : [],
                    private: $isPrivate,
                    static: (bool) ($child['static'] ?? false),
                    ghost: (bool) ($child['ghost'] ?? false),
                    repeated: (bool) ($child['repeated'] ?? false),
                    limit: isset($child['limit']) && is_numeric($child['limit']) ? (int) $child['limit'] : null,
                    icon: isset($child['icon']) ? (string) $child['icon'] : null,
                    category: isset($child['category']) ? (string) $child['category'] : (string) ($schema['name'] ?? $sectionType),
                    previewImage: isset($child['preview_image']) ? (string) $child['preview_image'] : null,
                );
            }
        }

        return $definitions;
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
}
