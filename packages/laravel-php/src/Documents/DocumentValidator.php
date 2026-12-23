<?php

namespace PagekitStudio\Laravel\Documents;

use PagekitStudio\Laravel\Contracts\SectionSchemaRepository;
use PagekitStudio\Laravel\Data\ValidationIssue;
use PagekitStudio\Laravel\Enums\DocumentChannel;
use PagekitStudio\Laravel\Enums\DocumentKind;
use PagekitStudio\Laravel\Exceptions\DocumentValidationException;
use PagekitStudio\Laravel\Settings\SettingContext;
use PagekitStudio\Laravel\Settings\SettingTypeRegistry;

class DocumentValidator
{
    public function __construct(
        private readonly SectionSchemaRepository $schemaRepository,
        private readonly RichTextSanitizer $richTextSanitizer,
        private readonly UrlSettingValidator $urlValidator,
        private readonly SettingTypeRegistry $settingTypes = new SettingTypeRegistry,
    ) {}

    /**
     * Validate a Document Schema v2.0 payload against the core envelope
     * and the pinned theme version's section schemas.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     * @return array<int, ValidationIssue>
     */
    public function validate(
        array $document,
        ?string $themeVersionId = null,
        ?array $explicitSectionSchemas = null,
    ): array {
        $issues = [];

        $this->validateEnvelope($document, $issues);

        $encodedBytes = strlen((string) json_encode($document, JSON_UNESCAPED_UNICODE));

        if ($encodedBytes > DocumentSchema::MAX_DOCUMENT_BYTES) {
            $issues[] = new ValidationIssue(
                path: '/',
                rule: 'max_document_size',
                message: 'Document exceeds the maximum size of '.DocumentSchema::MAX_DOCUMENT_BYTES.' bytes.',
                suggestion: 'Split large content across multiple pages or shorten inline blocks.',
            );
        }

        $sections = is_array($document['sections'] ?? null) ? $document['sections'] : [];
        $order = is_array($document['order'] ?? null) ? $document['order'] : [];
        $channel = is_string($document['channel'] ?? null) ? $document['channel'] : null;

        if (count($sections) > DocumentSchema::MAX_SECTIONS) {
            $issues[] = new ValidationIssue(
                path: '/sections',
                rule: 'max_sections',
                message: 'Document exceeds the maximum of '.DocumentSchema::MAX_SECTIONS.' sections.',
                suggestion: 'Remove or consolidate sections so there are at most '.DocumentSchema::MAX_SECTIONS.'.',
            );
        }

        $this->validateOrderIntegrity($sections, $order, '/sections', '/order', $issues);

        $sectionSchemas = $explicitSectionSchemas ?? $this->schemaRepository->forThemeVersion($themeVersionId);
        $hasThemeSchemas = $sectionSchemas !== [];
        $sectionTypeCounts = [];

        foreach ($sections as $sectionId => $section) {
            $sectionPath = "/sections/{$sectionId}";

            if (! is_string($sectionId) || preg_match(DocumentSchema::NODE_ID_PATTERN, $sectionId) !== 1) {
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
                $allowedChannels = $schema['channels'] ?? null;

                if (is_array($allowedChannels) && $channel !== null && ! in_array($channel, $allowedChannels, true)) {
                    $issues[] = new ValidationIssue(
                        path: "{$sectionPath}/type",
                        rule: 'channel_not_supported',
                        message: "Section type '{$type}' does not support channel '{$channel}'.",
                        allowedValues: array_values($allowedChannels),
                        suggestion: "Use a section that supports the '{$channel}' channel.",
                    );
                }

                if (isset($schema['limit']) && is_int($schema['limit']) && $sectionTypeCounts[$type] > $schema['limit']) {
                    $issues[] = new ValidationIssue(
                        path: $sectionPath,
                        rule: 'section_limit',
                        message: "Section type '{$type}' may appear at most {$schema['limit']} time(s) per document.",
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

            $this->validateBlocks($section, $sectionPath, $schema, $issues);
        }

        return $issues;
    }

    /**
     * Validate a document and throw DocumentValidationException on any failure.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, array<string, mixed>>|null  $explicitSectionSchemas
     *
     * @throws DocumentValidationException
     */
    public function validateOrFail(
        array $document,
        ?string $themeVersionId = null,
        ?array $explicitSectionSchemas = null,
    ): void {
        $issues = $this->validate($document, $themeVersionId, $explicitSectionSchemas);

        if ($issues !== []) {
            throw new DocumentValidationException($issues);
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateEnvelope(array $document, array &$issues): void
    {
        $allowedEnvelopeKeys = ['schema_version', 'kind', 'channel', 'layout', 'sections', 'order'];

        foreach (array_keys($document) as $key) {
            if (! in_array($key, $allowedEnvelopeKeys, true)) {
                $issues[] = new ValidationIssue(
                    path: "/{$key}",
                    rule: 'additional_property',
                    message: "Unknown top-level document property '{$key}'.",
                    allowedValues: $allowedEnvelopeKeys,
                    suggestion: "Remove '{$key}' from the document envelope.",
                );
            }
        }

        if (($document['schema_version'] ?? null) !== DocumentSchema::VERSION) {
            $issues[] = new ValidationIssue(
                path: '/schema_version',
                rule: 'const',
                message: 'schema_version must equal "'.DocumentSchema::VERSION.'".',
                allowedValues: [DocumentSchema::VERSION],
                suggestion: 'Set schema_version to "'.DocumentSchema::VERSION.'".',
            );
        }

        $validKinds = array_map(static fn (DocumentKind $k): string => $k->value, DocumentKind::cases());

        if (! is_string($document['kind'] ?? null) || ! in_array($document['kind'], $validKinds, true)) {
            $issues[] = new ValidationIssue(
                path: '/kind',
                rule: 'enum',
                message: 'Document kind is invalid or missing.',
                allowedValues: $validKinds,
            );
        }

        $validChannels = array_map(static fn (DocumentChannel $c): string => $c->value, DocumentChannel::cases());

        if (! is_string($document['channel'] ?? null) || ! in_array($document['channel'], $validChannels, true)) {
            $issues[] = new ValidationIssue(
                path: '/channel',
                rule: 'enum',
                message: 'Document channel is invalid or missing.',
                allowedValues: $validChannels,
            );
        }

        if (! is_string($document['layout'] ?? null) || trim($document['layout']) === '') {
            $issues[] = new ValidationIssue(
                path: '/layout',
                rule: 'required',
                message: 'Document layout must be a non-empty string.',
                suggestion: 'Set layout to "page", "email", or "form".',
            );
        }

        if (! array_key_exists('sections', $document) || ! is_array($document['sections'])) {
            $issues[] = new ValidationIssue(
                path: '/sections',
                rule: 'required',
                message: 'Document sections must be an object map.',
            );
        }

        if (! array_key_exists('order', $document) || ! is_array($document['order']) || ! array_is_list($document['order'])) {
            $issues[] = new ValidationIssue(
                path: '/order',
                rule: 'required',
                message: 'Document order must be a list of section IDs.',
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
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>|null  $sectionSchema
     * @param  array<int, ValidationIssue>  $issues
     */
    private function validateBlocks(
        array $section,
        string $sectionPath,
        ?array $sectionSchema,
        array &$issues,
    ): void {
        $hasBlocks = array_key_exists('blocks', $section);
        $hasBlockOrder = array_key_exists('block_order', $section);

        if (! $hasBlocks && ! $hasBlockOrder) {
            return;
        }

        $blocks = is_array($section['blocks'] ?? null) ? $section['blocks'] : [];
        $blockOrder = is_array($section['block_order'] ?? null) ? $section['block_order'] : [];

        if ($hasBlocks && ! is_array($section['blocks'])) {
            $issues[] = new ValidationIssue(
                path: "{$sectionPath}/blocks",
                rule: 'type',
                message: 'Section blocks must be an object map.',
            );

            return;
        }

        if ($hasBlockOrder && (! is_array($section['block_order']) || ! array_is_list($section['block_order']))) {
            $issues[] = new ValidationIssue(
                path: "{$sectionPath}/block_order",
                rule: 'type',
                message: 'Section block_order must be a list of block IDs.',
            );

            return;
        }

        $maxBlocks = DocumentSchema::MAX_BLOCKS_PER_SECTION;

        if ($sectionSchema !== null && isset($sectionSchema['max_blocks']) && is_int($sectionSchema['max_blocks'])) {
            $maxBlocks = min(DocumentSchema::MAX_BLOCKS_HARD_CAP, max(1, $sectionSchema['max_blocks']));
        }

        if (count($blocks) > $maxBlocks) {
            $issues[] = new ValidationIssue(
                path: "{$sectionPath}/blocks",
                rule: 'max_blocks',
                message: "Section exceeds the maximum of {$maxBlocks} block(s).",
                suggestion: "Remove blocks so this section has at most {$maxBlocks} block(s).",
            );
        }

        $this->validateOrderIntegrity($blocks, $blockOrder, "{$sectionPath}/blocks", "{$sectionPath}/block_order", $issues);

        $blockSchemaMap = [];

        if ($sectionSchema !== null && is_array($sectionSchema['blocks'] ?? null)) {
            foreach ($sectionSchema['blocks'] as $blockDef) {
                if (is_array($blockDef) && is_string($blockDef['type'] ?? null)) {
                    $blockSchemaMap[$blockDef['type']] = $blockDef;
                }
            }
        }

        $blockTypeCounts = [];

        foreach ($blocks as $blockId => $block) {
            $blockPath = "{$sectionPath}/blocks/{$blockId}";

            if (! is_string($blockId) || preg_match(DocumentSchema::NODE_ID_PATTERN, $blockId) !== 1) {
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

            $blockTypeCounts[$blockType] = ($blockTypeCounts[$blockType] ?? 0) + 1;

            $blockSettings = is_array($block['settings'] ?? null) ? $block['settings'] : [];

            if (! is_array($block['settings'] ?? null)) {
                $issues[] = new ValidationIssue(
                    path: "{$blockPath}/settings",
                    rule: 'required',
                    message: 'Block settings must be an object.',
                );
            }

            if ($sectionSchema !== null) {
                $blockDef = $blockSchemaMap[$blockType] ?? null;

                if ($blockDef === null) {
                    $issues[] = new ValidationIssue(
                        path: "{$blockPath}/type",
                        rule: 'unknown_block_type',
                        message: "Block type '{$blockType}' is not allowed inside this section.",
                        allowedValues: array_keys($blockSchemaMap),
                    );

                    continue;
                }

                if (isset($blockDef['limit']) && is_int($blockDef['limit']) && $blockTypeCounts[$blockType] > $blockDef['limit']) {
                    $issues[] = new ValidationIssue(
                        path: $blockPath,
                        rule: 'block_limit',
                        message: "Block type '{$blockType}' may appear at most {$blockDef['limit']} time(s) in this section.",
                    );
                }

                $this->validateSettingsAgainstSchema(
                    $blockSettings,
                    is_array($blockDef['settings'] ?? null) ? $blockDef['settings'] : [],
                    "{$blockPath}/settings",
                    $issues,
                );
            } else {
                $this->validateUntypedSettingsSafety($blockSettings, "{$blockPath}/settings", $issues);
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
