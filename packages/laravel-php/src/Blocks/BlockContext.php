<?php

namespace PagekitStudio\Laravel\Blocks;

final readonly class BlockContext
{
    public function __construct(
        public string|int $tenantId,
        public ?string $themeVersionId = null,
        public string $channel = 'web',
        public ?string $documentKind = null,
        public ?string $themeId = null,
    ) {}
}
