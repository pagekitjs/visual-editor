<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class SectionDrop extends Drop
{
    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, BlockDrop>  $blocks
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly array $settings = [],
        public readonly array $blocks = [],
        public readonly bool $disabled = false,
        public readonly string $editor_attributes = '',
    ) {}
}
