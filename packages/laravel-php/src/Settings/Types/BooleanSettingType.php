<?php

namespace PagekitStudio\Laravel\Settings\Types;

use PagekitStudio\Laravel\Data\ValidationIssue;
use PagekitStudio\Laravel\Settings\AbstractSettingType;
use PagekitStudio\Laravel\Settings\SettingContext;

final class BooleanSettingType extends AbstractSettingType
{
    public function name(): string
    {
        return 'checkbox';
    }

    public function normalise(array $definition): array
    {
        $out = parent::normalise($definition);
        $out['variant'] ??= 'switch';

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if (! is_bool($value)) {
            return [new ValidationIssue($path, 'type', 'Setting must be a boolean.')];
        }

        return [];
    }

    public function validationRules(array $definition): array
    {
        return [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'boolean'];
    }

    public function ui(): array
    {
        return [
            'field' => 'boolean',
            'props' => ['variant'],
        ];
    }
}
