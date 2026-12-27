<?php

namespace PagekitStudio\Pages;

use PagekitStudio\Contracts\SectionSchemaRepository;
use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Data\ValidationResult;
use PagekitStudio\Enums\ValidationMode;
use PagekitStudio\Exceptions\PageValidationException;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Settings\SettingTypeRegistry;

class PageValidator
{
    /**
     * Security rules emitted by setting validators that ALWAYS block saves,
     * even in `ValidationMode::Draft`.
     *
     * @var array<int, string>
     */
    private const SECURITY_RULES = [
        'disallowed_markup',
        'unsafe_url',
        'unsafe_css',
    ];

    public function __construct(
        private readonly SectionSchemaRepository $schemaRepository,
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly UrlSettingValidator $urlValidator,
        private readonly SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
        private readonly ValidationMode $mode = ValidationMode::Draft,
    ) {}

    /**
     * Return a fluent validator configured for Draft saves:
     * only structural corruption and security violations fail; authoring rules become warnings.
     */
    public function forDraft(): self
    {
        return new self(
            $this->schemaRepository,
            $this->richTextSanitizer,
            $this->urlValidator,
            $this->settingTypes,
            ValidationMode::Draft,
        );
    }

    /**
     * Return a fluent validator configured for Strict validation (theme tests, CI, or strict publish gates):
     * structural, security, and full schema authoring rules are all enforced as errors.
     */
    public function strict(): self
    {
        return new self(
            $this->schemaRepository,
            $this->richTextSanitizer,
            $this->urlValidator,
            $this->settingTypes,
            ValidationMode::Strict,
        );
    }

    /**
     * Alias for `strict()` when a host explicitly opts into strict publish-time schema enforcement.
     */
    public function forPublish(): self
    {
        return $this->strict();
    }

    /**
     * Validate a Page Schema v2.0 payload and return a structured `ValidationResult`
     * separating blocking `errors` from non-blocking `warnings`.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     * @param  array<string, array<string, mixed>>|null  $explicitBlockSchemas
     */
    public function check(
        array $page,
        ?string $themeVersion = null,
        ?array $explicitSectionSchemas = null,
        ?array $explicitBlockSchemas = null,
        ?ValidationMode $mode = null,
    ): ValidationResult {
        $activeMode = $mode ?? $this->mode;
        $errors = [];
        $warnings = [];

        $this->validateEnvelope($page, $errors);

        $encodedBytes = strlen((string) json_encode($page, JSON_UNESCAPED_UNICODE));

        if ($encodedBytes > PageSchema::MAX_PAGE_BYTES) {
            $errors[] = new ValidationIssue(
                path: '/',
                rule: 'max_page_size',
                message: 'Page exceeds the maximum size of '.PageSchema::MAX_PAGE_BYTES.' bytes.',
                suggestion: 'Split large content across multiple pages or shorten inline blocks.',
            );
        }

        $sections = is_array($page['sections'] ?? null) ? $page['sections'] : [];
        $order = is_array($page['order'] ?? null) ? $page['order'] : [];

        if (count($sections) > PageSchema::MAX_SECTIONS) {
            $errors[] = new ValidationIssue(
                path: '/sections',
                rule: 'max_sections',
                message: 'Page exceeds the maximum of '.PageSchema::MAX_SECTIONS.' sections.',
                suggestion: 'Remove or consolidate sections so there are at most '.PageSchema::MAX_SECTIONS.'.',
            );
        }

        $this->validateOrderIntegrity($sections, $order, '/sections', '/order', $errors);

        $sectionSchemas = $explicitSectionSchemas ?? $this->schemaRepository->forThemeVersion($themeVersion);
        $hasThemeSchemas = $sectionSchemas !== [];
        $sectionTypeCounts = [];

        foreach ($sections as $sectionId => $section) {
            $sectionPath = "/sections/{$sectionId}";

            if (! is_string($sectionId) || preg_match(PageSchema::NODE_ID_PATTERN, $sectionId) !== 1) {
                $errors[] = new ValidationIssue(
                    path: $sectionPath,
                    rule: 'invalid_id',
                    message: "Section ID '{$sectionId}' must be 1–64 alphanumeric, underscore, or hyphen characters.",
                    suggestion: 'Use a short alphanumeric ID such as hero1 or pricing_main.',
                );
            }

            if (! is_array($section)) {
                $errors[] = new ValidationIssue(
                    path: $sectionPath,
                    rule: 'type',
                    message: 'Section entry must be an object.',
                );

                continue;
            }

            $type = $section['type'] ?? null;

            if (! is_string($type) || trim($type) === '') {
                $errors[] = new ValidationIssue(
                    path: "{$sectionPath}/type",
                    rule: 'required',
                    message: 'Section type is required and must be a non-empty string.',
                );

                continue;
            }

            $sectionTypeCounts[$type] = ($sectionTypeCounts[$type] ?? 0) + 1;

            if (array_key_exists('disabled', $section) && ! is_bool($section['disabled'])) {
                $errors[] = new ValidationIssue(
                    path: "{$sectionPath}/disabled",
                    rule: 'type',
                    message: 'Section disabled flag must be a boolean.',
                );
            }

            $settings = $section['settings'] ?? null;

            if (! is_array($settings)) {
                $errors[] = new ValidationIssue(
                    path: "{$sectionPath}/settings",
                    rule: 'required',
                    message: 'Section settings must be an object.',
                );
                $settings = [];
            }

            $schema = $sectionSchemas[$type] ?? null;

            if ($hasThemeSchemas && $schema === null) {
                $this->recordAuthoringIssue(
                    new ValidationIssue(
                        path: "{$sectionPath}/type",
                        rule: 'unknown_section_type',
                        message: "Section type '{$type}' is not defined in the pinned theme version.",
                        allowedValues: array_keys($sectionSchemas),
                        suggestion: 'Choose a section type from the active theme catalog.',
                    ),
                    $activeMode,
                    $errors,
                    $warnings,
                );

                // Even unknown sections are always scanned for XSS / unsafe markup & URLs
                $this->validateUntypedSettingsSafety($settings, "{$sectionPath}/settings", $errors);
                $this->validateBlocks($section, $sectionPath, null, $explicitBlockSchemas ?? [], 1, $activeMode, $errors, $warnings);

                continue;
            }

            if ($schema !== null) {
                if (isset($schema['limit']) && is_int($schema['limit']) && $sectionTypeCounts[$type] > $schema['limit']) {
                    $this->recordAuthoringIssue(
                        new ValidationIssue(
                            path: $sectionPath,
                            rule: 'section_limit',
                            message: "Section type '{$type}' may appear at most {$schema['limit']} time(s) per page.",
                            suggestion: "Remove extra '{$type}' sections.",
                        ),
                        $activeMode,
                        $errors,
                        $warnings,
                    );
                }

                $this->validateSettingsAgainstSchema(
                    $settings,
                    is_array($schema['settings'] ?? null) ? $schema['settings'] : [],
                    "{$sectionPath}/settings",
                    $activeMode,
                    $errors,
                    $warnings,
                );
            } else {
                $this->validateUntypedSettingsSafety($settings, "{$sectionPath}/settings", $errors);
            }

            $this->validateBlocks($section, $sectionPath, $schema, $explicitBlockSchemas ?? [], 1, $activeMode, $errors, $warnings);
        }

        return new ValidationResult(errors: $errors, warnings: $warnings);
    }

    /**
     * Validate a Page Schema v2.0 payload and return blocking issues for the active mode.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     * @param  array<string, array<string, mixed>>|null  $explicitBlockSchemas
     * @return list<ValidationIssue>
     */
    public function validate(
        array $page,
        ?string $themeVersion = null,
        ?array $explicitSectionSchemas = null,
        ?array $explicitBlockSchemas = null,
        ?ValidationMode $mode = null,
    ): array {
        return $this->check($page, $themeVersion, $explicitSectionSchemas, $explicitBlockSchemas, $mode)->errors;
    }

    /**
     * Validate a page and throw PageValidationException on any blocking failure.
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
        ?ValidationMode $mode = null,
    ): void {
        $result = $this->check($page, $themeVersion, $explicitSectionSchemas, $explicitBlockSchemas, $mode);

        if ($result->fails()) {
            throw new PageValidationException($result->errors);
        }
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  list<ValidationIssue>  $errors
     */
    private function validateEnvelope(array $page, array &$errors): void
    {
        $allowedEnvelopeKeys = ['schema_version', 'layout', 'sections', 'order'];

        foreach (array_keys($page) as $key) {
            if (! in_array($key, $allowedEnvelopeKeys, true)) {
                $errors[] = new ValidationIssue(
                    path: "/{$key}",
                    rule: 'additional_property',
                    message: "Unknown top-level page property '{$key}'.",
                    allowedValues: $allowedEnvelopeKeys,
                    suggestion: "Remove '{$key}' from the page envelope.",
                );
            }
        }

        if (($page['schema_version'] ?? null) !== PageSchema::VERSION) {
            $errors[] = new ValidationIssue(
                path: '/schema_version',
                rule: 'const',
                message: 'schema_version must equal "'.PageSchema::VERSION.'".',
                allowedValues: [PageSchema::VERSION],
                suggestion: 'Set schema_version to "'.PageSchema::VERSION.'".',
            );
        }

        if (! is_string($page['layout'] ?? null) || trim($page['layout']) === '') {
            $errors[] = new ValidationIssue(
                path: '/layout',
                rule: 'required',
                message: 'Page layout must be a non-empty string.',
                suggestion: 'Set layout to a valid layout name such as "page" or "theme".',
            );
        }

        if (! array_key_exists('sections', $page) || ! is_array($page['sections'])) {
            $errors[] = new ValidationIssue(
                path: '/sections',
                rule: 'required',
                message: 'Page sections must be an object map.',
            );
        }

        if (! array_key_exists('order', $page) || ! is_array($page['order']) || ! array_is_list($page['order'])) {
            $errors[] = new ValidationIssue(
                path: '/order',
                rule: 'required',
                message: 'Page order must be a list of section IDs.',
            );
        }
    }

    /**
     * @param  array<mixed, mixed>  $map
     * @param  array<int, mixed>  $order
     * @param  list<ValidationIssue>  $errors
     */
    private function validateOrderIntegrity(
        array $map,
        array $order,
        string $mapPath,
        string $orderPath,
        array &$errors,
    ): void {
        $seen = [];

        foreach ($order as $index => $id) {
            if (! is_string($id)) {
                $errors[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'type',
                    message: 'Order entry must be a string ID.',
                );

                continue;
            }

            if (isset($seen[$id])) {
                $errors[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'unique_items',
                    message: "Duplicate ID '{$id}' in {$orderPath}.",
                    suggestion: "Remove duplicate occurrence of '{$id}'.",
                );
            }

            $seen[$id] = true;

            if (! array_key_exists($id, $map)) {
                $errors[] = new ValidationIssue(
                    path: "{$orderPath}/{$index}",
                    rule: 'order_mismatch',
                    message: "ID '{$id}' in {$orderPath} does not exist in {$mapPath}.",
                    suggestion: "Remove '{$id}' from {$orderPath} or add it to {$mapPath}.",
                );
            }
        }

        foreach (array_keys($map) as $id) {
            if (is_string($id) && ! isset($seen[$id])) {
                $errors[] = new ValidationIssue(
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
     * @param  list<ValidationIssue>  $errors
     * @param  list<ValidationIssue>  $warnings
     */
    private function validateBlocks(
        array $container,
        string $containerPath,
        ?array $containerSchema,
        array $sharedBlockSchemas,
        int $depth,
        ValidationMode $mode,
        array &$errors,
        array &$warnings,
    ): void {
        $hasBlocks = array_key_exists('blocks', $container);
        $hasBlockOrder = array_key_exists('block_order', $container);

        if (! $hasBlocks && ! $hasBlockOrder) {
            return;
        }

        if ($depth > PageSchema::MAX_BLOCK_DEPTH) {
            $errors[] = new ValidationIssue(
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
            $errors[] = new ValidationIssue(
                path: "{$containerPath}/blocks",
                rule: 'type',
                message: 'Container blocks must be an object map.',
            );

            return;
        }

        if ($hasBlockOrder && (! is_array($container['block_order']) || ! array_is_list($container['block_order']))) {
            $errors[] = new ValidationIssue(
                path: "{$containerPath}/block_order",
                rule: 'type',
                message: 'Container block_order must be a list of block IDs.',
            );

            return;
        }

        if (count($blocks) > PageSchema::MAX_BLOCKS_HARD_CAP) {
            $errors[] = new ValidationIssue(
                path: "{$containerPath}/blocks",
                rule: 'max_blocks',
                message: 'Container exceeds the hard maximum of '.PageSchema::MAX_BLOCKS_HARD_CAP.' blocks.',
                suggestion: 'Remove blocks so this container has at most '.PageSchema::MAX_BLOCKS_HARD_CAP.' blocks.',
            );
        } else {
            $maxBlocks = PageSchema::MAX_BLOCKS_PER_SECTION;

            if ($containerSchema !== null && isset($containerSchema['max_blocks']) && is_int($containerSchema['max_blocks'])) {
                $maxBlocks = min(PageSchema::MAX_BLOCKS_HARD_CAP, max(1, $containerSchema['max_blocks']));
            }

            if (count($blocks) > $maxBlocks) {
                $this->recordAuthoringIssue(
                    new ValidationIssue(
                        path: "{$containerPath}/blocks",
                        rule: 'max_blocks',
                        message: "Container exceeds the maximum of {$maxBlocks} block(s).",
                        suggestion: "Remove blocks so this container has at most {$maxBlocks} block(s).",
                    ),
                    $mode,
                    $errors,
                    $warnings,
                );
            }
        }

        $this->validateOrderIntegrity($blocks, $blockOrder, "{$containerPath}/blocks", "{$containerPath}/block_order", $errors);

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
                $errors[] = new ValidationIssue(
                    path: $blockPath,
                    rule: 'invalid_id',
                    message: "Block ID '{$blockId}' must be 1–64 alphanumeric, underscore, or hyphen characters.",
                );
            }

            if (! is_array($block)) {
                $errors[] = new ValidationIssue(
                    path: $blockPath,
                    rule: 'type',
                    message: 'Block entry must be an object.',
                );

                continue;
            }

            $blockType = $block['type'] ?? null;

            if (! is_string($blockType) || trim($blockType) === '') {
                $errors[] = new ValidationIssue(
                    path: "{$blockPath}/type",
                    rule: 'required',
                    message: 'Block type is required.',
                );

                continue;
            }

            if (array_key_exists('disabled', $block) && ! is_bool($block['disabled'])) {
                $errors[] = new ValidationIssue(
                    path: "{$blockPath}/disabled",
                    rule: 'type',
                    message: 'Block disabled flag must be a boolean.',
                );
            }

            if (array_key_exists('static', $block) && ! is_bool($block['static'])) {
                $errors[] = new ValidationIssue(
                    path: "{$blockPath}/static",
                    rule: 'type',
                    message: 'Block static flag must be a boolean.',
                );
            }

            $blockTypeCounts[$blockType] = ($blockTypeCounts[$blockType] ?? 0) + 1;

            $blockSettings = is_array($block['settings'] ?? null) ? $block['settings'] : [];

            if (! is_array($block['settings'] ?? null)) {
                $errors[] = new ValidationIssue(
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
                    $this->recordAuthoringIssue(
                        new ValidationIssue(
                            path: "{$blockPath}/type",
                            rule: 'unknown_block_type',
                            message: "Block type '{$blockType}' is not allowed inside this container.",
                            allowedValues: array_keys($blockSchemaMap),
                        ),
                        $mode,
                        $errors,
                        $warnings,
                    );

                    $this->validateUntypedSettingsSafety($blockSettings, "{$blockPath}/settings", $errors);

                    if (array_key_exists('blocks', $block) || array_key_exists('block_order', $block)) {
                        $this->validateBlocks($block, $blockPath, null, $sharedBlockSchemas, $depth + 1, $mode, $errors, $warnings);
                    }

                    continue;
                }

                if ($blockDef !== null) {
                    if (isset($blockDef['limit']) && is_int($blockDef['limit']) && $blockTypeCounts[$blockType] > $blockDef['limit']) {
                        $this->recordAuthoringIssue(
                            new ValidationIssue(
                                path: $blockPath,
                                rule: 'block_limit',
                                message: "Block type '{$blockType}' may appear at most {$blockDef['limit']} time(s) in this container.",
                            ),
                            $mode,
                            $errors,
                            $warnings,
                        );
                    }

                    $this->validateSettingsAgainstSchema(
                        $blockSettings,
                        is_array($blockDef['settings'] ?? null) ? $blockDef['settings'] : [],
                        "{$blockPath}/settings",
                        $mode,
                        $errors,
                        $warnings,
                    );
                }
            } else {
                $this->validateUntypedSettingsSafety($blockSettings, "{$blockPath}/settings", $errors);
            }

            if (array_key_exists('blocks', $block) || array_key_exists('block_order', $block)) {
                $this->validateBlocks($block, $blockPath, $blockDef, $sharedBlockSchemas, $depth + 1, $mode, $errors, $warnings);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $settingSchemas
     * @param  list<ValidationIssue>  $errors
     * @param  list<ValidationIssue>  $warnings
     */
    private function validateSettingsAgainstSchema(
        array $settings,
        array $settingSchemas,
        string $basePath,
        ValidationMode $mode,
        array &$errors,
        array &$warnings,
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

            $hasDefault = array_key_exists('default', $def) && $def['default'] !== null && $def['default'] !== '';

            if (($def['required'] ?? false) === true) {
                $isMissingWithoutDefault = ! $exists && ! $hasDefault;
                $isExplicitlyBlank = $exists && ($value === null || $value === '');

                if ($isMissingWithoutDefault || $isExplicitlyBlank) {
                    $this->recordAuthoringIssue(
                        new ValidationIssue(
                            path: $path,
                            rule: 'required',
                            message: "Setting '{$id}' is required.",
                            suggestion: isset($def['default']) ? 'Provide a value or use default: '.json_encode($def['default']) : null,
                        ),
                        $mode,
                        $errors,
                        $warnings,
                    );

                    continue;
                }
            }

            if (! $exists || $value === null) {
                continue;
            }

            $this->validateSingleSetting($value, $def, $path, $mode, $errors, $warnings);
        }

        foreach ($settings as $key => $value) {
            if (! array_key_exists($key, $indexed)) {
                $this->recordAuthoringIssue(
                    new ValidationIssue(
                        path: "{$basePath}/{$key}",
                        rule: 'unknown_setting',
                        message: "Unknown setting '{$key}'.",
                        allowedValues: array_keys($indexed),
                        suggestion: "Remove '{$key}' or use one of the declared setting IDs.",
                    ),
                    $mode,
                    $errors,
                    $warnings,
                );

                // Even extra/unknown settings are still checked for XSS / disallowed markup
                if (is_string($value) && $this->richTextSanitizer->containsDisallowedMarkup($value)) {
                    $errors[] = new ValidationIssue(
                        path: "{$basePath}/{$key}",
                        rule: 'disallowed_markup',
                        message: 'Setting contains disallowed HTML/script markup or unsafe URL scheme.',
                        suggestion: 'Remove scripts, inline event handlers, and javascript:/data: URLs.',
                    );
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  list<ValidationIssue>  $errors
     * @param  list<ValidationIssue>  $warnings
     */
    private function validateSingleSetting(
        mixed $value,
        array $def,
        string $path,
        ValidationMode $mode,
        array &$errors,
        array &$warnings,
    ): void {
        $type = is_string($def['type'] ?? null) ? $def['type'] : '';

        if (! $this->settingTypes->has($type)) {
            $this->recordAuthoringIssue(
                new ValidationIssue(
                    path: $path,
                    rule: 'unknown_setting_type',
                    message: "Setting uses unregistered type '{$type}'.",
                ),
                $mode,
                $errors,
                $warnings,
            );

            if (is_string($value) && $this->richTextSanitizer->containsDisallowedMarkup($value)) {
                $errors[] = new ValidationIssue(
                    path: $path,
                    rule: 'disallowed_markup',
                    message: 'Setting contains disallowed HTML/script markup or unsafe URL scheme.',
                    suggestion: 'Remove scripts, inline event handlers, and javascript:/data: URLs.',
                );
            }

            return;
        }

        $context = new SettingContext(
            richTextSanitizer: $this->richTextSanitizer,
            urlValidator: $this->urlValidator,
        );

        foreach ($this->settingTypes->validate($value, $def, $path, $context) as $issue) {
            if (in_array($issue->rule, self::SECURITY_RULES, true)) {
                $errors[] = $issue;
            } else {
                $this->recordAuthoringIssue($issue, $mode, $errors, $warnings);
            }
        }
    }

    /**
     * Fallback security scan when validating without a theme schema.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<ValidationIssue>  $errors
     */
    private function validateUntypedSettingsSafety(array $settings, string $basePath, array &$errors): void
    {
        foreach ($settings as $key => $value) {
            if (! is_string($value)) {
                continue;
            }

            if ($this->richTextSanitizer->containsDisallowedMarkup($value)) {
                $errors[] = new ValidationIssue(
                    path: "{$basePath}/{$key}",
                    rule: 'disallowed_markup',
                    message: 'Setting contains disallowed HTML/script markup or unsafe URL scheme.',
                    suggestion: 'Remove scripts, inline event handlers, and javascript:/data: URLs.',
                );
            }
        }
    }

    /**
     * Route a soft authoring/schema issue to `errors` (Strict mode) or `warnings` (Draft mode).
     *
     * @param  list<ValidationIssue>  $errors
     * @param  list<ValidationIssue>  $warnings
     */
    private function recordAuthoringIssue(
        ValidationIssue $issue,
        ValidationMode $mode,
        array &$errors,
        array &$warnings,
    ): void {
        if ($mode === ValidationMode::Strict) {
            $errors[] = $issue;
        } else {
            $warnings[] = $issue;
        }
    }
}
