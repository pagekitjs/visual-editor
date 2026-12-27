<?php

namespace PagekitStudio\Pages;

use PagekitStudio\Contracts\SectionSchemaRepository;
use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Exceptions\PageValidationException;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Settings\SettingTypeRegistry;

class PageValidator
{
    public function __construct(
        private readonly SectionSchemaRepository $schemaRepository,
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly UrlSettingValidator $urlValidator,
        private readonly SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
    ) {}

    /**
     * Validate a Page Schema v2.0 payload against the core envelope
     * and the pinned theme version's section schemas.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     * @param  array<string, array<string, mixed>>|null  $explicitBlockSchemas
     * @return array<int, ValidationIssue>
     */
    public function validate(
        array $page,
        ?string $themeVersion = null,
        ?array $explicitSectionSchemas = null,
        ?array $explicitBlockSchemas = null,
    ): array {
        $issues = [];

        $this->validateEnvelope($page, $issues);

        $encodedBytes = strlen((string) json_encode($page, JSON_UNESCAPED_UNICODE));

        if ($encodedBytes > PageSchema::MAX_PAGE_BYTES) {
            $issues[] = new ValidationIssue(
                path: '/',
                rule: 'max_page_size',
                message: 'Page exceeds the maximum size of '.PageSchema::MAX_PAGE_BYTES.' bytes.',
                suggestion: 'Split large content across multiple pages or shorten inline blocks.',
            );
        }

        $sections = is_array($page['sections'] ?? null) ? $page['sections'] : [];
        $order = is_array($page['order'] ?? null) ? $page['order'] : [];

        if (count($sections) > PageSchema::MAX_SECTIONS) {
            $issues[] = new ValidationIssue(
                path: '/sections',
                rule: 'max_sections',
                message: 'Page exceeds the maximum of '.PageSchema::MAX_SECTIONS.' sections.',
                suggestion: 'Remove or consolidate sections so there are at most '.PageSchema::MAX_SECTIONS.'.',
            );
        }

        $this->validateOrderIntegrity($sections, $order, '/sections', '/order', $issues);

        $sectionSchemas = $explicitSectionSchemas ?? $this->schemaRepository->forThemeVersion($themeVersion);
        $hasThemeSchemas = $sectionSchemas !== [];
        $sectionTypeCounts = [];

        foreach ($sections as $sectionId => $section) {
            $sectionPath = "/sections/{$sectionId}";

            if (! is_string($sectionId) || preg_match(PageSchema::NODE_ID_PATTERN, $sectionId) !== 1) {
                $issues[] = new ValidationIssue(
                    path: $sectionPath,
                    rule: 'invalid_id',
                    message: "Section ID '{$sectionId}' must be 1–64 alphanumeric, underscore, or hyphen characters.",
                    suggestion: 'Use a short alphanumeric ID such as hero1 or pricing_main.',
                );
            }

            if (! is_array($section)) {
                $issues[] = new ValidationIssue(
                    path: $sectionPath,
                    rule: 'type',
                    message: 'Section entry must be an object.',
                );

                continue;
            }

            $type = $section['type'] ?? null;

            if (! is_string($type) || trim($type) === '') {
                $issues[] = new ValidationIssue(
                    path: "{$sectionPath}/type",
                    rule: 'required',
                    message: 'Section type is required and must be a non-empty string.',
                );

                continue;
            }

            $sectionTypeCounts[$type] = ($sectionTypeCounts[$type] ?? 0) + 1;

            if (array_key_exists('disabled', $section) && ! is_bool($section['disabled'])) {
                $issues[] = new ValidationIssue(
                    path: "{$sectionPath}/disabled",
                    rule: 'type',
                    message: 'Section disabled flag must be a boolean.',
                );
            }

            $settings = $section['settings'] ?? null;

            if (! is_array($settings)) {
                $issues[] = new ValidationIssue(
                    path: "{$sectionPath}/settings",
                    rule: 'required',
                    message: 'Section settings must be an object.',
                );
                $settings = [];
            }

            $schema = $sectionSchemas[$type] ?? null;

            if ($hasThemeSchemas && $schema === null) {
                $issues[] = new ValidationIssue(
                    path: "{$sectionPath}/type",
                    rule: 'unknown_section_type',
                    message: "Section type '{$type}' is not defined in the pinned theme version.",
                    allowedValues: array_keys($sectionSchemas),
                    suggestion: 'Choose a section type from the active theme catalog.',
                );

                continue;
            }

            if ($schema !== null) {
                if (isset($schema['limit']) && is_int($schema['limit']) && $sectionTypeCounts[$type] > $schema['limit']) {
                    $issues[] = new ValidationIssue(
                        path: $sectionPath,
                        rule: 'section_limit',
                        message: "Section type '{$type}' may appear at most {$schema['limit']} time(s) per page.",
                        suggestion: "Remove extra '{$type}' sections.",
                    );
                }

                $this->validateSettingsAgainstSchema(
                    $settings,
                    is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
                    "{$sectionPath}/settings",
                    $issues,
                );
            } else {
                $this->validateUntypedSettingsSafety($settings, "{$sectionPath}/settings", $issues);
            }

            $this->validateBlocks($section, $sectionPath, $schema, $explicitBlockSchemas ?? [], 1, $issues);
        }

        return $issues;
    }

    /**
     * Validate a page and throw PageValidationException on any failure.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     * @param  array<string, array<string, mixed>>|null  $explicitBlockSchemas
     *
     * @throws PageValidationException
     */
    public function validateOrFail(
        array $page,
        ?string $themeVersion = null,
        ?array $explicitSectionSchemas = null,
        ?array $explicitBlockSchemas = null,
    ): void {
        $issues = $this->validate($page, $themeVersion, $explicitSectionSchemas, $explicitBlockSchemas);

        if ($issues !== []) {
            throw new PageValidationException($issues);
        }
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateEnvelope(array $page, array &$issues): void
    {
        $allowedEnvelopeKeys = ['schema_version', 'layout', 'sections', 'order'];

        foreach (array_keys($page) as $key) {
            if (! in_array($key, $allowedEnvelopeKeys, true)) {
                $issues[] = new ValidationIssue(
                    path: "/{$key}",
                    rule: 'additional_property',
                    message: "Unknown top-level page property '{$key}'.",
                    allowedValues: $allowedEnvelopeKeys,
                    suggestion: "Remove '{$key}' from the page envelope.",
                );
            }
        }

        if (($page['schema_version'] ?? null) !== PageSchema::VERSION) {
            $issues[] = new ValidationIssue(
                path: '/schema_version',
                rule: 'const',
                message: 'schema_version must equal "'.PageSchema::VERSION.'".',
                allowedValues: [PageSchema::VERSION],
                suggestion: 'Set schema_version to "'.PageSchema::VERSION.'".',
            );
        }

        if (! is_string($page['layout'] ?? null) || trim($page['layout']) === '') {
            $issues[] = new ValidationIssue(
                path: '/layout',
                rule: 'required',
                message: 'Page layout must be a non-empty string.',
                suggestion: 'Set layout to a valid layout name such as "page" or "theme".',
            );
        }

        if (! array_key_exists('sections', $page) || ! is_array($page['sections'])) {
            $issues[] = new ValidationIssue(
                path: '/sections',
                rule: 'required',
                message: 'Page sections must be an object map.',
            );
        }

        if (! array_key_exists('order', $page) || ! is_array($page['order']) || ! array_is_list($page['order'])) {
            $issues[] = new ValidationIssue(
                path: '/order',
                rule: 'required',
                message: 'Page order must be a list of section IDs.',
            );
        }
    }

    /**
     * @param  array<mixed, mixed>  $map
     * @param  array<int, mixed>  $order
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateOrderIntegrity(
        array $map,
        array $order,
        string $mapPath,
        string $orderPath,
        array &$issues,
    ): void {
        $seen = [];

        foreach ($order as $index => $id) {
            if (! is_string($id)) {
                $issues[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'type',
                    message: 'Order entry must be a string ID.',
                );

                continue;
            }

            if (isset($seen[$id])) {
                $issues[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'unique_items',
                    message: "Duplicate ID '{$id}' in {$orderPath}.",
                    suggestion: "Remove duplicate occurrence of '{$id}'.",
                );
            }

            $seen[$id] = true;

            if (! array_key_exists($id, $map)) {
                $issues[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'order_mismatch',
                    message: "ID '{$id}' in {$orderPath} does not exist in {$mapPath}.",
                    suggestion: "Remove '{$id}' from {$orderPath} or add it to {$mapPath}.",
                );
            }
        }

        foreach (array_keys($map) as $id) {
            if (is_string($id) && ! isset($seen[$id])) {
                $issues[] = new ValidationIssue(
                    path: "{$mapPath}/{$id}",
                    rule: 'order_mismatch',
                    message: "ID '{$id}' exists in {$mapPath} but is missing from {$orderPath}.",
                    suggestion: "Add '{$id}' to {$orderPath}.",
                );
            }
        }
    }

    /**
     * Recursively validate blocks inside a section or container block (up to `PageSchema::MAX_BLOCK_DEPTH`).
     *
     * @param  array<string, mixed>  $container
     * @param  array<string, mixed>|null  $containerSchema
     * @param  array<string, array<string, mixed>>  $sharedBlockSchemas
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateBlocks(
        array $container,
        string $containerPath,
        ?array $containerSchema,
        array $sharedBlockSchemas,
        int $depth,
        array &$issues,
    ): void {
        $hasBlocks = array_key_exists('blocks', $container);
        $hasBlockOrder = array_key_exists('block_order', $container);

        if (! $hasBlocks && ! $hasBlockOrder) {
            return;
        }

        if ($depth > PageSchema::MAX_BLOCK_DEPTH) {
            $issues[] = new ValidationIssue(
                path: "{$containerPath}/blocks",
                rule: 'max_block_depth',
                message: 'Nested blocks exceed the maximum depth of '.PageSchema::MAX_BLOCK_DEPTH.' levels.',
                suggestion: 'Flatten nested container blocks to at most '.PageSchema::MAX_BLOCK_DEPTH.' levels deep.',
            );

            return;
        }

        $blocks = is_array($container['blocks'] ?? null) ? $container['blocks'] : [];
        $blockOrder = is_array($container['block_order'] ?? null) ? $container['block_order'] : [];

        if ($hasBlocks && ! is_array($container['blocks'])) {
            $issues[] = new ValidationIssue(
                path: "{$containerPath}/blocks",
                rule: 'type',
                message: 'Container blocks must be an object map.',
            );

            return;
        }

        if ($hasBlockOrder && (! is_array($container['block_order']) || ! array_is_list($container['block_order']))) {
            $issues[] = new ValidationIssue(
                path: "{$containerPath}/block_order",
                rule: 'type',
                message: 'Container block_order must be a list of block IDs.',
            );

            return;
        }

        $maxBlocks = PageSchema::MAX_BLOCKS_PER_SECTION;

        if ($containerSchema !== null && isset($containerSchema['max_blocks']) && is_int($containerSchema['max_blocks'])) {
            $maxBlocks = min(PageSchema::MAX_BLOCKS_HARD_CAP, max(1, $containerSchema['max_blocks']));
        }

        if (count($blocks) > $maxBlocks) {
            $issues[] = new ValidationIssue(
                path: "{$containerPath}/blocks",
                rule: 'max_blocks',
                message: "Container exceeds the maximum of {$maxBlocks} block(s).",
                suggestion: "Remove blocks so this container has at most {$maxBlocks} block(s).",
            );
        }

        $this->validateOrderIntegrity($blocks, $blockOrder, "{$containerPath}/blocks", "{$containerPath}/block_order", $issues);

        $blockSchemaMap = [];

        if ($containerSchema !== null && is_array($containerSchema['blocks'] ?? null)) {
            foreach ($containerSchema['blocks'] as $blockDef) {
                if (is_array($blockDef) && is_string($blockDef['type'] ?? null)) {
                    $blockSchemaMap[$blockDef['type']] = $blockDef;
                }
            }
        }

        if ($containerSchema !== null && is_array($containerSchema['accepts'] ?? null)) {
            foreach ($containerSchema['accepts'] as $acceptedType) {
                if (is_string($acceptedType) && ! isset($blockSchemaMap[$acceptedType]) && isset($sharedBlockSchemas[$acceptedType])) {
                    $blockSchemaMap[$acceptedType] = $sharedBlockSchemas[$acceptedType];
                }
            }
        }

        $blockTypeCounts = [];

        foreach ($blocks as $blockId => $block) {
            $blockPath = "{$containerPath}/blocks/{$blockId}";

            if (! is_string($blockId) || preg_match(PageSchema::NODE_ID_PATTERN, $blockId) !== 1) {
                $issues[] = new ValidationIssue(
                    path: $blockPath,
                    rule: 'invalid_id',
                    message: "Block ID '{$blockId}' must be 1–64 alphanumeric, underscore, or hyphen characters.",
                );
            }

            if (! is_array($block)) {
                $issues[] = new ValidationIssue(
                    path: $blockPath,
                    rule: 'type',
                    message: 'Block entry must be an object.',
                );

                continue;
            }

            $blockType = $block['type'] ?? null;

            if (! is_string($blockType) || trim($blockType) === '') {
                $issues[] = new ValidationIssue(
                    path: "{$blockPath}/type",
                    rule: 'required',
                    message: 'Block type is required.',
                );

                continue;
            }

            if (array_key_exists('disabled', $block) && ! is_bool($block['disabled'])) {
                $issues[] = new ValidationIssue(
                    path: "{$blockPath}/disabled",
                    rule: 'type',
                    message: 'Block disabled flag must be a boolean.',
                );
            }

            if (array_key_exists('static', $block) && ! is_bool($block['static'])) {
                $issues[] = new ValidationIssue(
                    path: "{$blockPath}/static",
                    rule: 'type',
                    message: 'Block static flag must be a boolean.',
                );
            }

            $blockTypeCounts[$blockType] = ($blockTypeCounts[$blockType] ?? 0) + 1;

            $blockSettings = is_array($block['settings'] ?? null) ? $block['settings'] : [];

            if (! is_array($block['settings'] ?? null)) {
                $issues[] = new ValidationIssue(
                    path: "{$blockPath}/settings",
                    rule: 'required',
                    message: 'Block settings must be an object.',
                );
            }

            $blockDef = null;

            if ($containerSchema !== null) {
                $isStaticBlock = ($block['static'] ?? false) === true;
                $blockDef = $blockSchemaMap[$blockType] ?? ($isStaticBlock ? ($sharedBlockSchemas[$blockType] ?? null) : null);

                if ($blockDef === null && ! $isStaticBlock) {
                    $issues[] = new ValidationIssue(
                        path: "{$blockPath}/type",
                        rule: 'unknown_block_type',
                        message: "Block type '{$blockType}' is not allowed inside this container.",
                        allowedValues: array_keys($blockSchemaMap),
                    );

                    continue;
                }

                if ($blockDef !== null) {
                    if (isset($blockDef['limit']) && is_int($blockDef['limit']) && $blockTypeCounts[$blockType] > $blockDef['limit']) {
                        $issues[] = new ValidationIssue(
                            path: $blockPath,
                            rule: 'block_limit',
                            message: "Block type '{$blockType}' may appear at most {$blockDef['limit']} time(s) in this container.",
                        );
                    }

                    $this->validateSettingsAgainstSchema(
                        $blockSettings,
                        is_array($blockDef['settings'] ?? null) ? $blockDef['settings'] : [],
                        "{$blockPath}/settings",
                        $issues,
                    );
                }
            } else {
                $this->validateUntypedSettingsSafety($blockSettings, "{$blockPath}/settings", $issues);
            }

            if (array_key_exists('blocks', $block) || array_key_exists('block_order', $block)) {
                $this->validateBlocks($block, $blockPath, $blockDef, $sharedBlockSchemas, $depth + 1, $issues);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $settingSchemas
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateSettingsAgainstSchema(
        array $settings,
        array $settingSchemas,
        string $basePath,
        array &$issues,
    ): void {
        $indexed = [];

        foreach ($settingSchemas as $def) {
            if (! is_array($def) || ! is_string($def['id'] ?? null)) {
                continue;
            }

            $type = is_string($def['type'] ?? null) ? $def['type'] : '';

            if ($this->settingTypes->has($type) && $this->settingTypes->get($type)->isLayoutOnly()) {
                continue;
            }

            $indexed[$def['id']] = $def;
        }

        foreach ($indexed as $id => $def) {
            $path = "{$basePath}/{$id}";
            $exists = array_key_exists($id, $settings);
            $value = $settings[$id] ?? null;

            if (($def['required'] ?? false) === true && (! $exists || $value === null || $value === '')) {
                $issues[] = new ValidationIssue(
                    path: $path,
                    rule: 'required',
                    message: "Setting '{$id}' is required.",
                    suggestion: isset($def['default']) ? 'Provide a value or use default: '.json_encode($def['default']) : null,
                );

                continue;
            }

            if (! $exists || $value === null) {
                continue;
            }

            $this->validateSingleSetting($value, $def, $path, $issues);
        }

        foreach (array_keys($settings) as $key) {
            if (! array_key_exists($key, $indexed)) {
                $issues[] = new ValidationIssue(
                    path: "{$basePath}/{$key}",
                    rule: 'unknown_setting',
                    message: "Unknown setting '{$key}'.",
                    allowedValues: array_keys($indexed),
                    suggestion: "Remove '{$key}' or use one of the declared setting IDs.",
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateSingleSetting(mixed $value, array $def, string $path, array &$issues): void
    {
        $type = is_string($def['type'] ?? null) ? $def['type'] : '';

        if (! $this->settingTypes->has($type)) {
            $issues[] = new ValidationIssue(
                path: $path,
                rule: 'unknown_setting_type',
                message: "Setting uses unregistered type '{$type}'.",
            );

            return;
        }

        $context = new SettingContext(
            richTextSanitizer: $this->richTextSanitizer,
            urlValidator: $this->urlValidator,
        );

        foreach ($this->settingTypes->validate($value, $def, $path, $context) as $issue) {
            $issues[] = $issue;
        }
    }

    /**
     * Fallback security scan when validating without a theme schema.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateUntypedSettingsSafety(array $settings, string $basePath, array &$issues): void
    {
        foreach ($settings as $key => $value) {
            if (! is_string($value)) {
                continue;
            }

            if ($this->richTextSanitizer->containsDisallowedMarkup($value)) {
                $issues[] = new ValidationIssue(
                    path: "{$basePath}/{$key}",
                    rule: 'disallowed_markup',
                    message: 'Setting contains disallowed HTML/script markup or unsafe URL scheme.',
                    suggestion: 'Remove scripts, inline event handlers, and javascript:/data: URLs.',
                );
            }
        }
    }
}
