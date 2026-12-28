<?php

namespace PagekitStudio\Rendering;

use PagekitStudio\Data\ThemePackage;
use PagekitStudio\Liquid\DynamicSourceResolver;
use PagekitStudio\Settings\SettingTypeRegistry;
use PagekitStudio\Themes\Compiler\CompiledTheme;

/**
 * Resolves dynamic sources (`@drop.field`) and hydrates raw section/block settings
 * exclusively through `SettingTypeRegistry::hydrate()` — zero type-name branching.
 */
final class SettingsHydrator
{
    public function __construct(
        private readonly SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
        private readonly DynamicSourceResolver $dynamicSources = new DynamicSourceResolver,
    ) {}

    /**
     * Resolve dynamic sources and hydrate every declared setting via its `SettingType`.
     *
     * @param  array<string, mixed>  $rawSettings
     * @param  array<int, array<string, mixed>>  $definitions
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    public function hydrate(
        array $rawSettings,
        array $definitions,
        array $scope,
        HydrationContext $context,
    ): array {
        $resolved = $this->dynamicSources->resolveSettings($rawSettings, $scope);
        $defsById = [];

        foreach ($definitions as $def) {
            if (is_string($def['id'] ?? null) && is_string($def['type'] ?? null)) {
                $defsById[$def['id']] = $def;
            }
        }

        foreach ($resolved as $key => $value) {
            $def = $defsById[$key] ?? null;

            if ($def !== null) {
                $resolved[$key] = $this->settingTypes->hydrate($value, $def, $context);
            }
        }

        return $resolved;
    }

    /**
     * Hydrate `list` theme-level settings (including dynamic `{ "$source": "<category>:<id>" }` bindings)
     * before exposing `theme.settings` to Liquid templates.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $settingsSchema
     * @return array<string, mixed>
     */
    public function hydrateThemeSettings(
        array $values,
        array $settingsSchema,
        HydrationContext $context,
    ): array {
        $groups = is_array($settingsSchema['groups'] ?? null)
            ? $settingsSchema['groups']
            : [$settingsSchema];

        foreach ($groups as $group) {
            if (! is_array($group) || ! is_array($group['settings'] ?? null)) {
                continue;
            }

            foreach ($group['settings'] as $setting) {
                if (! is_array($setting) || ($setting['type'] ?? null) !== 'list') {
                    continue;
                }

                $id = is_string($setting['id'] ?? null) ? $setting['id'] : null;

                if ($id !== null && array_key_exists($id, $values)) {
                    $values[$id] = $this->settingTypes->hydrate($values[$id], $setting, $context);
                }
            }
        }

        return $values;
    }

    /**
     * Resolve `provides` bindings declared on a section or block schema into child scope.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $hydratedSettings
     * @param  array<string, mixed>  $parentScope
     * @return array<string, mixed>
     */
    public function resolveProvides(array $schema, array $hydratedSettings, array $parentScope): array
    {
        $provides = is_array($schema['provides'] ?? null) ? $schema['provides'] : [];

        if ($provides === []) {
            return $parentScope;
        }

        return array_merge(
            $parentScope,
            $this->dynamicSources->resolveProvides($provides, $hydratedSettings, $parentScope),
        );
    }

    /**
     * Locate setting definitions for a shared or inline block.
     *
     * @param  array<string, mixed>  $sectionSchema
     * @return array<int, array<string, mixed>>
     */
    public function blockSettingDefinitions(
        string $blockType,
        array $sectionSchema,
        ?CompiledTheme $compiled,
        ThemePackage $package,
    ): array {
        if (is_array($compiled?->blocks[$blockType]['schema']['settings'] ?? null)) {
            return $compiled->blocks[$blockType]['schema']['settings'];
        }

        $sharedSchemaPath = "blocks/{$blockType}/schema.json";

        if (isset($package->files[$sharedSchemaPath])) {
            $decoded = json_decode($package->files[$sharedSchemaPath], true);

            if (is_array($decoded['settings'] ?? null)) {
                return $decoded['settings'];
            }
        }

        if (is_array($sectionSchema['blocks'] ?? null)) {
            foreach ($sectionSchema['blocks'] as $blockDef) {
                if (is_array($blockDef) && ($blockDef['type'] ?? null) === $blockType && is_array($blockDef['settings'] ?? null)) {
                    return $blockDef['settings'];
                }
            }
        }

        return [];
    }

    /**
     * Extract schema default settings for unpersisted static blocks.
     *
     * @param  array<string, mixed>  $sectionSchema
     * @return array<string, mixed>
     */
    public function defaultBlockSettings(
        string $blockType,
        array $sectionSchema,
        ?CompiledTheme $compiled,
        ThemePackage $package,
    ): array {
        $defaults = [];

        foreach ($this->blockSettingDefinitions($blockType, $sectionSchema, $compiled, $package) as $def) {
            if (is_string($def['id'] ?? null) && array_key_exists('default', $def)) {
                $defaults[$def['id']] = $def['default'];
            }
        }

        return $defaults;
    }
}
