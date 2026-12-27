<?php

namespace PagekitStudio\Settings;

use PagekitStudio\Data\ValidationIssue;
use PagekitStudio\Rendering\HydrationContext;
use PagekitStudio\Themes\TokenNamespace;

interface SettingType
{
    /**
     * Canonical normalised setting type name (e.g. 'text', 'palette_color', 'link_list').
     */
    public function name(): string;

    /**
     * Whether this type is a display-only layout entry (`header`, `paragraph`) rather than a value setting.
     */
    public function isLayoutOnly(): bool;

    /**
     * Normalise a raw setting definition from JSON (fill defaults, normalise options, validate schema metadata).
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function normalise(array $definition): array;

    /**
     * Validate a runtime value against the normalised setting definition.
     *
     * @param  array<string, mixed>  $definition
     * @return list<ValidationIssue>
     */
    public function validate(mixed $value, array $definition, string $path, SettingContext $context): array;

    /**
     * Serialise a runtime value into a safe CSS custom property value, or null if not CSS-serialisable.
     *
     * @param  array<string, mixed>  $definition
     */
    public function toCss(mixed $value, array $definition, ?TokenNamespace $tokens = null): ?string;

    /**
     * Return Laravel validation rules for FormRequest / schema parity.
     *
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public function validationRules(array $definition): array;

    /**
     * Hydrate a raw setting value for template rendering (e.g. `palette_color` -> `ColorDrop`,
     * `link_list` -> `MenuDrop`, `richtext` -> sanitized HTML).
     *
     * @param  array<string, mixed>  $definition
     */
    public function hydrate(mixed $value, array $definition, HydrationContext $context): mixed;

    /**
     * Manifest UI descriptor consumed by `@pagekitjs/visual-studio` (`schemas.ts`).
     *
     * @return array{field: string, props: list<string>, fixed?: array<string, mixed>}
     */
    public function ui(): array;
}
