<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class MenuDrop extends Drop
{
    /**
     * @param  list<MenuItemDrop>  $links
     */
    public function __construct(
        public readonly string $handle,
        public readonly string $title,
        public readonly array $links = [],
    ) {}

    public static function empty(string $handle = ''): self
    {
        return new self(handle: $handle, title: '', links: []);
    }
}
