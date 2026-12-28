<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Pages\UrlSettingValidator;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Settings\SettingTypeRegistry;

/**
 * Schema-driven repeatable `list` setting type supporting:
 * 1. Manual item lists whose subfields compose any registered `SettingType` via `item_schema`.
 * 2. Dynamic backend source bindings stored as `{ "$source": "<category>:<id>", "label"?: string, "category"?: string }`.
 */
final class ListSettingType extends AbstractSettingType
{
    public const MAX_ITEMS_HARD_CAP = 100;

    public const SOURCE_REF_PATTERN = '/^[a-z0-9_-]{1,64}:[a-z0-9_.-]{1,128}$/i';

    public function __construct(
        private readonly SettingTypeRegistry $registry,
        private readonly UrlSettingValidator $urlValidator = new UrlSettingValidator,
    ) {}

    public function name(): string
    {
        return 'list';
    }

    public function normalise(array $definition): array
    {
        $out = parent::normalise($definition);

        if (is_string($definition['item_label'] ?? null) && $definition['item_label'] !== '') {
            $out['item_label'] = $definition['item_label'];
        }

        if (is_string($definition['add_label'] ?? null) && $definition['add_label'] !== '') {
            $out['add_label'] = $definition['add_label'];
        }

        if (isset($definition['min_items']) && is_numeric($definition['min_items'])) {
            $out['min_items'] = max(0, (int) $definition['min_items']);
        }

        if (isset($definition['max_items']) && is_numeric($definition['max_items'])) {
            $out['max_items'] = min(self::MAX_ITEMS_HARD_CAP, max(1, (int) $definition['max_items']));
        }

        $dynamicSource = $this->normaliseDynamicSource($definition['dynamic_source'] ?? null);

        if ($dynamicSource !== null) {
            $out['dynamic_source'] = $dynamicSource;
        }

        $rawItemSchema = is_array($definition['item_schema'] ?? null) ? $definition['item_schema'] : [];
        $itemSchema = [];

        foreach ($rawItemSchema as $subDef) {
            if (! is_array($subDef) || ! is_string($subDef['type'] ?? null) || $subDef['type'] === 'list') {
                continue;
            }

            $itemSchema[] = $this->registry->normalise($subDef);
        }

        $out['item_schema'] = $itemSchema;

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if (! is_array($value)) {
            return [
                new ValidationIssue($path, 'type', "Setting of type 'list' must be an array of items or a dynamic source reference."),
            ];
        }

        if (self::isDynamicSourceRef($value)) {
            return $this->validateDynamicSourceRef($value, $path, $context);
        }

        if (! array_is_list($value)) {
            return [
                new ValidationIssue($path, 'type', "Setting of type 'list' must be a sequential list of items."),
            ];
        }

        $issues = [];
        $count = count($value);
        $maxItems = isset($definition['max_items']) && is_int($definition['max_items'])
            ? min(self::MAX_ITEMS_HARD_CAP, max(1, $definition['max_items']))
            : self::MAX_ITEMS_HARD_CAP;
        $minItems = isset($definition['min_items']) && is_int($definition['min_items'])
            ? max(0, $definition['min_items'])
            : 0;

        if ($count > $maxItems) {
            $issues[] = new ValidationIssue(
                path: $path,
                rule: 'max_items',
                message: "List exceeds the maximum of {$maxItems} item(s).",
            );
        }

        if ($count < $minItems) {
            $issues[] = new ValidationIssue(
                path: $path,
                rule: 'min_items',
                message: "List requires at least {$minItems} item(s).",
            );
        }

        $subDefs = $this->indexItemSchema($definition);

        foreach ($value as $index => $item) {
            $itemPath = "{$path}/{$index}";

            if (! is_array($item)) {
                $issues[] = new ValidationIssue($itemPath, 'type', 'Each list item must be an object.');

                continue;
            }

            foreach ($subDefs as $subId => $subDef) {
                $subPath = "{$itemPath}/{$subId}";
                $exists = array_key_exists($subId, $item);
                $subValue = $item[$subId] ?? null;
                $hasDefault = array_key_exists('default', $subDef) && $subDef['default'] !== null && $subDef['default'] !== '';

                if (($subDef['required'] ?? false) === true) {
                    $isMissingWithoutDefault = ! $exists && ! $hasDefault;
                    $isExplicitlyBlank = $exists && ($subValue === null || $subValue === '');

                    if ($isMissingWithoutDefault || $isExplicitlyBlank) {
                        $issues[] = new ValidationIssue($subPath, 'required', "List item field '{$subId}' is required.");

                        continue;
                    }
                }

                if (! $exists || $subValue === null) {
                    continue;
                }

                $subType = is_string($subDef['type'] ?? null) ? $subDef['type'] : '';

                if ($this->registry->has($subType)) {
                    foreach ($this->registry->validate($subValue, $subDef, $subPath, $context) as $subIssue) {
                        $issues[] = $subIssue;
                    }
                }
            }

            foreach ($item as $fieldKey => $fieldVal) {
                if (! array_key_exists((string) $fieldKey, $subDefs) && is_string($fieldVal) && $context->richTextSanitizer->containsDisallowedMarkup($fieldVal)) {
                    $issues[] = new ValidationIssue(
                        path: "{$itemPath}/{$fieldKey}",
                        rule: 'disallowed_markup',
                        message: 'List item contains disallowed HTML/script markup or unsafe URL scheme.',
                    );
                }
            }
        }

        return $issues;
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        if (! is_array($value)) {
            return [];
        }

        if (self::isDynamicSourceRef($value)) {
            $source = is_string($value['$source'] ?? null) ? trim($value['$source']) : '';

            if ($source === '') {
                return [];
            }

            $resolved = $context->resolveDynamicSource($source);

            return $this->hydrateItems($resolved, $definition, $context, sanitizeUntrusted: true);
        }

        return $this->hydrateItems($value, $definition, $context, sanitizeUntrusted: false);
    }

    /**
     * Hydrate list rows through `item_schema` and, for dynamic provider rows, enforce
     * `max_items`, URL allowlisting, and markup sanitization before exposing them to Liquid.
     *
     * @param  array<mixed, mixed>  $rows
     * @param  array<string, mixed>  $definition
     * @return list<array<string, mixed>>
     */
    private function hydrateItems(
        array $rows,
        array $definition,
        HydrationContext $context,
        bool $sanitizeUntrusted,
    ): array {
        $subDefs = $this->indexItemSchema($definition);
        $maxItems = isset($definition['max_items']) && is_int($definition['max_items'])
            ? min(self::MAX_ITEMS_HARD_CAP, max(1, $definition['max_items']))
            : self::MAX_ITEMS_HARD_CAP;
        $hydrated = [];

        foreach ($rows as $item) {
            if (! is_array($item)) {
                continue;
            }

            if ($sanitizeUntrusted && count($hydrated) >= $maxItems) {
                break;
            }

            $hydratedItem = $item;

            foreach ($subDefs as $subId => $subDef) {
                if (! array_key_exists($subId, $hydratedItem)) {
                    continue;
                }

                $subVal = $hydratedItem[$subId];
                $subType = is_string($subDef['type'] ?? null) ? $subDef['type'] : '';

                if ($sanitizeUntrusted && is_string($subVal) && $subVal !== '') {
                    if (in_array($subType, ['url', 'image', 'video'], true) && ! $this->urlValidator->isValid($subVal)) {
                        $subVal = '';
                    } elseif ($context->richTextSanitizer->containsDisallowedMarkup($subVal)) {
                        $subVal = $context->richTextSanitizer->sanitize($subVal);
                    }
                }

                $hydratedItem[$subId] = $this->registry->hydrate($subVal, $subDef, $context);
            }

            if ($sanitizeUntrusted) {
                $hydratedItem = $this->sanitizeDynamicRowExtras($hydratedItem, $subDefs, $context);
            }

            $hydrated[] = $hydratedItem;
        }

        return $hydrated;
    }

    /**
     * Sanitize extra string fields (such as `url`, `title`, or nested `links`) supplied by dynamic providers
     * that are not declared in `item_schema`.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, array<string, mixed>>  $subDefs
     * @return array<string, mixed>
     */
    private function sanitizeDynamicRowExtras(array $row, array $subDefs, HydrationContext $context): array
    {
        foreach ($row as $key => $val) {
            if (array_key_exists($key, $subDefs)) {
                continue;
            }

            if ($key === 'url' && is_string($val) && $val !== '' && ! $this->urlValidator->isValid($val)) {
                $row[$key] = '';
            } elseif (is_string($val) && $val !== '' && $context->richTextSanitizer->containsDisallowedMarkup($val)) {
                $row[$key] = $context->richTextSanitizer->sanitize($val);
            } elseif ($key === 'links' && is_array($val)) {
                $nested = [];

                foreach ($val as $child) {
                    if (is_array($child)) {
                        $nested[] = $this->sanitizeDynamicRowExtras($child, [], $context);
                    }
                }

                $row[$key] = $nested;
            }
        }

        return $row;
    }

    public function validationRules(array $definition): array
    {
        return [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'array'];
    }

    public function ui(): array
    {
        return [
            'field' => 'list',
            'props' => ['item_schema', 'item_label', 'add_label', 'min_items', 'max_items', 'dynamic_source'],
        ];
    }

    /**
     * Determine whether a raw setting value is a dynamic backend source reference.
     *
     * @param  array<mixed, mixed>  $value
     */
    public static function isDynamicSourceRef(array $value): bool
    {
        return array_key_exists('$source', $value);
    }

    /**
     * @param  array<mixed, mixed>  $value
     * @return list<ValidationIssue>
     */
    private function validateDynamicSourceRef(array $value, string $path, SettingContext $context): array
    {
        $issues = [];
        $source = $value['$source'] ?? null;

        if (! is_string($source) || preg_match(self::SOURCE_REF_PATTERN, $source) !== 1) {
            $issues[] = new ValidationIssue(
                path: "{$path}/\$source",
                rule: 'invalid_dynamic_source',
                message: 'Dynamic source reference must use "<category>:<id>" format.',
                suggestion: 'Use a registered source identifier such as "menu:main-menu".',
            );
        }

        if (isset($value['label']) && is_string($value['label']) && $context->richTextSanitizer->containsDisallowedMarkup($value['label'])) {
            $issues[] = new ValidationIssue(
                path: "{$path}/label",
                rule: 'disallowed_markup',
                message: 'Dynamic source label contains disallowed markup.',
            );
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    private function indexItemSchema(array $definition): array
    {
        $indexed = [];
        $itemSchema = is_array($definition['item_schema'] ?? null) ? $definition['item_schema'] : [];

        foreach ($itemSchema as $subDef) {
            if (is_array($subDef) && is_string($subDef['id'] ?? null) && $subDef['id'] !== '') {
                $indexed[$subDef['id']] = $subDef;
            }
        }

        return $indexed;
    }

    /**
     * @return bool|array<string, mixed>|null
     */
    private function normaliseDynamicSource(mixed $raw): bool|array|null
    {
        if (is_bool($raw)) {
            return $raw;
        }

        if (! is_array($raw)) {
            return null;
        }

        $out = [];

        if (array_key_exists('allow', $raw)) {
            $out['allow'] = (bool) $raw['allow'];
        }

        if (is_string($raw['kind'] ?? null) && $raw['kind'] !== '') {
            $out['kind'] = $raw['kind'];
        }

        if (is_array($raw['categories'] ?? null)) {
            $categories = array_values(array_filter(
                $raw['categories'],
                static fn (mixed $c): bool => is_string($c) && $c !== '',
            ));

            if ($categories !== []) {
                $out['categories'] = $categories;
            }
        }

        return $out !== [] ? $out : ['allow' => true];
    }
}
