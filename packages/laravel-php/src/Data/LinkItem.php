<?php

namespace PagekitStudio\Data;

/**
 * Immutable link item returned by `TenantLinkProvider` for the editor's Link picker.
 */
final readonly class LinkItem
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $url,
        public ?string $category = null,
        public ?string $icon = null,
        public array $meta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'id' => $this->id,
            'label' => $this->label,
            'url' => $this->url,
        ];

        if ($this->category !== null && $this->category !== '') {
            $out['category'] = $this->category;
        }

        if ($this->icon !== null && $this->icon !== '') {
            $out['icon'] = $this->icon;
        }

        if ($this->meta !== []) {
            $out['meta'] = $this->meta;
        }

        return $out;
    }
}
