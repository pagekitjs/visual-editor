<?php

namespace PagekitStudio\Laravel\Blocks;

final readonly class BlockContext
{
    /**
     * @param  array<string, mixed>  $meta  Optional host-defined context (e.g. locale, kind, tags).
     */
    public function __construct(
        public ?string $themeId = null,
        public ?string $themeVersion = null,
        public string|int|null $tenantId = null,
        public array $meta = [],
    ) {}
}
