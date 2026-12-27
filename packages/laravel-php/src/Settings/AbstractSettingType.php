<?php

namespace PagekitStudio\Settings;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Themes\TokenNamespace;

abstract class AbstractSettingType implements SettingType
{
    public function isLayoutOnly(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function normalise(array $definition): array
    {
        $out = [
            'id' => (string) ($definition['id'] ?? ''),
            'type' => $this->name(),
        ];

        foreach (['label', 'info', 'placeholder', 'group', 'css_var', 'unit', 'variant'] as $strKey) {
            if (is_string($definition[$strKey] ?? null) && $definition[$strKey] !== '') {
                $out[$strKey] = $definition[$strKey];
            }
        }

        if (array_key_exists('default', $definition)) {
            $out['default'] = $definition['default'];
        }

        if (($definition['required'] ?? false) === true) {
            $out['required'] = true;
        }

        if (($definition['responsive'] ?? false) === true) {
            $out['responsive'] = true;
        }

        $visibleIf = $definition['visible_if'] ?? $definition['visibleIf'] ?? null;

        if ($visibleIf !== null) {
            $out['visible_if'] = $visibleIf;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        return $value;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public function validationRules(array $definition): array
    {
        return [($definition['required'] ?? false) === true ? 'required' : 'nullable', 'string'];
    }

    /**
     * Normalise raw select/radio options into `list<array{label: string, value: string}>`.
     *
     * @return list<array{label: string, value: string}>
     */
    protected function normaliseOptions(mixed $rawOptions): array
    {
        if (! is_array($rawOptions)) {
            return [];
        }

        $out = [];

        foreach ($rawOptions as $opt) {
            if (is_string($opt)) {
                $out[] = ['label' => $opt, 'value' => $opt];
            } elseif (is_array($opt) && is_string($opt['value'] ?? null)) {
                $out[] = [
                    'label' => is_string($opt['label'] ?? null) ? $opt['label'] : $opt['value'],
                    'value' => $opt['value'],
                ];
            }
        }

        return $out;
    }

    /**
     * Final safety gate for any CSS custom property value.
     */
    protected function sanitizeCssValue(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/[;{}<>]|@import|expression\s*\(|javascript\s*:|vbscript\s*:|url\s*\(/i', $trimmed) === 1) {
            return null;
        }

        return $trimmed;
    }

    /**
     * @param  list<ValidationIssue>  $issues
     */
    protected function checkMaxLength(string $value, array $definition, string $path, array &$issues): void
    {
        if (isset($definition['max_length']) && is_int($definition['max_length']) && mb_strlen($value) > $definition['max_length']) {
            $issues[] = new ValidationIssue(
                path: $path,
                rule: 'max_length',
                message: "Value exceeds maximum length of {$definition['max_length']} characters.",
                suggestion: "Shorten text to {$definition['max_length']} characters or fewer.",
            );
        }
    }
}
