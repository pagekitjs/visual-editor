<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Themes\TokenNamespace;

final class NumericSettingType extends AbstractSettingType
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

        foreach (['min', 'max', 'step'] as $numKey) {
            if (isset($definition[$numKey]) && is_numeric($definition[$numKey])) {
                $out[$numKey] = $definition[$numKey] + 0;
            }
        }

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        $issues = [];

        if ($value === '') {
            return $issues;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            $value = trim($value) + 0;
        }

        if (! is_int($value) && ! is_float($value)) {
            $issues[] = new ValidationIssue($path, 'type', "Setting of type '{$this->typeName}' must be a number.");

            return $issues;
        }

        if (isset($definition['min']) && is_numeric($definition['min']) && $value < $definition['min']) {
            $issues[] = new ValidationIssue($path, 'min', "Value must be at least {$definition['min']}.", suggestion: "Set value >= {$definition['min']}.");
        }

        if (isset($definition['max']) && is_numeric($definition['max']) && $value > $definition['max']) {
            $issues[] = new ValidationIssue($path, 'max', "Value must be at most {$definition['max']}.", suggestion: "Set value <= {$definition['max']}.");
        }

        return $issues;
    }

    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }

        if (isset($definition['min']) && is_numeric($definition['min']) && $value < $definition['min']) {
            return null;
        }

        if (isset($definition['max']) && is_numeric($definition['max']) && $value > $definition['max']) {
            return null;
        }

        $unit = is_string($definition['unit'] ?? null) ? $definition['unit'] : '';

        return $this->sanitizeCssValue($value.$unit);
    }

    public function validationRules(array $definition): array
    {
        $rules = [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'numeric'];

        if (isset($definition['min']) && is_numeric($definition['min'])) {
            $rules[] = "min:{$definition['min']}";
        }

        if (isset($definition['max']) && is_numeric($definition['max'])) {
            $rules[] = "max:{$definition['max']}";
        }

        return $rules;
    }

    public function ui(): array
    {
        return [
            'field' => $this->typeName,
            'props' => ['min', 'max', 'step', 'unit'],
        ];
    }
}
