<?php

namespace PagekitStudio\Settings\Types;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\AbstractSettingType;
use PagekitStudio\Settings\SettingContext;
use PagekitStudio\Themes\TokenNamespace;

final class MediaAndLinkSettingType extends AbstractSettingType
{
    public const ALLOWED_ENTITY_KINDS = ['page', 'product', 'form', 'space', 'menu'];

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

        if ($this->typeName === 'entity') {
            $kind = is_string($definition['entity_kind'] ?? null) ? $definition['entity_kind'] : 'page';
            $out['entity_kind'] = in_array($kind, self::ALLOWED_ENTITY_KINDS, true) ? $kind : 'page';
        }

        return $out;
    }

    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        if (! is_string($value)) {
            return [new ValidationIssue($path, 'type', "Setting of type '{$this->typeName}' must be a string.")];
        }

        if ($value === '') {
            return [];
        }

        if (in_array($this->typeName, ['url', 'image', 'video'], true) && ! $context->urlValidator->isValid($value)) {
            return [
                new ValidationIssue(
                    path: $path,
                    rule: 'unsafe_url',
                    message: 'URL uses a disallowed or invalid scheme.',
                    suggestion: 'Use an https://, http://, mailto:, tel:, relative /path, or #anchor URL.',
                ),
            ];
        }

        if ($this->typeName === 'link_list' && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/i', $value) !== 1) {
            return [
                new ValidationIssue(
                    path: $path,
                    rule: 'invalid_handle',
                    message: "Menu handle '{$value}' must be 1–64 alphanumeric, underscore, or hyphen characters.",
                ),
            ];
        }

        if ($this->typeName === 'font' && $context->allowedFontKeys !== []) {
            $normalized = strtolower(trim($value));

            if (! in_array($normalized, $context->allowedFontKeys, true)) {
                return [
                    new ValidationIssue(
                        path: $path,
                        rule: 'unknown_font',
                        message: "Font '{$value}' is not in the supported font catalogue.",
                        allowedValues: $context->allowedFontKeys,
                    ),
                ];
            }
        }

        return [];
    }

    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        if ($this->typeName === 'font' && is_string($value) && trim($value) !== '') {
            return $this->sanitizeCssValue($value);
        }

        return null;
    }

    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        if ($this->typeName === 'link_list' && is_string($value)) {
            return $context->resolveMenu($value);
        }

        return $value;
    }

    public function ui(): array
    {
        return match ($this->typeName) {
            'image' => ['field' => 'media', 'props' => [], 'fixed' => ['mediaKind' => 'image']],
            'video' => ['field' => 'media', 'props' => [], 'fixed' => ['mediaKind' => 'video']],
            'url' => ['field' => 'link', 'props' => ['placeholder']],
            'link_list' => ['field' => 'entity-picker', 'props' => [], 'fixed' => ['entityKind' => 'menu']],
            'entity' => ['field' => 'entity-picker', 'props' => ['entity_kind']],
            'font' => ['field' => 'font', 'props' => []],
            default => ['field' => 'text', 'props' => []],
        };
    }
}
