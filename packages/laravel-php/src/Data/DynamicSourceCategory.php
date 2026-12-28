<?php

namespace PagekitStudio\Data;

/**
 * Immutable category of selectable dynamic backend data sources (e.g., Menus, Collections).
 */
final readonly class DynamicSourceCategory
{
    /**
     * @param  list<DynamicSourceItem>  $items
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?string $kind = null,
        public ?string $icon = null,
        public array $items = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'id' => $this->id,
            'label' => $this->label,
        ];

        if ($this->kind !== null && $this->kind !== '') {
            $out['kind'] = $this->kind;
        }

        if ($this->icon !== null && $this->icon !== '') {
            $out['icon'] = $this->icon;
        }

        if ($this->items !== []) {
            $out['items'] = array_map(
                static fn (DynamicSourceItem $item): array => $item->toArray(),
                $this->items,
            );
        }

        return $out;
    }
}
