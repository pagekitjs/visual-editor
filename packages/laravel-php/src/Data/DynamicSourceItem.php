<?php

namespace PagekitStudio\Data;

/**
 * Immutable selectable dynamic backend data source entry shown when clicking
 * the database icon on a `list` property field.
 */
final readonly class DynamicSourceItem
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $id,
        public string $source,
        public string $label,
        public string $category,
        public ?string $kind = null,
        public ?string $icon = null,
        public ?string $description = null,
        public array $meta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'id' => $this->id,
            'source' => $this->source,
            'label' => $this->label,
            'category' => $this->category,
        ];

        if ($this->kind !== null && $this->kind !== '') {
            $out['kind'] = $this->kind;
        }

        if ($this->icon !== null && $this->icon !== '') {
            $out['icon'] = $this->icon;
        }

        if ($this->description !== null && $this->description !== '') {
            $out['description'] = $this->description;
        }

        if ($this->meta !== []) {
            $out['meta'] = $this->meta;
        }

        return $out;
    }
}
