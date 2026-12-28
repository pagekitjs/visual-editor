<?php

namespace PagekitStudio\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class BlockDrop extends Drop
{
    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, BlockDrop>  $blocks
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly array $settings = [],
        public readonly bool $disabled = false,
        public readonly string $editor_attributes = '',
        public readonly array $blocks = [],
        public readonly bool $static = false,
    ) {}
}
