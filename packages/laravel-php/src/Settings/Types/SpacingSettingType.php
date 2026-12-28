<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;

final class SpacingSettingType extends AbstractSettingType
{
    public const ALLOWED_UNITS = ['px', 'rem', 'em', '%'];

    public function name(): string
    {
        return 'spacing';
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if (! is_array($value)) {
            return [new ValidationIssue($path, 'type', "Setting of type 'spacing' must be an object.")];
        }

        $issues = [];

        if (isset($value['unit']) && (! is_string($value['unit']) || ! in_array($value['unit'], self::ALLOWED_UNITS, true))) {
            $issues[] = new ValidationIssue(
                path: "{$path}/unit",
                rule: 'enum',
                message: 'Spacing unit must be one of: px, rem, em, %.',
                allowedValues: self::ALLOWED_UNITS,
            );
        }

        foreach (['margin', 'padding'] as $boxKey) {
            if (! array_key_exists($boxKey, $value)) {
                continue;
            }

            if (! is_array($value[$boxKey])) {
                $issues[] = new ValidationIssue("{$path}/{$boxKey}", 'type', "Spacing {$boxKey} must be an object.");

                continue;
            }

            foreach (['top', 'right', 'bottom', 'left'] as $side) {
                if (! array_key_exists($side, $value[$boxKey])) {
                    continue;
                }

                $sideVal = $value[$boxKey][$side];

                if ($sideVal === null || $sideVal === '') {
                    continue;
                }

                if (! is_numeric($sideVal)) {
                    $issues[] = new ValidationIssue("{$path}/{$boxKey}/{$side}", 'type', "Spacing {$boxKey}.{$side} must be numeric.");
                }
            }
        }

        return $issues;
    }

    public function validationRules(array $definition): array
    {
        return [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'array'];
    }

    public function ui(): array
    {
        return [
            'field' => 'spacing',
            'props' => [],
        ];
    }
}
