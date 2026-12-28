<?php

namespace PagekitStudio\Data;

/**
 * Immutable link category shown in the root popover of the editor's Link picker
 * (e.g., Pages, Collections, Products, Blogs, Policies).
 */
final readonly class LinkCategory
{
    /**
     * @param  list<LinkItem>  $items
     */
    public function __construct(
        public string $id,
        public string $label,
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

        if ($this->icon !== null && $this->icon !== '') {
            $out['icon'] = $this->icon;
        }

        if ($this->items !== []) {
            $out['items'] = array_map(
                static fn (LinkItem $item): array => $item->toArray(),
                $this->items,
            );
        }

        return $out;
    }
}
