<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;

final class TextSettingType extends AbstractSettingType
{
    public function __construct(
        private readonly string $typeName,
        private readonly bool $allowRichHtml = false,
    ) {}

    public function name(): string
    {
        return $this->typeName;
    }

    public function normalise(array $definition): array
    {
        $out = parent::normalise($definition);

        if (isset($definition['max_length']) && is_numeric($definition['max_length'])) {
            $out['max_length'] = (int) $definition['max_length'];
        }

        if (isset($definition['rows']) && is_numeric($definition['rows'])) {
            $out['rows'] = (int) $definition['rows'];
        }

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        $issues = [];

        if (! is_string($value)) {
            $issues[] = new ValidationIssue($path, 'type', "Setting of type '{$this->typeName}' must be a string.");

            return $issues;
        }

        $this->checkMaxLength($value, $definition, $path, $issues);

        if ($context->richTextSanitizer->containsDisallowedMarkup($value)) {
            $issues[] = new ValidationIssue(
                path: $path,
                rule: 'disallowed_markup',
                message: $this->allowRichHtml
                    ? 'Rich text contains disallowed HTML tags, event handlers, or unsafe URLs.'
                    : 'Text setting must not contain raw scripts or HTML event handlers.',
                suggestion: 'Remove <script>, inline event handlers, and unsafe URLs.',
            );
        }

        return $issues;
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        if ($this->allowRichHtml && is_string($value)) {
            return $context->richTextSanitizer->sanitize($value);
        }

        return $value;
    }

    public function ui(): array
    {
        return match ($this->typeName) {
            'richtext', 'inline_richtext' => [
                'field' => 'textarea',
                'props' => ['rows', 'placeholder'],
                'fixed' => ['variant' => 'richtext'],
            ],
            'textarea' => [
                'field' => 'textarea',
                'props' => ['rows', 'placeholder', 'variant'],
                'fixed' => ['variant' => 'plain'],
            ],
            default => [
                'field' => 'text',
                'props' => ['placeholder'],
            ],
        };
    }
}
