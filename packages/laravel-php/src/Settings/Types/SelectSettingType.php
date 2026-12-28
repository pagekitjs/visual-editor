<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Themes\TokenNamespace;

final class SelectSettingType extends AbstractSettingType
{
    public function __construct(
        private readonly string $typeName,
    ) {}

    public function name(): string
    {
        return $this->typeName;
    }

    public function normalise(array $definition): array
    {
        $out = parent::normalise($definition);

        if ($this->typeName === 'text_alignment') {
            $out['variant'] ??= 'text';
            $options = $this->normaliseOptions($definition['options'] ?? null);

            if ($options === []) {
                $options = [
                    ['label' => 'Left', 'value' => 'left'],
                    ['label' => 'Center', 'value' => 'center'],
                    ['label' => 'Right', 'value' => 'right'],
                ];
            }
            $out['options'] = $options;

            return $out;
        }

        if ($this->typeName === 'typography_preset') {
            $options = $this->normaliseOptions($definition['options'] ?? null);

            if ($options === []) {
                $options = [
                    ['label' => 'Paragraph', 'value' => 'p'],
                    ['label' => 'Heading 1', 'value' => 'h1'],
                    ['label' => 'Heading 2', 'value' => 'h2'],
                    ['label' => 'Heading 3', 'value' => 'h3'],
                    ['label' => 'Heading 4', 'value' => 'h4'],
                    ['label' => 'Heading 5', 'value' => 'h5'],
                    ['label' => 'Heading 6', 'value' => 'h6'],
                ];
            }
            $out['options'] = $options;

            return $out;
        }

        $out['options'] = $this->normaliseOptions($definition['options'] ?? null);

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if (! is_string($value)) {
            return [new ValidationIssue($path, 'type', "Setting of type '{$this->typeName}' must be a string.")];
        }

        $options = $this->normaliseOptions($definition['options'] ?? null);

        if ($options !== []) {
            $allowed = array_column($options, 'value');

            if (! in_array($value, $allowed, true)) {
                return [
                    new ValidationIssue(
                        path: $path,
                        rule: 'enum',
                        message: "Value '{$value}' is not in the allowed options.",
                        allowedValues: $allowed,
                        suggestion: 'Choose one of: '.implode(', ', $allowed),
                    ),
                ];
            }
        }

        return [];
    }

    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $options = $this->normaliseOptions($definition['options'] ?? null);

        if ($options !== [] && ! in_array($value, array_column($options, 'value'), true)) {
            return null;
        }

        $unit = is_string($definition['unit'] ?? null) ? $definition['unit'] : '';
        $formatted = $unit !== '' && is_numeric($value) ? $value.$unit : $value;

        return $this->sanitizeCssValue($formatted);
    }

    public function validationRules(array $definition): array
    {
        $rules = [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'string'];
        $options = $this->normaliseOptions($definition['options'] ?? null);

        if ($options !== []) {
            $rules[] = 'in:'.implode(',', array_column($options, 'value'));
        }

        return $rules;
    }

    public function ui(): array
    {
        return match ($this->typeName) {
            'text_alignment' => [
                'field' => 'align',
                'props' => ['variant', 'options'],
            ],
            'typography_preset' => [
                'field' => 'select',
                'props' => ['options', 'variant'],
            ],
            default => [
                'field' => 'select',
                'props' => ['options', 'variant'],
            ],
        };
    }
}
