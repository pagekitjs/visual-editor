<?php

namespace PagekitStudio\Laravel\Blocks;

use PagekitStudio\Laravel\Settings\SettingTypeRegistry;

final readonly class SettingDefinition
{
    /**
     * @param  array<int, string|array{label: string, value: string}>|null  $options
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $label = null,
        public mixed $default = null,
        public ?array $options = null,
        public int|float|null $min = null,
        public int|float|null $max = null,
        public int|float|null $step = null,
        public ?string $unit = null,
        public bool $required = false,
        public ?string $group = null,
        public ?string $placeholder = null,
        public mixed $visibleIf = null,
        public ?string $cssVar = null,
        public ?string $info = null,
        public ?string $variant = null,
        public ?int $rows = null,
        public bool $responsive = false,
        public ?string $entityKind = null,
        public bool $inline = false,
        public bool $multiline = false,
    ) {}

    /**
     * Hydrate from a theme JSON or config array.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            type: (string) ($data['type'] ?? 'text'),
            label: isset($data['label']) ? (string) $data['label'] : null,
            default: $data['default'] ?? null,
            options: is_array($data['options'] ?? null) ? $data['options'] : null,
            min: isset($data['min']) && is_numeric($data['min']) ? $data['min'] + 0 : null,
            max: isset($data['max']) && is_numeric($data['max']) ? $data['max'] + 0 : null,
            step: isset($data['step']) && is_numeric($data['step']) ? $data['step'] + 0 : null,
            unit: isset($data['unit']) ? (string) $data['unit'] : null,
            required: (bool) ($data['required'] ?? false),
            group: isset($data['group']) ? (string) $data['group'] : null,
            placeholder: isset($data['placeholder']) ? (string) $data['placeholder'] : null,
            visibleIf: $data['visible_if'] ?? $data['visibleIf'] ?? null,
            cssVar: isset($data['css_var']) ? (string) $data['css_var'] : null,
            info: isset($data['info']) ? (string) $data['info'] : null,
            variant: isset($data['variant']) ? (string) $data['variant'] : null,
            rows: isset($data['rows']) && is_numeric($data['rows']) ? (int) $data['rows'] : null,
            responsive: (bool) ($data['responsive'] ?? false),
            entityKind: isset($data['entity_kind']) ? (string) $data['entity_kind'] : (isset($data['entityKind']) ? (string) $data['entityKind'] : null),
            inline: (bool) ($data['inline'] ?? false),
            multiline: (bool) ($data['multiline'] ?? false),
        );
    }

    /**
     * Export in the canonical manifest JSON shape consumed by `@pagekit-studio/vue`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'id' => $this->id,
            'type' => $this->type,
        ];

        if ($this->label !== null) {
            $out['label'] = $this->label;
        }

        if ($this->default !== null) {
            $out['default'] = $this->default;
        }

        if ($this->options !== null) {
            $out['options'] = $this->options;
        }

        if ($this->min !== null) {
            $out['min'] = $this->min;
        }

        if ($this->max !== null) {
            $out['max'] = $this->max;
        }

        if ($this->step !== null) {
            $out['step'] = $this->step;
        }

        if ($this->unit !== null) {
            $out['unit'] = $this->unit;
        }

        if ($this->required) {
            $out['required'] = true;
        }

        if ($this->group !== null) {
            $out['group'] = $this->group;
        }

        if ($this->placeholder !== null) {
            $out['placeholder'] = $this->placeholder;
        }

        if ($this->visibleIf !== null) {
            $out['visible_if'] = $this->visibleIf;
        }

        if ($this->cssVar !== null) {
            $out['css_var'] = $this->cssVar;
        }

        if ($this->info !== null) {
            $out['info'] = $this->info;
        }

        if ($this->variant !== null) {
            $out['variant'] = $this->variant;
        }

        if ($this->rows !== null) {
            $out['rows'] = $this->rows;
        }

        if ($this->responsive) {
            $out['responsive'] = true;
        }

        if ($this->entityKind !== null) {
            $out['entity_kind'] = $this->entityKind;
        }

        if ($this->inline) {
            $out['inline'] = true;
        }

        if ($this->multiline) {
            $out['multiline'] = true;
        }

        return $out;
    }

    /**
     * Derive Laravel validation rules for this setting via `SettingTypeRegistry`
     * so backend validation and editor schemas share a single source of truth.
     *
     * @return array<int, string>
     */
    public function validationRules(?SettingTypeRegistry $registry = null): array
    {
        $registry ??= new SettingTypeRegistry;

        if (! $registry->has($this->type)) {
            return [$this->required ? 'required' : 'nullable', 'string'];
        }

        return $registry->validationRules($this->toArray());
    }
}
