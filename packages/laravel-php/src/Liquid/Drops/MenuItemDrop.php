<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class MenuItemDrop extends Drop
{
    /**
     * @param  list<MenuItemDrop>  $links
     */
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $type = 'url',
        public readonly bool $current = false,
        public readonly bool $active = false,
        public readonly bool $child_current = false,
        public readonly bool $new_tab = false,
        public readonly int $level = 1,
        public readonly array $links = [],
        public readonly string $handle = '',
    ) {}
}
