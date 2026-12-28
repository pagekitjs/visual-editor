<?php

namespace PagekitStudio\Settings;

use InvalidArgumentException;
use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Settings\Types\BooleanSettingType;
use PagekitStudio\Settings\Types\ColorSettingType;
use PagekitStudio\Settings\Types\LayoutEntrySettingType;
use PagekitStudio\Settings\Types\ListSettingType;
use PagekitStudio\Settings\Types\MediaAndLinkSettingType;
use PagekitStudio\Settings\Types\NumericSettingType;
use PagekitStudio\Settings\Types\SelectSettingType;
use PagekitStudio\Settings\Types\SpacingSettingType;
use PagekitStudio\Settings\Types\TextSettingType;
use PagekitStudio\Themes\TokenNamespace;

final class SettingTypeRegistry
{
    /** @var array<string, SettingType> */
    private array $types = [];

    public function __construct()
    {
        foreach ([
            new TextSettingType('text', allowRichHtml: false),
            new TextSettingType('textarea', allowRichHtml: false),
            new TextSettingType('richtext', allowRichHtml: true),
            new TextSettingType('inline_richtext', allowRichHtml: true),
            new NumericSettingType('number'),
            new NumericSettingType('range'),
            new BooleanSettingType,
            new SelectSettingType('select'),
            new SelectSettingType('text_alignment'),
            new SelectSettingType('typography_preset'),
            new ColorSettingType('color'),
            new ColorSettingType('palette_color'),
            new ColorSettingType('color_palette'),
            new ColorSettingType('gradient'),
            new MediaAndLinkSettingType('image'),
            new MediaAndLinkSettingType('video'),
            new MediaAndLinkSettingType('url'),
            new MediaAndLinkSettingType('link_list'),
            new ListSettingType($this),
            new MediaAndLinkSettingType('entity'),
            new MediaAndLinkSettingType('font'),
            new SpacingSettingType,
            new LayoutEntrySettingType('header'),
            new LayoutEntrySettingType('paragraph'),
        ] as $type) {
            $this->register($type);
        }
    }

    public function register(SettingType $type): void
    {
        $this->types[$type->name()] = $type;
    }

    public function has(string $typeName): bool
    {
        return isset($this->types[$typeName]);
    }

    public function get(string $typeName): SettingType
    {
        if (! isset($this->types[$typeName])) {
            throw new InvalidArgumentException("Unknown setting type '{$typeName}'.");
        }

        return $this->types[$typeName];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->types);
    }

    /**
     * @return array<string, SettingType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * Normalise a single setting definition, failing loudly on unknown types.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function normalise(array $definition): array
    {
        $typeName = is_string($definition['type'] ?? null) ? $definition['type'] : '';

        return $this->get($typeName)->normalise($definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<ValidationIssue>
     */
    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array
    {
        $typeName = is_string($definition['type'] ?? null) ? $definition['type'] : '';

        return $this->get($typeName)->validate($value, $definition, $path, $context);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string
    {
        $typeName = is_string($definition['type'] ?? null) ? $definition['type'] : '';

        if (! $this->has($typeName)) {
            return null;
        }

        return $this->get($typeName)->toCss($value, $definition, $tokens);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed
    {
        $typeName = is_string($definition['type'] ?? null) ? $definition['type'] : '';

        if (! $this->has($typeName)) {
            return $value;
        }

        return $this->get($typeName)->hydrate($value, $definition, $context);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public function validationRules(array $definition): array
    {
        $typeName = is_string($definition['type'] ?? null) ? $definition['type'] : '';

        return $this->get($typeName)->validationRules($definition);
    }

    /**
     * Export the UI descriptor map for all registered setting types.
     *
     * @return array<string, array{field: string, props: list<string>, fixed?: array<string, mixed>}>
     */
    public function uiDescriptors(): array
    {
        $out = [];

        foreach ($this->types as $name => $type) {
            $out[$name] = $type->ui();
        }

        return $out;
    }
}
