<?php

namespace PagekitStudio\Laravel\Liquid\Drops;

use Keepsuit\Liquid\Drop;

class DocumentDrop extends Drop
{
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $kind,
        public readonly string $channel,
        public readonly string $layout,
    ) {}
}
