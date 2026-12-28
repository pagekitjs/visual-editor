<?php

namespace PagekitStudio\Pages;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Settings\Types\ColorSettingType;
use PagekitStudio\Settings\Types\ListSettingType;

/**
 * Non-blocking sanitizer & structural normalizer for `ValidationMode::Sanitize`.
 *
 * Repairs harmless editor drift (missing `settings` maps, `order`/`block_order` mismatches)
 * and neutralizes unsafe HTML/URL/CSS values in-place so visual editing saves never halt on
 * authoring quirks, while still reporting structured non-blocking `warnings`.
 */
final class PageSanitizer
{
    public function __construct(
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly UrlSettingValidator $urlValidator,
    ) {}

    /**
     * Sanitize and normalize a Page Schema v2.0 payload in-place.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, array<string, mixed>>  $sectionSchemas
     * @param  array<string, array<string, mixed>>  $blockSchemas
     * @return array{content: array<string, mixed>, warnings: list<ValidationIssue>}
     */
    public function sanitize(
        array $page,
        array $sectionSchemas = [],
        array $blockSchemas = [],
    ): array {
        $warnings = [];

        $layout = is_string($page['layout'] ?? null) && trim($page['layout']) !== ''
            ? $page['layout']
            : 'page';

        $rawSections = is_array($page['sections'] ?? null) ? $page['sections'] : [];
        $rawOrder = is_array($page['order'] ?? null) ? $page['order'] : [];

        $sections = [];

        foreach ($rawSections as $sectionId => $section) {
            if (! is_string($sectionId) || ! is_array($section)) {
                continue;
            }

            $sectionType = is_string($section['type'] ?? null) ? $section['type'] : '';
            $sectionSchema = $sectionType !== '' ? ($sectionSchemas[$sectionType] ?? null) : null;
            $settingDefs = $this->indexSettingDefinitions(is_array($sectionSchema['settings'] ?? null) ? $sectionSchema['settings'] : []);

            $section['settings'] = $this->sanitizeSettings(
                is_array($section['settings'] ?? null) ? $section['settings'] : [],
                $settingDefs,
                "/sections/{$sectionId}/settings",
                $warnings,
            );

            if (array_key_exists('blocks', $section) || array_key_exists('block_order', $section)) {
                [$blocks, $blockOrder] = $this->sanitizeBlocks(
                    is_array($section['blocks'] ?? null) ? $section['blocks'] : [],
                    is_array($section['block_order'] ?? null) ? $section['block_order'] : [],
                    $sectionSchema,
                    $blockSchemas,
                    "/sections/{$sectionId}",
                    1,
                    $warnings,
                );
                $section['blocks'] = $blocks;
                $section['block_order'] = $blockOrder;
            }

            $sections[$sectionId] = $section;
        }

        $order = $this->reconcileOrder($sections, $rawOrder);

        return [
            'content' => [
                'schema_version' => PageSchema::VERSION,
                'layout' => $layout,
                'sections' => $sections,
                'order' => $order,
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<mixed, mixed>  $rawBlocks
     * @param  array<int, mixed>  $rawOrder
     * @param  array<string, mixed>|null  $containerSchema
     * @param  array<string, array<string, mixed>>  $sharedBlockSchemas
     * @param  list<ValidationIssue>  $warnings
     * @return array{0: array<string, array<string, mixed>>, 1: list<string>}
     */
    private function sanitizeBlocks(
        array $rawBlocks,
        array $rawOrder,
        ?array $containerSchema,
        array $sharedBlockSchemas,
        string $containerPath,
        int $depth,
        array &$warnings,
    ): array {
        $blockSchemaMap = $sharedBlockSchemas;

        if ($containerSchema !== null && is_array($containerSchema['blocks'] ?? null)) {
            foreach ($containerSchema['blocks'] as $def) {
                if (is_array($def) && is_string($def['type'] ?? null)) {
                    $blockSchemaMap[$def['type']] = $def;
                }
            }
        }

        $blocks = [];

        foreach ($rawBlocks as $blockId => $block) {
            if (! is_string($blockId) || ! is_array($block)) {
                continue;
            }

            $blockType = is_string($block['type'] ?? null) ? $block['type'] : '';
            $blockSchema = $blockType !== '' ? ($blockSchemaMap[$blockType] ?? null) : null;
            $settingDefs = $this->indexSettingDefinitions(is_array($blockSchema['settings'] ?? null) ? $blockSchema['settings'] : []);

            $blockPath = "{$containerPath}/blocks/{$blockId}";
            $block['settings'] = $this->sanitizeSettings(
                is_array($block['settings'] ?? null) ? $block['settings'] : [],
                $settingDefs,
                "{$blockPath}/settings",
                $warnings,
            );

            if ($depth < PageSchema::MAX_BLOCK_DEPTH && (array_key_exists('blocks', $block) || array_key_exists('block_order', $block))) {
                [$childBlocks, $childOrder] = $this->sanitizeBlocks(
                    is_array($block['blocks'] ?? null) ? $block['blocks'] : [],
                    is_array($block['block_order'] ?? null) ? $block['block_order'] : [],
                    $blockSchema,
                    $sharedBlockSchemas,
                    $blockPath,
                    $depth + 1,
                    $warnings,
                );
                $block['blocks'] = $childBlocks;
                $block['block_order'] = $childOrder;
            }

            $blocks[$blockId] = $block;
        }

        return [$blocks, $this->reconcileOrder($blocks, $rawOrder)];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, array<string, mixed>>  $settingDefs
     * @param  list<ValidationIssue>  $warnings
     * @return array<string, mixed>
     */
    private function sanitizeSettings(
        array $settings,
        array $settingDefs,
        string $basePath,
        array &$warnings,
    ): array {
        foreach ($settings as $key => $value) {
            $path = "{$basePath}/{$key}";
            $def = $settingDefs[$key] ?? null;
            $type = is_string($def['type'] ?? null) ? $def['type'] : '';

            if ($type === 'list' && is_array($value)) {
                $settings[$key] = $this->sanitizeListSetting($value, $def, $path, $warnings);

                continue;
            }

            if (is_array($value)) {
                $settings[$key] = $this->sanitizeUnknownArray($value, $path, $warnings);

                continue;
            }

            if (! is_string($value) || $value === '') {
                continue;
            }

            if (in_array($type, ['url', 'image', 'video'], true)) {
                if (! $this->urlValidator->isValid($value)) {
                    $settings[$key] = '';
                    $warnings[] = new ValidationIssue(
                        path: $path,
                        rule: 'sanitized_url',
                        message: 'Removed unsafe URL scheme from setting.',
                    );
                }

                continue;
            }

            if (in_array($type, ['color', 'palette_color', 'gradient'], true)) {
                if (preg_match(ColorSettingType::UNSAFE_CSS_PATTERN, $value) === 1) {
                    $settings[$key] = '';
                    $warnings[] = new ValidationIssue(
                        path: $path,
                        rule: 'sanitized_css',
                        message: 'Removed disallowed CSS expression from setting.',
                    );
                }

                continue;
            }

            if ($this->richTextSanitizer->containsDisallowedMarkup($value)) {
                $settings[$key] = $this->richTextSanitizer->sanitize($value);
                $warnings[] = new ValidationIssue(
                    path: $path,
                    rule: 'sanitized_markup',
                    message: 'Stripped disallowed HTML/script markup from setting.',
                );
            }
        }

        return $settings;
    }

    /**
     * @param  array<mixed, mixed>  $value
     * @param  array<string, mixed>  $def
     * @param  list<ValidationIssue>  $warnings
     * @return array<mixed, mixed>
     */
    private function sanitizeListSetting(
        array $value,
        array $def,
        string $path,
        array &$warnings,
    ): array {
        if (ListSettingType::isDynamicSourceRef($value)) {
            $source = is_string($value['$source'] ?? null) ? trim($value['$source']) : '';

            if (preg_match(ListSettingType::SOURCE_REF_PATTERN, $source) !== 1) {
                $warnings[] = new ValidationIssue(
                    path: "{$path}/\$source",
                    rule: 'sanitized_dynamic_source',
                    message: 'Cleared invalid dynamic source reference.',
                );

                return [];
            }

            if (isset($value['label']) && is_string($value['label']) && $this->richTextSanitizer->containsDisallowedMarkup($value['label'])) {
                $value['label'] = $this->richTextSanitizer->sanitize($value['label']);
                $warnings[] = new ValidationIssue(
                    path: "{$path}/label",
                    rule: 'sanitized_markup',
                    message: 'Stripped disallowed HTML/script markup from dynamic source label.',
                );
            }

            return $value;
        }

        $subDefs = $this->indexSettingDefinitions(is_array($def['item_schema'] ?? null) ? $def['item_schema'] : []);
        $sanitized = [];

        foreach (array_values($value) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $sanitized[] = $this->sanitizeSettings($item, $subDefs, "{$path}/{$index}", $warnings);
        }

        return $sanitized;
    }

    /**
     * Defense-in-depth recursive sanitization for array settings when schema definitions are absent.
     *
     * @param  array<mixed, mixed>  $value
     * @param  list<ValidationIssue>  $warnings
     * @return array<mixed, mixed>
     */
    private function sanitizeUnknownArray(array $value, string $basePath, array &$warnings): array
    {
        if (ListSettingType::isDynamicSourceRef($value)) {
            return $this->sanitizeListSetting($value, [], $basePath, $warnings);
        }

        foreach ($value as $k => $v) {
            $path = "{$basePath}/{$k}";

            if (is_array($v)) {
                $value[$k] = $this->sanitizeUnknownArray($v, $path, $warnings);

                continue;
            }

            if (! is_string($v) || $v === '') {
                continue;
            }

            if (in_array(strtolower((string) $k), ['url', 'href', 'src'], true) && ! $this->urlValidator->isValid($v)) {
                $value[$k] = '';
                $warnings[] = new ValidationIssue(
                    path: $path,
                    rule: 'sanitized_url',
                    message: 'Removed unsafe URL scheme from setting.',
                );

                continue;
            }

            if ($this->richTextSanitizer->containsDisallowedMarkup($v)) {
                $value[$k] = $this->richTextSanitizer->sanitize($v);
                $warnings[] = new ValidationIssue(
                    path: $path,
                    rule: 'sanitized_markup',
                    message: 'Stripped disallowed HTML/script markup from setting.',
                );
            }
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  array<int, mixed>  $rawOrder
     * @return list<string>
     */
    private function reconcileOrder(array $map, array $rawOrder): array
    {
        $order = [];
        $seen = [];

        foreach ($rawOrder as $id) {
            if (is_string($id) && array_key_exists($id, $map) && ! isset($seen[$id])) {
                $order[] = $id;
                $seen[$id] = true;
            }
        }

        foreach (array_keys($map) as $id) {
            if (! isset($seen[$id])) {
                $order[] = $id;
                $seen[$id] = true;
            }
        }

        return $order;
    }

    /**
     * @param  array<int, mixed>  $settingSchemas
     * @return array<string, array<string, mixed>>
     */
    private function indexSettingDefinitions(array $settingSchemas): array
    {
        $map = [];

        foreach ($settingSchemas as $def) {
            if (is_array($def) && is_string($def['id'] ?? null) && is_string($def['type'] ?? null)) {
                $map[$def['id']] = $def;
            }
        }

        return $map;
    }
}
