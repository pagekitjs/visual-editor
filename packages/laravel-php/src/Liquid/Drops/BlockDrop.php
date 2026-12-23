<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class BlockDrop extends Drop
{
    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly array $settings = [],
        public readonly bool $disabled = false,
        public readonly string $editor_attributes = '',
    ) {}
}
